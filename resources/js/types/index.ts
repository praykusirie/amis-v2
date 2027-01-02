import { LucideIcon } from 'lucide-react';

export interface Auth {
    user: User;
    abilities: string[];
    /** True when this account is linked to a guardian record: only the parent menu entry reads it. */
    is_guardian?: boolean;
    /** True for a parent-only account: it gets the portal frame and no staff links. */
    portal_only?: boolean;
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
    /** Menu entries the server says have nothing for this person (route names); the menu only, never the security. */
    navigation?: { denied: string[] };
    /** Portal pages only: the school name for the header. */
    portalSchool?: string | null;
    flash: {
        message: string | null;
        status: string | null;
        error: string | null;
        approval?: Record<string, unknown> | null;
        portal_invite?: { code: string; expires_at: string } | null;
    };
    [key: string]: unknown;
}

export interface User {
    id: number;
    name: string;
    /** Null for a parent who signs in by phone only. */
    email: string | null;
    email_verified_at: string | null;
    avatar?: string;
    /** Staff lists only: a plain flag for the avatar; the file path is never sent. */
    has_photo?: boolean;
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

export type AssessmentPeriod = 'monthly' | 'midterm' | 'endterm';

export interface LevelTerm {
    id: number;
    term_id: number;
    level: TermLevel;
    status: LevelTermStatus;
    is_locked: boolean;
    results_released: boolean;
    allow_edit: boolean;
    unlock_until: string | null;
    current_assessment: AssessmentPeriod | null;
    /** Set by the academic-year show page only. */
    is_current?: boolean;
    can_switch?: boolean;
    can_reopen?: boolean;
    can_window?: boolean;
    can_set_period?: boolean;
    /** Decided by the server, so the browser clock plays no part. */
    edit_window_open?: boolean;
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
    /** Plain flag for the avatar; the file path is never sent. */
    has_photo?: boolean;
}

export type PreferredChannel = 'sms' | 'whatsapp' | 'email';

export interface GuardianMatch {
    id: number;
    name: string;
    masked_phone: string | null;
    masked_email: string | null;
    /** The guardian already has a portal account, so a link shows this child to them at once. */
    can_sign_in?: boolean;
}

export interface GuardianPivot {
    relation: string;
    is_primary: boolean;
    receive_reports: boolean;
}

export interface Guardian {
    id: number;
    full_name: string;
    phone: string | null;
    phone_e164: string | null;
    whatsapp: string | null;
    email: string | null;
    preferred_channel: PreferredChannel;
    receive_reports: boolean;
    is_primary: boolean;
    address: string | null;
    occupation: string | null;
    notes: string | null;
    user_id: number | null;
    created_by: number | null;
    created_at: string;
    updated_at: string;
    pivot?: GuardianPivot;
}

export type StudentStatus = 'active' | 'left';
export type EnrollmentStatus = 'active' | 'promoted' | 'repeated' | 'transferred' | 'graduated' | 'left';
export type LeaveRequestStatus = 'pending' | 'approved' | 'rejected';
export type ClassStaffRole = 'homeroom' | 'assistant';

export interface ClassStaff {
    id: number;
    class_id: number;
    user_id: number;
    role: ClassStaffRole;
    created_at: string;
    updated_at: string;
    school_class?: SchoolClass;
    user?: User;
}

export interface Enrollment {
    id: number;
    student_id: number;
    academic_year_id: number;
    class_id: number;
    status: EnrollmentStatus;
    starts_on: string;
    ends_on: string | null;
    created_at: string;
    updated_at: string;
    school_class?: SchoolClass;
    academic_year?: AcademicYear;
}

export interface StudentLeaveRequest {
    id: number;
    student_id: number;
    class_id: number;
    requested_by: number;
    leave_date: string;
    reason: string;
    status: LeaveRequestStatus;
    reviewed_by: number | null;
    review_note: string | null;
    reviewed_at: string | null;
    created_at: string;
    updated_at: string;
    student?: Student;
    requester?: User;
    reviewer?: User;
    school_class?: SchoolClass;
}

export interface Student {
    id: number;
    admission_number: string;
    first_name: string;
    last_name: string;
    preferred_name: string | null;
    date_of_birth: string;
    gender: 'M' | 'F';
    nationality: string;
    house: string | null;
    photo_path: string | null;
    status: StudentStatus;
    left_at: string | null;
    left_reason: string | null;
    created_at: string;
    updated_at: string;
    full_name?: string;
    active_enrollment?: Enrollment | null;
    enrollments?: Enrollment[];
    leave_requests?: StudentLeaveRequest[];
    guardians?: Guardian[];
    siblings?: Student[];
}

export interface Subject {
    id: number;
    section_id: number;
    name: string;
    code: string | null;
    subject_type: string | null;
    category: string | null;
    is_optional: boolean;
    is_active: boolean;
    created_at: string;
    updated_at: string;
    section?: Section;
}

export interface TeacherAssignment {
    id: number;
    user_id: number;
    class_id: number;
    subject_id: number;
    academic_year_id: number;
    created_at: string;
    updated_at: string;
    user?: User;
    subject?: Subject;
    academic_year?: AcademicYear;
    school_class?: SchoolClass;
}

export interface StudentSubject {
    id: number;
    student_id: number;
    subject_id: number;
    class_id: number;
    academic_year_id: number;
    assigned_by: number | null;
    assigned_at: string;
    student?: Student;
    subject?: Subject;
    school_class?: SchoolClass;
    academic_year?: AcademicYear;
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

export type PermissionSource = 'role_default' | 'extra_grant' | 'revoked' | 'none';

/** module name => permission key => label */
export type PermissionCatalog = Record<string, Record<string, string>>;

/** permission key => one-line plain-language description */
export type PermissionDescriptions = Record<string, string>;

export interface AccessHistoryEntry {
    id: number;
    actor: string;
    action: string;
    detail: string | null;
    reason: string | null;
    at: string | null;
}

/** What a section leader may see of a staff member. */
export interface LimitedStaffMember {
    id: number;
    name: string;
    roles: { name: string }[];
    sections: { id: number; name: string }[];
    staff_profile: { job_title: string | null };
    has_photo?: boolean;
}

export interface RoleColumn {
    name: string;
    permissions: string[];
    version: string;
    editable: boolean;
}

/** One row of the Roles list (identity.roles.index). */
export interface RoleRow {
    name: string;
    label: string;
    description: string | null;
    rank: number;
    is_system: boolean;
    managers_may_assign: boolean;
    holders: number;
    permission_count: number;
    can_edit_permissions: boolean;
    can_edit: boolean;
}

/** The custom role the edit page loads. */
export interface CustomRole {
    name: string;
    label: string;
    description: string | null;
    level: 'staff' | 'leader';
    managers_may_assign: boolean;
    permissions: string[];
    version: string;
    holders: number;
}

/** The "Sections" card of a staff profile, decided by the server (Identity\Support\SectionsCard). Keys of the maps are section ids. */
export interface SectionsCardData {
    sections: { id: number; name: string }[];
    held: number[];
    /** Why a section cannot be ticked (outside your sections, or not allowed for this person's role). */
    disabled: Record<string, string>;
    /** Held sections a manager cannot take away yet, with the reason. */
    locked: Record<string, string>;
    /** Held sections an admin may take away but should know about. */
    warnings: Record<string, string>;
    /** Only an admin may leave a person with no section. */
    canEmpty: boolean;
    version: string;
}
