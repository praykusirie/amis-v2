import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { copyFromRole, diffByModule, flattenCatalog } from '@/lib/permissions';
import { roleLabel } from '@/lib/roles';
import { type PermissionCatalog, type RoleColumn } from '@/types';
import { useMemo, useState } from 'react';

interface Props {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    targetName: string;
    sources: RoleColumn[];
    catalog: PermissionCatalog;
    draft: string[];
    isLocked: (key: string) => boolean;
    /** Receives the new draft. Nothing is saved until the user saves. */
    onApply: (next: string[]) => void;
}

export function CopyFromRoleDialog({ open, onOpenChange, targetName, sources, catalog, draft, isLocked, onApply }: Props) {
    const [from, setFrom] = useState('');
    const labels = useMemo(() => flattenCatalog(catalog), [catalog]);
    const source = sources.find((r) => r.name === from);
    const result = useMemo(
        () => (source ? copyFromRole(Object.keys(labels), source.permissions, draft, isLocked) : null),
        [source, labels, draft, isLocked],
    );
    const diff = result ? diffByModule(catalog, draft, result.next) : [];

    function close(o: boolean) {
        if (!o) setFrom('');
        onOpenChange(o);
    }

    return (
        <Dialog open={open} onOpenChange={close}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Copy permissions from…</DialogTitle>
                    <DialogDescription>
                        Loads another role's permissions into your draft for {targetName}. Nothing is saved until you choose Save changes.
                    </DialogDescription>
                </DialogHeader>

                <div className="space-y-2">
                    <Label htmlFor="copy-from">Copy from</Label>
                    <Select value={from} onValueChange={setFrom}>
                        <SelectTrigger id="copy-from" className="min-h-11 w-full">
                            <SelectValue placeholder="Choose a role" />
                        </SelectTrigger>
                        <SelectContent>
                            {sources.map((r) => (
                                <SelectItem key={r.name} value={r.name}>
                                    {roleLabel(r.name)}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                <div aria-live="polite" className="max-h-64 space-y-2 overflow-y-auto text-sm">
                    {!source && <p className="text-muted-foreground">Choose a role to preview what would change.</p>}
                    {source && diff.length === 0 && <p className="text-muted-foreground">Your draft already matches {roleLabel(source.name)}.</p>}
                    {diff.map((m) => (
                        <p key={m.module}>
                            <span className="text-muted-foreground">{m.module}: </span>
                            {m.added.length > 0 && <span>Adding: {m.added.join(', ')}. </span>}
                            {m.removed.length > 0 && <span>Removing: {m.removed.join(', ')}.</span>}
                        </p>
                    ))}
                    {result && result.skipped.length > 0 && (
                        <p className="text-muted-foreground">
                            Not copied, because {targetName} is not allowed to change {result.skipped.length === 1 ? 'this' : 'these'}:{' '}
                            {result.skipped.map((k) => labels[k]).join(', ')}.
                        </p>
                    )}
                </div>

                <DialogFooter>
                    <Button variant="outline" className="min-h-11" onClick={() => close(false)}>
                        Cancel
                    </Button>
                    <Button
                        className="min-h-11"
                        disabled={!result || diff.length === 0}
                        onClick={() => {
                            if (result) onApply(result.next);
                            close(false);
                        }}
                    >
                        Load into draft
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
