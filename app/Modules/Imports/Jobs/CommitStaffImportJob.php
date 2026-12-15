<?php

namespace App\Modules\Imports\Jobs;

use App\Models\User;
use App\Modules\Core\Actions\AssignClassStaffAction;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Services\AuditService;
use App\Modules\Identity\Actions\AssignRoleAction;
use App\Modules\Identity\Actions\AssignSectionAction;
use App\Modules\Identity\Actions\CreateStaffAction;
use App\Modules\Identity\Models\StaffProfile;
use App\Modules\Imports\Models\Import;
use App\Modules\Imports\Models\ImportRow;
use App\Modules\Imports\Support\ImportRefusal;
use App\Modules\Imports\Support\StaffImportChecks;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class CommitStaffImportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        private readonly int $importId,
        private readonly int $actorId,
    ) {}

    public function handle(): void
    {
        $import = Import::findOrFail($this->importId);
        $actor = User::findOrFail($this->actorId);

        Gate::forUser($actor)->authorize('create', [Import::class, 'staff']);

        $import->update(['status' => 'committing']);

        $options = is_array($import->options) ? $import->options : [];
        $sendEmail = (bool) ($options['send_now'] ?? false);
        $updateRoles = (bool) ($options['update_roles'] ?? false);
        $reason = $options['reason'] ?? null;

        $totals = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0];

        $rows = $import->rows()->whereIn('status', ['new', 'update', 'committed', 'updated'])->get();

        foreach ($rows as $row) {
            if (in_array($row->status, ['committed', 'updated'], true)) {
                $totals['skipped']++;

                continue;
            }

            try {
                DB::transaction(function () use ($row, $actor, $sendEmail, $updateRoles, $reason, &$totals) {
                    $payload = $row->payload ?? [];

                    if ($row->status === 'update') {
                        $result = $this->commitUpdate($actor, $payload, $updateRoles, $reason);
                        $totals['updated']++;
                        // 'updated' terminal status keeps created/updated counts accurate on re-query
                        $row->update(['status' => 'updated', 'result' => $result]);
                    } else {
                        $result = $this->commitNew($actor, $payload, $sendEmail);
                        $totals['created']++;
                        $row->update(['status' => 'committed', 'result' => $result]);
                    }
                });
            } catch (ImportRefusal $e) {
                // Our own refusal: the message is written for the person importing.
                $this->logRefusal($row, $e);
                $this->markFailed($row, $e->getMessage());
                $totals['failed']++;
            } catch (AuthorizationException|\InvalidArgumentException $e) {
                // A rule deeper down said no. Its wording is not for the user; the detail goes to the log.
                $this->logRefusal($row, $e);
                $this->markFailed($row, 'The staff rules refused this change.');
                $totals['failed']++;
            } catch (\Throwable $e) {
                Log::error('Staff import commit failed', [
                    'import_id' => $this->importId,
                    'row_id' => $row->id,
                    'error' => $e->getMessage(),
                ]);
                $this->markFailed($row, 'Commit failed, see the log');
                $totals['failed']++;
            }
        }

        $statusCounts = $import->rows()
            ->selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status');

        $import->update([
            'status' => 'completed',
            'totals' => [
                'created' => $statusCounts['committed'] ?? 0,
                'updated' => $statusCounts['updated'] ?? 0,
                'skipped' => $statusCounts['skipped'] ?? 0,
                'failed' => $statusCounts['error'] ?? 0,
            ],
            'completed_at' => now(),
        ]);

        AuditService::log($actor, 'import.committed', 'import', $import->id, null, array_merge(
            ['import_id' => $import->id],
            $import->totals ?? []
        ));
    }

    /** @param  array<string, mixed>  $payload */
    private function assertFieldsValid(array $payload): void
    {
        $problems = StaffImportChecks::fieldErrors($payload);

        if ($problems !== []) {
            throw new ImportRefusal(implode(' ', $problems));
        }
    }

    private function logRefusal(ImportRow $row, \Throwable $e): void
    {
        Log::warning('Staff import row refused', [
            'import_id' => $this->importId,
            'row_id' => $row->id,
            'actor_id' => $this->actorId,
            'exception' => $e::class,
            'detail' => $e->getMessage(),
        ]);
    }

    private function markFailed(ImportRow $row, string $reason): void
    {
        $row->update([
            'status' => 'error',
            'messages' => array_merge(is_array($row->messages) ? $row->messages : [], [
                ['level' => 'error', 'text' => $reason],
            ]),
        ]);
    }

    /** @param  array<string, mixed>  $payload
     * @return array<string, mixed> */
    private function commitNew(User $actor, array $payload, bool $sendEmail): array
    {
        $this->assertFieldsValid($payload);

        $roles = $payload['roles'] ?? [];
        $primaryRole = $roles[0] ?? 'subject_teacher';
        $extraRoles = array_slice($roles, 1);

        $user = (new CreateStaffAction)->execute(
            $actor,
            [
                'name' => $payload['full_name'] ?: ($payload['email'] ?? ''),
                'email' => $payload['email'],
                'is_active' => $payload['is_active'] ?? true,
            ],
            array_filter([
                'phone' => $payload['phone'] ?? null,
                'job_title' => $payload['job_title'] ?? null,
                'department' => $payload['department'] ?? null,
                'employment_type' => $payload['employment_type'] ?? null,
            ], fn ($v) => $v !== null),
            $primaryRole,
            $payload['section_ids'] ?? [],
            $sendEmail,
        );

        // Assign additional roles
        foreach ($extraRoles as $role) {
            (new AssignRoleAction)->execute($actor, $user, $role);
        }

        // Homeroom class assignment
        $classWarnings = [];
        if (! empty($payload['homeroom_class_id']) && empty($payload['homeroom_class_conflict'])) {
            $hClass = SchoolClass::find($payload['homeroom_class_id']);
            if ($hClass) {
                try {
                    // Re-check at commit time (live state)
                    $alreadyHomeroom = ClassStaff::where('class_id', $hClass->id)->where('role', 'homeroom')->lockForUpdate()->exists();
                    $teacherAlreadyHomeroom = ClassStaff::where('user_id', $user->id)->where('role', 'homeroom')->lockForUpdate()->exists();
                    if ($alreadyHomeroom) {
                        $classWarnings[] = 'Homeroom class already has a homeroom teacher; assignment skipped.';
                    } elseif ($teacherAlreadyHomeroom) {
                        $classWarnings[] = 'Teacher is already a homeroom teacher elsewhere; homeroom assignment skipped.';
                    } else {
                        (new AssignClassStaffAction)->execute($actor, $hClass, $user, 'homeroom');
                    }
                } catch (\Throwable $e) {
                    $classWarnings[] = "Homeroom assignment failed: {$e->getMessage()}";
                }
            }
        }

        // Assistant class assignment
        if (! empty($payload['assistant_class_id'])) {
            $aClass = SchoolClass::find($payload['assistant_class_id']);
            if ($aClass) {
                try {
                    (new AssignClassStaffAction)->execute($actor, $aClass, $user, 'assistant');
                } catch (\Throwable $e) {
                    $classWarnings[] = "Assistant assignment failed: {$e->getMessage()}";
                }
            }
        }

        return array_filter([
            'user_id' => $user->id,
            'warnings' => ! empty($classWarnings) ? $classWarnings : null,
        ], fn ($v) => $v !== null);
    }

    /** @param  array<string, mixed>  $payload
     * @return array<string, mixed> */
    private function commitUpdate(User $actor, array $payload, bool $updateRoles, ?string $reason): array
    {
        // shortcut: homeroom/assistant class assignments are not updated for existing staff;
        // they are managed separately via the class-staff UI. When this becomes a requirement,
        // add a commitUpdateClassAssignments() step here.
        $userId = $payload['existing_user_id'];
        $user = User::lockForUpdate()->findOrFail($userId);

        // Checked again here: roles can change after the preview. super_admin accounts are never imported over.
        if ($user->id === $actor->id) {
            throw new ImportRefusal('You may not change your own account through an import.');
        }

        if ($user->hasRole('super_admin') || Gate::forUser($actor)->denies('update', $user)) {
            throw new ImportRefusal('You may not edit this account.');
        }

        $this->assertFieldsValid($payload);

        $before = ['name' => $user->name];
        $after = [];

        // Update name if provided
        if (! empty($payload['full_name'])) {
            $user->name = $payload['full_name'];
            $user->save();
        }

        $after['name'] = $user->name;

        // Update profile fields
        $profileData = array_filter([
            'phone' => $payload['phone'] ?? null,
            'job_title' => $payload['job_title'] ?? null,
            'department' => $payload['department'] ?? null,
            'employment_type' => $payload['employment_type'] ?? null,
        ], fn ($v) => $v !== null);

        if (! empty($profileData)) {
            $profile = StaffProfile::where('user_id', $userId)->first();
            foreach (array_keys($profileData) as $field) {
                $before[$field] = $profile?->getAttribute($field);
            }
            $after += $profileData;

            if ($profile) {
                $profile->update($profileData);
            } else {
                StaffProfile::create(array_merge(['user_id' => $userId], $profileData));
            }
        }

        if ($reason !== null) {
            $after['reason'] = $reason;
        }

        AuditService::log($actor, 'staff.updated_via_import', User::class, $userId, $before, $after);

        // Apply role changes if update_roles=true
        $newRoles = $payload['roles'] ?? [];
        if ($updateRoles && ! empty($newRoles)) {
            foreach ($newRoles as $role) {
                if (! $user->hasRole($role)) {
                    if (Gate::forUser($actor)->denies('changeRole', [$user, $role])) {
                        throw new ImportRefusal("You may not give this account the role '{$role}'.");
                    }

                    (new AssignRoleAction)->execute($actor, $user, $role, $reason);
                }
            }
        }

        // Section sync if provided and update_roles=true
        if ($updateRoles && ! empty($payload['section_ids'])) {
            (new AssignSectionAction)->execute($actor, $user, $payload['section_ids'], $reason);
        }

        return ['user_id' => $userId, 'updated_fields' => array_keys($profileData)];
    }
}
