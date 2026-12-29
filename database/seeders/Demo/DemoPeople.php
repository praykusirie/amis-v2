<?php

namespace Database\Seeders\Demo;

use App\Models\User;
use App\Modules\Core\Actions\AssignClassStaffAction;
use App\Modules\Core\Actions\AssignStudentSubjectAction;
use App\Modules\Core\Actions\AssignTeacherAction;
use App\Modules\Core\Actions\StoreClassAction;
use App\Modules\Core\Actions\StoreStudentAction;
use App\Modules\Core\Actions\StoreSubjectAction;
use App\Modules\Core\Models\SavedView;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\YearGroup;
use App\Modules\Core\Services\AuditService;
use App\Modules\Identity\Actions\AssignRoleAction;
use App\Modules\Identity\Actions\CreateStaffAction;
use App\Modules\Identity\Actions\DeactivateUserAction;
use App\Modules\Identity\Actions\GrantPermissionAction;
use App\Modules\Identity\Actions\LinkGuardianAction;
use App\Modules\Identity\Actions\RevokePermissionAction;
use App\Modules\Identity\Actions\StoreGuardianAction;
use App\Modules\Identity\Models\Guardian;
use App\Modules\Identity\Models\StaffProfile;
use App\Modules\Reporting\Actions\SaveReportSettingsAction;
use App\Modules\Reporting\Actions\StoreReportAssetAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/** School structure, staff, pupils, guardians and pictures. */
final class DemoPeople
{
    public const ADMIN_EMAIL = 'demo.admin@example.test';

    private const PRIMARY_SECTIONS = ['early_years', 'primary'];

    private const SECONDARY_SECTIONS = ['lower_secondary', 'igcse', 'a_level'];

    /** key => [name, role, sections] */
    private const LEADERS = [
        'head.primary' => ['Demo Head of Primary', 'head_of_primary', self::PRIMARY_SECTIONS],
        'head.secondary' => ['Demo Head of Secondary', 'head_of_secondary', self::SECONDARY_SECTIONS],
        'deputy.lower' => ['Demo Deputy Lower Secondary', 'deputy_lower_secondary', ['lower_secondary']],
        'deputy.upper' => ['Demo Deputy Upper Secondary', 'deputy_upper_secondary', ['igcse', 'a_level']],
        'print.primary' => ['Demo Primary Printer', 'print_coordinator', self::PRIMARY_SECTIONS],
        'print.secondary' => ['Demo Secondary Printer', 'print_coordinator', self::SECONDARY_SECTIONS],
        'reception' => ['Demo Admission Officer', 'admission_officer', [...self::PRIMARY_SECTIONS, ...self::SECONDARY_SECTIONS]],
        'accountant' => ['Demo Accountant', 'accountant', [...self::PRIMARY_SECTIONS, ...self::SECONDARY_SECTIONS]],
    ];

    private string $passwordHash;

    public function __construct(private DemoContext $c, string $password)
    {
        $this->passwordHash = Hash::make($password);
    }

    public function run(): void
    {
        $this->admin();
        $this->structure();
        $this->staff();
        $this->students();
        $this->guardians();
        $this->photos();
        $this->branding();
        $this->savedViews();
    }

    /** The first actor has nobody to create them, so this one account is written directly. */
    private function admin(): void
    {
        $user = User::create(['name' => 'Demo Admin', 'email' => self::ADMIN_EMAIL, 'password' => Str::password(40), 'is_active' => true]);
        $user->forceFill(['email_verified_at' => now()])->save();
        $user->assignRole(Role::findByName('admin'));
        StaffProfile::create(['user_id' => $user->id, 'staff_number' => 'DEMO-S00', 'job_title' => 'Demo Admin']);
        AuditService::log(null, 'role.assigned', User::class, $user->id, ['roles' => []], ['roles' => ['admin']]);

        $this->c->admin = User::findOrFail($user->id);
        $this->c->staff['admin'] = $this->c->admin;
        $this->setPassword([$user->id]);
    }

    private function structure(): void
    {
        $admin = $this->c->admin;
        foreach (DemoSchool::EXTRA_CLASSES as [$yearGroup, $stream]) {
            $id = YearGroup::where('name', $yearGroup)->value('id');
            if (! SchoolClass::where('year_group_id', $id)->where('stream', $stream)->exists()) {
                app(StoreClassAction::class)->execute(['year_group_id' => $id, 'stream' => $stream], $admin);
            }
        }

        $byName = SchoolClass::with('yearGroup.section')->get()->keyBy(fn (SchoolClass $k) => $k->display_name);
        foreach (array_keys($this->c->school->classes) as $name) {
            $this->c->classes[$name] = $byName[$name] ?? throw new \RuntimeException("The class {$name} is not in the school structure.");
        }

        $sections = Section::pluck('id', 'code');
        foreach (DemoSchool::SUBJECTS as $code => $groups) {
            foreach (['core' => false, 'optional' => true] as $group => $optional) {
                foreach ($groups[$group] as $name) {
                    if (! Subject::where('section_id', $sections[$code])->where('name', $name)->exists()) {
                        app(StoreSubjectAction::class)->execute(['section_id' => $sections[$code], 'name' => $name, 'subject_type' => 'Academic', 'is_optional' => $optional], $admin);
                    }
                }
            }
        }

        $subjects = Subject::where('is_active', true)->orderBy('id')->get()->groupBy('section_id');
        foreach ($this->c->classes as $name => $class) {
            $code = $class->yearGroup->section->code;
            if ($code === 'early_years') {
                $this->c->classSubjects[$name] = [];

                continue;
            }
            $taught = $subjects[$sections[$code]] ?? collect();
            // Years 1 and 2 have no Music.
            if (in_array($class->yearGroup->name, ['Year 1', 'Year 2'], true)) {
                $taught = $taught->reject(fn (Subject $s) => $s->name === 'Music');
            }
            $this->c->classSubjects[$name] = $taught->keyBy('id')->all();
        }
    }

    /**
     * Teachers 1-31 are homeroom teachers, 32-33 take CPA, 34-39 assist, 40-44 teach subjects only, 45 has nothing
     * yet, 46 is deactivated. Every subject name has at least two teachers.
     */
    private function staff(): void
    {
        $classNames = array_keys($this->c->classes);
        $homeroomClasses = array_values(array_diff($classNames, [DemoSchool::NO_HOMEROOM]));
        $homeroom = [];
        foreach ($homeroomClasses as $n => $class) {
            $homeroom[$class] = $n + 1;
        }

        $assistant = [];
        $counter = ['primary' => 0, 'secondary' => 0];
        foreach (array_diff($classNames, [DemoSchool::NO_ASSISTANT]) as $class) {
            $level = in_array($this->c->section($class), self::PRIMARY_SECTIONS, true) ? 'primary' : 'secondary';
            $assistant[$class] = $level === 'primary' ? 34 + $counter[$level]++ % 6 : 40 + $counter[$level]++ % 5;
        }

        $secondaryNames = collect(DemoSchool::SUBJECTS)->flatten()->unique()->sort()->values()->flip()->all();
        $secondaryTeachers = array_merge(array_values(array_filter($homeroom, fn (int $t) => $t >= 19)), [42, 43, 44]);
        $seen = [];

        $teaching = [];
        foreach ($classNames as $k => $class) {
            foreach ($this->c->classSubjects[$class] as $id => $subject) {
                if ($this->c->section($class) === 'primary') {
                    $teaching[$class][$id] = match (true) {
                        $subject->subject_type === 'CPA' => 32 + ($k + $id) % 2,
                        in_array($subject->name, ['French', 'Swahili', 'Computing'], true) => 40 + $k % 2,
                        default => $homeroom[$class],
                    };

                    continue;
                }
                // The classes that teach one subject name alternate between its two teachers.
                $pair = $secondaryNames[$subject->name];
                $turn = $seen[$subject->name] ?? 0;
                $seen[$subject->name] = $turn + 1;
                $teaching[$class][$id] = $secondaryTeachers[($pair + $turn % 2) % count($secondaryTeachers)];
            }
        }

        $sectionsOf = [];
        $note = function (int $teacher, string $class) use (&$sectionsOf): void {
            $sectionsOf[$teacher][$this->c->section($class)] = true;
        };
        foreach ($homeroom as $class => $t) {
            $note($t, $class);
        }
        foreach ($assistant as $class => $t) {
            $note($t, $class);
        }
        foreach ($teaching as $class => $bySubject) {
            foreach ($bySubject as $t) {
                $note($t, $class);
            }
        }

        $sectionIds = Section::pluck('id', 'code')->all();
        $create = function (string $key, string $name, string $role, array $codes, int $number) use ($sectionIds): void {
            $user = app(CreateStaffAction::class)->execute(
                $this->c->admin,
                ['name' => $name, 'email' => "demo.{$key}@example.test"],
                ['staff_number' => sprintf('DEMO-S%02d', $number), 'job_title' => $name, 'employment_type' => 'full_time', 'date_joined' => '2024-08-01'],
                $role,
                array_map(fn (string $code) => $sectionIds[$code], $codes),
                sendEmail: false,
            );
            $this->c->staff[$key] = User::findOrFail($user->id);
        };

        $number = 0;
        foreach (self::LEADERS as $key => [$name, $role, $codes]) {
            $create($key, $name, $role, $codes, ++$number);
        }
        app(AssignRoleAction::class)->execute($this->c->admin, $this->c->staff['deputy.lower'], 'exam_reviewer', 'Demo: exam review add-on role');

        for ($t = 1; $t <= 46; $t++) {
            $role = match (true) {
                $t <= 31 => 'homeroom_teacher',
                $t >= 34 && $t <= 39 => 'assistant_teacher',
                default => 'subject_teacher',
            };
            $create(sprintf('teacher%02d', $t), sprintf('Demo Teacher %02d', $t), $role, array_keys($sectionsOf[$t] ?? ['primary' => true]), ++$number);
        }
        $this->setPassword(array_map(fn (User $u) => $u->id, array_values($this->c->staff)));

        $teacher = fn (int $t): User => $this->c->staff[sprintf('teacher%02d', $t)];
        foreach ($homeroom as $class => $t) {
            app(AssignClassStaffAction::class)->execute($this->c->admin, $this->c->classes[$class], $teacher($t), 'homeroom');
            $this->c->homeroom[$class] = $teacher($t);
        }
        foreach ($assistant as $class => $t) {
            app(AssignClassStaffAction::class)->execute($this->c->admin, $this->c->classes[$class], $teacher($t), 'assistant');
        }
        foreach ($teaching as $class => $bySubject) {
            foreach ($bySubject as $subjectId => $t) {
                app(AssignTeacherAction::class)->execute($this->c->admin, $teacher($t), $this->c->classes[$class], $this->c->classSubjects[$class][$subjectId], $this->c->year);
                $this->c->teaching[$class][$subjectId] = $teacher($t);
            }
        }

        foreach ([19, 20] as $t) {
            app(GrantPermissionAction::class)->execute($this->c->admin, $teacher($t), 'reports.generate', 'Demo: secondary class report cards');
        }
        app(RevokePermissionAction::class)->execute($this->c->admin, $teacher(5), 'students.edit', 'Demo: permission screen example');
        app(DeactivateUserAction::class)->execute($this->c->admin, $teacher(46));
    }

    private function students(): void
    {
        $classOf = $this->c->school->classOfPupil();
        $sections = Section::pluck('id', 'code')->flip();
        foreach ($classOf as $i => $className) {
            $class = $this->c->classes[$className];
            [$first, $last] = DemoSchool::pupilName($i);
            $age = match ($class->yearGroup->name) {
                'Nursery' => 3, 'Junior' => 4, 'Senior' => 5, default => 5 + (int) substr($class->yearGroup->name, 5),
            };
            $student = app(StoreStudentAction::class)->execute([
                'admission_number' => sprintf('%s%04d', DemoGuard::ADMISSION_PREFIX, $i + 1),
                'first_name' => $first, 'last_name' => $last,
                'date_of_birth' => sprintf('%d-%02d-%02d', 2026 - $age, 1 + $i % 8, 1 + $i % 27),
                'gender' => $i % 2 === 0 ? 'F' : 'M', 'nationality' => 'Tanzanian', 'class_id' => $class->id,
            ], $this->c->admin);
            $this->c->students[$i] = $student;
        }

        // Optional subjects: each pupil takes a run of the list, one place further on than the pupil before.
        foreach ($classOf as $i => $className) {
            $options = array_values(array_filter($this->c->classSubjects[$className], fn (Subject $s) => $s->is_optional));
            $takes = DemoSchool::OPTIONS_PER_PUPIL[$sections[$this->c->classes[$className]->yearGroup->section_id]] ?? 0;
            for ($k = 0; $k < $takes; $k++) {
                $subject = $options[($i + $k) % count($options)];
                app(AssignStudentSubjectAction::class)->execute($this->c->admin, $this->c->students[$i], $subject, $this->c->classes[$className], $this->c->year);
                $this->c->takes[$subject->id][$this->c->students[$i]->id] = true;
            }
        }
    }

    private function guardians(): void
    {
        $families = $this->c->school->families();
        $total = array_sum(array_map(fn (array $f) => $f['second'] ? 2 : 1, $families));
        $withLogin = $total - (int) round($total * 10 / 250);

        $number = 0;
        $logins = [];
        foreach ($families as $family) {
            $surname = DemoSchool::pupilName($family['children'][0])[1];
            foreach ($family['second'] ? ['Mother', 'Father'] : ['Mother'] as $k => $relation) {
                $number++;
                $email = $number <= $withLogin ? sprintf('demo.parent%03d@example.test', $number) : null;
                $guardian = app(StoreGuardianAction::class)->execute([
                    'full_name' => DemoSchool::pupilName($number + 17)[0].' '.$surname,
                    'phone' => sprintf('+255%09d', $number),
                    'email' => $email,
                    'preferred_channel' => $email === null ? 'sms' : 'email',
                ], $this->c->admin);
                foreach ($family['children'] as $i) {
                    app(LinkGuardianAction::class)->execute($this->c->students[$i], $guardian, ['relation' => $relation, 'is_primary' => $k === 0], $this->c->admin);
                }
                if ($email !== null) {
                    $logins[$email] = [$guardian->id, $guardian->full_name];
                }
            }
        }
        $this->parentAccounts($logins);
    }

    /**
     * No action creates a parent sign-in yet, so these are written directly.
     *
     * @param  array<string, array{0: int, 1: string}>  $logins  email => guardian id and name
     */
    private function parentAccounts(array $logins): void
    {
        $now = now();
        $role = Role::findByName('parent');
        foreach (array_chunk($logins, 200, true) as $chunk) {
            $rows = [];
            foreach ($chunk as $email => [, $name]) {
                $rows[] = ['name' => $name, 'email' => $email, 'password' => $this->passwordHash, 'is_active' => true, 'email_verified_at' => $now, 'created_at' => $now, 'updated_at' => $now];
            }
            DB::table('users')->insert($rows);
        }
        $ids = DB::table('users')->whereIn('email', array_keys($logins))->pluck('id', 'email');
        foreach ($logins as $email => [$guardianId]) {
            Guardian::whereKey($guardianId)->update(['user_id' => $ids[$email]]);
        }
        DB::table('model_has_roles')->insert($ids->values()->map(fn ($id) => ['role_id' => $role->id, 'model_type' => (new User)->getMorphClass(), 'model_id' => $id])->all());
        $this->c->audit('demo.parent_accounts_created', User::class, ['count' => $ids->count()]);
    }

    /** About 85 percent of pupils and 80 percent of staff; the rest keep the placeholder. */
    private function photos(): void
    {
        $disk = Storage::disk('private');
        $pupils = 0;
        foreach ($this->c->students as $i => $student) {
            // 37 and 350 share no factor: exactly 298 of 350 pupils, spread over the classes.
            if (($i * 37) % 350 >= 298) {
                continue;
            }
            $path = 'student-photos/'.sha1('demo-student-'.$student->admission_number).'.png';
            $disk->put($path, DemoAvatar::png($student->first_name[0].$student->last_name[0], $i));
            $this->c->files[] = $path;
            DB::table('students')->where('id', $student->id)->update(['photo_path' => $path]);
            $pupils++;
        }

        $staff = 0;
        foreach (array_values($this->c->staff) as $i => $user) {
            if ($i % 5 === 4) {
                continue;
            }
            $path = 'staff-photos/'.sha1('demo-staff-'.$user->email).'.png';
            $disk->put($path, DemoAvatar::png('D'.($i + 1), $i));
            $this->c->files[] = $path;
            DB::table('staff_profiles')->where('user_id', $user->id)->update(['photo_path' => $path]);
            $staff++;
        }
        $this->c->audit('demo.photos_created', 'photo', ['students' => $pupils, 'staff' => $staff]);
    }

    /** Head names, a logo, a stamp and two signatures, so report cards can be tried. */
    private function branding(): void
    {
        app(SaveReportSettingsAction::class)->execute([
            'reports.primary_head_name' => 'Demo Head of Primary',
            'reports.secondary_head_name' => 'Demo Head of Secondary',
        ], $this->c->admin);

        foreach (['logo' => 'LOG', 'stamp' => 'STP', 'primary_head_signature' => 'DHP', 'secondary_head_signature' => 'DHS'] as $kind => $text) {
            $tmp = (string) tempnam(sys_get_temp_dir(), 'demo');
            file_put_contents($tmp, DemoAvatar::png($text, strlen($kind)));
            $asset = app(StoreReportAssetAction::class)->execute($this->c->admin, $kind, new UploadedFile($tmp, "{$kind}.png", 'image/png', null, true));
            $this->c->files[] = $asset->path;
            unlink($tmp);
        }
    }

    /** Saved views are written by their controller, not by an action. */
    private function savedViews(): void
    {
        $sections = Section::pluck('id', 'code');
        foreach ([
            ['admin', 'Active pupils', ['status' => 'active']],
            ['admin', 'Left pupils', ['status' => 'left']],
            ['head.primary', 'Primary', ['section_id' => (string) $sections['primary']]],
            ['head.secondary', 'IGCSE', ['section_id' => (string) $sections['igcse']]],
        ] as [$who, $name, $filters]) {
            SavedView::create(['user_id' => $this->c->staff[$who]->id, 'page' => 'students', 'name' => $name, 'filters' => $filters]);
        }
    }

    /** @param  list<int>  $ids */
    private function setPassword(array $ids): void
    {
        DB::table('users')->whereIn('id', $ids)->update(['password' => $this->passwordHash]);
    }
}
