<?php

namespace App\Modules\Reporting\Policies;

use App\Models\User;
use App\Modules\Reporting\Models\ReportAsset;

/**
 * Branding images (logos, stamp, head signatures) need reports.templates.manage. A teacher's own signature is theirs alone and needs reports.generate.
 * Nobody uploads another person's signature.
 */
class ReportAssetPolicy
{
    public function open(User $user): bool
    {
        return $user->is_active && ($user->can('reports.templates.manage') || $user->can('reports.generate'));
    }

    public function view(User $user, ReportAsset $asset): bool
    {
        if (! $this->open($user)) {
            return false;
        }

        return $asset->kind !== ReportAsset::SIGNATURE || $asset->owner_user_id === $user->id || $user->can('reports.templates.manage');
    }

    public function upload(User $user, string $kind): bool
    {
        if (! $user->is_active) {
            return false;
        }
        if ($kind === ReportAsset::SIGNATURE) {
            return $user->can('reports.generate') || $user->can('reports.templates.manage');
        }

        return in_array($kind, ReportAsset::BRANDING_KINDS, true) && $user->can('reports.templates.manage');
    }

    public function delete(User $user, ReportAsset $asset): bool
    {
        if ($asset->kind === ReportAsset::SIGNATURE) {
            return $user->is_active && $asset->owner_user_id === $user->id;
        }

        return $this->upload($user, $asset->kind);
    }
}
