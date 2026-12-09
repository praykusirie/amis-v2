import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type ClassStaff, type SchoolClass, type User } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';

interface TeacherOption {
    id: number;
    name: string;
    email: string;
}

interface ClassWithSection extends Omit<SchoolClass, 'year_group'> {
    display_name: string;
    year_group: { id: number; name: string; section: { name: string } };
}

interface Props {
    schoolClass: ClassWithSection;
    staff: (ClassStaff & { user: User })[];
    teachers: TeacherOption[];
    canAssign: boolean;
}

export default function ClassStaffIndex({ schoolClass, staff, teachers, canAssign }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Class Staff', href: '/class-staff' },
        { title: schoolClass.display_name, href: `/classes/${schoolClass.id}/staff` },
    ];

    const { setData, post, errors, processing, reset } = useForm({
        user_id: '',
        role: 'homeroom' as 'homeroom' | 'assistant',
    });

    function submit(e: React.FormEvent) {
        e.preventDefault();
        post(`/classes/${schoolClass.id}/staff`, { onSuccess: () => reset() });
    }

    function handleRemove(cs: ClassStaff) {
        if (confirm(`Remove this staff assignment?`)) {
            router.delete(`/classes/${schoolClass.id}/staff/${cs.id}`);
        }
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Staff — ${schoolClass.display_name}`} />

            <div className="px-4 py-6 sm:px-6">
                <div className="mb-4 flex items-center justify-between">
                    <h1 className="text-xl font-semibold">Staff — {schoolClass.display_name}</h1>
                    <Button variant="outline" size="sm" asChild>
                        <Link href="/class-staff">All Classes</Link>
                    </Button>
                </div>

                {staff.length === 0 ? (
                    <p className="text-muted-foreground mb-6 text-sm">No staff assigned to this class yet.</p>
                ) : (
                    <div className="mb-6 overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Name</TableHead>
                                    <TableHead>Role</TableHead>
                                    {canAssign && <TableHead />}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {staff.map((cs) => (
                                    <TableRow key={cs.id}>
                                        <TableCell className="font-medium">{cs.user?.name ?? '—'}</TableCell>
                                        <TableCell>
                                            <Badge variant={cs.role === 'homeroom' ? 'default' : 'outline'}>{cs.role}</Badge>
                                        </TableCell>
                                        {canAssign && (
                                            <TableCell>
                                                <Button variant="ghost" size="sm" className="text-destructive" onClick={() => handleRemove(cs)}>
                                                    Remove
                                                </Button>
                                            </TableCell>
                                        )}
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}

                {canAssign && (
                    <form onSubmit={submit} className="max-w-md space-y-4 border-t pt-4">
                        <h2 className="font-medium">Assign Staff</h2>

                        <div className="space-y-1">
                            <Label htmlFor="user_id">Teacher</Label>
                            <Select onValueChange={(v) => setData('user_id', v)}>
                                <SelectTrigger id="user_id">
                                    <SelectValue placeholder="Select teacher" />
                                </SelectTrigger>
                                <SelectContent>
                                    {teachers.map((t) => (
                                        <SelectItem key={t.id} value={String(t.id)}>
                                            {t.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.user_id} />
                        </div>

                        <div className="space-y-1">
                            <Label htmlFor="role">Role</Label>
                            <Select defaultValue="homeroom" onValueChange={(v) => setData('role', v as 'homeroom' | 'assistant')}>
                                <SelectTrigger id="role">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="homeroom">Homeroom</SelectItem>
                                    <SelectItem value="assistant">Assistant</SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError message={errors.role} />
                        </div>

                        <InputError message={(errors as Record<string, string>).staff} />

                        <Button type="submit" disabled={processing}>
                            Assign
                        </Button>
                    </form>
                )}
            </div>
        </AppLayout>
    );
}
