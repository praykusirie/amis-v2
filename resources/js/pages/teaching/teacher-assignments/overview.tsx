import { ClassOverview, type OverviewClass } from '@/components/class-overview';
import { ImportButton } from '@/components/imports/import-dialog';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Section } from '@/types';
import { Head } from '@inertiajs/react';

interface Props {
    classes: OverviewClass[];
    sections: Pick<Section, 'id' | 'name'>[];
    filters: { section_id: number | null };
    canManage: boolean;
    canImport: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Teacher Assignments', href: '/teacher-assignments' }];

export default function TeacherAssignmentsOverview({ classes, sections, filters, canManage, canImport }: Props) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Teacher assignments" />
            <div className="px-4 py-6 sm:px-6">
                <ClassOverview
                    title="Teacher assignments"
                    description="Pick a class to see or change which teacher teaches which subject."
                    path="/teacher-assignments"
                    classes={classes}
                    sections={sections}
                    filters={filters}
                    manageHref={(c) => `/classes/${c.id}/teacher-assignments`}
                    manageLabel="Manage assignments"
                    viewLabel="View assignments"
                    canManage={canManage}
                    headerAction={canImport ? <ImportButton kind="teaching_load" /> : undefined}
                    emptyDescription="Classes appear here once they have been added."
                />
            </div>
        </AppLayout>
    );
}
