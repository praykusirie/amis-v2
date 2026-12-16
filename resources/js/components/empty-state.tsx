import { Button } from '@/components/ui/button';
import { Empty, EmptyContent, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from '@/components/ui/empty';
import { Inbox, SearchX, type LucideIcon } from 'lucide-react';
import { type ReactNode } from 'react';

interface Props {
    title: string;
    description?: string;
    icon?: LucideIcon;
    /** Next action when the list is genuinely empty. */
    action?: ReactNode;
    /** Set when filters hide everything: offers "Clear filters" instead of the action. */
    onClearFilters?: () => void;
    /** Button text for onClearFilters. Defaults to "Clear filters". */
    clearLabel?: string;
}

/** Empty is not an error: neutral colours only. */
export function EmptyState({ title, description, icon, action, onClearFilters, clearLabel = 'Clear filters' }: Props) {
    const Icon = icon ?? (onClearFilters ? SearchX : Inbox);
    return (
        <Empty className="border border-dashed">
            <EmptyHeader>
                <EmptyMedia variant="icon">
                    <Icon aria-hidden />
                </EmptyMedia>
                <EmptyTitle>{title}</EmptyTitle>
                {description && <EmptyDescription>{description}</EmptyDescription>}
            </EmptyHeader>
            {(onClearFilters || action) && (
                <EmptyContent>
                    {onClearFilters ? (
                        <Button variant="outline" onClick={onClearFilters}>
                            {clearLabel}
                        </Button>
                    ) : (
                        action
                    )}
                </EmptyContent>
            )}
        </Empty>
    );
}
