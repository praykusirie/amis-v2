import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataTable, type Column } from '@/components/data-table/data-table';
import { RowActions } from '@/components/data-table/row-actions';
import { CheckField } from '@/components/form/check-field';
import { FormActions, GoBackContext } from '@/components/form/form-actions';
import { FormField } from '@/components/form/form-field';
import { SelectField } from '@/components/form/select-field';
import { TextField } from '@/components/form/text-field';
import { PersonCell } from '@/components/person-cell';
import { StatusPill } from '@/components/status-pill';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Textarea } from '@/components/ui/textarea';
import { type Guardian, type GuardianMatch, type Student } from '@/types';
import { router, useForm, usePage } from '@inertiajs/react';
import { UserPlus } from 'lucide-react';
import { useState } from 'react';

type Channel = 'sms' | 'whatsapp' | 'email';
const CHANNELS = [
    { value: 'sms', label: 'SMS' },
    { value: 'whatsapp', label: 'WhatsApp' },
    { value: 'email', label: 'Email' },
];

interface Props {
    student: Student;
    canManageGuardians: boolean;
    guardianMatch?: GuardianMatch | null;
    /** Called after a write: its redirect drops ?tab, so the page puts this tab back. */
    onSaved: () => void;
}

export function GuardiansTab({ student, canManageGuardians, guardianMatch, onSaved }: Props) {
    const { errors: pageErrors } = usePage().props as { errors: Record<string, string | undefined> };
    const [open, setOpen] = useState(!!guardianMatch);
    const [discard, setDiscard] = useState(false);
    const [unlinking, setUnlinking] = useState<Guardian | null>(null);
    const [unlinkOpen, setUnlinkOpen] = useState(false);

    const form = useForm({
        full_name: '',
        phone: '',
        whatsapp: '',
        email: '',
        preferred_channel: 'sms' as Channel,
        relation: 'Parent/Guardian',
        is_primary: false,
        receive_reports: true,
        address: '',
        occupation: '',
        notes: '',
        student_id: student.id,
        confirm_match_id: null as number | null,
    });
    const errors = form.errors as Record<string, string | undefined>;
    const name = `${student.first_name} ${student.last_name}`;

    function done() {
        close();
        onSaved();
    }

    function close() {
        setOpen(false);
        // The match is flashed once; drop it so the next "Add a guardian" opens the empty form.
        if (guardianMatch)
            router.replace({ preserveState: true, preserveScroll: true, props: (cur) => ({ ...cur, guardianMatch: null, errors: {} }) });
        form.reset();
        form.clearErrors();
    }

    function requestClose() {
        if (form.isDirty) setDiscard(true);
        else close();
    }

    function submit(e: React.FormEvent) {
        e.preventDefault();
        form.post('/guardians', { preserveState: true, preserveScroll: true, onSuccess: done });
    }

    function linkInstead() {
        router.post(
            `/students/${student.id}/guardians`,
            {
                guardian_id: guardianMatch!.id,
                relation: form.data.relation,
                is_primary: form.data.is_primary,
                receive_reports: form.data.receive_reports,
            },
            { preserveScroll: true, onSuccess: done },
        );
    }

    function createAnyway() {
        router.post(
            '/guardians',
            { ...form.data, confirm_match_id: guardianMatch!.id },
            { preserveState: true, preserveScroll: true, onSuccess: done },
        );
    }

    const columns: Column<Guardian>[] = [
        {
            id: 'name',
            header: 'Name',
            cell: (g) => <PersonCell name={g.full_name} />,
        },
        { id: 'relation', header: 'Relation', cell: (g) => g.pivot?.relation ?? '—' },
        { id: 'phone', header: 'Phone', cell: (g) => g.phone ?? '—' },
        { id: 'email', header: 'Email', cell: (g) => g.email ?? '—' },
        { id: 'primary', header: 'Primary', cell: (g) => (g.pivot?.is_primary ? <StatusPill variant="success">Primary</StatusPill> : '—') },
    ];

    const addButton = canManageGuardians && (
        <Button variant="outline" onClick={() => setOpen(true)} className="max-md:h-11">
            <UserPlus aria-hidden /> Add a guardian
        </Button>
    );

    return (
        <section aria-label="Guardians" className="space-y-4">
            {student.guardians && student.guardians.length > 0 && addButton && <div className="flex justify-end">{addButton}</div>}

            <DataTable
                caption="Guardians"
                columns={columns}
                rows={student.guardians ?? []}
                getRowKey={(g) => g.id}
                actions={
                    canManageGuardians
                        ? (g) => (
                              <RowActions
                                  label={g.full_name}
                                  actions={[
                                      { label: 'Edit', href: `/guardians/${g.id}/edit` },
                                      {
                                          label: 'Unlink',
                                          destructive: true,
                                          onSelect: () => {
                                              setUnlinking(g);
                                              setUnlinkOpen(true);
                                          },
                                      },
                                  ]}
                              />
                          )
                        : undefined
                }
                mobileCard={(g) => (
                    <div className="space-y-1 text-sm">
                        <div className="flex items-start justify-between gap-2">
                            <PersonCell name={g.full_name} secondary={g.pivot?.relation} />
                            {g.pivot?.is_primary && <StatusPill variant="success">Primary</StatusPill>}
                        </div>
                        <p>{g.phone ?? '—'}</p>
                        {g.email && <p className="text-muted-foreground break-all">{g.email}</p>}
                    </div>
                )}
                empty={{
                    title: 'No guardians linked',
                    description: canManageGuardians ? 'Add a parent or guardian so reports and messages reach them.' : 'None yet.',
                    action: addButton || undefined,
                }}
            />

            <Sheet open={open} onOpenChange={(o) => (o ? setOpen(true) : requestClose())}>
                <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
                    <GoBackContext.Provider value={requestClose}>
                        <SheetHeader>
                            <SheetTitle>{guardianMatch ? 'Guardian already exists' : `Add a guardian for ${name}`}</SheetTitle>
                            <SheetDescription>
                                {guardianMatch
                                    ? 'Link the existing record, or create a new one anyway.'
                                    : 'We check for an existing record before saving.'}
                            </SheetDescription>
                        </SheetHeader>

                        {guardianMatch ? (
                            <div className="space-y-4 px-4 pb-4">
                                <Alert>
                                    <AlertTitle>A guardian named {guardianMatch.name} is already in the system</AlertTitle>
                                    <AlertDescription>Contact on file: {guardianMatch.masked_phone ?? guardianMatch.masked_email}</AlertDescription>
                                </Alert>
                                {guardianMatch.can_sign_in && (
                                    <Alert>
                                        <AlertTitle>This parent can already sign in</AlertTitle>
                                        <AlertDescription>
                                            They will see this child in the parent portal at once if you link this record.
                                        </AlertDescription>
                                    </Alert>
                                )}
                                <TextField
                                    id="link_relation"
                                    label="Relation"
                                    value={form.data.relation}
                                    onChange={(v) => form.setData('relation', v)}
                                />
                                <CheckField
                                    id="link_primary"
                                    label="Primary contact"
                                    checked={form.data.is_primary}
                                    onChange={(c) => form.setData('is_primary', c)}
                                />
                                <CheckField
                                    id="link_reports"
                                    label="Receives reports"
                                    checked={form.data.receive_reports}
                                    onChange={(c) => form.setData('receive_reports', c)}
                                />
                                <div className="flex flex-wrap gap-2">
                                    <Button type="button" onClick={linkInstead} className="max-md:h-11">
                                        Link this guardian instead
                                    </Button>
                                    <Button type="button" variant="outline" onClick={createAnyway} disabled={form.processing} className="max-md:h-11">
                                        Create new anyway
                                    </Button>
                                </div>
                            </div>
                        ) : (
                            <form onSubmit={submit} noValidate className="space-y-4 px-4 pb-4">
                                {pageErrors.match && (
                                    <p role="alert" className="text-destructive text-sm">
                                        {pageErrors.match}
                                    </p>
                                )}
                                <TextField
                                    id="full_name"
                                    label="Full name"
                                    required
                                    value={form.data.full_name}
                                    onChange={(v) => form.setData('full_name', v)}
                                    error={errors.full_name}
                                />
                                <TextField
                                    id="relation"
                                    label="Relation"
                                    required
                                    placeholder="Mother / Father / Guardian"
                                    value={form.data.relation}
                                    onChange={(v) => form.setData('relation', v)}
                                    error={errors.relation}
                                />
                                <TextField
                                    id="phone"
                                    label="Phone"
                                    type="tel"
                                    inputMode="tel"
                                    value={form.data.phone}
                                    onChange={(v) => form.setData('phone', v)}
                                    error={errors.phone}
                                />
                                <TextField
                                    id="whatsapp"
                                    label="WhatsApp"
                                    type="tel"
                                    inputMode="tel"
                                    value={form.data.whatsapp}
                                    onChange={(v) => form.setData('whatsapp', v)}
                                    error={errors.whatsapp}
                                />
                                <TextField
                                    id="email"
                                    label="Email"
                                    type="email"
                                    inputMode="email"
                                    value={form.data.email}
                                    onChange={(v) => form.setData('email', v)}
                                    error={errors.email}
                                />
                                <SelectField
                                    id="preferred_channel"
                                    label="Preferred channel"
                                    required
                                    value={form.data.preferred_channel}
                                    onChange={(v) => form.setData('preferred_channel', v as Channel)}
                                    options={CHANNELS}
                                    placeholder="Choose a channel"
                                    error={errors.preferred_channel}
                                />
                                <TextField
                                    id="occupation"
                                    label="Occupation"
                                    value={form.data.occupation}
                                    onChange={(v) => form.setData('occupation', v)}
                                    error={errors.occupation}
                                />
                                <TextField
                                    id="address"
                                    label="Address"
                                    value={form.data.address}
                                    onChange={(v) => form.setData('address', v)}
                                    error={errors.address}
                                />
                                <FormField id="notes" label="Notes" error={errors.notes}>
                                    <Textarea
                                        rows={2}
                                        value={form.data.notes}
                                        onChange={(e: React.ChangeEvent<HTMLTextAreaElement>) => form.setData('notes', e.target.value)}
                                    />
                                </FormField>
                                <CheckField
                                    id="is_primary"
                                    label="Primary contact"
                                    checked={form.data.is_primary}
                                    onChange={(c) => form.setData('is_primary', c)}
                                />
                                <CheckField
                                    id="receive_reports"
                                    label="Receives reports"
                                    checked={form.data.receive_reports}
                                    onChange={(c) => form.setData('receive_reports', c)}
                                />
                                <FormActions sticky processing={form.processing} submitLabel="Save guardian" processingLabel="Saving…" />
                            </form>
                        )}
                    </GoBackContext.Provider>
                </SheetContent>
            </Sheet>

            <ConfirmDialog
                open={discard}
                onOpenChange={setDiscard}
                title="Discard this guardian?"
                description="What you typed will be lost."
                confirmLabel="Discard"
                cancelLabel="Keep editing"
                destructive
                onConfirm={close}
            />

            <ConfirmDialog
                open={unlinkOpen}
                onOpenChange={setUnlinkOpen}
                title={`Unlink ${unlinking?.full_name ?? 'guardian'} from ${name}?`}
                description={`${unlinking?.full_name ?? 'This guardian'} will stop receiving reports and messages for ${student.first_name}. Their record is kept and can be linked again.`}
                confirmLabel="Unlink guardian"
                cancelLabel="Keep linked"
                destructive
                onConfirm={() =>
                    new Promise<void>((resolve) =>
                        router.delete(`/students/${student.id}/guardians/${unlinking!.id}`, {
                            preserveScroll: true,
                            onSuccess: onSaved,
                            onFinish: () => resolve(),
                        }),
                    )
                }
            />
        </section>
    );
}
