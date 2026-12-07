<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\Gate;

class UpdateSectionAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(Section $section, array $data, User $actor): Section
    {
        Gate::forUser($actor)->authorize('update', $section);

        if (isset($data['code']) && $data['code'] !== $section->code) {
            throw new \InvalidArgumentException('A section\'s code cannot be changed after creation.');
        }

        $before = $section->toArray();

        $section->update([
            'name' => $data['name'] ?? $section->name,
            'sort_order' => $data['sort_order'] ?? $section->sort_order,
            'is_active' => $data['is_active'] ?? $section->is_active,
        ]);

        AuditService::log($actor, 'update', 'section', $section->id, $before, $section->fresh()->toArray());

        return $section->fresh();
    }
}
