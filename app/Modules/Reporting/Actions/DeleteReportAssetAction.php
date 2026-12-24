<?php

namespace App\Modules\Reporting\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Reporting\Models\ReportAsset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/** Removes an image from its slot. Cards already made keep the bytes they printed; a new card version prints a blank. */
class DeleteReportAssetAction
{
    public function execute(User $actor, ReportAsset $asset): void
    {
        Gate::forUser($actor)->authorize('delete', $asset);

        $path = DB::transaction(function () use ($actor, $asset) {
            $row = ReportAsset::whereKey($asset->id)->lockForUpdate()->first();
            if ($row === null) {
                return null;
            }
            $row->delete();
            AuditService::log($actor, 'report_asset.deleted', 'report_asset', $row->id, ['kind' => $row->kind], null);

            return $row->path;
        });

        if ($path !== null) {
            Storage::disk(ReportAsset::DISK)->delete($path);
        }
    }
}
