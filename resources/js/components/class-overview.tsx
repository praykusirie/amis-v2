import { DataTable, type Column } from '@/components/data-table/data-table';
import { RowActions } from '@/components/data-table/row-actions';
import { FilterBar } from '@/components/filter-bar';
import { ListCard } from '@/components/list-card';
import { PageHeader } from '@/components/page-header';
import { SectionFilter } from '@/components/section-filter';
import { StatCard } from '@/components/stat-card';
import { useTableQuery } from '@/hooks/use-table-query';
import { countOf, overviewFigure, type CountField } from '@/lib/overview-counts';
import { type SchoolClass, type Section } from '@/types';
import { Link } from '@inertiajs/react';
import { ClipboardList, Layers, School, TriangleAlert } from 'lucide-react';

export type OverviewClass = SchoolClass & Partial<Record<CountField, number>>;

/** A count per class: its column, and a third number card ("none" = classes with nothing yet, "total" = the sum). */
export interface OverviewCount {
    field: CountField;
    header: string;
    card: { label: string; hint: string; kind: 'none' | 'total' };
}

interface Props {
    title: string;
    description: string;
    /** This page's own URL, for the section filter. */
    path: string;
    classes: OverviewClass[];
    sections: Pick<Section, 'id' | 'name'>[];
    filters: { section_id: number | null };
    /** Where "Manage" goes for a class. */
    manageHref: (c: OverviewClass) => string;
    /** "Manage staff" for people who can change things, "View staff" for those who can only look. */
    manageLabel: string;
    viewLabel: string;
    canManage: boolean;
    /** Extra button(s) shown at the right of the page title. */
    headerAction?: React.ReactNode;
    /** The count each class shows, with its number card. */
    count?: OverviewCount;
    emptyDescription: string;
}

/** One class per row, filterable by section; the only row action takes you to that class's page. Shared by the three overview pages. */
export function ClassOverview({
    title,
    description,
    path,
    classes,
    sections,
    filters,
    manageHref,
    manageLabel,
    viewLabel,
    canManage,
    headerAction,
    count,
    emptyDescription,
}: Props) {
    const { busy, visit } = useTableQuery(path, { section_id: filters.section_id });
    const clear = () => visit({ section_id: undefined });

    const columns: Column<OverviewClass>[] = [
        {
            id: 'class',
            header: 'Class',
            cell: (c) => (
                <Link href={manageHref(c)} className="font-medium hover:underline">
                    {c.display_name}
                </Link>
            ),
        },
        { id: 'section', header: 'Section', cell: (c) => c.year_group?.section?.name ?? '—' },
        ...(count ? [{ id: 'count', header: count.header, align: 'right' as const, cell: (c: OverviewClass) => countOf(c, count.field) }] : []),
    ];

    const label = canManage ? manageLabel : viewLabel;

    return (
        <>
            <PageHeader title={title} description={description} action={headerAction} />

            <div className={`mb-6 grid gap-4 ${count ? 'sm:grid-cols-3' : 'sm:grid-cols-2'}`}>
                <StatCard
                    label="Classes"
                    value={classes.length}
                    icon={School}
                    tone="brand"
                    hint={filters.section_id ? 'In the chosen section' : 'In every section you can see'}
                />
                <StatCard
                    label="Sections"
                    value={new Set(classes.map((c) => c.year_group?.section?.name)).size}
                    icon={Layers}
                    tone="info"
                    hint="With classes shown here"
                />
                {count && (
                    <StatCard
                        label={count.card.label}
                        value={overviewFigure(classes, count.field, count.card.kind)}
                        icon={count.card.kind === 'none' ? TriangleAlert : ClipboardList}
                        tone={count.card.kind === 'none' ? 'warning' : 'success'}
                        hint={count.card.hint}
                    />
                )}
            </div>

            <ListCard
                toolbar={
                    <FilterBar
                        className="mb-0"
                        hasActiveFilters={!!filters.section_id}
                        onClear={clear}
                        count={classes.length}
                        noun="class"
                        nounPlural="classes"
                    >
                        <SectionFilter sections={sections} value={filters.section_id} onChange={(id) => visit({ section_id: id })} />
                    </FilterBar>
                }
            >
                <DataTable
                    flush
                    caption={title}
                    columns={columns}
                    rows={classes}
                    getRowKey={(c) => c.id}
                    busy={busy}
                    actions={(c) => <RowActions label={c.display_name} actions={[{ label, href: manageHref(c) }]} />}
                    mobileCard={(c) => (
                        <div className="space-y-1">
                            <Link href={manageHref(c)} className="font-medium hover:underline">
                                {c.display_name}
                            </Link>
                            <p className="text-muted-foreground text-sm">
                                {c.year_group?.section?.name ?? '—'}
                                {count ? ` · ${countOf(c, count.field)} ${count.header.toLowerCase()}` : ''}
                            </p>
                        </div>
                    )}
                    empty={
                        filters.section_id
                            ? { title: 'No classes in this section', description: 'Try another section or clear the filter.', onClearFilters: clear }
                            : { title: 'No classes yet', description: emptyDescription }
                    }
                />
            </ListCard>
        </>
    );
}
