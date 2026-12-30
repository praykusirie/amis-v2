import { type AppNavGroup } from '@/lib/filter-nav';
import {
    BookMarked,
    BookOpen,
    Building2,
    Calculator,
    CalendarCheck,
    CalendarCog,
    CalendarDays,
    CalendarOff,
    ChartColumn,
    ClipboardList,
    FileDown,
    FileSpreadsheet,
    GraduationCap,
    KeyRound,
    LayoutGrid,
    ListChecks,
    MessageSquareText,
    NotebookPen,
    Ruler,
    School,
    ShieldCheck,
    UserCheck,
    UserCog,
    Users,
} from 'lucide-react';

/**
 * Single source of truth for navigation items.
 *
 * To add an item: add it here (with keywords), then add its routeName (and any
 * children's routeNames) to test_all_navigation_route_names_exist in
 * tests/Feature/AppShellTest.php so CI catches a missing route.
 *
 * Hiding a menu item is NOT security — every route is authorized server-side.
 * filterNav() drops items whose permission is absent from auth.abilities (wired in HandleInertiaRequests).
 */
export const navigation: AppNavGroup[] = [
    {
        title: 'Overview',
        collapsible: false,
        items: [{ title: 'Dashboard', routeName: 'dashboard', icon: LayoutGrid }],
    },
    {
        title: 'My children',
        items: [
            {
                title: 'Report cards',
                routeName: 'parent.report-cards.index',
                icon: FileDown,
                guardianOnly: true,
                keywords: ['parent', 'child', 'children', 'report card', 'download'],
            },
        ],
    },
    {
        title: 'People',
        items: [
            {
                title: 'Staff',
                routeName: 'staff.index',
                icon: Users,
                permission: ['staff.view', 'staff.roles.assign_limited'],
                keywords: ['teachers', 'employees', 'HR', 'personnel'],
            },
            {
                title: 'Role Permissions',
                routeName: 'identity.role-permissions.index',
                icon: ShieldCheck,
                permission: 'roles.manage',
                keywords: ['access', 'rights', 'security', 'roles'],
            },
            {
                title: 'Students',
                routeName: 'students.index',
                icon: GraduationCap,
                permission: 'students.view',
                keywords: ['pupils', 'learners', 'enrolment'],
            },
            {
                title: 'Parent portal access',
                routeName: 'portal-access.index',
                icon: KeyRound,
                permission: 'parents.manage',
                keywords: ['parents', 'guardians', 'invite', 'activation', 'code', 'login'],
            },
            {
                title: 'Withdrawal requests',
                routeName: 'students.leave-requests.index',
                icon: ClipboardList,
                permission: 'students.leave.approve',
                keywords: ['leave', 'leaving', 'approval', 'withdraw'],
            },
        ],
    },
    {
        title: 'Assessment',
        items: [
            {
                title: 'Marks Entry',
                routeName: 'assessment.marks.index',
                icon: ClipboardList,
                permission: 'results.save',
                keywords: ['marks', 'grades', 'scores', 'gradebook'],
            },
            {
                title: 'CPA Ratings',
                routeName: 'assessment.cpa.index',
                icon: ClipboardList,
                permission: 'results.save',
                keywords: ['cpa', 'music', 'art', 'pe', 'creative', 'performing', 'ratings', 'primary'],
            },
            {
                title: 'Skill Ratings',
                routeName: 'assessment.skills.index',
                icon: ClipboardList,
                permission: 'results.save',
                keywords: ['skill', 'skills', 'competency', 'nursery', 'junior', 'senior', 'early years', 'ratings'],
            },
            {
                title: 'Class Comments',
                routeName: 'assessment.class-comments.index',
                icon: MessageSquareText,
                permission: 'results.save',
                keywords: ['comment', 'comments', 'remark', 'remarks', 'homeroom', 'report', 'class teacher', 'overall'],
            },
            {
                title: 'Subject Comments',
                routeName: 'assessment.subject-comments.index',
                icon: MessageSquareText,
                permission: 'results.save',
                keywords: ['comment', 'comments', 'subject', 'strengths', 'improvement', 'secondary', 'report'],
            },
            {
                title: 'Comment Rules',
                routeName: 'assessment.comment-rules.index',
                icon: MessageSquareText,
                permission: 'rules.manage',
                keywords: ['rules', 'comment', 'auto comment', 'template', 'wording', 'grade'],
            },
            {
                title: 'Absences',
                routeName: 'assessment.absences.index',
                icon: ClipboardList,
                permission: 'results.save',
                keywords: ['absent', 'absence', 'primary', 'homeroom'],
            },
            {
                title: 'Release Results',
                routeName: 'assessment.releases.index',
                icon: ShieldCheck,
                permission: 'level_terms.manage',
                keywords: ['release', 'publish', 'withdraw', 'parents', 'freeze', 'results'],
            },
            {
                title: 'Correct Results',
                routeName: 'assessment.corrections.index',
                icon: ShieldCheck,
                permission: 'level_terms.manage',
                keywords: ['correct', 'correction', 'fix', 'mistake', 'released', 'marks', 'version'],
            },
            {
                title: 'Assessment Schemes',
                routeName: 'assessment.schemes.index',
                icon: Calculator,
                permission: 'settings.manage',
                keywords: ['weights', 'components'],
            },
            {
                title: 'Term Schemes',
                routeName: 'assessment.term-schemes.index',
                icon: CalendarCog,
                permission: 'settings.manage',
                keywords: ['assessment', 'link'],
            },
            {
                title: 'Grade Scales',
                routeName: 'assessment.grade-scales.index',
                icon: Ruler,
                permission: 'settings.manage',
                keywords: ['letters', 'boundaries'],
            },
            {
                title: 'Rating Scales',
                routeName: 'assessment.rating-scales.index',
                icon: ListChecks,
                permission: 'settings.manage',
                keywords: ['skills', 'ratings'],
            },
        ],
    },
    {
        title: 'Planning',
        items: [
            {
                title: 'Schemes of work',
                routeName: 'planning.index',
                icon: NotebookPen,
                permission: 'planning.view',
                keywords: ['planning', 'scheme', 'lesson', 'syllabus', 'weekly plan'],
            },
            {
                title: 'Homework',
                routeName: 'homework.index',
                icon: BookOpen,
                permission: 'planning.view',
                keywords: ['homework', 'worksheet', 'assignment', 'files', 'upload'],
            },
        ],
    },
    {
        title: 'Attendance',
        items: [
            {
                title: 'Dashboard',
                routeName: 'attendance.dashboard.index',
                icon: ChartColumn,
                permission: 'attendance.daily.view',
                keywords: ['attendance dashboard', 'snapshot', 'unrecorded', 'absent', 'alerts', 'reception', 'week', 'month'],
            },
            {
                title: 'Attendance register',
                routeName: 'attendance.register.index',
                icon: CalendarCheck,
                permission: 'attendance.daily.view',
                keywords: ['register', 'absent', 'present', 'late', 'daily', 'roll call'],
            },
            {
                title: 'Term totals',
                routeName: 'attendance.term-totals.index',
                icon: Calculator,
                permission: 'attendance.daily.view',
                keywords: ['days of school', 'days absent', 'term attendance', 'report card', 'sync'],
            },
            {
                title: 'School closures',
                routeName: 'attendance.closures.index',
                icon: CalendarOff,
                permission: 'attendance.daily.manage',
                keywords: ['holiday', 'no school', 'closed', 'public holiday'],
            },
        ],
    },
    {
        title: 'Reports',
        items: [
            {
                title: 'Results reports',
                routeName: 'reports.results',
                icon: FileSpreadsheet,
                permission: 'results.save',
                keywords: ['results', 'marks sheet', 'term results', 'rank', 'export'],
            },
            {
                title: 'Attendance reports',
                routeName: 'reports.attendance',
                icon: FileSpreadsheet,
                permission: ['results.save', 'attendance.daily.view'],
                keywords: ['absences', 'absent', 'attendance', 'register', 'snapshot', 'history', 'export'],
            },
            {
                title: 'Report cards',
                routeName: 'reports.cards.index',
                icon: FileSpreadsheet,
                permission: 'reports.generate',
                keywords: ['report card', 'progress report', 'pdf', 'preview', 'draft', 'template', 'layout'],
            },
            {
                title: 'Report card branding',
                routeName: 'reports.branding.index',
                icon: FileSpreadsheet,
                permission: ['reports.templates.manage', 'reports.generate'],
                keywords: ['logo', 'stamp', 'signature', 'head', 'motto', 'report card', 'branding', 'template'],
            },
            {
                title: 'Students and classes',
                routeName: 'reports.students',
                icon: FileSpreadsheet,
                permission: 'students.view',
                keywords: ['student list', 'class list', 'roll', 'export'],
            },
            {
                title: 'Teaching and staff',
                routeName: 'reports.teaching',
                icon: FileSpreadsheet,
                permission: 'classes.view',
                keywords: ['teaching load', 'assignments', 'timetable'],
            },
            {
                title: 'My exports',
                routeName: 'reports.exports.index',
                icon: FileDown,
                permission: 'files.download',
                keywords: ['downloads', 'files', 'pdf', 'excel', 'csv'],
            },
        ],
    },
    {
        title: 'Academics',
        items: [
            {
                title: 'Classes',
                routeName: 'classes.index',
                icon: School,
                permission: 'classes.view',
                keywords: ['streams', 'classroom'],
            },
            {
                title: 'Academic Years',
                routeName: 'academic-years.index',
                icon: CalendarDays,
                permission: 'academic_years.view',
                keywords: ['terms', 'calendar', 'year'],
            },
            {
                title: 'Subjects',
                routeName: 'subjects.index',
                icon: BookMarked,
                permission: 'subjects.manage',
                keywords: ['curriculum', 'courses'],
            },
            {
                title: 'Class Staff',
                routeName: 'class-staff.index',
                icon: UserCheck,
                permission: 'homeroom.manage',
                keywords: ['homeroom', 'form teacher', 'assistant'],
            },
            {
                title: 'Teacher Assignments',
                routeName: 'teacher-assignments.index',
                icon: UserCog,
                permission: 'teaching_load.manage',
                keywords: ['timetable', 'teaching load', 'allocation'],
            },
            {
                title: 'Optional Subjects',
                routeName: 'student-subjects.index',
                icon: GraduationCap,
                permission: 'students.subjects.manage',
                keywords: ['elective', 'optional', 'subject selection'],
            },
        ],
    },
    {
        title: 'School Setup',
        items: [
            {
                title: 'Overview',
                routeName: 'school-setup.index',
                icon: LayoutGrid,
                permission: 'sections.view',
                keywords: ['school setup', 'overview', 'terms', 'year', 'sections'],
            },
            {
                title: 'School Profile',
                routeName: 'school-setup.profile',
                icon: School,
                permission: 'sections.view',
                keywords: ['school name', 'motto', 'contact', 'phone', 'email', 'address', 'website'],
            },
            {
                title: 'Sections',
                routeName: 'sections.index',
                icon: Building2,
                permission: 'sections.view',
                keywords: ['department', 'division', 'early years', 'primary', 'secondary'],
            },
            {
                title: 'Year Groups',
                routeName: 'year-groups.index',
                icon: BookOpen,
                permission: 'year_groups.view',
                keywords: ['grade', 'level', 'form'],
            },
        ],
    },
];
