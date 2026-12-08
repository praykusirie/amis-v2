import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SchoolClass, type Student } from '@/types';
import { Head, useForm } from '@inertiajs/react';

interface Props {
    student: Student;
    classes: Pick<SchoolClass, 'id' | 'display_name'>[];
}

export default function StudentEdit({ student, classes }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Students', href: '/students' },
        { title: `${student.last_name}, ${student.first_name}`, href: `/students/${student.id}` },
        { title: 'Edit', href: `/students/${student.id}/edit` },
    ];

    const { data, setData, patch, processing, errors } = useForm({
        admission_number: student.admission_number,
        first_name: student.first_name,
        last_name: student.last_name,
        preferred_name: student.preferred_name ?? '',
        date_of_birth: student.date_of_birth.substring(0, 10),
        gender: student.gender,
        nationality: student.nationality,
        house: student.house ?? '',
    });

    const moveForm = useForm({
        class_id: String(student.active_enrollment?.class_id ?? ''),
    });

    function handleSubmit(e: React.FormEvent) {
        e.preventDefault();
        patch(`/students/${student.id}`);
    }

    function handleMove(e: React.FormEvent) {
        e.preventDefault();
        moveForm.post(`/students/${student.id}/move`);
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Edit – ${student.last_name}, ${student.first_name}`} />

            <div className="px-4 py-6 sm:px-6">
                <h1 className="mb-6 text-xl font-semibold">
                    Edit: {student.last_name}, {student.first_name}
                </h1>

                <form onSubmit={handleSubmit} className="mb-8 max-w-lg space-y-4">
                    <h2 className="font-medium">Student Details</h2>

                    <div>
                        <Label htmlFor="admission_number">Admission Number</Label>
                        <Input
                            id="admission_number"
                            value={data.admission_number}
                            onChange={(e) => setData('admission_number', e.target.value)}
                            required
                        />
                        <InputError message={errors.admission_number} />
                    </div>

                    <div className="grid grid-cols-2 gap-4">
                        <div>
                            <Label htmlFor="first_name">First Name</Label>
                            <Input id="first_name" value={data.first_name} onChange={(e) => setData('first_name', e.target.value)} required />
                            <InputError message={errors.first_name} />
                        </div>
                        <div>
                            <Label htmlFor="last_name">Last Name</Label>
                            <Input id="last_name" value={data.last_name} onChange={(e) => setData('last_name', e.target.value)} required />
                            <InputError message={errors.last_name} />
                        </div>
                    </div>

                    <div>
                        <Label htmlFor="preferred_name">Preferred Name (optional)</Label>
                        <Input id="preferred_name" value={data.preferred_name} onChange={(e) => setData('preferred_name', e.target.value)} />
                    </div>

                    <div>
                        <Label htmlFor="date_of_birth">Date of Birth</Label>
                        <Input
                            id="date_of_birth"
                            type="date"
                            value={data.date_of_birth}
                            onChange={(e) => setData('date_of_birth', e.target.value)}
                            required
                        />
                        <InputError message={errors.date_of_birth} />
                    </div>

                    <div>
                        <Label htmlFor="gender">Gender</Label>
                        <Select value={data.gender} onValueChange={(v) => setData('gender', v as 'M' | 'F')}>
                            <SelectTrigger id="gender">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="M">Male</SelectItem>
                                <SelectItem value="F">Female</SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError message={errors.gender} />
                    </div>

                    <div>
                        <Label htmlFor="nationality">Nationality</Label>
                        <Input id="nationality" value={data.nationality} onChange={(e) => setData('nationality', e.target.value)} required />
                        <InputError message={errors.nationality} />
                    </div>

                    <div>
                        <Label htmlFor="house">House (optional)</Label>
                        <Input id="house" value={data.house} onChange={(e) => setData('house', e.target.value)} />
                    </div>

                    <InputError message={(errors as Record<string, string | undefined>).student} />

                    <div className="flex gap-3">
                        <Button type="submit" disabled={processing}>
                            Save Changes
                        </Button>
                        <Button type="button" variant="outline" onClick={() => history.back()}>
                            Cancel
                        </Button>
                    </div>
                </form>

                {/* Move to another class */}
                {student.active_enrollment && (
                    <form onSubmit={handleMove} className="max-w-lg space-y-4 border-t pt-6">
                        <h2 className="font-medium">Move to Another Class</h2>
                        <p className="text-muted-foreground text-sm">Current: {student.active_enrollment.school_class?.display_name ?? '—'}</p>
                        <div>
                            <Label htmlFor="move_class_id">New Class</Label>
                            <Select value={moveForm.data.class_id} onValueChange={(v) => moveForm.setData('class_id', v)}>
                                <SelectTrigger id="move_class_id">
                                    <SelectValue placeholder="Select class" />
                                </SelectTrigger>
                                <SelectContent>
                                    {classes.map((c) => (
                                        <SelectItem key={c.id} value={String(c.id)}>
                                            {c.display_name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={moveForm.errors.class_id} />
                        </div>
                        <Button type="submit" variant="outline" disabled={moveForm.processing}>
                            Move Student
                        </Button>
                    </form>
                )}
            </div>
        </AppLayout>
    );
}
