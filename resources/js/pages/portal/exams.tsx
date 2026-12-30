import { EmptyState } from '@/components/empty-state';
import PortalLayout from '@/layouts/portal-layout';
import { type PortalChild, type PortalSwitcherChild } from '@/types/portal';
import { Head } from '@inertiajs/react';
import { CalendarDays } from 'lucide-react';

/** An honest empty state: nothing is stored for this yet, so the page asks the database nothing. */
export default function PortalExams({ child, switcher }: { child: PortalChild; switcher: PortalSwitcherChild[] }) {
    return (
        <PortalLayout switcher={switcher} childId={child.id} tab="exams">
            <Head title={`Exam timetable: ${child.name}`} />
            <h1 className="mb-4 text-2xl font-bold tracking-tight">Exam timetable</h1>
            <EmptyState
                icon={CalendarDays}
                title="No exams scheduled yet"
                description="When the school publishes the exam timetable, it appears here."
            />
        </PortalLayout>
    );
}
