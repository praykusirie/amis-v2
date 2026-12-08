import { LucideIcon } from 'lucide-react';

export interface Auth {
    user: User;
    abilities: string[];
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
}

export interface SharedData {
    name: string;
    quote?: { message: string; author: string };
    auth: Auth;
    flash: { message: string | null };
    [key: string]: unknown;
}

export interface User {
    id: number;
    name: string;
    email: string;
    email_verified_at: string | null;
    avatar?: string;
}

export interface Section {
    id: number;
    code: string;
    name: string;
    sort_order: number;
    is_active: boolean;
}

export type TermLevel = 'primary' | 'secondary';
export type LevelTermStatus = 'open' | 'closed';

export interface LevelTerm {
    id: number;
    term_id: number;
    level: TermLevel;
    status: LevelTermStatus;
    is_locked: boolean;
    results_released: boolean;
    allow_edit: boolean;
    unlock_until: string | null;
    updated_by: number | null;
    created_at: string;
    updated_at: string;
}

export interface Term {
    id: number;
    academic_year_id: number;
    name: string;
    sort_order: number;
    start_date: string;
    end_date: string;
    created_at: string;
    updated_at: string;
    level_terms?: LevelTerm[];
}

export interface YearGroup {
    id: number;
    section_id: number;
    name: string;
    separate_stream: boolean;
    sort_order: number;
    is_active: boolean;
    created_at: string;
    updated_at: string;
    section?: Section;
    classes?: SchoolClass[];
}

export interface SchoolClass {
    id: number;
    year_group_id: number;
    stream: string | null;
    stream_key: string;
    is_active: boolean;
    display_name: string;
    created_at: string;
    updated_at: string;
    year_group?: YearGroup;
}

export interface AcademicYear {
    id: number;
    year_label: string;
    start_date: string;
    end_date: string;
    is_current: boolean;
    created_at: string;
    updated_at: string;
    terms?: Term[];
    terms_count?: number;
}

export type EmploymentType = 'full_time' | 'part_time' | 'contract';

export interface StaffProfile {
    id: number;
    user_id: number;
    staff_number: string | null;
    phone: string | null;
    job_title: string | null;
    department: string | null;
    employment_type: EmploymentType | null;
    date_joined: string | null;
    emergency_contact_name: string | null;
    emergency_contact_phone: string | null;
    photo_path: string | null;
}

export interface Role {
    name: string;
}

export interface StaffMember {
    id: number;
    name: string;
    email: string;
    is_active: boolean;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    roles: Role[];
    staff_profile: StaffProfile | null;
    sections: Section[];
}

export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: { url: string | null; label: string; active: boolean }[];
    prev_page_url: string | null;
    next_page_url: string | null;
}
