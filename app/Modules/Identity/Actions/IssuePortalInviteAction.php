<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Identity\Exceptions\PortalInviteException;
use App\Modules\Identity\Models\Guardian;
use App\Modules\Identity\Models\PortalInvite;
use App\Modules\Identity\Notifications\PortalInviteNotification;
use App\Modules\Identity\Support\PortalIdentifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class IssuePortalInviteAction
{
    private const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /**
     * Issue a single-use invitation. The secret (link or code) is returned once and never stored.
     *
     * @return array{invite: PortalInvite, secret: string}
     *
     * @throws PortalInviteException
     */
    public function execute(Guardian $guardian, string $channel, User $actor): array
    {
        Gate::forUser($actor)->authorize('issue', [PortalInvite::class, $guardian]);

        if (! in_array($channel, PortalInvite::CHANNELS, true)) {
            throw new PortalInviteException('Choose how to invite this person.');
        }
        if ($channel === 'email' && ! config('portal.invite_email')) {
            throw new PortalInviteException('Email invitations are switched off. Create an activation code instead.');
        }

        $result = DB::transaction(function () use ($guardian, $channel, $actor): array {
            $guardian = Guardian::whereKey($guardian->id)->lockForUpdate()->firstOrFail();

            if ($guardian->user_id !== null) {
                throw new PortalInviteException('This person already has a portal account.');
            }
            if (! $guardian->students()->where('students.status', 'active')->exists()) {
                throw new PortalInviteException('Link at least one current pupil to this person first.');
            }

            $email = PortalIdentifier::parse((string) $guardian->email);
            $email = ($email['type'] ?? null) === 'email' ? $email['value'] : null;
            $phone = PortalIdentifier::parse((string) $guardian->phone_e164);
            $phone = ($phone['type'] ?? null) === 'phone' ? $phone['value'] : null;

            if ($email === null && $phone === null) {
                throw new PortalInviteException('Add an email address or a phone number to this person first.');
            }
            if ($channel === 'email' && $email === null) {
                throw new PortalInviteException('This person has no valid email address. Create an activation code instead.');
            }
            if ($channel === 'email') {
                $this->assertSafeToEmail($email);
            }

            $taken = User::query()->where(fn ($q) => $q
                ->when($email !== null, fn ($w) => $w->orWhere('email', $email))
                ->when($phone !== null, fn ($w) => $w->orWhere('login_phone', $phone)));
            if ($taken->exists()) {
                throw new PortalInviteException('This email or phone number already belongs to another account. If it is a staff member, an administrator can link the account.');
            }

            $duplicate = Guardian::query()->where('id', '!=', $guardian->id)->where(fn ($q) => $q
                ->when($email !== null, fn ($w) => $w->orWhere('email', $email))
                ->when($phone !== null, fn ($w) => $w->orWhere('phone_e164', $phone)));
            if ($duplicate->exists()) {
                throw new PortalInviteException('Another guardian record uses the same email or phone number. Merge the records first.');
            }

            PortalInvite::where('guardian_id', $guardian->id)->open()
                ->update(['revoked_at' => now(), 'revoked_reason' => 'replaced']);

            $secret = $channel === 'email' ? rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=') : $this->code();
            $invite = PortalInvite::create([
                'uuid' => (string) Str::uuid(),
                'guardian_id' => $guardian->id,
                'channel' => $channel,
                'email_snapshot' => $email,
                'phone_snapshot' => $phone,
                'token_hash' => PortalInvite::hashSecret($secret),
                'expires_at' => $channel === 'email' ? now()->addDays((int) config('portal.invite_email_days')) : now()->addHours((int) config('portal.invite_code_hours')),
                'created_by' => $actor->id,
            ]);

            // Ids and the channel only: never the secret, the email or the phone.
            AuditService::log($actor, 'portal.invite_issued', 'guardian', $guardian->id, null, [
                'invite_id' => $invite->id, 'channel' => $channel, 'expires_at' => $invite->expires_at->toIso8601String(),
            ]);

            return ['invite' => $invite, 'secret' => $secret];
        });

        if ($channel === 'email') {
            try {
                Notification::route('mail', $result['invite']->email_snapshot)
                    ->notify(new PortalInviteNotification(route('portal.activate.link', ['token' => $result['secret']]), (int) config('portal.invite_email_days')));
            } catch (\Throwable $e) {
                report($e);
                $result['invite']->forceFill(['revoked_at' => now(), 'revoked_reason' => 'send_failed'])->save();

                throw new PortalInviteException('The email could not be sent. Create an activation code instead.');
            }
        }

        return $result;
    }

    /** A real mailer is allowed only in production, and never for a placeholder address. */
    private function assertSafeToEmail(string $email): void
    {
        if (in_array(config('mail.default'), ['log', 'array'], true)) {
            return;
        }
        if (! app()->isProduction()) {
            throw new PortalInviteException('Email is not sent from this environment. Create an activation code instead.');
        }
        if (preg_match('/(\\.(test|example|invalid|localhost)|@example\\.(com|org|net))$/i', $email)) {
            throw new PortalInviteException('This email address is a placeholder. Create an activation code instead.');
        }
    }

    private function code(): string
    {
        $code = '';
        for ($i = 0; $i < 8; $i++) {
            $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
        }

        return $code;
    }
}
