import { findPupils, type JumpPupil } from '@/lib/jump-to-pupil';
import { Search } from 'lucide-react';
import { useId, useState } from 'react';

interface Props {
    pupils: JumpPupil[];
    onPick: (pupilId: number) => void;
}

/**
 * Phones only: a search that stays under the top bar while a long list scrolls. Type a name or an admission number,
 * tap the pupil, and the page goes to their card. It changes nothing in the grid.
 */
export function JumpToPupil({ pupils, onPick }: Props) {
    const [query, setQuery] = useState('');
    const listId = useId();
    const found = findPupils(pupils, query);

    function pick(id: number) {
        setQuery('');
        onPick(id);
    }

    return (
        <div className="bg-background sticky top-16 z-20 -mx-4 px-4 pt-1 pb-2 md:hidden">
            <div className="bg-card focus-within:border-ring flex h-11 items-center gap-2 rounded-xl border px-3">
                <Search className="text-muted-foreground size-4 shrink-0" aria-hidden />
                <input
                    type="search"
                    value={query}
                    onChange={(e) => setQuery(e.target.value)}
                    placeholder="Jump to pupil"
                    aria-label="Jump to pupil"
                    aria-controls={listId}
                    autoComplete="off"
                    enterKeyHint="go"
                    onKeyDown={(e) => {
                        if (e.key === 'Enter' && found[0]) {
                            e.preventDefault();
                            pick(found[0].id);
                        }
                    }}
                    className="placeholder:text-muted-foreground min-w-0 flex-1 bg-transparent text-base outline-none"
                />
            </div>
            {query.trim() !== '' && (
                <ul
                    id={listId}
                    className="bg-card absolute inset-x-4 top-[3.25rem] z-30 max-h-64 overflow-auto rounded-xl border"
                    aria-label="Pupils found"
                >
                    {found.length === 0 ? (
                        <li className="text-muted-foreground px-3 py-3 text-sm">No pupil found</li>
                    ) : (
                        found.map((p) => (
                            <li key={p.id} className="border-b last:border-0">
                                <button
                                    type="button"
                                    onClick={() => pick(p.id)}
                                    className="focus-visible:bg-muted hover:bg-muted flex min-h-11 w-full flex-col justify-center px-3 py-2 text-left outline-none"
                                >
                                    <span className="text-sm font-medium">{p.name}</span>
                                    <span className="text-muted-foreground text-xs">{p.admission_number}</span>
                                </button>
                            </li>
                        ))
                    )}
                </ul>
            )}
        </div>
    );
}
