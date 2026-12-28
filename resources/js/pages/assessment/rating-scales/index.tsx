import { ExpandableList } from '@/components/assessment/expandable-list';
import { DataTable, type Column } from '@/components/data-table/data-table';
import { RowActions } from '@/components/data-table/row-actions';
import { ListCard } from '@/components/list-card';
import { PageHeader } from '@/components/page-header';
import { QuickChips } from '@/components/quick-chips';
import { StatCard } from '@/components/stat-card';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { latestVersions } from '@/lib/scale-versions';
import { type BreadcrumbItem, type Section } from '@/types';
import { type RatingScale } from '@/types/assessment';
import { Head, Link } from '@inertiajs/react';
import { BookOpen, CirclePlus, Layers } from 'lucide-react';
import { useState } from 'react';

interface Props {
    scales: RatingScale[];
    sections: Section[];
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Rating scales', href: '/assessment/rating-scales' }];

export default function RatingScalesIndex({ scales: allScales, sections }: Props) {
    const [view, setView] = useState('all');
    const newest = latestVersions(allScales);
    const scales = view === 'latest' ? newest : allScales;
    const section = (s: RatingScale) => sections.find((x) => x.id === s.section_id)?.name ?? '—';
    const options = (s: RatingScale) => (
        <ExpandableList
            label={`for ${s.name}`}
            items={(s.options ?? []).map((o) => (
                <>
                    <span className="font-medium">{o.label}</span>
                    {o.legend && ` (${o.legend})`}
                    {o.description && <span className="text-muted-foreground">: {o.description}</span>}
                </>
            ))}
        />
    );
    const add = (
        <Button asChild className="max-md:h-11">
            <Link href="/assessment/rating-scales/create">
                <CirclePlus aria-hidden /> Add rating scale
            </Link>
        </Button>
    );

    const columns: Column<RatingScale>[] = [
        { id: 'name', header: 'Name', cell: (s) => <span className="font-medium">{s.name}</span> },
        { id: 'version', header: 'Version', cell: (s) => s.version },
        { id: 'section', header: 'Section', cell: section },
        { id: 'options', header: 'Ratings, in card order', cell: options },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Rating scales" />
            <div className="px-4 py-6 sm:px-6">
                <PageHeader title="Rating scales" description="The words used to rate skills. A change is saved as a new version." action={add} />
                <div className="mb-6 grid gap-4 sm:grid-cols-2">
                    <StatCard label="Rating scales" value={scales.length} icon={Layers} tone="brand" hint="Every version is kept" />
                    <StatCard
                        label="Sections covered"
                        value={new Set(scales.map((x) => x.section_id)).size}
                        icon={BookOpen}
                        tone="info"
                        hint="With at least one scale"
                    />
                </div>

                <ListCard
                    chips={
                        <QuickChips
                            label="Versions"
                            value={view}
                            onChange={setView}
                            chips={[
                                { key: 'all', label: 'All versions', count: allScales.length },
                                { key: 'latest', label: 'Latest only', count: newest.length },
                            ]}
                        />
                    }
                    footer={
                        <span role="status">
                            Showing {scales.length} {scales.length === 1 ? 'scale' : 'scales'}
                        </span>
                    }
                >
                    <DataTable
                        flush
                        caption="Rating scales"
                        columns={columns}
                        rows={scales}
                        getRowKey={(s) => s.id}
                        actions={(s) => (
                            <RowActions
                                label={`${s.name} version ${s.version}`}
                                actions={[{ label: 'New version', href: `/assessment/rating-scales/create?from=${s.id}` }]}
                            />
                        )}
                        mobileCard={(s) => (
                            <div className="space-y-1">
                                <p className="font-medium">
                                    {s.name}, version {s.version}
                                </p>
                                <p className="text-muted-foreground text-sm">{section(s)}</p>
                                {options(s)}
                            </div>
                        )}
                        empty={{ title: 'No rating scales yet', description: 'Add one before creating a skills scheme.', action: add }}
                    />
                </ListCard>
            </div>
        </AppLayout>
    );
}
