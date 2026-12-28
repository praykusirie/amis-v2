import { DataTable, type Column } from '@/components/data-table/data-table';
import { RowActions } from '@/components/data-table/row-actions';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Section } from '@/types';
import { type GradeScale } from '@/types/assessment';
import { Head, Link } from '@inertiajs/react';
import { CirclePlus } from 'lucide-react';

interface Props {
    scales: GradeScale[];
    sections: Section[];
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Grade scales', href: '/assessment/grade-scales' }];

export default function GradeScalesIndex({ scales, sections }: Props) {
    const section = (s: GradeScale) => sections.find((x) => x.id === s.section_id)?.name ?? '—';
    const bands = (s: GradeScale) =>
        (s.bands ?? []).map((b) => `${b.label} from ${Number(b.min_score)}${b.descriptor ? ` (${b.descriptor})` : ''}`).join(', ');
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
        { id: 'bands', header: 'Grades', cell: bands },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Grade scales" />
            <div className="px-4 py-6 sm:px-6">
                <PageHeader title="Grade scales" description="Which score earns which letter. A change is saved as a new version." action={add} />
                <DataTable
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
            </div>
        </AppLayout>
    );
}
