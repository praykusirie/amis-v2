import { CrestMark } from '@/components/crest-mark';
import { useSidebar } from '@/components/ui/sidebar';

/** The system mark: the school crest, then "myAMIS" (my in a lighter weight, AMIS bold in the brand red). Props stay empty on purpose. */
export default function AppLogo() {
    const { state } = useSidebar();
    const expanded = state === 'expanded';

    if (!expanded) {
        return <CrestMark size={30} />;
    }

    return (
        <span className="flex items-center gap-2.5" aria-label="myAMIS, Arusha Meru International School" role="img">
            <CrestMark size={34} />
            <span className="grid text-left leading-tight">
                <span className="text-lg tracking-tight">
                    <span className="font-medium">my</span>
                    <span className="text-primary font-bold">AMIS</span>
                </span>
                <span className="text-muted-foreground truncate text-[11px]">Arusha Meru International School</span>
            </span>
        </span>
    );
}
