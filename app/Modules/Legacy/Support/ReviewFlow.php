<?php

namespace App\Modules\Legacy\Support;

/**
 * The review-file round trip every 13b step shares: the dry run writes the file, the apply reads the signed copy.
 * The plan hash covers kind, key and proposal of the rows the SOURCE data produces, never what a person typed
 * and never what an earlier apply wrote, so a signed file stays valid for the rerun.
 */
final class ReviewFlow
{
    public const COLUMNS = ['kind', 'key', 'legacy_id', 'name', 'email', 'proposal', 'flags', 'decision'];

    /** @param  array<string, string>  $row
     * @return array<string, string> */
    public static function row(string $kind, string $key, string $proposal, string $legacyId = '', string $name = '', string $email = '', string $flags = ''): array
    {
        return ['kind' => $kind, 'key' => $key, 'legacy_id' => $legacyId, 'name' => $name, 'email' => $email, 'proposal' => $proposal, 'flags' => $flags, 'decision' => ''];
    }

    /** @param  list<array<string, string>>  $rows */
    public static function hash(array $rows): string
    {
        $parts = array_map(fn ($r) => $r['kind'].'|'.$r['key'].'|'.$r['proposal'], $rows);
        sort($parts);

        return sha1(implode("\n", $parts));
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @param  list<string>  $freeKinds
     * @return array<string, string> "KIND|key" => lowercase decision; empty on a dry run or when there is nothing to sign
     */
    public static function run(ImportContext $c, string $fileName, array $rows, array $freeKinds = []): array
    {
        foreach ($rows as $row) {
            $c->report->count('review', $row['kind']);
        }
        if ($rows === []) {
            return [];
        }
        $hash = self::hash($rows);
        if (! $c->apply) {
            if ($c->reviewDir !== null) {
                ReviewFile::write(ReviewFile::dir($c->reviewDir), $fileName, $hash, $rows, self::COLUMNS);
                $c->report->line("review file written: {$fileName} (do not rerun this dry run after you sign it: it would make the file stale)");
            }

            return [];
        }
        if ($c->signOff === null) {
            throw new LegacyRefused('SIGNOFF_REQUIRED');
        }
        $file = ReviewFile::read($c->signOff);
        if (! hash_equals($hash, $file['hash'])) {
            throw new LegacyRefused('SIGNOFF_STALE');
        }

        return ReviewFile::decisions($file['rows'], $rows, $freeKinds)['decisions'];
    }
}
