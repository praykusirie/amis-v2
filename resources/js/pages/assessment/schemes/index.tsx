import { DataTable, type Column } from '@/components/data-table/data-table';
import { RowActions } from '@/components/data-table/row-actions';
import { ListCard } from '@/components/list-card';
import { PageHeader } from '@/components/page-header';
import { QuickChips } from '@/components/quick-chips';
import { StatCard } from '@/components/stat-card';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Section } from '@/types';
import { type AssessmentScheme, type ResultType, type SchemeVersion } from '@/types/assessment';
import { Head, Link } from '@inertiajs/react';
import { BookOpen, CirclePlus, Layers } from 'lucide-react';
import { useState } from 'react';

interface Props {
    schemes: AssessmentScheme[];
    sections: Section[];
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Assessment schemes', href: '/assessment/schemes' }];

const types: Record<ResultType, string> = {
    weighted_components: 'Weighted total',
    mean_of_available: 'Average of entered scores',
    ratings_only: 'Ratings only',
};

const latest = (s: AssessmentScheme): SchemeVersion | undefined => [...(s.versions ?? [])].sort((a, b) => b.version - a.version)[0];

const usedBy = (s: AssessmentScheme) => s.used_by?.join(', ') || 'No year group';

function details(scheme: AssessmentScheme): string {
    const v = latest(scheme);
    if (!v) {
        return '—';
    }
    if (scheme.result_type === 'ratings_only') {
        return `Scale: ${v.rating_scale?.name ?? '—'}`;
    }
    const parts = [...(v.components ?? [])]
        .sort((a, b) => a.sort - b.sort)
        .map((c) => (c.weight ? `${c.label} ${Number(c.weight)}%${c.group_key ? ` (${c.group_key})` : ''}` : c.label))
        .join(', ');
    const subjects = [...(v.report_subjects ?? [])]
        .sort((a, b) => a.sort - b.sort)
        .map((r) => r.subject?.name)
        .join(', ');

    return [
        parts,
        `Grades: ${v.grade_scale?.name ?? '—'}`,
        v.missing_policy === 'zero' ? 'Missing counts as 0' : 'Missing is left out',
        subjects && `Report order: ${subjects}`,
    ]
        .filter(Boolean)
        .join('. ');
}

export default function SchemesIndex({ schemes: allSchemes, sections }: Props) {
    const [kind, setKind] = useState('all');
    const schemes = kind === 'all' ? allSchemes : allSchemes.filter((s) => s.result_type === kind);
    const section = (s: AssessmentScheme) => sections.find((x) => x.id === s.section_id)?.name ?? '—';
    const add = (
        <Button asChild className="max-md:h-11">
            <Link href="/assessment/schemes/create">
                <CirclePlus aria-hidden /> Add scheme
            </Link>
        </Button>
    );

    const columns: Column<AssessmentScheme>[] = [
        { id: 'name', header: 'Name', cell: (s) => <span className="font-medium">{s.name}</span> },
        { id: 'section', header: 'Section', cell: section },
        { id: 'type', header: 'Result', cell: (s) => types[s.result_type] },
        { id: 'version', header: 'Version', cell: (s) => latest(s)?.version ?? '—' },
        { id: 'used', header: 'Used by', cell: usedBy },
        { id: 'details', header: 'Latest version', cell: details },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Assessment schemes" />
            <div className="px-4 py-6 sm:px-6">
                <PageHeader title="Assessment schemes" description="How marks become results. A change is saved as a new version." action={add} />
                <div className="mb-6 grid gap-4 sm:grid-cols-2">
                    <StatCard label="Assessment schemes" value={schemes.length} icon={Layers} tone="brand" hint="Every version is kept" />
                    <StatCard
                        label="Sections covered"
                        value={new Set(schemes.map((x) => x.section_id)).size}
                        icon={BookOpen}
                        tone="info"
                        hint="With at least one scheme"
                    />
                </div>

                <ListCard
                    chips={
                        <QuickChips
                            label="Result type"
                            value={kind}
                            onChange={setKind}
                            chips={[
                                { key: 'all', label: 'All', count: allSchemes.length },
                                ...(Object.keys(types) as ResultType[]).map((k) => ({
                                    key: k,
                                    label: types[k],
                                    count: allSchemes.filter((s) => s.result_type === k).length,
                                })),
                            ]}
                        />
                    }
                    footer={
                        <span role="status">
                            Showing {schemes.length} {schemes.length === 1 ? 'scheme' : 'schemes'}
                        </span>
                    }
                >
                    <DataTable
                        flush
                        caption="Assessment schemes"
                        columns={columns}
                        rows={schemes}
                        getRowKey={(s) => s.id}
                        actions={(s) => (
                            <RowActions label={s.name} actions={[{ label: 'New version', href: `/assessment/schemes/${s.id}/versions/create` }]} />
                        )}
                        mobileCard={(s) => (
                            <div className="space-y-1">
                                <p className="font-medium">
                                    {s.name}, version {latest(s)?.version}
                                </p>
                                <p className="text-muted-foreground text-sm">
                                    {section(s)} · {types[s.result_type]}
                                </p>
                                <p className="text-sm">Used by: {usedBy(s)}</p>
                                <p className="text-sm">{details(s)}</p>
                            </div>
                        )}
                        empty={{ title: 'No schemes yet', description: 'Add a scheme, then set it for a term.', action: add }}
                    />
                </ListCard>
            </div>
        </AppLayout>
    );
}
