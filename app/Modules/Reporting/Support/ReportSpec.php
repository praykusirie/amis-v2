<?php

namespace App\Modules\Reporting\Support;

use App\Modules\Reporting\Contracts\ReportDefinition;
use Illuminate\Validation\ValidationException;

/**
 * The validated state of one report view: filters, visible columns, sort and paging. The URL carries it, an export stores it
 * and (later) a saved view would store it. Every key is checked against the definition for THIS user. On a page view a bad key
 * is dropped; on an export (strict) it is a 422.
 */
final class ReportSpec
{
    public const PER_PAGE = [25, 50, 100];

    private const META = ['sort', 'dir', 'per', 'page', 'cols', 'format', '_token', '_method'];

    /**
     * @param  array<string, string>  $filters  validated filters, defaults applied
     * @param  list<string>  $columns  visible column keys, in definition order
     * @param  list<Column>  $available  every column this user may choose
     * @param  array<string, string>  $explicit  the filters actually present in the input (for chips)
     */
    private function __construct(
        public readonly string $report,
        public readonly array $filters,
        public readonly array $columns,
        public readonly array $available,
        public readonly array $explicit,
        public readonly string $sort,
        public readonly string $dir,
        public readonly int $per,
        public readonly int $page,
        public readonly bool $columnsChosen,
    ) {}

    /** @param  array<string, mixed>  $input */
    public static function parse(ReportDefinition $def, ReportContext $c, array $input, bool $strict = false): self
    {
        $errors = [];
        $filterDefs = collect($c->filters($def))->keyBy('key');

        foreach (array_keys($input) as $key) {
            if (! $filterDefs->has($key) && ! in_array($key, self::META, true)) {
                $errors[] = "Unknown filter \"{$key}\".";
            }
        }

        $filters = [];
        $explicit = [];
        foreach ($filterDefs as $key => $filter) {
            $raw = $input[$key] ?? null;
            $value = is_scalar($raw) ? trim((string) $raw) : '';
            if ($value !== '') {
                if (self::valid($filter, $value) && self::fitsClass($filter, $value, $filters)) {
                    $filters[$key] = $explicit[$key] = $value;

                    continue;
                }
                $errors[] = "\"{$filter->label}\" has a value that is not allowed.";
            }
            if ($filter->default !== null) {
                $filters[$key] = $filter->default;
            }
        }

        $available = array_values(array_filter(
            $def->columns($c, $filters),
            fn (Column $col) => $col->permission === null || $c->user->can($col->permission),
        ));
        $byKey = collect($available)->keyBy('key');
        $allKeys = collect($def->columns($c, $filters))->pluck('key');

        $requested = self::list($input['cols'] ?? null);
        $chosen = [];
        foreach ($requested as $key) {
            if ($byKey->has($key)) {
                $chosen[$key] = true;
            } elseif ($allKeys->contains($key)) {
                $errors[] = "You may not use the column \"{$key}\".";
            } else {
                $errors[] = "Unknown column \"{$key}\".";
            }
        }
        $visible = $chosen !== []
            ? array_values(array_filter(array_map(fn (Column $col) => $col->key, $available), fn (string $k) => isset($chosen[$k])))
            : array_values(array_map(fn (Column $col) => $col->key, array_filter($available, fn (Column $col) => $col->default)));

        $sortable = collect($available)->filter(fn (Column $col) => $col->sortable)->pluck('key');
        $sort = is_string($input['sort'] ?? null) ? $input['sort'] : null;
        if ($sort !== null && ! $sortable->contains($sort)) {
            $errors[] = 'You cannot sort by that column.';
            $sort = null;
        }
        $default = $def->defaultSort();
        $dir = ($input['dir'] ?? null) === 'desc' ? 'desc' : (($input['dir'] ?? null) === 'asc' ? 'asc' : null);
        $sortKey = $sort ?? ($sortable->contains($default->key) ? $default->key : (string) $sortable->first());
        $dir ??= $sort === null ? $default->dir : 'asc';

        $per = (int) ($input['per'] ?? 0);
        $per = in_array($per, self::PER_PAGE, true) ? $per : ($per > 100 ? 100 : self::PER_PAGE[0]);
        $page = max(1, (int) ($input['page'] ?? 1));

        if ($strict && $errors !== []) {
            throw ValidationException::withMessages(['report' => array_values(array_unique($errors))]);
        }

        return new self($def->key(), $filters, $visible, $available, $explicit, $sortKey, $dir, $per, $page, $chosen !== []);
    }

    /**
     * Rebuilds a stored spec; strict, so a right lost since the click fails the export.
     *
     * @param  array<string, mixed>  $stored
     */
    public static function fromStored(ReportDefinition $def, ReportContext $c, array $stored): self
    {
        $input = $stored['filters'] ?? [];
        $input['cols'] = implode(',', $stored['columns'] ?? []);
        $input['sort'] = $stored['sort'] ?? null;
        $input['dir'] = $stored['dir'] ?? 'asc';

        return self::parse($def, $c, array_filter($input, fn ($v) => $v !== null), strict: true);
    }

    /** @return array{filters: array<string, string>, columns: list<string>, sort: string, dir: string} */
    public function toStored(): array
    {
        return ['filters' => $this->filters, 'columns' => $this->columns, 'sort' => $this->sort, 'dir' => $this->dir];
    }

    /**
     * What goes back into the URL (page links and the echo): only what differs from the defaults.
     *
     * @return array<string, string|int>
     */
    public function toQuery(bool $withPage = false): array
    {
        $query = $this->explicit;
        if ($this->columnsChosen) {
            $query['cols'] = implode(',', $this->columns);
        }
        $query['sort'] = $this->sort;
        $query['dir'] = $this->dir;
        if ($this->per !== self::PER_PAGE[0]) {
            $query['per'] = $this->per;
        }
        if ($withPage && $this->page > 1) {
            $query['page'] = $this->page;
        }

        return $query;
    }

    /** @return list<Column> the visible columns in order */
    public function visibleColumns(): array
    {
        return array_values(array_filter($this->available, fn (Column $col) => in_array($col->key, $this->columns, true)));
    }

    /**
     * @param  list<Filter>  $filters
     * @return list<string> labels of required filters that have no value
     */
    public function missing(array $filters): array
    {
        return array_values(array_map(
            fn (Filter $f) => $f->label,
            array_filter($filters, fn (Filter $f) => $f->required && ! isset($this->filters[$f->key])),
        ));
    }

    /**
     * A value whose option lists its classes (a subject) must apply to the class already chosen; with no class chosen it is accepted.
     *
     * @param  array<string, string>  $chosen
     */
    private static function fitsClass(Filter $filter, string $value, array $chosen): bool
    {
        if (! isset($chosen['class_id'])) {
            return true;
        }
        foreach ($filter->options as $option) {
            if ($option['value'] === $value && isset($option['classes'])) {
                return in_array($chosen['class_id'], $option['classes'], true);
            }
        }

        return true;
    }

    private static function valid(Filter $filter, string $value): bool
    {
        return match ($filter->kind) {
            'select' => in_array($value, array_column($filter->options, 'value'), true),
            'id' => ctype_digit($value) && (int) $value > 0 && strlen($value) < 12,
            'date' => preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]),
            default => mb_strlen($value) <= 100,
        };
    }

    /** @return list<string> */
    private static function list(mixed $raw): array
    {
        $items = is_array($raw) ? $raw : (is_string($raw) ? explode(',', $raw) : []);

        return array_values(array_unique(array_filter(array_map(fn ($v) => is_string($v) ? trim($v) : '', $items), fn ($v) => $v !== '')));
    }
}
