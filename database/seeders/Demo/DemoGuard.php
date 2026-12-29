<?php

namespace Database\Seeders\Demo;

use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\Student;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Decides whether the demo school may be written here. Messages hold no personal data. */
final class DemoGuard
{
    public const ADMISSION_PREFIX = 'DEMO-';

    private const ENVIRONMENTS = ['local', 'staging', 'testing'];

    /** Matched as a suffix: shared hosting puts the account name in front of a database name. */
    private const DENIED_DATABASES = ['amis_v2_real', 'amis_legacy'];

    public static function connectedDatabase(): string
    {
        return (string) DB::selectOne('select database() as d')->d;
    }

    /** What can be checked before anything is read from the tables. */
    public static function assertTarget(string $environment, string $database, ?string $password): void
    {
        if (! in_array($environment, self::ENVIRONMENTS, true)) {
            throw new RuntimeException('Demo data is refused: APP_ENV must be local, staging or testing.');
        }
        foreach (self::DENIED_DATABASES as $denied) {
            if (str_ends_with(strtolower($database), $denied)) {
                throw new RuntimeException("Demo data is refused on the database {$database}.");
            }
        }
        if (mb_strlen((string) $password) < 12) {
            throw new RuntimeException('Demo data is refused: DEMO_USER_PASSWORD is missing or shorter than 12 characters.');
        }
    }

    public static function assertNoRealPupils(): void
    {
        if (Student::where('admission_number', 'not like', self::ADMISSION_PREFIX.'%')->exists()) {
            throw new RuntimeException('Demo data is refused: this database has pupils whose admission number does not start with DEMO-.');
        }
    }

    /** After the reference seeders, so an empty database passes. */
    public static function assertFirstTermIsCurrent(): void
    {
        $current = CurrentLevelTerm::with('levelTerm.term.academicYear')->get();
        $ok = $current->count() === 2 && $current->every(fn (CurrentLevelTerm $c) => $c->levelTerm->term->academicYear->year_label === '2026-2027'
            && $c->levelTerm->term->sort_order === 1 && $c->levelTerm->status === 'open');

        if (! $ok) {
            throw new RuntimeException('Demo data is refused: the current term of both levels must be Term 1 of 2026-2027, and open.');
        }
    }
}
