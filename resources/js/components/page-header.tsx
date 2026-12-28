import { type ReactNode } from 'react';

interface Props {
    title: string;
    description?: string;
    /** The one primary action for the view. */
    action?: ReactNode;
}

export function PageHeader({ title, description, action }: Props) {
    return (
        <div className="mb-6 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <h1 className="text-2xl font-bold tracking-tight sm:text-[32px] sm:leading-10">{title}</h1>
                {description && <p className="text-muted-foreground mt-1 text-sm">{description}</p>}
            </div>
            {action && <div className="shrink-0">{action}</div>}
        </div>
    );
}
