import { type AppNavGroup } from '@/lib/filter-nav';
import {
    BookMarked,
    BookOpen,
    Building2,
    CalendarDays,
    ClipboardList,
    GraduationCap,
    LayoutGrid,
    School,
    UserCheck,
    UserCog,
    Users,
} from 'lucide-react';

/**
 * Single source of truth for navigation items.
 *
 * To add an item: add it here, then add its routeName to test_all_navigation_route_names_exist
 * in tests/Feature/AppShellTest.php so CI catches a missing route.
 *
 * Hiding a menu item is NOT security — every route is authorized server-side.
 * filterNav() drops items whose permission is absent from auth.abilities (wired in HandleInertiaRequests).
 */
export const navigation: AppNavGroup[] = [
    {
        title: 'Platform',
        items: [{ title: 'Dashboard', routeName: 'dashboard', icon: LayoutGrid }],
    },
    {
        title: 'People',
        items: [
            { title: 'Staff', routeName: 'staff.index', icon: Users, permission: 'staff.view' },
            { title: 'Students', routeName: 'students.index', icon: GraduationCap, permission: 'students.view' },
            {
                title: 'Leave Requests',
                routeName: 'students.leave-requests.index',
                icon: ClipboardList,
                permission: 'students.leave.approve',
            },
        ],
    },
    {
        title: 'School Structure',
        items: [
            { title: 'Sections', routeName: 'sections.index', icon: Building2, permission: 'sections.view' },
            { title: 'Year Groups', routeName: 'year-groups.index', icon: BookOpen, permission: 'year_groups.view' },
            { title: 'Classes', routeName: 'classes.index', icon: School, permission: 'classes.view' },
            {
                title: 'Academic Years',
                routeName: 'academic-years.index',
                icon: CalendarDays,
                permission: 'academic_years.view',
            },
        ],
    },
    {
        title: 'Teaching',
        items: [
            { title: 'Subjects', routeName: 'subjects.index', icon: BookMarked, permission: 'subjects.manage' },
            {
                title: 'Class Staff',
                routeName: 'class-staff.index',
                icon: UserCheck,
                permission: 'homeroom.manage',
            },
            {
                title: 'Teacher Assignments',
                routeName: 'teacher-assignments.index',
                icon: UserCog,
                permission: 'teaching_load.manage',
            },
            {
                title: 'Optional Subjects',
                routeName: 'student-subjects.index',
                icon: GraduationCap,
                permission: 'students.subjects.manage',
            },
        ],
    },
];
