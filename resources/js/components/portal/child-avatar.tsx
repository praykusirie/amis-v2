import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useInitials } from '@/hooks/use-initials';
import { cn } from '@/lib/utils';
import { type PortalSwitcherChild } from '@/types/portal';

/** A child's photo from the portal photo route (guardian link only), or initials. Decorative: the name is always printed beside it. */
export function ChildAvatar({ child, hasPhoto, className }: { child: PortalSwitcherChild; hasPhoto?: boolean; className?: string }) {
    const initials = useInitials();
    return (
        <Avatar className={cn('size-12 shrink-0 text-sm', className)}>
            {hasPhoto && <AvatarImage src={`/portal/children/${child.id}/photo`} alt="" className="object-cover" />}
            <AvatarFallback>{initials(child.name)}</AvatarFallback>
        </Avatar>
    );
}
