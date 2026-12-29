import { PersonAvatar } from '@/components/person-avatar';
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/components/ui/command';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { canSearch, EMPTY_RESULTS, isSearchShortcut, totalHits, visibleGroups, type SearchResults } from '@/lib/global-search';
import { router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

async function fetchResults(query: string, signal: AbortSignal): Promise<SearchResults> {
    const response = await fetch(`${route('search.index')}?q=${encodeURIComponent(query)}`, {
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        signal,
    });
    if (!response.ok) {
        throw new Error('Search failed');
    }

    return (await response.json()) as SearchResults;
}

/** Top-bar search over students, staff and classes. The server decides what each person may see. */
export function GlobalSearch() {
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<SearchResults>(EMPTY_RESULTS);
    const [state, setState] = useState<'idle' | 'loading' | 'error'>('idle');
    const latest = useRef<AbortController | null>(null);

    useEffect(() => {
        const onKey = (event: KeyboardEvent) => {
            if (isSearchShortcut({ key: event.key, metaKey: event.metaKey, ctrlKey: event.ctrlKey, target: event.target as HTMLElement | null })) {
                event.preventDefault();
                setOpen(true);
            }
        };
        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, []);

    useEffect(() => {
        latest.current?.abort();
        if (!canSearch(query)) {
            setResults(EMPTY_RESULTS);
            setState('idle');

            return;
        }
        const controller = new AbortController();
        latest.current = controller;
        setState('loading');
        const timer = window.setTimeout(() => {
            fetchResults(query.trim(), controller.signal)
                .then((data) => {
                    setResults(data);
                    setState('idle');
                })
                .catch((error: unknown) => {
                    if (!(error instanceof DOMException && error.name === 'AbortError')) {
                        setState('error');
                    }
                });
        }, 250);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [query]);

    const close = (next: boolean) => {
        setOpen(next);
        if (!next) {
            setQuery('');
        }
    };

    const go = (href: string) => {
        close(false);
        router.visit(href);
    };

    const groups = visibleGroups(results);
    const searched = canSearch(query);

    return (
        <>
            <button
                type="button"
                onClick={() => setOpen(true)}
                className="text-muted-foreground hover:bg-muted focus-visible:ring-ring/50 inline-flex h-9 items-center gap-2 rounded-md border px-3 text-sm focus-visible:ring-2 focus-visible:outline-none"
                aria-label="Search students, staff and classes"
            >
                <Search className="size-4" aria-hidden />
                <span className="hidden sm:inline">Search</span>
                <kbd className="bg-muted hidden rounded border px-1.5 text-xs sm:inline">/</kbd>
            </button>
            <Dialog open={open} onOpenChange={close}>
                <DialogContent className="top-[20%] translate-y-0 gap-0 overflow-hidden p-0">
                    <DialogTitle className="sr-only">Search</DialogTitle>
                    <DialogDescription className="sr-only">Find a student, a staff member or a class.</DialogDescription>
                    <Command shouldFilter={false} loop>
                        <CommandInput value={query} onValueChange={setQuery} placeholder="Search students, staff and classes" />
                        <CommandList>
                            {!searched && (
                                <p className="text-muted-foreground px-4 py-6 text-center text-sm">
                                    Type at least 2 letters. Names, admission numbers and classes work.
                                </p>
                            )}
                            {searched && state === 'loading' && totalHits(results) === 0 && (
                                <p className="text-muted-foreground px-4 py-6 text-center text-sm">Searching…</p>
                            )}
                            {searched && state === 'error' && (
                                <p className="px-4 py-6 text-center text-sm text-red-700">The search could not run. Try again.</p>
                            )}
                            {searched && state === 'idle' && <CommandEmpty>Nothing found. Check the spelling or try fewer letters.</CommandEmpty>}
                            {groups.map((group) => (
                                <CommandGroup key={group.key} heading={group.label}>
                                    {group.hits.map((hit) => (
                                        <CommandItem key={`${group.key}-${hit.id}`} value={`${group.key}-${hit.id}`} onSelect={() => go(hit.href)}>
                                            {(group.key === 'students' || group.key === 'staff') && (
                                                <PersonAvatar
                                                    name={hit.name}
                                                    size="sm"
                                                    photo={{ kind: group.key === 'students' ? 'student' : 'staff', id: hit.id, has: !!hit.has_photo }}
                                                />
                                            )}
                                            <div className="flex min-w-0 flex-col">
                                                <span className="truncate font-medium">{hit.name}</span>
                                                <span className="text-muted-foreground truncate text-xs">{hit.detail}</span>
                                            </div>
                                        </CommandItem>
                                    ))}
                                </CommandGroup>
                            ))}
                        </CommandList>
                    </Command>
                </DialogContent>
            </Dialog>
        </>
    );
}
