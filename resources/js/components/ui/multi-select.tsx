import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/components/ui/command';
import { filterOptions, toggleGroup, toggleId, type Option } from '@/lib/multi-select';
import { cn } from '@/lib/utils';
import { ChevronsUpDown, X } from 'lucide-react';
import { useEffect, useId, useMemo, useRef, useState } from 'react';

export interface MultiSelectOption extends Option {
    /** Options with the same group are listed under one heading with a "Select all" row. */
    group?: string;
    /** A locked option is already taken, shown ticked and cannot be changed here. */
    locked?: boolean;
    note?: string;
}

interface Props {
    id?: string;
    label: string;
    options: MultiSelectOption[];
    value: number[];
    onChange: (ids: number[]) => void;
    placeholder?: string;
    searchPlaceholder?: string;
    emptyText?: string;
    disabled?: boolean;
    invalid?: boolean;
}

/**
 * Pick several options from a searchable list. The list opens in the page flow (not as a floating layer), so it works inside pop-up
 * forms and on phones, and it stays open while you tick. Each pick shows as a chip you can remove, and groups get a Select all row.
 * Built from the Command, Checkbox, Badge and Button components already in the project.
 */
export function MultiSelect({
    id,
    label,
    options,
    value,
    onChange,
    placeholder = 'Select',
    searchPlaceholder = 'Search',
    emptyText = 'Nothing found.',
    disabled,
    invalid,
}: Props) {
    const autoId = useId();
    const panelId = `${autoId}-panel`;
    const triggerId = id ?? autoId;
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const searchRef = useRef<HTMLInputElement>(null);

    // Typing right after opening filters the list.
    useEffect(() => {
        if (open) {
            searchRef.current?.focus();
        }
    }, [open]);

    const visible = useMemo(() => filterOptions(options, query), [options, query]);
    const groups = useMemo(() => {
        const map = new Map<string, MultiSelectOption[]>();
        for (const option of visible) {
            const key = option.group ?? '';
            map.set(key, [...(map.get(key) ?? []), option]);
        }

        return [...map.entries()];
    }, [visible]);

    const picked = options.filter((o) => value.includes(o.id) || o.locked);

    function toggle(option: MultiSelectOption) {
        if (option.locked) {
            return;
        }
        onChange(toggleId(value, option.id));
    }

    return (
        <div className="space-y-2">
            <Button
                id={triggerId}
                type="button"
                variant="outline"
                role="combobox"
                aria-expanded={open}
                aria-controls={panelId}
                aria-invalid={invalid || undefined}
                aria-label={`${label}: ${picked.length === 0 ? 'none chosen' : `${picked.length} chosen`}`}
                disabled={disabled}
                onClick={() => {
                    setOpen((current) => !current);
                    setQuery('');
                }}
                className={cn('w-full justify-between font-normal max-md:h-11', picked.length === 0 && 'text-muted-foreground')}
            >
                <span className="truncate">{picked.length === 0 ? placeholder : `${picked.length} chosen`}</span>
                <ChevronsUpDown aria-hidden className="size-4 shrink-0 opacity-50" />
            </Button>

            {open && (
                <div id={panelId} className="bg-popover overflow-hidden rounded-md border">
                    <Command shouldFilter={false}>
                        <CommandInput ref={searchRef} value={query} onValueChange={setQuery} placeholder={searchPlaceholder} aria-label={`Search ${label}`} />
                        <CommandList aria-multiselectable="true" aria-label={label} className="max-h-64">
                            <CommandEmpty>{emptyText}</CommandEmpty>
                            {groups.map(([heading, items]) => {
                                const selectable = items.filter((o) => !o.locked).map((o) => o.id);
                                const allIn = selectable.length > 0 && selectable.every((x) => value.includes(x));

                                return (
                                    <CommandGroup key={heading || 'all'} heading={heading || undefined}>
                                        {selectable.length > 1 && (
                                            <CommandItem
                                                value={`select-all-${heading}`}
                                                onSelect={() => onChange(toggleGroup(value, selectable))}
                                                className="min-h-9 font-medium max-md:min-h-11"
                                            >
                                                <Checkbox checked={allIn} tabIndex={-1} aria-hidden className="mr-2" />
                                                {allIn ? 'Clear all' : 'Select all'}
                                                {query.trim() !== '' ? ' shown' : heading ? ` in ${heading}` : ''}
                                            </CommandItem>
                                        )}
                                        {items.map((option) => {
                                            const checked = value.includes(option.id) || !!option.locked;

                                            return (
                                                <CommandItem
                                                    key={option.id}
                                                    value={`option-${option.id}`}
                                                    disabled={option.locked}
                                                    onSelect={() => toggle(option)}
                                                    aria-selected={checked}
                                                    className="min-h-9 max-md:min-h-11"
                                                >
                                                    <Checkbox checked={checked} disabled={option.locked} tabIndex={-1} aria-hidden className="mr-2" />
                                                    <span className="truncate">{option.label}</span>
                                                    {(option.note || option.locked) && (
                                                        <span className="text-muted-foreground ml-auto pl-2 text-xs">{option.note ?? 'Already taken'}</span>
                                                    )}
                                                </CommandItem>
                                            );
                                        })}
                                    </CommandGroup>
                                );
                            })}
                        </CommandList>
                    </Command>
                    <div className="flex items-center justify-between border-t px-3 py-2 text-xs">
                        <span className="text-muted-foreground">{picked.length} chosen</span>
                        <Button type="button" size="sm" variant="ghost" className="h-8 px-2" onClick={() => setOpen(false)}>
                            Done
                        </Button>
                    </div>
                </div>
            )}

            {picked.length > 0 && (
                <ul className="flex flex-wrap gap-1.5" aria-label={`${label} chosen`}>
                    {picked.map((option) => (
                        <li key={option.id}>
                            <Badge variant="secondary" className="gap-1 py-1 pr-1 font-medium">
                                {option.label}
                                {option.locked ? (
                                    <span className="text-muted-foreground pr-1 text-[11px] font-normal">already taken</span>
                                ) : (
                                    <button
                                        type="button"
                                        aria-label={`Remove ${option.label}`}
                                        onClick={() => toggle(option)}
                                        className="hover:bg-foreground/10 focus-visible:ring-ring flex size-5 items-center justify-center rounded-full focus-visible:ring-2 focus-visible:outline-hidden"
                                    >
                                        <X aria-hidden className="size-3" />
                                    </button>
                                )}
                            </Badge>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
