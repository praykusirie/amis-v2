import { Checkbox } from '@/components/ui/checkbox';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import { type GroupState } from '@/lib/permissions';
import { ChevronDown, Minus } from 'lucide-react';
import { type ReactNode } from 'react';

interface Props {
    id: string;
    title: string;
    /** "5 of 12" */
    count: string;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Omit to hide the select-all box (per-person view, where each row is its own action). */
    selectAll?: { state: GroupState; disabled: boolean; onChange: (on: boolean) => void };
    children: ReactNode;
}

/** A module's collapsible group: sticky header, count, optional select-all with an indeterminate state. */
export function PermissionGroup({ id, title, count, open, onOpenChange, selectAll, children }: Props) {
    const contentId = `${id}-content`;

    return (
        <Collapsible open={open} onOpenChange={onOpenChange} className="bg-card rounded-xl border">
            <div className="bg-muted/60 sticky top-16 z-[1] flex items-center rounded-t-lg border-b backdrop-blur">
                {selectAll && (
                    <label className="flex min-h-11 min-w-11 items-center justify-center">
                        <span className="relative inline-flex">
                            <Checkbox
                                aria-label={`Select all in ${title}`}
                                checked={selectAll.state === 'all' ? true : selectAll.state === 'some' ? 'indeterminate' : false}
                                disabled={selectAll.disabled}
                                onCheckedChange={(v) => selectAll.onChange(v === true)}
                                className="data-[state=indeterminate]:bg-primary data-[state=indeterminate]:text-primary-foreground data-[state=indeterminate]:[&_svg]:hidden"
                            />
                            {selectAll.state === 'some' && (
                                <Minus
                                    className="text-primary-foreground pointer-events-none absolute inset-0 m-auto size-3.5 stroke-[3]"
                                    aria-hidden
                                />
                            )}
                        </span>
                    </label>
                )}
                <CollapsibleTrigger
                    aria-controls={contentId}
                    aria-expanded={open}
                    className="focus-visible:ring-ring flex min-h-11 flex-1 items-center justify-between gap-2 px-3 text-left text-sm font-medium focus-visible:ring-2 focus-visible:outline-none"
                >
                    <span>
                        {title} <span className="text-muted-foreground font-normal">({count})</span>
                    </span>
                    <ChevronDown className={`size-4 transition-transform motion-reduce:transition-none ${open ? 'rotate-180' : ''}`} aria-hidden />
                </CollapsibleTrigger>
            </div>
            <CollapsibleContent id={contentId}>
                <ul className="divide-y">{children}</ul>
            </CollapsibleContent>
        </Collapsible>
    );
}
