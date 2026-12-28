import { type Column, DataTable } from '@/components/data-table/data-table';
import { ErrorState } from '@/components/error-state';
import { ListCard } from '@/components/list-card';
import { PageHeader } from '@/components/page-header';
import { ColumnChooser } from '@/components/reports/column-chooser';
import { ExportMenu } from '@/components/reports/export-menu';
import { FilterChips } from '@/components/reports/filter-chips';
import { SourceBadge } from '@/components/reports/source-badge';
import { StatCard } from '@/components/stat-card';
import { Toolbar } from '@/components/toolbar';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTableQuery } from '@/hooks/use-table-query';
import AppLayout from '@/layouts/app-layout';
import { type ReportFilterOption, type ReportRow, type ReportShowProps } from '@/types/reports';
import { Head } from '@inertiajs/react';
import { Columns3, Filter, ListChecks, ShieldCheck } from 'lucide-react';

const ALL = 'all';

const choosePrompt = (label: string) => `Choose ${/^[aeiou]/i.test(label) ? 'an' : 'a'} ${label.toLowerCase()}`;

export default function ReportShow(props: ReportShowProps) {
    const { report, filters, values, explicit, columns, sort, meta, rows, query, missing, canExport, csrf, errors } = props;
    const path = `/reports/${report.group}/${report.key}`;
    const { busy, visit } = useTableQuery(path, query);
    const text = filters.find((f) => f.kind === 'text');
    const dates = filters.filter((f) => f.kind === 'date');
    const selects = filters.filter((f) => f.kind !== 'text' && f.kind !== 'date');
    const hasFilters = Object.keys(explicit).length > 0;
    const clear = () => visit(Object.fromEntries(filters.map((f) => [f.key, undefined])));

    // Terms are listed with their year; show only the chosen year's terms.
    const optionsOf = (key: string, options: ReportFilterOption[]) => {
        if (key === 'term_id' && values.year) return options.filter((o) => !o.group || o.group === values.year);
        // Options that list their classes (subjects, students) show only those of the chosen class; students need a class first.
        if (options.some((o) => o.classes)) {
            if (!values.class_id) return key === 'student_id' ? [] : options;
            return options.filter((o) => !o.classes || o.classes.includes(values.class_id));
        }
        return options;
    };
    // Changing the class drops a chosen subject or student the new class does not have.
    const onClassChange = (classId: string | undefined) => {
        const drop: Record<string, undefined> = {};
        for (const f of filters.filter((f) => f.options.some((o) => o.classes))) {
            const chosen = values[f.key];
            if (chosen && classId && !f.options.find((o) => o.value === chosen)?.classes?.includes(classId)) drop[f.key] = undefined;
        }
        return drop;
    };

    const tableColumns: Column<ReportRow>[] = columns
        .filter((c) => c.visible)
        .map((c) => ({
            id: c.key,
            header: c.label,
            sortKey: c.sortable ? c.key : undefined,
            align: c.type === 'number' ? ('right' as const) : undefined,
            cell: (r: ReportRow) => r[c.key] ?? '—',
        }));
    const first = tableColumns[0];

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Reports', href: '#' },
                { title: report.groupLabel, href: `/reports/${report.group}` },
                { title: report.title, href: path },
            ]}
        >
            <Head title={report.title} />
            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title={report.title}
                    description={report.description}
                    action={
                        <div className="flex flex-wrap items-center gap-2">
                            <SourceBadge source={meta.source} />
                            <ColumnChooser columns={columns} onChange={(keys) => visit({ cols: keys.join(',') })} />
                            {canExport && <ExportMenu action={`${path}/exports`} csrf={csrf} query={query} formats={report.formats} />}
                        </div>
                    }
                />

                {(errors.format || errors.report) && (
                    <Alert variant="destructive" role="alert" className="mb-4">
                        <AlertDescription>{errors.format ?? errors.report}</AlertDescription>
                    </Alert>
                )}

                <div className={`mb-4 grid gap-4 sm:grid-cols-2 ${meta.source !== null ? 'xl:grid-cols-4' : 'xl:grid-cols-3'}`}>
                    <StatCard
                        label="Rows found"
                        value={missing.length === 0 ? rows.total : '—'}
                        icon={ListChecks}
                        hint={missing.length === 0 ? 'With the filters below' : 'Choose the filters first'}
                    />
                    <StatCard
                        label="Filters applied"
                        value={Object.keys(explicit).length}
                        icon={Filter}
                        tone="info"
                        hint={hasFilters ? 'Remove one with its chip' : 'Showing everything'}
                    />
                    <StatCard
                        label="Columns shown"
                        value={`${columns.filter((c) => c.visible).length} of ${columns.length}`}
                        icon={Columns3}
                        tone="warning"
                        hint="Change them with Columns"
                    />
                    {meta.source !== null && (
                        <StatCard
                            label="Data source"
                            value={meta.source === 'frozen' ? 'Released' : 'Live'}
                            icon={ShieldCheck}
                            tone="success"
                            hint={meta.source === 'frozen' ? 'Frozen at release' : 'Read from current data'}
                        />
                    )}
                </div>

                <ListCard
                    toolbar={
                        <div className="[&>div]:mb-0">
                            <Toolbar
                                searchLabel={text ? `Search ${report.title.toLowerCase()}` : 'Search'}
                                searchPlaceholder={text ? text.label : undefined}
                                searchValue={text ? (values[text.key] ?? '') : ''}
                                onSearch={(v) => text && visit({ [text.key]: v || undefined })}
                                hasActiveFilters={hasFilters}
                                onClear={clear}
                                resultCount={missing.length === 0 ? rows.total : undefined}
                                resultNoun="rows"
                            >
                                {dates.map((f) => (
                                    <div key={f.key} className="flex flex-col gap-1">
                                        <label htmlFor={`filter-${f.key}`} className="text-muted-foreground text-xs">
                                            {f.label}
                                        </label>
                                        <Input
                                            id={`filter-${f.key}`}
                                            type="date"
                                            className="max-md:h-11"
                                            value={values[f.key] ?? ''}
                                            onChange={(e) => e.target.value && visit({ [f.key]: e.target.value })}
                                        />
                                    </div>
                                ))}
                                {selects.map((f) => (
                                    <Select
                                        key={f.key}
                                        value={values[f.key] ?? (f.required ? undefined : ALL)}
                                        onValueChange={(v) =>
                                            visit({
                                                [f.key]: v === ALL ? undefined : v,
                                                ...(f.key === 'year' ? { term_id: undefined } : {}),
                                                ...(f.key === 'class_id' ? onClassChange(v === ALL ? undefined : v) : {}),
                                            })
                                        }
                                    >
                                        <SelectTrigger className="w-full" aria-label={`Filter by ${f.label.toLowerCase()}`}>
                                            <SelectValue placeholder={f.required ? choosePrompt(f.label) : `All (${f.label.toLowerCase()})`} />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {!f.required && <SelectItem value={ALL}>All ({f.label.toLowerCase()})</SelectItem>}
                                            {optionsOf(f.key, f.options).map((o) => (
                                                <SelectItem key={o.value} value={o.value}>
                                                    {o.label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                ))}
                            </Toolbar>
                        </div>
                    }
                    chips={
                        <div className="[&>ul]:mb-0">
                            <FilterChips filters={filters} explicit={explicit} onRemove={(key) => visit({ [key]: undefined })} />
                        </div>
                    }
                >
                    {meta.notes.length > 0 && (
                        <ul className="text-muted-foreground space-y-1 px-5 pb-3 text-sm">
                            {meta.notes.map((n) => (
                                <li key={n}>{n}</li>
                            ))}
                        </ul>
                    )}

                    {missing.length > 0 ? (
                        <Alert role="status" className="mx-5 mb-5 w-auto">
                            <AlertDescription>Choose {missing.join(' and ')} to see this report.</AlertDescription>
                        </Alert>
                    ) : meta.problem ? (
                        <ErrorState title="This report cannot be shown yet" message={meta.problem} />
                    ) : (
                        <DataTable
                            caption={report.title}
                            columns={tableColumns}
                            rows={rows.data}
                            getRowKey={(r) => JSON.stringify(r)}
                            busy={busy}
                            flush
                            sort={{ key: sort.key, dir: sort.dir }}
                            onSort={(key, dir) => visit({ sort: key, dir })}
                            pagination={rows}
                            noun="rows"
                            mobileCard={(r) => (
                                <dl className="grid grid-cols-2 gap-x-3 gap-y-1 text-sm">
                                    {tableColumns.map((c, i) => (
                                        <div key={c.id} className={i === 0 ? 'col-span-2 font-medium' : ''}>
                                            {i > 0 && <dt className="text-muted-foreground text-xs">{c.header}</dt>}
                                            <dd>{c.cell(r)}</dd>
                                        </div>
                                    ))}
                                </dl>
                            )}
                            empty={
                                hasFilters
                                    ? { title: 'No rows match', description: 'Try different filters.', onClearFilters: clear }
                                    : { title: 'Nothing to show', description: first ? 'There is no data for this report yet.' : undefined }
                            }
                        />
                    )}
                </ListCard>
            </div>
        </AppLayout>
    );
}
