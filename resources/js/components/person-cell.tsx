import { PersonAvatar, type PersonPhoto } from '@/components/person-avatar';

/** Avatar (photo or initials), name, and a muted second line (email or role). */
export function PersonCell({ name, secondary, photo }: { name: string; secondary?: string | null; photo?: PersonPhoto }) {
    return (
        <div className="flex items-center gap-3">
            <PersonAvatar name={name} photo={photo} size="md" />
            <div className="min-w-0">
                <p className="truncate font-medium">{name}</p>
                {secondary && <p className="text-muted-foreground truncate text-xs">{secondary}</p>}
            </div>
        </div>
    );
}
