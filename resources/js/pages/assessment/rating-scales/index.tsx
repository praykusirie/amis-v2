import { DataTable, type Column } from '@/components/data-table/data-table';
import { RowActions } from '@/components/data-table/row-actions';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Section } from '@/types';
import { type RatingScale } from '@/types/assessment';
import { Head, Link } from '@inertiajs/react';
import { CirclePlus } from 'lucide-react';

interface Props {
    scales: RatingScale[];
    sections: Section[];
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Rating scales', href: '/assessment/rating-scales' }];

export default function RatingScalesIndex({ scales, sections }: Props) {
    const section = (s: RatingScale) => sections.find((x) => x.id === s.section_id)?.name ?? '—';
    const options = (s: RatingScale) => (
        <ul className="space-y-1 text-sm">
            {(s.options ?? []).map((o) => (
                <li key={o.id}>
                    <span className="font-medium">{o.label}</span>
                    {o.legend && ` (${o.legend})`}
                    {o.description && <span className="text-muted-foreground">: {o.description}</span>}
                </li>
            ))}
        </ul>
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
                <DataTable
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
            </div>
        </AppLayout>
    );
}
