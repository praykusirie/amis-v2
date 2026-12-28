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
import { type GradeScale } from '@/types/assessment';
import { Head, Link } from '@inertiajs/react';
import { BookOpen, CirclePlus, Layers } from 'lucide-react';
import { useState } from 'react';

interface Props {
    scales: GradeScale[];
    sections: Section[];
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Grade scales', href: '/assessment/grade-scales' }];

export default function GradeScalesIndex({ scales: allScales, sections }: Props) {
    const [view, setView] = useState('all');
    const newest = latestVersions(allScales);
    const scales = view === 'latest' ? newest : allScales;
    const section = (s: GradeScale) => sections.find((x) => x.id === s.section_id)?.name ?? '—';
    const bandList = (s: GradeScale) =>
        (s.bands ?? []).map((b) => `${b.label} from ${Number(b.min_score)}${b.descriptor ? ` (${b.descriptor})` : ''}`);
    const bands = (s: GradeScale) => bandList(s).join(', ');
    const add = (
        <Button asChild className="max-md:h-11">
            <Link href="/assessment/grade-scales/create">
                <CirclePlus aria-hidden /> Add grade scale
            </Link>
        </Button>
    );

    const columns: Column<GradeScale>[] = [
        { id: 'name', header: 'Name', cell: (s) => <span className="font-medium">{s.name}</span> },
        { id: 'version', header: 'Version', cell: (s) => s.version },
        { id: 'section', header: 'Section', cell: section },
        { id: 'bands', header: 'Grades', cell: (s) => <ExpandableList items={bandList(s)} label={`for ${s.name}`} /> },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Grade scales" />
            <div className="px-4 py-6 sm:px-6">
                <PageHeader title="Grade scales" description="Which score earns which letter. A change is saved as a new version." action={add} />
                <div className="mb-6 grid gap-4 sm:grid-cols-2">
                    <StatCard label="Grade scales" value={scales.length} icon={Layers} tone="brand" hint="Every version is kept" />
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
                        caption="Grade scales"
                        columns={columns}
                        rows={scales}
                        getRowKey={(s) => s.id}
                        actions={(s) => (
                            <RowActions
                                label={`${s.name} version ${s.version}`}
                                actions={[{ label: 'New version', href: `/assessment/grade-scales/create?from=${s.id}` }]}
                            />
                        )}
                        mobileCard={(s) => (
                            <div className="space-y-1">
                                <p className="font-medium">
                                    {s.name}, version {s.version}
                                </p>
                                <p className="text-muted-foreground text-sm">{section(s)}</p>
                                <p className="text-sm">{bands(s)}</p>
                            </div>
                        )}
                        empty={{ title: 'No grade scales yet', description: 'Add one before creating a scheme.', action: add }}
                    />
                </ListCard>
            </div>
        </AppLayout>
    );
}
