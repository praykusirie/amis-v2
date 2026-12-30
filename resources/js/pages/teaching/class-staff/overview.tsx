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

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Class Staff', href: '/class-staff' }];

export default function ClassStaffOverview({ classes, sections, filters, canAssign }: Props) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Class staff" />
            <div className="px-4 py-6 sm:px-6">
                <ClassOverview
                    title="Class staff"
                    description="Pick a class to see or change its homeroom and assistant teachers."
                    path="/class-staff"
                    classes={classes}
                    sections={sections}
                    filters={filters}
                    manageHref={(c) => `/classes/${c.id}/staff`}
                    manageLabel="Manage staff"
                    viewLabel="View staff"
                    canManage={canAssign}
                    count={{
                        field: 'class_staff_count',
                        header: 'Staff assigned',
                        card: { label: 'Without staff', hint: 'Classes with no homeroom or assistant yet', kind: 'none' },
                    }}
                    emptyDescription="Classes appear here once they have been added."
                />
            </div>
        </AppLayout>
    );
}
