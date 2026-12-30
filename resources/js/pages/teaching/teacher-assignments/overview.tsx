import { ClassOverview, type OverviewClass } from '@/components/class-overview';
import { ImportButton } from '@/components/imports/import-dialog';
import { AssignByTeacher, type AssignByTeacherData } from '@/components/teaching/assign-by-teacher';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Section } from '@/types';
import { Head } from '@inertiajs/react';

interface Props {
    classes: OverviewClass[];
    sections: Pick<Section, 'id' | 'name'>[];
    filters: { section_id: number | null };
    canManage: boolean;
    canImport: boolean;
    assignByTeacher: AssignByTeacherData | null;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Teacher Assignments', href: '/teacher-assignments' }];

export default function TeacherAssignmentsOverview({ classes, sections, filters, canManage, canImport, assignByTeacher }: Props) {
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
                    count={{
                        field: 'teacher_assignments_count',
                        header: 'Assignments',
                        card: { label: 'Without teachers', hint: 'Classes with no teacher assigned this academic year', kind: 'none' },
                    }}
                    headerAction={
                        canManage || canImport ? (
                            <div className="flex flex-wrap gap-2">
                                {assignByTeacher && <AssignByTeacher data={assignByTeacher} />}
                                {canImport && <ImportButton kind="teaching_load" />}
                            </div>
                        ) : undefined
                    }
                    emptyDescription="Classes appear here once they have been added."
                />
            </div>
        </AppLayout>
    );
}
