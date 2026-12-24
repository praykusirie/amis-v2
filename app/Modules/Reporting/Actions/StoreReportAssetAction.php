<?php

namespace App\Modules\Reporting\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Reporting\Models\ReportAsset;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Stores one report image in its slot, replacing the one there. Only PNG and JPEG pass, proven by reading the file itself (getimagesize),
 * never by its name or the browser's type. SVG is refused. The audit row holds ids, kind and size.
 */
class StoreReportAssetAction
{
    public const MAX_BYTES = 1048576;

    public const MAX_SIDE = 2500;

    public function execute(User $actor, string $kind, UploadedFile $file): ReportAsset
    {
        Gate::forUser($actor)->authorize('upload', [ReportAsset::class, $kind]);

        $bytes = $file->getSize();
        $info = $file->isValid() ? @getimagesize($file->getRealPath()) : false;
        if ($bytes === false || $bytes > self::MAX_BYTES || $bytes < 1) {
            $this->refuse('The image must be 1 MB or smaller.');
        }
        $mime = $info === false ? null : ($info['mime'] ?? null);
        if (! isset(ReportAsset::MIMES[$mime])) {
            $this->refuse('Only PNG and JPEG images are accepted.');
        }
        [$width, $height] = $info;
        if ($width < 1 || $height < 1 || $width > self::MAX_SIDE || $height > self::MAX_SIDE) {
            $this->refuse('The image must be at most '.self::MAX_SIDE.' pixels on each side.');
        }

        $contents = (string) file_get_contents($file->getRealPath());
        $slot = ReportAsset::slotFor($kind, $kind === ReportAsset::SIGNATURE ? $actor->id : null);
        $path = 'report-assets/'.Str::uuid().'.'.ReportAsset::MIMES[$mime];
        $disk = Storage::disk(ReportAsset::DISK);

        $old = null;
        $asset = DB::transaction(function () use ($actor, $kind, $slot, $path, $mime, $bytes, $width, $height, $contents, $disk, &$old) {
            $existing = ReportAsset::where('slot', $slot)->lockForUpdate()->first();
            $old = $existing?->path;
            $disk->put($path, $contents);
            $attributes = [
                'kind' => $kind, 'owner_user_id' => $kind === ReportAsset::SIGNATURE ? $actor->id : null,
                'path' => $path, 'mime' => $mime, 'size' => $bytes, 'width' => $width, 'height' => $height,
                'sha256' => hash('sha256', $contents), 'uploaded_by' => $actor->id,
            ];
            $asset = $existing ?? new ReportAsset(['slot' => $slot]);
            $asset->fill($attributes)->save();
            AuditService::log($actor, 'report_asset.saved', 'report_asset', $asset->id, null, ['kind' => $kind, 'size' => $bytes, 'replaced' => $existing !== null]);

            return $asset;
        });

        if ($old !== null && $old !== $path) {
            $disk->delete($old);
        }

        return $asset;
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
