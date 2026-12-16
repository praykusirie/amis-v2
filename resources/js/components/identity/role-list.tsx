import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { roleLabel } from '@/lib/roles';
import { cn } from '@/lib/utils';
import { type RoleColumn } from '@/types';
import { Lock } from 'lucide-react';
import { useState } from 'react';

interface Props {
    roles: RoleColumn[];
    selected: string;
    total: number;
    onSelect: (name: string) => void;
}

const countText = (r: RoleColumn, total: number) => `${r.permissions.length} of ${total} permissions`;

/** Master list: a searchable list from md up, a Select below. */
export function RoleList({ roles, selected, total, onSelect }: Props) {
    const [search, setSearch] = useState('');
    const term = search.trim().toLowerCase();
    const shown = roles.filter((r) => roleLabel(r.name).toLowerCase().includes(term));

    return (
        <>
            <div className="md:hidden">
                <Select value={selected} onValueChange={onSelect}>
                    <SelectTrigger className="min-h-11 w-full" aria-label="Role">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {roles.map((r) => (
                            <SelectItem key={r.name} value={r.name}>
                                {roleLabel(r.name)} ({r.permissions.length})
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </div>

            <nav aria-label="Roles" className="hidden space-y-2 md:block">
                <Input
                    aria-label="Search roles"
                    placeholder="Search roles…"
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                    className="min-h-11"
                />
                {shown.length === 0 ? (
                    <p className="text-muted-foreground px-1 text-sm">No role matches “{search}”.</p>
                ) : (
                    <ul className="space-y-1">
                        {shown.map((r) => (
                            <li key={r.name}>
                                <button
                                    type="button"
                                    aria-current={r.name === selected ? 'true' : undefined}
                                    onClick={() => onSelect(r.name)}
                                    className={cn(
                                        'focus-visible:ring-ring hover:bg-muted flex min-h-11 w-full items-center justify-between gap-2 rounded-md px-3 py-2 text-left text-sm focus-visible:ring-2 focus-visible:outline-none',
                                        r.name === selected && 'bg-accent text-accent-foreground font-medium',
                                    )}
                                >
                                    <span className="flex items-center gap-1.5">
                                        {roleLabel(r.name)}
                                        {!r.editable && (
                                            <>
                                                <Lock className="size-3.5" aria-hidden />
                                                <span className="sr-only">(read-only)</span>
                                            </>
                                        )}
                                    </span>
                                    <Badge variant="secondary" aria-label={countText(r, total)} title={countText(r, total)}>
                                        {r.permissions.length}/{total}
                                    </Badge>
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
            </nav>
        </>
    );
}
