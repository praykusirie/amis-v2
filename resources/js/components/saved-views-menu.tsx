import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { router, useForm } from '@inertiajs/react';
import { Bookmark, Trash2 } from 'lucide-react';
import { useState } from 'react';

export interface SavedView {
    id: number;
    name: string;
    filters: Record<string, string>;
}

interface Props {
    /** Which list these views belong to, for example "students". */
    page: string;
    views: SavedView[];
    /** The filters on screen now (empty values left out). */
    current: Record<string, string>;
    /** Open the list with exactly these filters. */
    onApply: (filters: Record<string, string>) => void;
}

const sameFilters = (a: Record<string, string>, b: Record<string, string>) => {
    const keys = new Set([...Object.keys(a), ...Object.keys(b)]);
    return [...keys].every((k) => (a[k] ?? '') === (b[k] ?? ''));
};

/** "Views" button: apply a saved set of filters, save the current ones under a name, or delete a view. Private to the signed-in person. */
export function SavedViewsMenu({ page, views, current, onApply }: Props) {
    const [open, setOpen] = useState(false);
    const form = useForm<{ page: string; name: string; filters: Record<string, string> }>({ page, name: '', filters: current });
    const hasFilters = Object.keys(current).length > 0;
    const activeView = views.find((v) => sameFilters(v.filters, current));

    function save(e: React.FormEvent) {
        e.preventDefault();
        form.transform((d) => ({ ...d, filters: current }));
        form.post(route('saved-views.store'), { preserveScroll: true, preserveState: true, onSuccess: () => form.reset('name') });
    }

    function remove(view: SavedView) {
        router.delete(route('saved-views.destroy', view.id), { preserveScroll: true, preserveState: true });
    }

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger asChild>
                <Button variant="outline" className="max-md:h-11">
                    <Bookmark className="size-4" aria-hidden />
                    Views
                    {views.length > 0 && (
                        <span className="bg-muted text-foreground rounded-full px-1.5 text-xs tabular-nums" aria-label={`${views.length} saved`}>
                            {views.length}
                        </span>
                    )}
                </Button>
            </PopoverTrigger>
            <PopoverContent align="start" className="w-80 space-y-4 p-4">
                <div>
                    <p className="text-sm font-medium">Your saved views</p>
                    {views.length === 0 ? (
                        <p className="text-muted-foreground mt-1 text-sm">Nothing saved yet. Set the filters you use often, then save them below.</p>
                    ) : (
                        <ul className="mt-2 space-y-1">
                            {views.map((v) => (
                                <li key={v.id} className="flex items-center gap-1">
                                    <Button
                                        type="button"
                                        variant={activeView?.id === v.id ? 'secondary' : 'ghost'}
                                        className="min-h-11 flex-1 justify-start truncate"
                                        aria-current={activeView?.id === v.id ? 'true' : undefined}
                                        onClick={() => {
                                            onApply(v.filters);
                                            setOpen(false);
                                        }}
                                    >
                                        {v.name}
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        className="size-11 shrink-0"
                                        aria-label={`Delete view ${v.name}`}
                                        onClick={() => remove(v)}
                                    >
                                        <Trash2 className="size-4" aria-hidden />
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>

                <form onSubmit={save} className="space-y-2 border-t pt-3">
                    <Label htmlFor="saved-view-name">Save the current filters as</Label>
                    <div className="flex gap-2">
                        <Input
                            id="saved-view-name"
                            value={form.data.name}
                            maxLength={60}
                            placeholder="For example Year 3 active"
                            disabled={!hasFilters}
                            aria-invalid={!!form.errors.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                            className="max-md:h-11"
                        />
                        <Button
                            type="submit"
                            loading={form.processing}
                            disabled={!hasFilters || form.data.name.trim() === ''}
                            className="max-md:h-11"
                        >
                            Save
                        </Button>
                    </div>
                    {!hasFilters && <p className="text-muted-foreground text-sm">Choose a search or filter first.</p>}
                    <InputError message={form.errors.name} />
                </form>
            </PopoverContent>
        </Popover>
    );
}
