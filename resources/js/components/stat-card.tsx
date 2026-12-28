import { IconTile } from '@/components/icon-tile';
import { Card, CardContent } from '@/components/ui/card';
import { type LucideIcon } from 'lucide-react';
import { type ReactNode } from 'react';

interface Props {
    label: string;
    value: ReactNode;
    /** One sentence of context. */
    hint?: string;
    icon?: LucideIcon;
}

export function StatCard({ label, value, hint, icon: Icon }: Props) {
    return (
        <Card>
            <CardContent className="flex items-start justify-between gap-3 p-4">
                <div>
                    <p className="text-muted-foreground text-xs font-medium tracking-wide uppercase">{label}</p>
                    <p className="mt-1 text-2xl font-semibold tabular-nums">{value}</p>
                    {hint && <p className="text-muted-foreground mt-1 text-sm">{hint}</p>}
                </div>
                {Icon && <IconTile icon={Icon} />}
            </CardContent>
        </Card>
    );
}
