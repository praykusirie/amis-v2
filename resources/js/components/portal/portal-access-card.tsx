import { ConfirmDialog } from '@/components/confirm-dialog';
import { StatusPill } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { type SharedData } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { Ban, Copy, KeyRound, Link2, Mail, Printer } from 'lucide-react';
import { useEffect, useState } from 'react';

export interface PortalAccess {
    state: 'none' | 'invited' | 'never' | 'active';
    last_login: string | null;
    can_invite: boolean;
    email_enabled: boolean;
    can_link_staff: boolean;
}

const STATE = {
    none: { variant: 'inactive', label: 'Not invited' },
    invited: { variant: 'pending', label: 'Invited' },
    never: { variant: 'warning', label: 'Account open, never signed in' },
    active: { variant: 'success', label: 'Account open' },
} as const;

/** Parent portal access for one guardian: the state and what the viewer may do. An activation code is shown once, in a dialog. */
export function PortalAccessCard({ guardianId, portal, error }: { guardianId: number; portal: PortalAccess; error?: string }) {
    const { flash } = usePage<SharedData>().props;
    const code = flash.portal_invite ?? null;
    const [shown, setShown] = useState<{ code: string; expires_at: string } | null>(null);
    const [confirm, setConfirm] = useState<'revoke' | 'staff' | null>(null);
    const [busy, setBusy] = useState(false);
    const visible = shown;

    // The server flashes the code for one response only; keep it on screen until the staff member is done.
    useEffect(() => {
        if (code) setShown(code);
    }, [code]);

    function post(channel: 'email' | 'code') {
        setBusy(true);
        router.post(`/guardians/${guardianId}/portal-invites`, { channel }, { preserveScroll: true, onFinish: () => setBusy(false) });
    }

    const { variant, label } = STATE[portal.state];
    const canInvite = portal.can_invite && (portal.state === 'none' || portal.state === 'invited');

    return (
        <div className="space-y-3">
            <div className="flex flex-wrap items-center gap-3">
                <StatusPill variant={variant}>{label}</StatusPill>
                {portal.last_login && <span className="text-muted-foreground text-sm">Last signed in {new Date(portal.last_login).toLocaleDateString()}</span>}
            </div>

            {error && (
                <p role="alert" className="text-destructive text-sm">
                    {error}
                </p>
            )}

            {portal.can_invite ? (
                <div className="flex flex-wrap gap-2">
                    {canInvite && (
                        <Button type="button" variant="outline" disabled={busy} onClick={() => post('code')}>
                            <KeyRound className="size-4" aria-hidden />
                            {portal.state === 'invited' ? 'New activation code' : 'Create activation code'}
                        </Button>
                    )}
                    {canInvite && portal.email_enabled && (
                        <Button type="button" variant="outline" disabled={busy} onClick={() => post('email')}>
                            <Mail className="size-4" aria-hidden />
                            Send invitation email
                        </Button>
                    )}
                    {portal.state === 'invited' && (
                        <Button type="button" variant="outline" onClick={() => setConfirm('revoke')}>
                            <Ban className="size-4" aria-hidden />
                            Cancel invitation
                        </Button>
                    )}
                    {portal.can_link_staff && (
                        <Button type="button" variant="outline" onClick={() => setConfirm('staff')}>
                            <Link2 className="size-4" aria-hidden />
                            Link to staff account
                        </Button>
                    )}
                </div>
            ) : (
                <p className="text-muted-foreground text-sm">You can see the state but not change it.</p>
            )}
            <p className="text-muted-foreground text-xs">
                Editing the phone number or email here never changes how someone signs in. A code works once and is shown only now.
            </p>

            <ConfirmDialog
                open={confirm === 'revoke'}
                onOpenChange={(o) => !o && setConfirm(null)}
                title="Cancel this invitation?"
                description="The code or link stops working at once. You can create a new one."
                confirmLabel="Cancel invitation"
                cancelLabel="Keep it"
                onConfirm={() => router.delete(`/guardians/${guardianId}/portal-invites`, { preserveScroll: true })}
            />
            <ConfirmDialog
                open={confirm === 'staff'}
                onOpenChange={(o) => !o && setConfirm(null)}
                title="Link to the staff account with this email?"
                description="This person keeps their staff sign-in and password and also gets the parent view of the pupils linked here. No new account is made."
                confirmLabel="Link accounts"
                cancelLabel="Do not link"
                onConfirm={() => router.post(`/guardians/${guardianId}/portal-link-staff`, {}, { preserveScroll: true })}
            />

            <Dialog
                open={visible !== null}
                onOpenChange={(o) => {
                    if (!o) setShown(null);
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Activation code</DialogTitle>
                        <DialogDescription>
                            Give this code to the parent. It is shown only once and works for one account opening until{' '}
                            {visible ? new Date(visible.expires_at).toLocaleString() : ''}. They enter it, with their phone number or email, at /portal/activate.
                        </DialogDescription>
                    </DialogHeader>
                    <p className="bg-muted rounded-xl border px-4 py-3 text-center font-mono text-2xl tracking-widest" aria-live="polite">
                        {visible?.code}
                    </p>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => visible && navigator.clipboard?.writeText(visible.code)}>
                            <Copy className="size-4" aria-hidden />
                            Copy
                        </Button>
                        <Button type="button" variant="outline" onClick={() => window.print()}>
                            <Printer className="size-4" aria-hidden />
                            Print
                        </Button>
                        <Button
                            type="button"
                            onClick={() => setShown(null)}
                        >
                            Done
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
