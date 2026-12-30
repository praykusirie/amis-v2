<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Identity\Exceptions\PortalInviteException;
use App\Modules\Identity\Models\Guardian;
use App\Modules\Identity\Models\PortalInvite;
use App\Modules\Identity\Support\PortalIdentifier;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The parent opens the account with a link token (email) or a code plus the email or phone the school holds, and CHOOSES the password.
 * No password is ever generated, stored, shown or sent. Every failure reads the same, so the answer reveals nothing about who exists.
 */
class AcceptPortalInviteAction
{
    public const FAILED = 'This link or code is not valid any more. Ask the school office for a new one.';

    /**
     * @param  array{token?: ?string, identifier?: ?string, code?: ?string, password: string}  $input
     *
     * @throws PortalInviteException
     */
    public function execute(array $input): User
    {
        try {
            // A wrong code must keep its attempt count, so the failure is returned (the transaction commits) and thrown after.
            $outcome = DB::transaction(fn () => $this->attempt($input));
        } catch (UniqueConstraintViolationException) {
            $outcome = null;
        }

        if (! $outcome instanceof User) {
            throw new PortalInviteException(self::FAILED);
        }

        return $outcome;
    }

    /** @param  array{token?: ?string, identifier?: ?string, code?: ?string, password: string}  $input */
    private function attempt(array $input): ?User
    {
        $invite = ! empty($input['token']) ? $this->byToken((string) $input['token']) : $this->byCode((string) ($input['identifier'] ?? ''), (string) ($input['code'] ?? ''));
        if ($invite === null) {
            return null;
        }

        $guardian = Guardian::whereKey($invite->guardian_id)->lockForUpdate()->first();
        if ($guardian === null || $guardian->user_id !== null) {
            return null;
        }

        // The login is what the school held when it invited: a later contact edit kills the invitation.
        $email = PortalIdentifier::parse((string) $guardian->email);
        $phone = PortalIdentifier::parse((string) $guardian->phone_e164);
        $email = ($email['type'] ?? null) === 'email' ? $email['value'] : null;
        $phone = ($phone['type'] ?? null) === 'phone' ? $phone['value'] : null;
        if ($email !== $invite->email_snapshot || $phone !== $invite->phone_snapshot) {
            $invite->forceFill(['revoked_at' => now(), 'revoked_reason' => 'contact_changed'])->save();

            return null;
        }

        $taken = User::query()->where(fn ($q) => $q
            ->when($email !== null, fn ($w) => $w->orWhere('email', $email))
            ->when($phone !== null, fn ($w) => $w->orWhere('login_phone', $phone)));
        if ($taken->exists()) {
            return null;
        }

        $user = new User(['name' => mb_substr($guardian->full_name, 0, 255), 'email' => $email, 'password' => $input['password'], 'is_active' => true]);
        $user->forceFill(['login_phone' => $phone, 'email_verified_at' => $invite->channel === 'email' ? now() : null])->save();
        $user->assignRole('parent');

        $guardian->forceFill(['user_id' => $user->id])->save();
        $invite->forceFill(['used_at' => now()])->save();
        PortalInvite::where('guardian_id', $guardian->id)->open()->update(['revoked_at' => now(), 'revoked_reason' => 'replaced']);

        AuditService::log($user, 'portal.invite_accepted', 'guardian', $guardian->id, null, ['invite_id' => $invite->id, 'user_id' => $user->id, 'channel' => $invite->channel]);

        return $user;
    }

    private function byToken(string $token): ?PortalInvite
    {
        return PortalInvite::where('channel', 'email')->where('token_hash', PortalInvite::hashSecret(trim($token)))->open()->lockForUpdate()->first();
    }

    /** Looks the open code invitations up by the identifier, compares the keyed hash, and counts a miss against every candidate. */
    private function byCode(string $identifier, string $code): ?PortalInvite
    {
        $id = PortalIdentifier::parse($identifier);
        $code = strtoupper(preg_replace('/[\s-]/', '', $code) ?? '');
        if ($id === null || $code === '') {
            return null;
        }

        $max = (int) config('portal.max_code_attempts');
        $candidates = PortalInvite::where('channel', 'code')->open()->where('attempts', '<', $max)
            ->where($id['type'] === 'email' ? 'email_snapshot' : 'phone_snapshot', $id['value'])->lockForUpdate()->get();

        $hash = PortalInvite::hashSecret($code);
        foreach ($candidates as $candidate) {
            if (hash_equals($candidate->token_hash, $hash)) {
                return $candidate;
            }
        }
        foreach ($candidates as $candidate) {
            $candidate->increment('attempts');
        }

        return null;
    }
}
