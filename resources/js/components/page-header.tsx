import { Breadcrumbs } from '@/components/breadcrumbs';
import { useInlineBreadcrumbs } from '@/components/breadcrumbs-context';
import { type ReactNode } from 'react';

interface Props {
    title: string;
    description?: string;
    /** The one primary action for the view. */
    action?: ReactNode;
}

/** Title, then the breadcrumb trail directly under it (Preskool pattern), actions on the right. */
export function PageHeader({ title, description, action }: Props) {
    const trail = useInlineBreadcrumbs();
    const breadcrumbs = trail[0]?.title === 'Dashboard' ? trail : [{ title: 'Dashboard', href: '/dashboard' }, ...trail];
    return (
        <div className="mb-6 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div className="min-w-0">
                <h1 className="text-2xl font-bold tracking-tight sm:text-[32px] sm:leading-10">{title}</h1>
                {trail.length > 0 && !(trail.length === 1 && trail[0].title === 'Dashboard') && (
                    <div className="mt-1">
                        <Breadcrumbs breadcrumbs={breadcrumbs} />
                    </div>
                )}
                {description && <p className="text-muted-foreground mt-2 text-sm">{description}</p>}
            </div>
            {action && <div className="shrink-0">{action}</div>}
        </div>
    );
}
