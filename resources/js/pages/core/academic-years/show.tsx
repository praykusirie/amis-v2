import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type AcademicYear, type BreadcrumbItem, type LevelTerm, type Term } from '@/types';
import { Head, Link, router } from '@inertiajs/react';

interface Props {
    academicYear: AcademicYear & { terms: (Term & { level_terms: LevelTerm[] })[] };
}

function levelTermBadge(lt: LevelTerm) {
    if (lt.status === 'open') {
        return <Badge variant="default">Open</Badge>;
    }
    return <Badge variant="secondary">Closed</Badge>;
}

export default function AcademicYearShow({ academicYear }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Academic Years', href: '/academic-years' },
        { title: academicYear.year_label, href: `/academic-years/${academicYear.id}` },
    ];

    function setCurrent() {
        router.post(`/academic-years/${academicYear.id}/set-current`);
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={academicYear.year_label} />

            <div className="space-y-6 px-4 py-6 sm:px-6">
                <div className="flex items-center justify-between">
                    <div>
                        <h1 className="text-xl font-semibold">{academicYear.year_label}</h1>
                        <p className="text-muted-foreground text-sm">
                            {academicYear.start_date} — {academicYear.end_date}
                        </p>
                    </div>
                    <div className="flex gap-2">
                        {!academicYear.is_current && (
                            <Button variant="outline" onClick={setCurrent}>
                                Set as Current
                            </Button>
                        )}
                        {academicYear.is_current && <Badge variant="default">Current Year</Badge>}
                        <Button variant="outline" asChild>
                            <Link href={`/academic-years/${academicYear.id}/edit`}>Edit</Link>
                        </Button>
                    </div>
                </div>

                {academicYear.terms?.length === 0 ? (
                    <p className="text-muted-foreground text-sm">No terms have been added yet.</p>
                ) : (
                    academicYear.terms?.map((term) => (
                        <Card key={term.id}>
                            <CardHeader>
                                <CardTitle className="text-base">
                                    {term.name}
                                    <span className="text-muted-foreground ml-2 text-sm font-normal">
                                        {term.start_date} — {term.end_date}
                                    </span>
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Level</TableHead>
                                            <TableHead>Status</TableHead>
                                            <TableHead>Locked</TableHead>
                                            <TableHead>Results Released</TableHead>
                                            <TableHead>Edit Window</TableHead>
                                            <TableHead />
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {term.level_terms?.map((lt) => (
                                            <TableRow key={lt.id}>
                                                <TableCell className="capitalize">{lt.level}</TableCell>
                                                <TableCell>{levelTermBadge(lt)}</TableCell>
                                                <TableCell>
                                                    {lt.is_locked ? (
                                                        <Badge variant="destructive">Locked</Badge>
                                                    ) : (
                                                        <span className="text-muted-foreground text-sm">—</span>
                                                    )}
                                                </TableCell>
                                                <TableCell>
                                                    {lt.results_released ? (
                                                        <Badge variant="default">Released</Badge>
                                                    ) : (
                                                        <span className="text-muted-foreground text-sm">—</span>
                                                    )}
                                                </TableCell>
                                                <TableCell>
                                                    {lt.allow_edit && lt.unlock_until ? (
                                                        <span className="text-sm">Until {lt.unlock_until}</span>
                                                    ) : (
                                                        <span className="text-muted-foreground text-sm">—</span>
                                                    )}
                                                </TableCell>
                                                <TableCell>
                                                    <Button
                                                        variant="ghost"
                                                        size="sm"
                                                        onClick={() => router.post(`/level-terms/${lt.id}/switch-current`)}
                                                    >
                                                        Set Current
                                                    </Button>
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </CardContent>
                        </Card>
                    ))
                )}
            </div>
        </AppLayout>
    );
}
