<?php

namespace App\Modules\Planning\Actions;

use App\Models\User;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Services\AuditService;
use App\Modules\Imports\Models\Import;
use App\Modules\Planning\Exceptions\SchemeImportException;
use App\Modules\Planning\Models\SchemeRow;
use App\Modules\Planning\Support\SchemeColumnMapper;
use App\Modules\Planning\Support\SchemeFileChecker;
use App\Modules\Planning\Support\SchemeFileReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Step one and two of "Upload an existing scheme": store the file (private, random name) and turn it into a preview. The class, subject and term come
 * from the screen and are re-checked with writePair here, on every call. Nothing is written to the scheme until Commit. Every refusal is a SchemeImportException.
 */
class StageSchemeImportAction
{
    public const MAX_WEEK = 30;

    /** Words in the topic that suggest a row is not a teaching row. The teacher can change any suggestion. */
    private const SUGGEST = [
        'holiday' => '/\b(holiday|public holiday|closure|closed|no school)\b/i',
        'break' => '/\b(break|half[- ]?term)\b/i',
        'assessment' => '/\b(exam|exams|examination|assessment|test|mock)\b/i',
    ];

    private const DAYS = ['mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5];

    private const MONTHS = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];

    /** @throws SchemeImportException */
    public function upload(UploadedFile $file, SchoolClass $class, Subject $subject, Term $term, User $actor): Import
    {
        Gate::forUser($actor)->authorize('writePair', [SchemeRow::class, $class, $subject, $term]);
        if (($problem = SchemeFileChecker::problem($file)) !== null) {
            throw new SchemeImportException($problem);
        }
        $ext = strtolower($file->getClientOriginalExtension());
        $path = $file->storeAs('imports', Str::uuid()->toString().'.'.$ext, 'private');
        $class->loadMissing('yearGroup.section');

        $import = Import::create([
            'type' => 'scheme', 'user_id' => $actor->id, 'original_filename' => 'scheme.'.$ext, 'stored_path' => (string) $path, 'status' => 'uploaded',
            'options' => ['class_id' => $class->id, 'subject_id' => $subject->id, 'term_id' => $term->id, 'daily' => EntryKinds::level($class->yearGroup->section->code) === 'primary'],
        ]);

        try {
            $this->stage($import, null, ['fill_week' => true, 'fill_day' => false, 'fill_text' => false], $actor);
        } catch (SchemeImportException $e) {
            Storage::disk('private')->delete((string) $path);
            $import->rows()->delete();
            $import->delete();
            throw $e;
        }

        return $import;
    }

    /**
     * Read the stored file again with the chosen columns and switches, and rebuild the preview rows.
     *
     * @param  array<string, int|null>|null  $mapping  null = match the column names automatically
     * @param  array{fill_week: bool, fill_day: bool, fill_text: bool}  $fill
     *
     * @throws SchemeImportException
     */
    public function stage(Import $import, ?array $mapping, array $fill, User $actor): void
    {
        $o = (array) $import->options;
        [$class, $subject, $term] = [SchoolClass::findOrFail($o['class_id']), Subject::findOrFail($o['subject_id']), Term::findOrFail($o['term_id'])];
        Gate::forUser($actor)->authorize('writePair', [SchemeRow::class, $class, $subject, $term]);
        $disk = Storage::disk('private');
        if ($import->stored_path === '' || ! $disk->exists($import->stored_path)) {
            throw new SchemeImportException('The uploaded file is no longer available. Upload it again.');
        }
        $read = SchemeFileReader::read($disk->path($import->stored_path), pathinfo($import->stored_path, PATHINFO_EXTENSION));
        $mapping = $mapping === null ? SchemeColumnMapper::auto($read['headers']) : SchemeColumnMapper::sanitize($mapping, count($read['headers']));
        $daily = (bool) $o['daily'];

        $missing = $mapping['week'] === null ? 'Choose the Week column.' : ($daily && $mapping['day'] === null ? 'Choose the Day column.' : null);
        $rows = $missing === null ? $this->check($read['rows'], $mapping, $fill, $daily, $term, $this->existing($class, $subject, $term)) : [];

        DB::transaction(function () use ($import, $rows, $o, $read, $mapping, $fill, $missing): void {
            $import->rows()->delete();
            foreach (array_chunk($rows, 100) as $chunk) {
                $import->rows()->createMany($chunk);
            }
            $counts = array_count_values(array_column($rows, 'status'));
            $import->update([
                'status' => 'ready',
                'options' => array_merge($o, ['headers' => $read['headers'], 'mapping' => $mapping, 'fill' => $fill, 'mapping_error' => $missing]),
                'totals' => ['rows' => count($rows), 'new' => $counts['new'] ?? 0, 'skipped' => $counts['skipped'] ?? 0, 'errors' => ($counts['error'] ?? 0) + ($counts['duplicate'] ?? 0)],
            ]);
        });

        AuditService::log($actor, 'scheme.import_staged', 'import', $import->id, null, ['class_id' => $class->id, 'subject_id' => $subject->id, 'term_id' => $term->id, 'rows' => count($rows)]);
    }

    /** @return array<string, SchemeRow> existing rows of the pair keyed "week-day" */
    private function existing(SchoolClass $class, Subject $subject, Term $term): array
    {
        return SchemeRow::where(['term_id' => $term->id, 'class_id' => $class->id, 'subject_id' => $subject->id])->get()
            ->keyBy(fn (SchemeRow $r) => $r->week_no.'-'.$r->day_no)->all();
    }

    /**
     * @param  list<array{line: int, cells: list<string>}>  $lines
     * @param  array<string, int|null>  $map
     * @param  array{fill_week: bool, fill_day: bool, fill_text: bool}  $fill
     * @param  array<string, SchemeRow>  $existing
     * @return list<array{row_number: int, payload: array<string, mixed>, status: string, messages: list<array{level: string, text: string}>}>
     */
    private function check(array $lines, array $map, array $fill, bool $daily, Term $term, array $existing): array
    {
        $out = [];
        $seen = [];
        $prev = [];
        $mapped = array_filter($map, fn ($i) => $i !== null);
        foreach ($lines as $l) {
            $cell = fn (string $f): string => $map[$f] === null ? '' : trim($l['cells'][$map[$f]] ?? '');
            if (array_filter(array_map($cell, array_keys($mapped))) === []) {
                continue;
            }
            $notes = [];
            $val = [];
            foreach (['week', 'day', ...SchemeRow::TEXT_FIELDS] as $f) {
                $val[$f] = $cell($f);
                $fillable = ($f === 'week' && $fill['fill_week']) || ($f === 'day' && $daily && $fill['fill_day']) || (in_array($f, SchemeRow::TEXT_FIELDS, true) && $fill['fill_text']);
                if ($val[$f] === '' && $fillable && ($prev[$f] ?? '') !== '') {
                    $val[$f] = $prev[$f];
                    $notes[] = ['level' => 'info', 'text' => ucfirst(str_replace('_', ' ', $f)).' filled from the row above.'];
                }
                if ($val[$f] !== '') {
                    $prev[$f] = $val[$f];
                }
            }

            $errors = [];
            $week = preg_match('/\d+/', $val['week'], $m) === 1 ? (int) $m[0] : null;
            if ($week === null) {
                $errors[] = 'No week number in the Week cell.';
            } elseif ($week < 1 || $week > self::MAX_WEEK) {
                $errors[] = 'The week number must be between 1 and '.self::MAX_WEEK.'.';
            }
            $day = 0;
            if ($daily) {
                $day = $this->day($val['day']);
                if ($day === null) {
                    $errors[] = 'Unknown day "'.mb_substr($val['day'], 0, 20).'". Use Monday to Friday.';
                    $day = 0;
                }
            }
            $type = strtolower($cell('type'));
            $suggested = false;
            if ($type === '') {
                $type = $this->suggest($val['topic']);
                $suggested = $type !== 'teaching';
            } elseif (! in_array($type, SchemeRow::ROW_TYPES, true)) {
                $errors[] = 'Unknown row type "'.mb_substr($type, 0, 20).'". Use teaching, assessment, break or holiday.';
                $type = 'teaching';
            }
            foreach (SchemeRow::TEXT_FIELDS as $f) {
                if (mb_strlen($val[$f]) > (in_array($f, ['topic', 'subtopic'], true) ? 255 : 4000)) {
                    $errors[] = ucfirst(str_replace('_', ' ', $f)).' is too long (at most '.(in_array($f, ['topic', 'subtopic'], true) ? '255' : '4000').' characters).';
                }
            }
            if ($type === 'teaching' && $val['topic'] === '') {
                $errors[] = 'The topic is empty.';
            }

            $status = 'new';
            $key = $week.'-'.$day;
            if ($errors === [] && isset($seen[$key])) {
                $errors[] = "Same week and day as file row {$seen[$key]}.";
                $status = 'duplicate';
            } elseif ($errors === []) {
                $seen[$key] = $l['line'];
                $skip = $this->skipReason($existing[$key] ?? null);
                if ($skip !== null) {
                    $status = 'skipped';
                    $notes[] = ['level' => 'info', 'text' => $skip];
                }
            }
            if ($errors !== []) {
                $status = $status === 'duplicate' ? 'duplicate' : 'error';
            }
            if (($date = $this->dateIn($val['week'], $term)) !== null && ($date < $term->start_date->toDateString() || $date > $term->end_date->toDateString())) {
                $notes[] = ['level' => 'warning', 'text' => 'The date in the Week cell is outside this term. It is not imported; dates are not read from the file.'];
            }

            $out[] = [
                'row_number' => $l['line'], 'status' => $status,
                'payload' => ['week_no' => $week, 'day_no' => $day, 'row_type' => $type, 'suggested' => $suggested, 'fields' => array_intersect_key($val, array_flip(SchemeRow::TEXT_FIELDS))],
                'messages' => [...array_map(fn (string $t) => ['level' => 'error', 'text' => $t], $errors), ...$notes],
            ];
        }

        return $out;
    }

    private function skipReason(?SchemeRow $row): ?string
    {
        return match (true) {
            $row === null => null,
            $row->row_type === 'holiday' => 'A school closure row: left as it is.',
            $row->status !== 'draft' => 'Already '.$row->status.': never overwritten.',
            collect(SchemeRow::TEXT_FIELDS)->contains(fn (string $f) => trim((string) $row->{$f}) !== '') => 'Already has text: never overwritten.',
            default => null,
        };
    }

    private function suggest(string $topic): string
    {
        foreach (self::SUGGEST as $type => $pattern) {
            if (preg_match($pattern, $topic) === 1) {
                return $type;
            }
        }

        return 'teaching';
    }

    private function day(string $raw): ?int
    {
        $s = strtolower(trim($raw));
        if (preg_match('/^[1-5]$/', $s) === 1) {
            return (int) $s;
        }

        return self::DAYS[substr($s, 0, 3)] ?? null;
    }

    /** The first date found in a Week cell ("12 Jan", "12 January 2027", "2027-01-12"), or null. Used for a warning only. */
    private function dateIn(string $raw, Term $term): ?string
    {
        if (preg_match('/\b(\d{4})-(\d{2})-(\d{2})\b/', $raw, $m) === 1) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? "{$m[1]}-{$m[2]}-{$m[3]}" : null;
        }
        if (preg_match('/\b(\d{1,2})\s*(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\.?(?:\s+(\d{4}))?/i', $raw, $m) !== 1) {
            return null;
        }
        $month = self::MONTHS[strtolower($m[2])];
        $year = isset($m[3]) ? (int) $m[3] : (int) $term->start_date->format('Y');
        if (! isset($m[3]) && $month < (int) $term->start_date->format('n') && $term->end_date->format('Y') !== $term->start_date->format('Y')) {
            $year = (int) $term->end_date->format('Y');
        }

        return checkdate($month, (int) $m[1], $year) ? sprintf('%04d-%02d-%02d', $year, $month, (int) $m[1]) : null;
    }
}
