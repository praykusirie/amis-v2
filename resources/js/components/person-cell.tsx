import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { useInitials } from '@/hooks/use-initials';

/** Initials avatar, name, and a muted second line (email or role). */
export function PersonCell({ name, secondary }: { name: string; secondary?: string | null }) {
    const initials = useInitials();
    return (
        <div className="flex items-center gap-3">
            <Avatar className="size-9">
                <AvatarFallback className="text-xs">{initials(name)}</AvatarFallback>
            </Avatar>
            <div className="min-w-0">
                <p className="truncate font-medium">{name}</p>
                {secondary && <p className="text-muted-foreground truncate text-xs">{secondary}</p>}
            </div>
        </div>
    );
}
