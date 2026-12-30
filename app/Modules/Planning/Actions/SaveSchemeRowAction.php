<?php

namespace App\Modules\Planning\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Planning\Exceptions\SchemeException;
use App\Modules\Planning\Models\SchemeRow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Saves one row. Compare-and-swap on `version`: if someone else saved first, nothing is overwritten and the teacher is told to reload.
 * A saved change to a submitted or approved row sends it back to draft (audited with the field names, never the text).
 */
class SaveSchemeRowAction
{
    public const FIELDS = [...SchemeRow::TEXT_FIELDS, 'row_type', 'week_start', 'week_end'];

    /**
     * @param  array<string, mixed>  $data  only keys in FIELDS are used
     *
     * @throws SchemeException
     */
    public function execute(SchemeRow $row, array $data, int $version, User $actor): SchemeRow
    {
        $row->loadMissing(['schoolClass.yearGroup.section', 'subject', 'term']);
        Gate::forUser($actor)->authorize('update', $row);

        return DB::transaction(function () use ($row, $data, $version, $actor): SchemeRow {
            $locked = SchemeRow::whereKey($row->id)->lockForUpdate()->firstOrFail();
            if ($locked->version !== $version) {
                throw new SchemeException('Someone else changed this row. Reload the page to see their changes, then edit again.');
            }

            $changed = [];
            foreach (array_intersect_key($data, array_flip(self::FIELDS)) as $field => $value) {
                $value = is_string($value) ? (trim($value) === '' ? null : $value) : $value;
                $old = $locked->{$field};
                $same = $old instanceof \DateTimeInterface ? ($value !== null && $old->format('Y-m-d') === (string) $value) : $old === $value;
                if (! $same) {
                    $locked->{$field} = $value;
                    $changed[] = $field;
                }
            }
            if ($changed === []) {
                return $locked;
            }

            $reopened = in_array($locked->status, ['submitted', 'approved'], true);
            if ($reopened) {
                $locked->forceFill(['status' => 'draft', 'submitted_at' => null, 'decided_by' => null, 'decided_at' => null]);
            }
            $locked->forceFill(['updated_by' => $actor->id, 'version' => $locked->version + 1])->save();

            AuditService::log($actor, 'scheme.row_saved', 'scheme_row', $locked->id, null, ['fields' => $changed, 'reopened' => $reopened]);

            return $locked;
        });
    }
}
