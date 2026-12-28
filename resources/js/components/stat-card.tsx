import { Card, CardContent } from '@/components/ui/card';
import { cn } from '@/lib/utils';
import { type LucideIcon } from 'lucide-react';
import { type ReactNode } from 'react';

export type StatTone = 'brand' | 'success' | 'warning' | 'info';

const TONES: Record<StatTone, string> = {
    brand: 'bg-primary/10 text-primary',
    success: 'bg-success-bg text-success',
    warning: 'bg-warning-bg text-warning',
    info: 'bg-info-bg text-info',
};

interface Props {
    label: string;
    value: ReactNode;
    /** Small note under the dashed line. Real data only. */
    hint?: string;
    icon?: LucideIcon;
    tone?: StatTone;
    /** Optional chip on the right of the note, e.g. a real change since last term. */
    badge?: ReactNode;
}

/** KPI card: tinted circle icon, big value, label, then a dashed line with a note. */
export function StatCard({ label, value, hint, icon: Icon, tone = 'brand', badge }: Props) {
    return (
        <Card>
            <CardContent className="p-5">
                <div className="flex items-center gap-4">
                    {Icon && (
                        <span aria-hidden className={cn('flex size-12 shrink-0 items-center justify-center rounded-full', TONES[tone])}>
                            <Icon className="size-5" />
                        </span>
                    )}
                    <div className="min-w-0">
                        <p className="text-2xl leading-8 font-bold tabular-nums">{value}</p>
                        <p className="text-muted-foreground text-sm">{label}</p>
                    </div>
                </div>
                {(hint || badge) && (
                    <div className="mt-4 flex items-center justify-between gap-2 border-t border-dashed pt-3">
                        <p className="text-muted-foreground text-xs">{hint}</p>
                        {badge}
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
