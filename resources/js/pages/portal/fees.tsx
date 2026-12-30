import { EmptyState } from '@/components/empty-state';
import PortalLayout from '@/layouts/portal-layout';
import { type PortalChild, type PortalSwitcherChild } from '@/types/portal';
import { Head } from '@inertiajs/react';
import { Wallet } from 'lucide-react';

/** An honest empty state: nothing is stored for this yet, so the page asks the database nothing. */
export default function PortalFees({ child, switcher }: { child: PortalChild; switcher: PortalSwitcherChild[] }) {
    return (
        <PortalLayout switcher={switcher} childId={child.id} tab="fees">
            <Head title={`Fees: ${child.name}`} />
            <h1 className="mb-4 text-2xl font-bold tracking-tight">Fees</h1>
            <EmptyState
                icon={Wallet}
                title="Fees coming soon"
                description="You will be able to see fees here in a later release. Please ask the school office for now."
            />
        </PortalLayout>
    );
}
