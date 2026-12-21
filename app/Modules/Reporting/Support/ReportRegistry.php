<?php

namespace App\Modules\Reporting\Support;

use App\Models\User;
use App\Modules\Reporting\Contracts\ReportDefinition;
use Illuminate\Support\Collection;

/** The list of report definitions. Adding a report is one class plus one line in the service provider. */
final class ReportRegistry
{
    /** @var array<string, ReportDefinition> */
    private array $definitions = [];

    /** @param  iterable<ReportDefinition>  $definitions */
    public function __construct(iterable $definitions = [])
    {
        foreach ($definitions as $definition) {
            $this->register($definition);
        }
    }

    public function register(ReportDefinition $definition): void
    {
        $this->definitions[$definition->group()->value.'/'.$definition->key()] = $definition;
    }

    public function find(string $group, string $key): ?ReportDefinition
    {
        return $this->definitions["{$group}/{$key}"] ?? null;
    }

    public function findByKey(string $key): ?ReportDefinition
    {
        return collect($this->definitions)->first(fn (ReportDefinition $d) => $d->key() === $key);
    }

    /** @return Collection<int, ReportDefinition> */
    public function inGroup(ReportGroup $group): Collection
    {
        return collect($this->definitions)->filter(fn (ReportDefinition $d) => $d->group() === $group)->values();
    }

    /** @return Collection<int, ReportDefinition> only the reports this user may open */
    public function openableBy(User $user, ?ReportGroup $group = null): Collection
    {
        return collect($this->definitions)->filter(
            fn (ReportDefinition $d) => ($group === null || $d->group() === $group) && $user->is_active && $user->can($d->ability()),
        )->values();
    }
}
