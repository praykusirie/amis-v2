import { EmptyState } from '@/components/empty-state';
import PortalLayout from '@/layouts/portal-layout';
import { type PortalChild, type PortalResultTerm, type PortalSwitcherChild } from '@/types/portal';
import { Head } from '@inertiajs/react';
import { GraduationCap } from 'lucide-react';

/** A child's results by term: subject, mark and grade. The school decides when a term shows (4d rule on the server). */
export default function PortalResults({
    child,
    switcher,
    terms,
}: {
    child: PortalChild;
    switcher: PortalSwitcherChild[];
    terms: PortalResultTerm[];
}) {
    return (
        <PortalLayout switcher={switcher} childId={child.id} tab="results">
            <Head title={`Results: ${child.name}`} />
            <h1 className="mb-4 text-2xl font-bold tracking-tight">Results</h1>
            {terms.length === 0 ? (
                <EmptyState icon={GraduationCap} title="No results yet" description="Results appear once the school publishes the report card." />
            ) : (
                <div className="space-y-4">
                    {terms.map((t) => (
                        <section key={t.id} className="bg-card rounded-xl border" aria-labelledby={`term-${t.id}`}>
                            <h2 id={`term-${t.id}`} className="border-b p-4 font-medium">
                                {t.label}
                            </h2>
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="text-muted-foreground text-left">
                                        <th scope="col" className="p-3 font-medium">
                                            Subject
                                        </th>
                                        <th scope="col" className="p-3 text-right font-medium">
                                            Mark
                                        </th>
                                        <th scope="col" className="p-3 text-right font-medium">
                                            Grade
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {t.rows.map((r) => (
                                        <tr key={r.subject}>
                                            <th scope="row" className="p-3 text-left font-normal">
                                                {r.subject}
                                            </th>
                                            <td className="p-3 text-right tabular-nums">{r.mark ?? '—'}</td>
                                            <td className="p-3 text-right">{r.grade ?? '—'}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </section>
                    ))}
                </div>
            )}
        </PortalLayout>
    );
}
