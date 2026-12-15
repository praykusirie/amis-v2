<?php

namespace App\Modules\Imports\Jobs;

use App\Models\User;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Services\AuditService;
use App\Modules\Imports\Models\Import;
use App\Modules\Imports\Models\ImportRow;
use App\Modules\Imports\Support\ClassResolver;
use App\Modules\Imports\Support\FileParser;
use App\Modules\Imports\Support\StaffHeaderMapper;
use App\Modules\Imports\Support\StaffImportChecks;
use App\Modules\Imports\Support\StaffRoleColumns;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class ValidateStaffImportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private const VALID_ROLES = [
        'admin', 'head_of_primary', 'head_of_secondary',
        'deputy_lower_secondary', 'deputy_upper_secondary',
        'homeroom_teacher', 'assistant_teacher', 'subject_teacher',
        'exam_reviewer', 'print_coordinator', 'admission_officer',
        'accountant', 'parent',
    ];

    private const HEAD_OR_DEPUTY_ROLES = [
        'head_of_primary', 'head_of_secondary',
        'deputy_lower_secondary', 'deputy_upper_secondary',
    ];

    /**
     * Roles that are only valid for specific section codes.
     * A role not listed here is valid in any section.
     *
     * @var array<string, string[]>
     */
    private const ROLE_SECTION_MAP = [
        'head_of_primary' => ['early_years', 'primary'],
        'head_of_secondary' => ['lower_secondary', 'igcse', 'a_level'],
        'deputy_lower_secondary' => ['lower_secondary'],
        'deputy_upper_secondary' => ['igcse', 'a_level'],
    ];

    public function __construct(
        private readonly int $importId,
        private readonly int $actorId,
    ) {}

    public function handle(): void
    {
        $import = Import::findOrFail($this->importId);
        $actor = User::findOrFail($this->actorId);

        Gate::forUser($actor)->authorize('create', [Import::class, 'staff']);

        $import->update(['status' => 'validating']);

        try {
            $this->validate($import, $actor);
        } catch (\Throwable $e) {
            $import->update(['status' => 'failed', 'totals' => ['error' => $e->getMessage()]]);

            return;
        }

        AuditService::log($actor, 'import.validated', 'import', $import->id, null,
            ['import_id' => $import->id, 'totals' => $import->fresh()->totals]
        );
    }

    private function validate(Import $import, User $actor): void
    {
        $filePath = Storage::disk('private')->path($import->stored_path);
        $ext = pathinfo($filePath, PATHINFO_EXTENSION);
        $parsed = FileParser::parse($filePath, $ext);
        $headers = $parsed['headers'];
        $rawRows = $parsed['rows'];

        $mapping = StaffHeaderMapper::map($headers);
        $canonical = $mapping['canonical'];
        $globalWarnings = $mapping['warnings'];

        $options = is_array($import->options) ? $import->options : [];
        $updateRoles = (bool) ($options['update_roles'] ?? false);

        // Pre-load existing users by email, lowercased like the file's
        $existingEmails = array_change_key_case(User::pluck('id', 'email')->all());

        // Track emails seen in this file (lowercase) to detect intra-file duplicates
        /** @var array<string, int> $seenEmails email → first row_number */
        $seenEmails = [];

        // Track in-file homeroom claims: class_id → row_number of first claim
        /** @var array<int, int> $homeroomClaims */
        $homeroomClaims = [];

        // Pre-load DB homeroom claims
        $dbHomeroomByClass = ClassStaff::where('role', 'homeroom')
            ->pluck('user_id', 'class_id')
            ->all();

        // Pre-load DB homeroom claims per teacher (one homeroom class per teacher)
        $dbHomeroomByUser = ClassStaff::where('role', 'homeroom')
            ->pluck('class_id', 'user_id')
            ->all();

        // Load classes for homeroom/assistant resolution
        $resolver = new ClassResolver($actor);

        $counts = ['new' => 0, 'update' => 0, 'duplicate' => 0, 'skipped' => 0, 'error' => 0];

        foreach ($rawRows as $rowNum => $row) {
            $messages = array_merge(
                array_map(fn ($w) => ['level' => 'warning', 'text' => $w], $globalWarnings),
                []
            );
            $status = 'new';
            $payload = [];

            // Email is required
            $email = StaffHeaderMapper::value($row, $canonical, 'email');
            if (empty($email)) {
                $messages[] = ['level' => 'error', 'text' => 'Email is required.'];
                $this->saveRow($import, $rowNum, $payload, 'error', $messages, null);
                $counts['error']++;

                continue;
            }
            $email = strtolower(trim($email));
            $payload['email'] = $email;

            // Intra-file duplicate email (case-insensitive — both lowercased)
            if (isset($seenEmails[$email])) {
                $messages[] = ['level' => 'error', 'text' => "Duplicate email in this file (first seen on row {$seenEmails[$email]})."];
                $this->saveRow($import, $rowNum, $payload, 'error', $messages, null);
                $counts['error']++;

                continue;
            }
            $seenEmails[$email] = $rowNum;

            // Full name
            $fullName = StaffHeaderMapper::value($row, $canonical, 'full_name');
            $payload['full_name'] = $fullName ?? '';

            // Profile fields
            $payload['phone'] = StaffHeaderMapper::value($row, $canonical, 'phone');
            $payload['job_title'] = StaffHeaderMapper::value($row, $canonical, 'job_title');
            $payload['department'] = StaffHeaderMapper::value($row, $canonical, 'department');
            $payload['employment_type'] = StaffHeaderMapper::value($row, $canonical, 'employment_type');

            // Active flag
            $activeRaw = StaffHeaderMapper::value($row, $canonical, 'active');
            $payload['is_active'] = $this->parseBool($activeRaw, true);

            // Existing email → update
            if (isset($existingEmails[$email])) {
                $status = 'update';
                $payload['existing_user_id'] = $existingEmails[$email];
            }

            // Resolve roles
            $roles = $this->resolveRoles($row, $canonical, $messages, $status);
            $payload['roles'] = $roles;

            // Resolve sections
            $sectionIds = $this->resolveSections($row, $canonical, $messages, $status);
            $payload['section_ids'] = $sectionIds;

            // Role-section conflict: some roles are only valid in specific sections
            $this->checkRoleSectionConflicts($roles, $sectionIds, $messages, $status);

            // Homeroom class (from IsHomeroom+HomeroomClass or homeroom_class column)
            $isHomeroom = $this->parseBool(StaffHeaderMapper::value($row, $canonical, 'is_homeroom'), false);
            $homeroomClassName = StaffHeaderMapper::value($row, $canonical, 'homeroom_class');

            if ($isHomeroom && $homeroomClassName) {
                // Alias-prefer homeroom_class if explicitly set
            } elseif (! $isHomeroom && $homeroomClassName) {
                $isHomeroom = true;
            }

            $payload['homeroom_class_id'] = null;
            if ($homeroomClassName) {
                $hClass = $resolver->resolve($homeroomClassName);
                if ($hClass === null) {
                    $messages[] = ['level' => 'warning', 'text' => "Homeroom class \"{$homeroomClassName}\" not found; class assignment skipped."];
                } else {
                    // Check in-file conflict
                    if (isset($homeroomClaims[$hClass->id])) {
                        $messages[] = ['level' => 'error', 'text' => "Homeroom class \"{$homeroomClassName}\" already claimed by another row in this file (row {$homeroomClaims[$hClass->id]})."];
                        $status = 'error';
                    } elseif (isset($dbHomeroomByClass[$hClass->id]) && $status !== 'update') {
                        // DB already has a homeroom for this class and this is a new staff member
                        $messages[] = ['level' => 'warning', 'text' => "Homeroom class \"{$homeroomClassName}\" already has a homeroom teacher assigned; class assignment will be skipped on commit."];
                        $payload['homeroom_class_conflict'] = true;
                    } elseif ($status === 'new' && ! empty($dbHomeroomByUser)) {
                        // Check if this teacher (by email — unknown id yet) already homeroom elsewhere
                        // For new staff, we can't check this until commit; flag for commit-time check
                        $homeroomClaims[$hClass->id] = $rowNum;
                        $payload['homeroom_class_id'] = $hClass->id;
                    } else {
                        $homeroomClaims[$hClass->id] = $rowNum;
                        $payload['homeroom_class_id'] = $hClass->id;
                    }
                }
            }

            // Assistant class
            $assistantClassName = StaffHeaderMapper::value($row, $canonical, 'assistant_class');
            $payload['assistant_class_id'] = null;
            if ($assistantClassName) {
                $aClass = $resolver->resolve($assistantClassName);
                if ($aClass === null) {
                    $messages[] = ['level' => 'warning', 'text' => "Assistant class \"{$assistantClassName}\" not found; class assignment skipped."];
                } else {
                    $payload['assistant_class_id'] = $aClass->id;
                }
            }

            // Set final status based on accumulated errors
            if ($status === 'new') {
                $hasError = collect($messages)->contains(fn ($m) => $m['level'] === 'error');
                if ($hasError) {
                    $status = 'error';
                }
            }

            // Set $status itself: an update row that only carries an error message would still be committed.
            if (isset($payload['existing_user_id'])) {
                $target = User::findOrFail($payload['existing_user_id']);

                if ($target->id === $actor->id) {
                    $messages[] = ['level' => 'error', 'text' => 'You may not change your own account through an import.'];
                    $status = 'error';
                } elseif ($target->hasRole('super_admin') || Gate::forUser($actor)->denies('update', $target)) {
                    $messages[] = ['level' => 'error', 'text' => 'You may not edit this account.'];
                    $status = 'error';
                }
            }

            // The same rules as the staff edit form.
            foreach (StaffImportChecks::fieldErrors($payload) as $problem) {
                $messages[] = ['level' => 'error', 'text' => $problem];
                $status = 'error';
            }

            $this->saveRow($import, $rowNum, $payload, $status, $messages, null);
            $counts[$status]++;
        }

        $import->update(['status' => 'ready', 'totals' => $counts]);
    }

    /**
     * Resolve the roles column into an array of validated role names.
     *
     * @param  array<string,mixed>  $row
     * @param  array<string,string>  $canonical
     * @param  array<int, array<string,string>>  $messages  (modified in place)
     * @return string[]
     */
    private function resolveRoles(array $row, array $canonical, array &$messages, string &$status): array
    {
        $roles = [];

        // Primary flag: IsAdmin → admin
        if (StaffRoleColumns::isAdminFlag($row, $canonical)) {
            $roles[] = 'admin';
            $messages[] = ['level' => 'warning', 'text' => 'IsAdmin=TRUE: role set to admin. Review before committing.'];
        }

        // Primary flag: IsCPA → subject_teacher (only if no other role set via role column)
        $isCpa = $this->parseBool(StaffHeaderMapper::value($row, $canonical, 'is_cpa'), false);

        foreach (StaffRoleColumns::tokens($row, $canonical) as $r) {
            if ($r === 'super_admin') {
                $messages[] = ['level' => 'error', 'text' => "Role 'super_admin' may not be imported."];
                $status = 'error';

                continue;
            }

            if (! in_array($r, self::VALID_ROLES, true)) {
                $messages[] = ['level' => 'error', 'text' => "Unknown role '{$r}'."];
                $status = 'error';

                continue;
            }

            // exam_reviewer requires head or deputy — will be checked at commit time
            // (we don't know the full final role set yet here if roles are being added)
            $roles[] = $r;
        }

        // If IsCPA=TRUE and still no role, default to subject_teacher
        if ($isCpa && empty($roles)) {
            $roles[] = 'subject_teacher';
            $messages[] = ['level' => 'warning', 'text' => 'IsCPA=TRUE with no role column: role set to subject_teacher.'];
        }

        // Check exam_reviewer: target must hold (or will hold) a head/deputy role
        if (in_array('exam_reviewer', $roles, true)) {
            $headOrDeputy = array_intersect($roles, self::HEAD_OR_DEPUTY_ROLES);
            if (empty($headOrDeputy)) {
                $messages[] = ['level' => 'error', 'text' => "Role 'exam_reviewer' may only be assigned to a head or deputy."];
                $status = 'error';
            }
        }

        return $roles;
    }

    /**
     * Resolve sections column into section IDs.
     * Split on commas, semicolons and pipes only — never on spaces, because section
     * names can contain spaces (e.g. "Lower Secondary").
     *
     * @param  array<string,mixed>  $row
     * @param  array<string,string>  $canonical
     * @param  array<int, array<string,string>>  $messages  (modified in place)
     * @return int[]
     */
    private function resolveSections(array $row, array $canonical, array &$messages, string &$status): array
    {
        $sectionsRaw = StaffHeaderMapper::value($row, $canonical, 'sections');
        if (empty($sectionsRaw)) {
            return [];
        }

        $ids = [];
        $parts = preg_split('/[,;|]+/', trim($sectionsRaw)) ?: [];
        foreach ($parts as $part) {
            $part = trim($part);
            if (empty($part)) {
                continue;
            }

            // Match by code first, then case-insensitive name
            // shortcut: whereRaw used for LOWER(TRIM()) case-fold; value is a parameterized binding (not user-built SQL)
            $section = Section::where('code', $part)
                ->orWhere(fn ($q) => $q->whereRaw('LOWER(TRIM(name)) = ?', [strtolower($part)]))
                ->first();

            if ($section === null) {
                $messages[] = ['level' => 'error', 'text' => "Section '{$part}' not found."];
                $status = 'error';
            } else {
                $ids[] = $section->id;
            }
        }

        return $ids;
    }

    /**
     * Check that section-scoped roles are only assigned to compatible sections.
     *
     * @param  string[]  $roles
     * @param  int[]  $sectionIds
     * @param  array<int, array<string,string>>  $messages  (modified in place)
     */
    private function checkRoleSectionConflicts(array $roles, array $sectionIds, array &$messages, string &$status): void
    {
        if (empty($sectionIds)) {
            return; // no sections assigned; skip — handled elsewhere or intentional
        }

        // Load the section codes for the resolved IDs in one query
        $assignedCodes = Section::whereIn('id', $sectionIds)->pluck('code')->all();

        foreach ($roles as $role) {
            if (! isset(self::ROLE_SECTION_MAP[$role])) {
                continue; // role has no section restriction
            }
            $allowed = self::ROLE_SECTION_MAP[$role];
            $conflict = array_diff($assignedCodes, $allowed);
            if (! empty($conflict)) {
                $messages[] = [
                    'level' => 'error',
                    'text' => "Role '{$role}' is not valid for section(s): ".implode(', ', $conflict).'. Allowed sections: '.implode(', ', $allowed).'.',
                ];
                $status = 'error';
            }
        }
    }

    private function parseBool(?string $value, bool $default): bool
    {
        if ($value === null || $value === '') {
            return $default;
        }
        $lower = strtolower(trim($value));

        return in_array($lower, ['true', '1', 'yes', 'y'], true);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<int, array<string, string>>  $messages
     * @param  array<string, mixed>|null  $result
     */
    private function saveRow(Import $import, int $rowNum, array $payload, string $status, array $messages, ?array $result): void
    {
        ImportRow::create([
            'import_id' => $import->id,
            'row_number' => $rowNum,
            'payload' => $payload,
            'status' => $status,
            'messages' => $messages,
            'result' => $result,
        ]);
    }
}
