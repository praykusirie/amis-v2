import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type AcademicYear, type BreadcrumbItem, type SchoolClass } from '@/types';
import { Head, useForm } from '@inertiajs/react';

interface Props {
    classes: Pick<SchoolClass, 'id' | 'display_name'>[];
    currentYear: AcademicYear | null;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Students', href: '/students' },
    { title: 'Add Student', href: '/students/create' },
];

export default function StudentCreate({ classes, currentYear }: Props) {
    const { data, setData, post, processing, errors } = useForm({
        admission_number: '',
        first_name: '',
        last_name: '',
        preferred_name: '',
        date_of_birth: '',
        gender: '',
        nationality: '',
        house: '',
        class_id: '',
    });

    function handleSubmit(e: React.FormEvent) {
        e.preventDefault();
        post('/students');
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Add Student" />

            <div className="px-4 py-6 sm:px-6">
                <h1 className="mb-6 text-xl font-semibold">Add Student</h1>

                {!currentYear && (
                    <div className="text-destructive mb-4 rounded-md border p-3 text-sm">
                        No current academic year is set. Please set one before enrolling students.
                    </div>
                )}

                <form onSubmit={handleSubmit} className="max-w-lg space-y-4">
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
                        <InputError message={errors.preferred_name} />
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
                        <Select value={data.gender} onValueChange={(v) => setData('gender', v)}>
                            <SelectTrigger id="gender">
                                <SelectValue placeholder="Select gender" />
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
                        <InputError message={errors.house} />
                    </div>

                    <div>
                        <Label htmlFor="class_id">Class</Label>
                        <Select value={data.class_id} onValueChange={(v) => setData('class_id', v)}>
                            <SelectTrigger id="class_id">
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
                        <InputError message={errors.class_id} />
                    </div>

                    <InputError message={(errors as Record<string, string | undefined>).student} />

                    <div className="flex gap-3">
                        <Button type="submit" disabled={processing || !currentYear}>
                            Add Student
                        </Button>
                        <Button type="button" variant="outline" onClick={() => history.back()}>
                            Cancel
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
