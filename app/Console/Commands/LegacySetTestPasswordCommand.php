<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Legacy\Support\LegacyRefused;
use App\Modules\Legacy\Support\SafeError;
use App\Modules\Legacy\Support\TargetGuard;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Throwable;

/**
 * [13b B8] Lets the owner test a login on a LOCAL copy. It refuses unless APP_ENV is local and the database host is this computer,
 * handles at most 10 imported, non-leader accounts a run, and never prints, logs or stores the password in plain text. It changes nothing else:
 * no email, no notification, the account is not activated (use legacy:activate-staff --ids for that).
 */
class LegacySetTestPasswordCommand extends Command
{
    private const MAX = 10;

    protected $signature = 'legacy:set-test-password
        {--ids= : v2 user ids, comma list, at most 10}
        {--actor= : email of the active super_admin}
        {--confirm-target= : the exact target database name}';

    protected $description = 'Set a typed password on up to 10 accounts of a LOCAL database, to test a login (never prints the password)';

    public function handle(): int
    {
        try {
            $db = TargetGuard::connectedDatabase();
            $this->line("TARGET {$db}   MODE APPLY   SOURCE local-test-login");
            if (! app()->environment('local')) {
                throw new LegacyRefused('NOT_LOCAL_ENVIRONMENT');
            }
            $host = (string) config('database.connections.'.config('database.default').'.host');
            $conn = 'database.connections.'.config('database.default');
            if (! in_array($host, ['127.0.0.1', 'localhost'], true)) {
                throw new LegacyRefused('DATABASE_HOST_NOT_LOCAL');
            }
            // A DB_URL or a read/write split can point the real connection elsewhere while "host" still says 127.0.0.1.
            if ((string) config("{$conn}.url") !== '' || config("{$conn}.read") !== null || config("{$conn}.write") !== null) {
                throw new LegacyRefused('DATABASE_URL_OR_SPLIT_SET');
            }
            TargetGuard::check($this->option('confirm-target'), $db);
            $email = strtolower(trim((string) $this->option('actor')));
            $actor = $email !== '' ? User::where('email', $email)->first() : null;
            if ($actor === null || ! $actor->is_active || ! $actor->hasRole('super_admin')) {
                throw new LegacyRefused('ACTOR_NOT_ALLOWED');
            }
            $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) $this->option('ids'))))));
            if ($ids === []) {
                throw new LegacyRefused('IDS_REQUIRED');
            }
            if (count($ids) > self::MAX) {
                throw new LegacyRefused('TOO_MANY_IDS max '.self::MAX);
            }
            $found = User::whereIn('id', $ids)->with('roles')->get();
            if ($found->count() !== count($ids)) {
                throw new LegacyRefused('USER_MISSING');
            }
            $imported = DB::table('legacy_id_map')->where('entity', 'user')->whereIn('new_id', $ids)->pluck('new_id')->unique()->count();
            if ($imported !== count($ids)) {
                throw new LegacyRefused('USER_NOT_IMPORTED');
            }
            if ($found->contains(fn (User $u) => $u->getRoleNames()->contains(fn ($r) => preg_match('/^(admin|super_admin|head_.*|deputy_.*)$/', (string) $r) === 1))) {
                throw new LegacyRefused('LEADER_ACCOUNT');
            }
            $password = (string) $this->secret('Password for these accounts (not shown)');
            if (mb_strlen($password) < 12) {
                throw new LegacyRefused('PASSWORD_TOO_SHORT min 12');
            }
            DB::transaction(function () use ($actor, $ids, $password): void {
                DB::table('users')->whereIn('id', $ids)->update(['password' => Hash::make($password), 'updated_at' => now()]);
                AuditService::log($actor, 'legacy.test_password_set', User::class, 'chunk', null, ['count' => count($ids), 'user_ids' => $ids]);
            });
        } catch (LegacyRefused $e) {
            $this->error("REFUSED {$e->reason}");

            return self::FAILURE;
        } catch (Throwable $e) {
            $this->error(SafeError::describe($e));

            return self::FAILURE;
        }
        $this->line('password set on '.count($ids).' account(s); not activated, no mail');

        return self::SUCCESS;
    }
}
