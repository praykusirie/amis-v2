<?php

namespace App\Modules\Imports\Jobs;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\TeacherAssignment;
use App\Modules\Core\Models\YearGroup;
use App\Modules\Core\Services\AuditService;
use App\Modules\Imports\Models\Import;
use App\Modules\Imports\Models\ImportRow;
use App\Modules\Imports\Support\ClassResolver;
use App\Modules\Imports\Support\FileParser;
use App\Modules\Imports\Support\TeachingLoadCellParser;
use App\Modules\Imports\Support\TeachingLoadHeaderMapper;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class ValidateTeachingLoadImportJob implements ShouldQueue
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

        Gate::forUser($actor)->authorize('create', [Import::class, 'teaching_load']);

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
        $resolver = new ClassResolver($actor);

        // Fail closed: section-scoped actor with no sections
        if (! $resolver->hasAnySections()) {
            $import->update(['status' => 'failed', 'totals' => ['error' => 'Your account has no sections assigned; import refused.']]);

            return;
        }

        $year = AcademicYear::where('is_current', true)->first();
        if ($year === null) {
            $import->update(['status' => 'failed', 'totals' => ['error' => 'No current academic year found.']]);

            return;
        }

        $filePath = Storage::disk('private')->path($import->stored_path);
        $ext = pathinfo($filePath, PATHINFO_EXTENSION);
        $parsed = FileParser::parse($filePath, $ext);
        $headers = $parsed['headers'];
        $rawRows = $parsed['rows'];

        $detected = TeachingLoadHeaderMapper::detect($headers);
        if ($detected['layout'] === TeachingLoadHeaderMapper::LAYOUT_UNKNOWN) {
            $import->update(['status' => 'failed', 'totals' => ['error' => $detected['warnings'][0] ?? 'Unknown layout.']]);

            return;
        }

        $aliases = config('teaching_load_aliases', []);

        $counts = ['new' => 0, 'duplicate' => 0, 'skipped' => 0, 'error' => 0];
        $rowNum = 1;

        if ($detected['layout'] === TeachingLoadHeaderMapper::LAYOUT_PRIMARY) {
            $this->validatePrimaryRows($import, $rawRows, $detected['canonical'], $actor, $resolver, $year, $aliases, $counts, $rowNum);
        } else {
            $this->validateV1Rows($import, $rawRows, $detected['canonical'], $actor, $resolver, $year, $aliases, $counts, $rowNum);
        }

        $import->update(['status' => 'ready', 'totals' => $counts]);
    }

    /**
     * @param  array<int, array<string,mixed>>  $rawRows
     * @param  array<string,string>  $canonical
     * @param  array<string,string>  $aliases
     * @param  array<string,int>  $counts
     */
    private function validatePrimaryRows(
        Import $import,
        array $rawRows,
        array $canonical,
        User $actor,
        ClassResolver $resolver,
        AcademicYear $year,
        array $aliases,
        array &$counts,
        int &$rowNum,
    ): void {
        foreach ($rawRows as $rawRow) {
            $messages = [];
            $status = 'new';
            $payload = [];

            $teacherEmail = $this->getVal($rawRow, $canonical, 'teacher_email');
            $subjectName = $this->getVal($rawRow, $canonical, 'subject_name');
            $className = $this->getVal($rawRow, $canonical, 'class_name');

            // Resolve teacher
            $teacher = null;
            if (empty($teacherEmail)) {
                $messages[] = ['level' => 'error', 'text' => 'Teacher email is required.'];
                $status = 'error';
            } else {
                $teacher = User::where('email', strtolower(trim($teacherEmail)))->first();
                if (! $teacher) {
                    $messages[] = ['level' => 'error', 'text' => "No teacher found with email '{$teacherEmail}'."];
                    $status = 'error';
                } elseif (! $teacher->is_active) {
                    $messages[] = ['level' => 'error', 'text' => "Teacher '{$teacherEmail}' is inactive."];
                    $status = 'error';
                }
            }

            // Resolve class
            $class = null;
            if (empty($className)) {
                $messages[] = ['level' => 'error', 'text' => 'Class name is required.'];
                $status = 'error';
            } else {
                $class = $resolver->resolve($className);
                if (! $class) {
                    $messages[] = ['level' => 'error', 'text' => "Class '{$className}' not found."];
                    $status = 'error';
                } elseif (! $resolver->isAllowed($class)) {
                    $messages[] = ['level' => 'error', 'text' => "Class '{$className}' is outside your allowed sections."];
                    $status = 'error';
                }
            }

            // Resolve subject
            $subject = null;
            if (empty($subjectName)) {
                $messages[] = ['level' => 'error', 'text' => 'Subject name is required.'];
                $status = 'error';
            } elseif ($class) {
                $resolved = $this->resolveSubject($subjectName, $class, $aliases);
                if ($resolved === null) {
                    $messages[] = ['level' => 'error', 'text' => "Subject '{$subjectName}' not found for the class's section."];
                    $status = 'error';
                } else {
                    $subject = $resolved;
                }
            }

            // Always store display fields so the preview page can render them
            $payload['teacher_name'] = $teacher !== null ? $teacher->name : ($teacherEmail ?? '');
            $payload['subject_name'] = $subject !== null ? $subject->name : ($subjectName ?? '');
            $payload['class_name'] = $class !== null ? $class->display_name : ($className ?? '');

            if ($teacher && $class && $subject) {
                $payload['teacher_id'] = $teacher->id;
                $payload['class_id'] = $class->id;
                $payload['subject_id'] = $subject->id;
                $payload['academic_year_id'] = $year->id;

                // Check duplicate — teacher_assignments uses user_id, not teacher_id
                if (TeacherAssignment::where([
                    'user_id' => $teacher->id,
                    'class_id' => $class->id,
                    'subject_id' => $subject->id,
                    'academic_year_id' => $year->id,
                ])->exists()) {
                    $status = 'duplicate';
                    $messages[] = ['level' => 'warning', 'text' => 'Assignment already exists; will be skipped.'];
                }
            }

            $this->saveRow($import, $rowNum++, $payload, $status, $messages, null);
            $counts[$status]++;
        }
    }

    /**
     * @param  array<int, array<string,mixed>>  $rawRows
     * @param  array<string,string>  $canonical
     * @param  array<string,string>  $aliases
     * @param  array<string,int>  $counts
     */
    private function validateV1Rows(
        Import $import,
        array $rawRows,
        array $canonical,
        User $actor,
        ClassResolver $resolver,
        AcademicYear $year,
        array $aliases,
        array &$counts,
        int &$rowNum,
    ): void {
        $currentTeacherName = null;
        $currentTeacher = null;
        $currentTeacherAmbiguous = false;

        // Build teacher lookup cache: normalised name → User[] (may be multiple for ambiguous)
        /** @var array<string, User[]> */
        $teacherCache = [];

        foreach ($rawRows as $rawRow) {
            $serialVal = isset($canonical['serial']) ? ($rawRow[$canonical['serial']] ?? null) : null;
            $teacherNameRaw = $this->getVal($rawRow, $canonical, 'teacher_name');
            $subjectCellRaw = $this->getVal($rawRow, $canonical, 'subject_class');

            $isNewBlock = TeachingLoadCellParser::isNewBlock((string) $serialVal);

            if ($isNewBlock && $teacherNameRaw !== null) {
                // Start new teacher block
                $strippedName = TeachingLoadCellParser::stripHonorifics($teacherNameRaw);
                $currentTeacherName = $strippedName;

                [$currentTeacher, $currentTeacherAmbiguous] = $this->lookupTeacherByName($strippedName, $teacherCache);
            }

            // Skip rows with no subject cell
            if (empty($subjectCellRaw)) {
                continue;
            }

            $parsed = TeachingLoadCellParser::parseSubjectCell($subjectCellRaw);
            if ($parsed === null) {
                // Unresolvable cell
                $this->saveRow($import, $rowNum++, [
                    'teacher_name' => $currentTeacherName,
                    'subject_cell' => $subjectCellRaw,
                ], 'error', [
                    ['level' => 'error', 'text' => "Cannot parse subject/class cell: '{$subjectCellRaw}'."],
                ], null);
                $counts['error']++;

                continue;
            }

            // For each expansion: one row per (teacher, subject, class)
            foreach ($parsed['expansions'] as $expansion) {
                $classes = $this->findClassesByYearStreams($expansion['year'], $expansion['streams'], $resolver);

                if ($classes->isEmpty()) {
                    $this->saveRow($import, $rowNum++, [
                        'teacher_name' => $currentTeacherName,
                        'subject_name' => $parsed['subject'],
                        'year' => $expansion['year'],
                        'streams' => $expansion['streams'],
                    ], 'error', [
                        ['level' => 'error', 'text' => "No classes found for Year {$expansion['year']}".(! empty($expansion['streams']) ? ' '.implode('/', $expansion['streams']) : '').'.'],
                    ], null);
                    $counts['error']++;

                    continue;
                }

                foreach ($classes as $class) {
                    $messages = [];
                    $status = 'new';
                    $payload = [];

                    // Teacher resolution
                    if ($currentTeacher === null) {
                        if ($currentTeacherAmbiguous) {
                            $messages[] = ['level' => 'error', 'text' => "Teacher name '{$currentTeacherName}' matches multiple users (ambiguous)."];
                        } else {
                            $messages[] = ['level' => 'error', 'text' => "Teacher '{$currentTeacherName}' not found."];
                        }
                        $status = 'error';
                    } elseif (! $currentTeacher->is_active) {
                        $messages[] = ['level' => 'error', 'text' => "Teacher '{$currentTeacherName}' is inactive."];
                        $status = 'error';
                    }

                    // Section access
                    if ($status !== 'error' && ! $resolver->isAllowed($class)) {
                        $messages[] = ['level' => 'error', 'text' => "Class '{$class->display_name}' is outside your allowed sections."];
                        $status = 'error';
                    }

                    // Subject resolution
                    $subject = null;
                    if ($status !== 'error') {
                        $subject = $this->resolveSubject($parsed['subject'], $class, $aliases);
                        if ($subject === null) {
                            $messages[] = ['level' => 'error', 'text' => "Subject '{$parsed['subject']}' not found for section."];
                            $status = 'error';
                        }
                    }

                    // Always store display fields so the preview page can render them
                    $payload['teacher_name'] = $currentTeacher !== null ? $currentTeacher->name : ($currentTeacherName ?? '');
                    $payload['subject_name'] = $subject !== null ? $subject->name : $parsed['subject'];
                    $payload['class_name'] = $class->display_name;

                    if ($currentTeacher && $subject) {
                        $payload['teacher_id'] = $currentTeacher->id;
                        $payload['class_id'] = $class->id;
                        $payload['subject_id'] = $subject->id;
                        $payload['academic_year_id'] = $year->id;

                        // Check duplicate — teacher_assignments uses user_id, not teacher_id
                        if (TeacherAssignment::where([
                            'user_id' => $currentTeacher->id,
                            'class_id' => $class->id,
                            'subject_id' => $subject->id,
                            'academic_year_id' => $year->id,
                        ])->exists()) {
                            $status = 'duplicate';
                            $messages[] = ['level' => 'warning', 'text' => 'Assignment already exists; will be skipped.'];
                        }
                    }

                    $this->saveRow($import, $rowNum++, $payload, $status, $messages, null);
                    $counts[$status]++;
                }
            }
        }
    }

    /**
     * Find classes by year number and stream list.
     * Empty streams → all classes for that year group.
     *
     * @param  string[]  $streams
     * @return Collection<int, SchoolClass>
     */
    private function findClassesByYearStreams(int $year, array $streams, ClassResolver $resolver): Collection
    {
        $yearGroupIds = YearGroup::where(function ($q) use ($year) {
            $q->where('name', 'Year '.$year)
                ->orWhere('name', (string) $year);
        })->pluck('id');

        if ($yearGroupIds->isEmpty()) {
            return collect();
        }

        $query = SchoolClass::whereIn('year_group_id', $yearGroupIds)
            ->where('is_active', true)
            ->with('yearGroup.section');

        if (! empty($streams)) {
            $query->whereIn('stream', $streams);
        }

        return $query->get()->filter(fn (SchoolClass $c) => $resolver->isAllowed($c))->values();
    }

    /**
     * Resolve a subject name (with alias) for a given class's section.
     */
    /** @param  array<string, string>  $aliases */
    private function resolveSubject(string $name, SchoolClass $class, array $aliases): ?Subject
    {
        $class->loadMissing('yearGroup');
        $sectionId = $class->yearGroup?->section_id;
        if ($sectionId === null) {
            return null;
        }

        $normalised = strtolower(trim($name));
        $resolved = $aliases[$normalised] ?? $name;

        // shortcut: whereRaw used for LOWER(TRIM()) case-fold; value is a parameterized binding (not user-built SQL)
        return Subject::where('section_id', $sectionId)
            ->whereRaw('LOWER(TRIM(name)) = ?', [strtolower(trim($resolved))])
            ->where('is_active', true)
            ->first();
    }

    /**
     * Look up a teacher by normalised name.
     * Returns [User|null, bool $ambiguous].
     *
     * @param  array<string, User[]>  $cache  (modified in place)
     * @return array{User|null, bool}
     */
    private function lookupTeacherByName(string $name, array &$cache): array
    {
        $key = strtolower(trim($name));
        if (! isset($cache[$key])) {
            // shortcut: whereRaw used for LOWER(TRIM()) case-fold; value is a parameterized binding (not user-built SQL)
            $matches = User::whereRaw('LOWER(TRIM(name)) = ?', [$key])
                ->where('is_active', true)
                ->get()
                ->all();
            $cache[$key] = $matches;
        }
        $matches = $cache[$key];

        if (count($matches) === 0) {
            return [null, false];
        }
        if (count($matches) > 1) {
            return [null, true];
        }

        return [$matches[0], false];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, string>  $canonical
     */
    private function getVal(array $row, array $canonical, string $key): ?string
    {
        if (! isset($canonical[$key])) {
            return null;
        }
        $v = $row[$canonical[$key]] ?? null;

        return ($v !== null && $v !== '') ? (string) $v : null;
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
