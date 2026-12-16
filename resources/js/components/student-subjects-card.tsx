import { EmptyState } from '@/components/empty-state';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Link } from '@inertiajs/react';
import { BookOpen } from 'lucide-react';

export interface SubjectsCard {
    mode: 'elected' | 'all';
    class: string | null;
    subjects: { id: number; subject: string | null; class: string | null; assigned_by: string | null; assigned_at: string | null }[];
    assign_url: string | null;
}

/** Read-only. Edits happen on the class page; this only links there for people allowed to. */
export function StudentSubjectsCard({ card }: { card: SubjectsCard }) {
    const link = card.assign_url && (
        <Button variant="outline" asChild className="max-md:h-11">
            <Link href={card.assign_url}>Add or remove subjects</Link>
        </Button>
    );

    return (
        <section className="mb-6" aria-labelledby="student-subjects-heading">
            <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                <h2 id="student-subjects-heading" className="font-medium">
                    Subjects this year
                </h2>
                {card.subjects.length > 0 && link}
            </div>

            {card.mode === 'all' ? (
                <p className="text-sm">Takes all subjects of the class{card.class ? ` (${card.class})` : ''}.</p>
            ) : card.subjects.length === 0 ? (
                <EmptyState
                    icon={BookOpen}
                    title="No subjects chosen yet"
                    description="Elective subjects for this year have not been recorded."
                    action={link || undefined}
                />
            ) : (
                <div className="overflow-x-auto rounded-lg border">
                    <Table>
                        <caption className="sr-only">Subjects this student takes this academic year</caption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Subject</TableHead>
                                <TableHead>Class</TableHead>
                                <TableHead>Assigned by</TableHead>
                                <TableHead>Date</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {card.subjects.map((s) => (
                                <TableRow key={s.id}>
                                    <TableCell className="font-medium">{s.subject ?? '—'}</TableCell>
                                    <TableCell>{s.class ?? '—'}</TableCell>
                                    <TableCell>{s.assigned_by ?? '—'}</TableCell>
                                    <TableCell>
                                        {s.assigned_at
                                            ? new Date(s.assigned_at).toLocaleDateString('en-GB', { timeZone: 'Africa/Dar_es_Salaam' })
                                            : '—'}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            )}
        </section>
    );
}
