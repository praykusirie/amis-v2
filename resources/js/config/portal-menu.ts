import { type PortalTab } from '@/types/portal';
import { BookOpen, CalendarCheck, CalendarDays, FileText, GraduationCap, Home, Megaphone, Wallet, type LucideIcon } from 'lucide-react';

export interface PortalMenuItem {
    key: PortalTab;
    label: string;
    /** The phone bottom-bar label: shortened rather than shrinking the 44 px target. */
    short: string;
    icon: LucideIcon;
    /** A portal route name. The menu is a fixed list, never built from roles or from `navigation.ts`. */
    routeName: string;
}

/** The parent menu: five main sections (also the phone bottom bar), then the honest empty pages (reached from the drawer). */
export const PORTAL_MAIN: PortalMenuItem[] = [
    { key: '', label: 'Overview', short: 'Overview', icon: Home, routeName: 'portal.child' },
    { key: 'report-cards', label: 'Report cards', short: 'Reports', icon: FileText, routeName: 'portal.child.reports' },
    { key: 'results', label: 'Results', short: 'Results', icon: GraduationCap, routeName: 'portal.child.results' },
    { key: 'attendance', label: 'Attendance', short: 'Attendance', icon: CalendarCheck, routeName: 'portal.child.attendance' },
    { key: 'homework', label: 'Homework', short: 'Homework', icon: BookOpen, routeName: 'portal.child.homework' },
];

export const PORTAL_MORE: PortalMenuItem[] = [
    { key: 'exams', label: 'Exam timetable', short: 'Exams', icon: CalendarDays, routeName: 'portal.child.exams' },
    { key: 'fees', label: 'Fees', short: 'Fees', icon: Wallet, routeName: 'portal.child.fees' },
    { key: 'notices', label: 'Notices', short: 'Notices', icon: Megaphone, routeName: 'portal.child.notices' },
];
