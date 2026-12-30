import { DataTable, type Column } from '@/components/data-table/data-table';
import { IconRowActions } from '@/components/data-table/icon-row-actions';
import { PageHeader } from '@/components/page-header';
import { PlanningText } from '@/components/planning-text';
import { StatusPill } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';
import { Eye, Pencil, Plus } from 'lucide-react';
import { useState } from 'react';

interface Plan {
    id: number;
    lesson_no: number;
    topic: string | null;
    status: 'draft' | 'submitted';
    timing_minutes: number | null;
    mine: boolean;
    owner: string | null;
    updated: string | null;
}

interface Props {
    row: {
        id: number;
        week_no: number;
        day_no: number;
        topic: string | null;
        class: string;
        class_id: number;
        subject: string;
        subject_id: number;
        term_id: number;
    };
    can_create: boolean;
    plans: Plan[];
}

const DAYS = ['', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];

export default function Lessons({ row, can_create, plans }: Props) {
    const [starting, setStarting] = useState(false);
    const error = (usePage().props.errors as Record<string, string>).form;
    const back = `/planning/schemes/${row.class_id}/${row.subject_id}?term=${row.term_id}`;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Schemes of work', href: '/planning' },
        { title: `${row.class} ${row.subject}`, href: back },
        { title: 'Lesson plans', href: '#' },
    ];
    const when = `Week ${row.week_no}${row.day_no > 0 ? `, ${DAYS[row.day_no]}` : ''}`;

    const columns: Column<Plan>[] = [
        { id: 'no', header: 'Lesson', cell: (p) => `Lesson ${p.lesson_no}` },
        { id: 'topic', header: 'Topic', cell: (p) => <PlanningText value={p.topic} /> },
        { id: 'time', header: 'Minutes', cell: (p) => p.timing_minutes ?? '' },
        {
            id: 'status',
            header: 'Status',
            cell: (p) => (
                <StatusPill variant={p.status === 'submitted' ? 'success' : 'pending'}>{p.status === 'submitted' ? 'Submitted' : 'Draft'}</StatusPill>
            ),
        },
        { id: 'by', header: 'By', cell: (p) => (p.mine ? 'You' : (p.owner ?? '')) },
        { id: 'updated', header: 'Updated', cell: (p) => p.updated ?? '' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Lesson plans, ${row.class} ${row.subject}`} />
            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title={`Lesson plans, ${when}`}
                    description={`${row.class}, ${row.subject}. Optional: nobody has to write one, and they never count as missing.`}
                    action={
                        can_create ? (
                            <Button
                                className="max-md:h-11"
                                loading={starting}
                                loadingText="Starting…"
                                onClick={() =>
                                    router.post(
                                        `/planning/rows/${row.id}/lessons`,
                                        {},
                                        { onStart: () => setStarting(true), onFinish: () => setStarting(false) },
                                    )
                                }
                            >
                                <Plus aria-hidden /> New lesson plan
                            </Button>
                        ) : undefined
                    }
                />
                {error && (
                    <p role="alert" className="text-destructive mb-4 text-sm">
                        {error}
                    </p>
                )}
                <DataTable
                    caption="Lesson plans"
                    columns={columns}
                    rows={plans}
                    getRowKey={(p) => p.id}
                    actions={(p) => (
                        <IconRowActions
                            label={`Lesson ${p.lesson_no}`}
                            actions={[
                                p.mine && p.status === 'draft'
                                    ? { label: 'Edit lesson plan', icon: Pencil, href: `/planning/lessons/${p.id}`, primary: true }
                                    : { label: 'Open lesson plan', icon: Eye, href: `/planning/lessons/${p.id}`, primary: true },
                            ]}
                        />
                    )}
                    mobileCard={(p) => (
                        <div className="space-y-1">
                            <p className="font-medium">Lesson {p.lesson_no}</p>
                            <PlanningText value={p.topic} />
                            <StatusPill variant={p.status === 'submitted' ? 'success' : 'pending'}>
                                {p.status === 'submitted' ? 'Submitted' : 'Draft'}
                            </StatusPill>
                        </div>
                    )}
                    empty={{
                        title: 'No lesson plans yet',
                        description: can_create
                            ? 'Start one for this week, or leave it: the scheme is what counts.'
                            : 'Nobody has submitted a lesson plan for this week.',
                    }}
                />
            </div>
        </AppLayout>
    );
}
