import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useInitials } from '@/hooks/use-initials';
import { personPhotoAlt, personPhotoSrc, type PersonPhoto } from '@/lib/person-photo';
import { cn } from '@/lib/utils';

const SIZES = { sm: 'size-8 text-xs', md: 'size-9 text-xs', lg: 'size-20 text-xl', xl: 'size-24 text-2xl' } as const;

interface Props {
    name: string;
    photo?: PersonPhoto;
    size?: keyof typeof SIZES;
    /** True when the name is printed right beside the avatar (the picture is then decorative). */
    decorative?: boolean;
    className?: string;
}

/**
 * The one avatar for people: the photo from the authorized photo route, or initials when there is no photo or
 * the viewer may not see it (the image then fails to load and the fallback stays).
 */
export function PersonAvatar({ name, photo, size = 'md', decorative = true, className }: Props) {
    const initials = useInitials();
    const src = personPhotoSrc(photo);
    return (
        <Avatar className={cn('shrink-0', SIZES[size], className)}>
            {src && <AvatarImage src={src} alt={personPhotoAlt(name, decorative)} className="object-cover" />}
            <AvatarFallback className={SIZES[size].split(' ').slice(1).join(' ')}>{initials(name)}</AvatarFallback>
        </Avatar>
    );
}

export type { PersonPhoto };
