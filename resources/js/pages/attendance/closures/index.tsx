import { ConfirmDialog } from '@/components/confirm-dialog';
import { EmptyState } from '@/components/empty-state';
import { TextField } from '@/components/form/text-field';
import { InlineSpinner } from '@/components/inline-spinner';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/dates';
import { type BreadcrumbItem } from '@/types';
import { type ClosureRow } from '@/types/attendance';
import { Head, router, useForm } from '@inertiajs/react';
import { CalendarOff, Trash2 } from 'lucide-react';
import { useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'School closures', href: '/attendance/closures' }];

export default function ClosuresIndex({ closures, can_manage }: { closures: ClosureRow[]; can_manage: boolean }) {
    const form = useForm({ start_date: '', end_date: '', reason: '' });
    const [removing, setRemoving] = useState<ClosureRow | null>(null);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="School closures" />
            <div className="p-4 md:p-6">
                <PageHeader
                    title="School closures"
                    description="Days with no school, such as public holidays. Saturdays and Sundays are never school days, so they need no entry."
                />

                {can_manage && (
                    <Card className="mb-6 max-w-2xl">
                        <CardHeader>
                            <CardTitle>Add a closure</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <form
                                className="grid gap-4 sm:grid-cols-2"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    form.post('/attendance/closures', { preserveScroll: true, onSuccess: () => form.reset() });
                                }}
                            >
                                <TextField
                                    id="start_date"
                                    label="First day"
                                    type="date"
                                    required
                                    value={form.data.start_date}
                                    error={form.errors.start_date}
                                    onChange={(v) => form.setData('start_date', v)}
                                />
                                <TextField
                                    id="end_date"
                                    label="Last day"
                                    type="date"
                                    required
                                    value={form.data.end_date}
                                    error={form.errors.end_date}
                                    onChange={(v) => form.setData('end_date', v)}
                                />
                                <div className="sm:col-span-2">
                                    <TextField
                                        id="reason"
                                        label="Reason"
                                        required
                                        maxLength={255}
                                        value={form.data.reason}
                                        error={form.errors.reason}
                                        onChange={(v) => form.setData('reason', v)}
                                    />
                                </div>
                                <Button type="submit" className="max-md:h-11 sm:w-fit" disabled={form.processing}>
                                    {form.processing ? <InlineSpinner label="Adding…" /> : 'Add closure'}
                                </Button>
                            </form>
                        </CardContent>
                    </Card>
                )}

                {closures.length === 0 ? (
                    <EmptyState
                        icon={CalendarOff}
                        title="No closures yet"
                        description="Add the public holidays and other days the school is shut, so they are not counted as missed registers."
                    />
                ) : (
                    <ul className="bg-card divide-y rounded-xl border" aria-label="School closures">
                        {closures.map((c) => (
                            <li key={c.id} className="flex items-center justify-between gap-3 p-3">
                                <div>
                                    <p className="font-medium">{c.reason}</p>
                                    <p className="text-muted-foreground text-sm">
                                        {c.start_date === c.end_date
                                            ? formatDate(c.start_date)
                                            : `${formatDate(c.start_date)} to ${formatDate(c.end_date)}`}
                                    </p>
                                </div>
                                {can_manage && (
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        className="size-11"
                                        aria-label={`Remove ${c.reason}`}
                                        onClick={() => setRemoving(c)}
                                    >
                                        <Trash2 className="size-4" aria-hidden />
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
            <ConfirmDialog
                open={removing !== null}
                onOpenChange={(o) => !o && setRemoving(null)}
                title={`Remove “${removing?.reason ?? ''}”?`}
                description="Those days count as school days again. Registers already saved are not changed."
                confirmLabel="Remove"
                cancelLabel="Keep"
                destructive
                onConfirm={() =>
                    new Promise<void>((done) =>
                        router.delete(`/attendance/closures/${removing?.id}`, { preserveScroll: true, onFinish: () => done() }),
                    )
                }
            />
        </AppLayout>
    );
}
