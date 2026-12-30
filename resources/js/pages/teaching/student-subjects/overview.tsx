import { ClassOverview, type OverviewClass } from '@/components/class-overview';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Section } from '@/types';
import { Head } from '@inertiajs/react';

interface Props {
    classes: OverviewClass[];
    sections: Pick<Section, 'id' | 'name'>[];
    filters: { section_id: number | null };
    canAssign: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Optional Subjects', href: '/student-subjects' }];

export default function StudentSubjectsOverview({ classes, sections, filters, canAssign }: Props) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Optional subjects" />
            <div className="px-4 py-6 sm:px-6">
                <ClassOverview
                    title="Optional subjects"
                    description="Pick a class to see or change which optional subjects its students take."
                    path="/student-subjects"
                    classes={classes}
                    sections={sections}
                    filters={filters}
                    manageHref={(c) => `/classes/${c.id}/student-subjects`}
                    manageLabel="Manage subjects"
                    viewLabel="View subjects"
                    canManage={canAssign}
                    count={{
                        field: 'student_subjects_count',
                        header: 'Enrolments',
                        card: { label: 'Enrolments', hint: 'Optional-subject enrolments this academic year', kind: 'total' },
                    }}
                    emptyDescription="Classes appear here once they have been added."
                />
            </div>
        </AppLayout>
    );
}
