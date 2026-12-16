import { cn } from '@/lib/utils';
import { CircleCheck, CircleSlash, Clock, OctagonX, TriangleAlert } from 'lucide-react';
import { type ReactNode } from 'react';

const VARIANTS = {
    active: { icon: CircleCheck, cls: 'bg-success-bg text-success border-success/30' },
    success: { icon: CircleCheck, cls: 'bg-success-bg text-success border-success/30' },
    inactive: { icon: CircleSlash, cls: 'bg-muted text-muted-foreground border-border' },
    pending: { icon: Clock, cls: 'bg-info-bg text-info border-info/30' },
    warning: { icon: TriangleAlert, cls: 'bg-warning-bg text-warning border-warning/30' },
    error: { icon: OctagonX, cls: 'bg-destructive/10 text-destructive border-destructive/30' },
} as const;

export type StatusVariant = keyof typeof VARIANTS;

/** Status is always icon plus text, never colour alone. */
export function StatusPill({ variant, children }: { variant: StatusVariant; children: ReactNode }) {
    const { icon: Icon, cls } = VARIANTS[variant];
    return (
        <span className={cn('inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-xs font-medium whitespace-nowrap', cls)}>
            <Icon className="size-3.5" aria-hidden />
            {children}
        </span>
    );
}
