import { EmptyState } from '@/components/empty-state';
import PortalLayout from '@/layouts/portal-layout';
import { type PortalChild, type PortalSwitcherChild } from '@/types/portal';
import { Head } from '@inertiajs/react';
import { Megaphone } from 'lucide-react';

/** An honest empty state: nothing is stored for this yet, so the page asks the database nothing. */
export default function PortalNotices({ child, switcher }: { child: PortalChild; switcher: PortalSwitcherChild[] }) {
    return (
        <PortalLayout switcher={switcher} childId={child.id} tab="notices">
            <Head title={`Notices: ${child.name}`} />
            <h1 className="mb-4 text-2xl font-bold tracking-tight">Notices</h1>
            <EmptyState icon={Megaphone} title="No notices yet" description="School notices will appear here." />
        </PortalLayout>
    );
}
