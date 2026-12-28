import { cn } from '@/lib/utils';
import { type LucideIcon } from 'lucide-react';
import { type ReactNode } from 'react';

interface Props {
    /** A lucide icon, or short text such as two initials or a count. */
    icon?: LucideIcon;
    children?: ReactNode;
    className?: string;
}

/** Rounded square with a pale brand tint. Decorative: the label always sits next to it. */
export function IconTile({ icon: Icon, children, className }: Props) {
    return (
        <span
            aria-hidden
            className={cn('bg-primary/10 text-primary flex size-10 shrink-0 items-center justify-center rounded-[10px] text-sm font-bold', className)}
        >
            {Icon ? <Icon className="size-5" /> : children}
        </span>
    );
}
