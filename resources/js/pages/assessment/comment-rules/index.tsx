import { EmptyState } from '@/components/empty-state';
import { FormField } from '@/components/form/form-field';
import { InlineSpinner } from '@/components/inline-spinner';
import { PageHeader } from '@/components/page-header';
import { StatusPill } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { type CommentRuleGrade, type CommentRuleScale } from '@/types/assessment';
import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';

interface Props {
    scales: CommentRuleScale[];
    tokens: string[];
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Comment rules', href: '/assessment/comment-rules' }];

const MAX = 500;

function RuleDialog({ scale, grade, tokens, onClose }: { scale: CommentRuleScale; grade: CommentRuleGrade; tokens: string[]; onClose: () => void }) {
    const form = useForm({
        grade_scale_id: scale.id,
        grade_label: grade.label,
        template_text: grade.rule?.template_text ?? '',
        is_active: grade.rule?.is_active ?? true,
    });
    const placeholders = tokens.map((t) => `{${t}}`).join(', ');

    function submit(e: React.FormEvent) {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };
        if (grade.rule) {
            form.transform((d) => ({ template_text: d.template_text, is_active: d.is_active }));
            form.put(`/assessment/comment-rules/${grade.rule.id}`, options);
        } else {
            form.post('/assessment/comment-rules', options);
        }
    }

    return (
        <Dialog open onOpenChange={(open) => !open && !form.processing && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {grade.rule ? 'Edit' : 'Add'} the comment for grade {grade.label}
                    </DialogTitle>
                    <DialogDescription>
                        {scale.name}, version {scale.version}. This sentence is suggested to teachers for pupils with this grade. Use {placeholders}.
                        Do not use &lt; or &gt;.
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-4">
                    <FormField
                        id="template_text"
                        label="Comment"
                        required
                        helper={`${form.data.template_text.length} of ${MAX} characters`}
                        error={form.errors.template_text ?? form.errors.grade_label}
                    >
                        <Textarea rows={4} value={form.data.template_text} onChange={(e) => form.setData('template_text', e.target.value)} />
                    </FormField>
                    {grade.rule && (
                        <div className="flex min-h-11 items-center gap-3">
                            <Switch id="is_active" checked={form.data.is_active} onCheckedChange={(v) => form.setData('is_active', v)} />
                            <label htmlFor="is_active" className="text-sm">
                                Suggest this comment
                            </label>
                        </div>
                    )}
                    <DialogFooter className="gap-2 max-md:flex-col-reverse">
                        <Button type="button" variant="outline" className="max-md:h-11" onClick={onClose} disabled={form.processing}>
                            Cancel
                        </Button>
                        <Button type="submit" className="max-md:h-11" disabled={form.processing}>
                            {form.processing ? <InlineSpinner label="Saving…" /> : 'Save comment'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function CommentRulesIndex({ scales, tokens }: Props) {
    const [editing, setEditing] = useState<{ scale: CommentRuleScale; grade: CommentRuleGrade } | null>(null);

    function toggle(grade: CommentRuleGrade) {
        if (grade.rule) {
            router.put(
                `/assessment/comment-rules/${grade.rule.id}`,
                { template_text: grade.rule.template_text, is_active: !grade.rule.is_active },
                { preserveScroll: true },
            );
        }
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Comment rules" />
            <div className="space-y-4 px-4 py-6 sm:px-6">
                <PageHeader
                    title="Comment rules"
                    description="One sentence for each grade. Teachers can ask for it as a suggestion, then change it. A rule is switched off, never deleted."
                />
                {scales.length === 0 ? (
                    <EmptyState
                        title="No grade scales yet"
                        description="Rules belong to a grade scale. Ask an administrator to add one under Grade scales."
                    />
                ) : (
                    scales.map((scale) => (
                        <Card key={scale.id}>
                            <CardHeader>
                                <CardTitle>
                                    {scale.name}, version {scale.version}
                                </CardTitle>
                                <CardDescription>{scale.section}</CardDescription>
                            </CardHeader>
                            <CardContent>
                                <ul className="divide-y" aria-label={`Comment rules for ${scale.name}`}>
                                    {scale.grades.map((g) => (
                                        <li key={g.label} className="flex flex-col gap-2 py-3 md:flex-row md:items-center md:gap-4">
                                            <div className="md:w-40">
                                                <p className="font-medium">Grade {g.label}</p>
                                                {g.descriptor && <p className="text-muted-foreground text-xs">{g.descriptor}</p>}
                                            </div>
                                            <p className="flex-1 text-sm">
                                                {g.rule ? (
                                                    g.rule.template_text
                                                ) : (
                                                    <span className="text-muted-foreground">No comment for this grade yet.</span>
                                                )}
                                            </p>
                                            <div className="flex flex-wrap items-center gap-2">
                                                {g.rule && (
                                                    <StatusPill variant={g.rule.is_active ? 'active' : 'inactive'}>
                                                        {g.rule.is_active ? 'On' : 'Switched off'}
                                                    </StatusPill>
                                                )}
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    className="max-md:h-11"
                                                    onClick={() => setEditing({ scale, grade: g })}
                                                >
                                                    {g.rule ? 'Edit' : 'Add comment'}
                                                </Button>
                                                {g.rule && (
                                                    <Button size="sm" variant="ghost" className="max-md:h-11" onClick={() => toggle(g)}>
                                                        {g.rule.is_active ? 'Switch off' : 'Switch on'}
                                                    </Button>
                                                )}
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            </CardContent>
                        </Card>
                    ))
                )}
                {editing && <RuleDialog scale={editing.scale} grade={editing.grade} tokens={tokens} onClose={() => setEditing(null)} />}
            </div>
        </AppLayout>
    );
}
