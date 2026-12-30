import { ConfirmDialog } from '@/components/confirm-dialog';
import HeadingSmall from '@/components/heading-small';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { Laptop, LogOut } from 'lucide-react';
import { useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Sessions', href: '/settings/sessions' }];

interface Session {
    device: string;
    last_active: string;
    current: boolean;
}

/** Your own browser sessions: a device label and the last activity. Nothing else about a session is sent to the page. */
export default function Sessions({ supported, sessions }: { supported: boolean; sessions: Session[] }) {
    const [open, setOpen] = useState(false);
    const others = sessions.filter((s) => !s.current).length;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Sessions" />
            <SettingsLayout>
                <div className="space-y-6">
                    <HeadingSmall title="Sessions" description="The devices where you are signed in." />
                    {!supported ? (
                        <p className="text-muted-foreground text-sm">Sessions cannot be listed on this system.</p>
                    ) : (
                        <>
                            <ul className="divide-y rounded-xl border" aria-label="Your sessions">
                                {sessions.map((s, i) => (
                                    <li key={i} className="flex min-h-14 items-center gap-3 p-3">
                                        <Laptop aria-hidden className="text-muted-foreground size-5 shrink-0" />
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate text-sm font-medium">
                                                {s.device}
                                                {s.current && <span className="text-muted-foreground font-normal"> (this device)</span>}
                                            </p>
                                            <p className="text-muted-foreground text-xs">Last active {s.last_active}</p>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                            <Button variant="outline" disabled={others === 0} onClick={() => setOpen(true)} className="max-md:min-h-11">
                                <LogOut aria-hidden /> Sign out other devices
                            </Button>
                            <ConfirmDialog
                                open={open}
                                onOpenChange={setOpen}
                                title="Sign out your other devices?"
                                description="You stay signed in here. Every other device will have to sign in again."
                                confirmLabel="Sign out other devices"
                                cancelLabel="Keep them signed in"
                                destructive
                                onConfirm={() =>
                                    new Promise<void>((resolve) =>
                                        router.delete('/settings/sessions', { preserveScroll: true, onFinish: () => resolve() }),
                                    )
                                }
                            />
                        </>
                    )}
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
