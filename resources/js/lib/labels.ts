import { type EnrollmentStatus, type LeaveRequestStatus, type TermLevel } from '@/types';

/** Sentence-case labels for raw keys. Never show the key itself. */
export const LEVEL_LABEL: Record<TermLevel, string> = { primary: 'Primary', secondary: 'Secondary' };

export const ENROLLMENT_LABEL: Record<EnrollmentStatus, string> = {
    active: 'Active',
    promoted: 'Promoted',
    repeated: 'Repeated year',
    transferred: 'Transferred',
    graduated: 'Graduated',
    left: 'Left',
};

/** Repeated is a neutral outcome, not a success and not an error. */
export const ENROLLMENT_VARIANT = {
    active: 'active',
    promoted: 'success',
    repeated: 'inactive',
    transferred: 'inactive',
    graduated: 'success',
    left: 'inactive',
} as const;

export const LEAVE_LABEL: Record<LeaveRequestStatus, string> = { pending: 'Pending', approved: 'Approved', rejected: 'Rejected' };
export const LEAVE_VARIANT = { pending: 'pending', approved: 'success', rejected: 'error' } as const;
