<?php

namespace App\Modules\Imports\Jobs;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Services\AuditService;
use App\Modules\Core\Support\DobParser;
use App\Modules\Identity\Models\Guardian;
use App\Modules\Identity\Services\GuardianMatcher;
use App\Modules\Imports\Models\Import;
use App\Modules\Imports\Models\ImportRow;
use App\Modules\Imports\Support\ClassResolver;
use App\Modules\Imports\Support\FileParser;
use App\Modules\Imports\Support\HeaderMapper;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

class ValidateStudentImportJob implements ShouldQueue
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

        // Head/deputy with no sections → refuse the whole import
        if (! $resolver->hasAnySections()) {
            $import->update(['status' => 'failed', 'totals' => ['error' => 'Your account has no sections assigned; import refused.']]);

            return;
        }

        $filePath = Storage::disk('private')->path($import->stored_path);
        $ext = pathinfo($filePath, PATHINFO_EXTENSION);
        $parsed = FileParser::parse($filePath, $ext);
        $headers = $parsed['headers'];
        $rawRows = $parsed['rows'];

        $mapping = HeaderMapper::map($headers);
        HeaderMapper::applyPrimaryCompoundHeaders($headers, $mapping['canonical']);
        $canonical = $mapping['canonical'];
        $globalWarnings = $mapping['warnings'];

        $options = is_array($import->options) ? $import->options : [];
        $updateContactsOnly = (bool) ($options['update_contacts_only'] ?? false);
        $defaultClassId = $options['default_class_id'] ?? null;

        // Validate the default class once; null it out if outside the actor's allowed sections.
        $defaultClass = null;
        if ($defaultClassId !== null) {
            $dc = SchoolClass::with('yearGroup.section')->find((int) $defaultClassId);
            if ($dc !== null && $resolver->isAllowed($dc)) {
                $defaultClass = $dc;
            }
        }

        // Build an in-file admission_number index to catch intra-file duplicates
        /** @var array<string, int> $seenAdmissions row_number of first occurrence */
        $seenAdmissions = [];

        // Build an in-file guardian phone/email index for sibling matching
        /** @var array<string, array{name: string, phone: ?string, email: ?string}> key => guardian info */
        $inFileGuardians = [];

        // Pre-load existing students for duplicate detection
        $existingAdmissions = Student::pluck('id', 'admission_number')->all();

        // Pre-load existing DB guardians for all phones/emails in the file
        $allPhones = [];
        $allEmails = [];
        foreach ($rawRows as $row) {
            foreach (['guardian1', 'guardian2'] as $g) {
                $phone = HeaderMapper::value($row, $canonical, "{$g}_phone");
                $email = HeaderMapper::value($row, $canonical, "{$g}_email");
                if ($phone) {
                    $allPhones[] = GuardianMatcher::normalisePhone($phone);
                }
                if ($email) {
                    $allEmails[] = GuardianMatcher::normaliseEmail($email);
                }
            }
        }

        // Pre-fetch matched DB guardians in one query
        $dbGuardiansByPhone = Guardian::query()
            ->whereIn('phone_e164', array_unique(array_filter($allPhones)))
            ->get()
            ->keyBy('phone_e164');
        $dbGuardiansByEmail = Guardian::query()
            ->whereIn('email', array_unique(array_filter($allEmails)))
            ->get()
            ->keyBy('email');

        $counts = ['new' => 0, 'update' => 0, 'duplicate' => 0, 'skipped' => 0, 'error' => 0];

        foreach ($rawRows as $rowNum => $row) {
            $messages = array_merge(
                array_map(fn ($w) => ['level' => 'warning', 'text' => $w], $globalWarnings),
                []
            );
            /** @var 'new'|'update'|'duplicate'|'error' $status */
            $status = 'new';
            $payload = [];

            // --- Skip Primary 'Inactive' rows ---
            $statusCol = $row['Status'] ?? $row['status'] ?? null;
            if ($statusCol !== null && strtolower(trim($statusCol)) === 'inactive') {
                $messages[] = ['level' => 'warning', 'text' => 'Row skipped: Status is Inactive.'];
                $this->saveRow($import, $rowNum, $payload, 'skipped', $messages, null);
                $counts['skipped']++;

                continue;
            }

            // --- Admission number ---
            $admissionNo = HeaderMapper::value($row, $canonical, 'admission_number');
            if (empty($admissionNo)) {
                $messages[] = ['level' => 'error', 'text' => 'Admission number is required.'];
                $payload['admission_number'] = '';
                $payload['first_name'] = HeaderMapper::value($row, $canonical, 'first_name') ?? '';
                $payload['last_name'] = HeaderMapper::value($row, $canonical, 'last_name') ?? '';
                $this->saveRow($import, $rowNum, $payload, 'error', $messages, null);
                $counts['error']++;

                continue;
            }

            $admissionNo = trim($admissionNo);
            $payload['admission_number'] = $admissionNo;

            // Intra-file duplicate
            if (isset($seenAdmissions[$admissionNo])) {
                $messages[] = ['level' => 'error', 'text' => "Duplicate admission number in this file (first seen on row {$seenAdmissions[$admissionNo]})."];
                $this->saveRow($import, $rowNum, $payload, 'error', $messages, null);
                $counts['error']++;

                continue;
            }
            $seenAdmissions[$admissionNo] = $rowNum;

            // Existing in DB
            if (isset($existingAdmissions[$admissionNo])) {
                $status = $updateContactsOnly ? 'update' : 'duplicate';
                $payload['existing_student_id'] = $existingAdmissions[$admissionNo];
            }

            // --- Name ---
            $firstName = HeaderMapper::value($row, $canonical, 'first_name');
            $lastName = HeaderMapper::value($row, $canonical, 'last_name');
            $fullName = HeaderMapper::value($row, $canonical, 'full_name');

            if ($fullName && (! $firstName || ! $lastName)) {
                $parts = explode(' ', trim($fullName), 2);
                $firstName = $parts[0];
                $lastName = $parts[1] ?? '';
                $messages[] = ['level' => 'warning', 'text' => "Name split from \"$fullName\": first=\"$firstName\" last=\"$lastName\". Please review."];
            }

            if (empty($firstName)) {
                $messages[] = ['level' => 'error', 'text' => 'First name is required.'];
                if ($status !== 'duplicate') {
                    $status = 'error';
                }
            }
            if (empty($lastName)) {
                $messages[] = ['level' => 'error', 'text' => 'Last name is required.'];
                if ($status !== 'duplicate') {
                    $status = 'error';
                }
            }

            $payload['first_name'] = $firstName ?? '';
            $payload['last_name'] = $lastName ?? '';
            $payload['nationality'] = HeaderMapper::value($row, $canonical, 'nationality');
            $payload['house'] = HeaderMapper::value($row, $canonical, 'house');

            // --- DOB ---
            $dobRaw = HeaderMapper::value($row, $canonical, 'date_of_birth');
            if (empty($dobRaw)) {
                $messages[] = ['level' => 'warning', 'text' => 'Date of birth is blank.'];
                $payload['date_of_birth'] = null;
            } else {
                try {
                    $dob = DobParser::parse($dobRaw);
                    if ($dob->isFuture()) {
                        $messages[] = ['level' => 'error', 'text' => "Date of birth \"$dobRaw\" is in the future."];
                        if ($status !== 'duplicate') {
                            $status = 'error';
                        }
                    }
                    $payload['date_of_birth'] = $dob->toDateString();
                } catch (\InvalidArgumentException) {
                    $messages[] = ['level' => 'error', 'text' => "Cannot parse date of birth \"$dobRaw\". Expected DD/MM/YYYY."];
                    if ($status !== 'duplicate') {
                        $status = 'error';
                    }
                    $payload['date_of_birth'] = null;
                }
            }

            // --- Gender ---
            $genderRaw = HeaderMapper::value($row, $canonical, 'gender');
            $gender = null;
            if (! empty($genderRaw)) {
                $g = strtoupper(trim($genderRaw));
                if (in_array($g, ['M', 'F'], true)) {
                    $gender = $g;
                } elseif ($g === 'MALE') {
                    $gender = 'M';
                } elseif ($g === 'FEMALE') {
                    $gender = 'F';
                } else {
                    $messages[] = ['level' => 'error', 'text' => "Invalid gender \"$genderRaw\". Expected M, F, Male or Female."];
                    if ($status !== 'duplicate') {
                        $status = 'error';
                    }
                }
            }
            $payload['gender'] = $gender;

            // --- Class resolution (skip for update/duplicate on update_contacts_only) ---
            if ($status !== 'duplicate') {
                $classNameRaw = HeaderMapper::value($row, $canonical, 'class_name');
                $classId = null;

                if (! empty($classNameRaw)) {
                    $class = $resolver->resolve($classNameRaw);
                    if ($class === null) {
                        $messages[] = ['level' => 'error', 'text' => "Class \"$classNameRaw\" not found in the current academic year."];
                        if ($status !== 'update') {
                            $status = 'error';
                        }
                    } elseif (! $resolver->isAllowed($class)) {
                        $messages[] = ['level' => 'error', 'text' => "Class \"$classNameRaw\" is outside your allowed sections."];
                        if ($status !== 'update') {
                            $status = 'error';
                        }
                    } else {
                        $classId = $class->id;
                    }
                } elseif ($defaultClass !== null) {
                    $classId = $defaultClass->id;
                } else {
                    $text = $defaultClassId !== null
                        ? 'Default class is outside your allowed sections.'
                        : 'Class is required. Supply a class_name column or choose a default class.';
                    $messages[] = ['level' => 'error', 'text' => $text];
                    if ($status !== 'update') {
                        $status = 'error';
                    }
                }

                $payload['class_id'] = $classId;
            }

            // --- Guardians ---
            foreach (['guardian1', 'guardian2'] as $slot) {
                $gName = HeaderMapper::value($row, $canonical, "{$slot}_name");

                // Handle Primary compound columns
                if (! $gName) {
                    $fn = isset($canonical["{$slot}_first"]) ? ($row[$canonical["{$slot}_first"]] ?? '') : '';
                    $ln = isset($canonical["{$slot}_last"]) ? ($row[$canonical["{$slot}_last"]] ?? '') : '';
                    $combined = trim("$fn $ln");
                    $gName = $combined ?: null;
                }

                $gPhone = HeaderMapper::value($row, $canonical, "{$slot}_phone");
                $gWa = HeaderMapper::value($row, $canonical, "{$slot}_whatsapp");
                $gEmail = HeaderMapper::value($row, $canonical, "{$slot}_email");

                if (empty($gName) && empty($gPhone) && empty($gEmail)) {
                    continue;
                }

                $gData = [
                    'name' => $gName,
                    'phone' => $gPhone,
                    'whatsapp' => $gWa,
                    'email' => $gEmail,
                    'matched_guardian_id' => null,
                    'match_name' => null,
                    'match_source' => null,
                ];

                // Check intra-file first (sibling sharing)
                $inFileKey = $this->guardianKey($gPhone, $gEmail);
                if ($inFileKey && isset($inFileGuardians[$inFileKey])) {
                    $existing = $inFileGuardians[$inFileKey];
                    if ($existing['matched_guardian_id']) {
                        $gData['matched_guardian_id'] = $existing['matched_guardian_id'];
                        $gData['match_name'] = $existing['match_name'];
                        $gData['match_source'] = 'in_file_then_db';
                    } else {
                        $gData['match_source'] = 'in_file';
                        $gData['match_name'] = $existing['name'];
                    }
                } else {
                    // Check DB
                    $dbMatch = null;
                    if ($gPhone) {
                        $e164 = GuardianMatcher::normalisePhone($gPhone);
                        $dbMatch = $dbGuardiansByPhone->get($e164);
                    }
                    if (! $dbMatch && $gEmail) {
                        $normEmail = GuardianMatcher::normaliseEmail($gEmail);
                        $dbMatch = $dbGuardiansByEmail->get($normEmail);
                    }

                    if ($dbMatch) {
                        $gData['matched_guardian_id'] = $dbMatch->id;
                        $gData['match_name'] = $dbMatch->full_name;
                        $gData['match_source'] = 'db';
                    }

                    // Register this phone/email combo for sibling rows
                    if ($inFileKey) {
                        $inFileGuardians[$inFileKey] = [
                            'name' => $gName,
                            'matched_guardian_id' => $dbMatch?->id,
                            'match_name' => $dbMatch?->full_name,
                        ];
                    }
                }

                $payload[$slot] = $gData;
            }

            // Final status for new row: if any error was added, set to error
            if ($status === 'new') {
                $hasError = collect($messages)->contains(fn ($m) => $m['level'] === 'error');
                if ($hasError) {
                    $status = 'error';
                }
            }

            $this->saveRow($import, $rowNum, $payload, $status, $messages, null);
            $counts[$status]++;
        }

        $import->update(['status' => 'ready', 'totals' => $counts]);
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

    private function guardianKey(?string $phone, ?string $email): ?string
    {
        if ($phone) {
            return 'phone:'.GuardianMatcher::normalisePhone($phone);
        }
        if ($email) {
            return 'email:'.GuardianMatcher::normaliseEmail($email);
        }

        return null;
    }
}
