import { describe, expect, it } from 'vitest';
import { assignmentKpis, classStaffKpis, enrolmentKpis } from './teaching-kpis';

describe('classStaffKpis', () => {
    it('names the homeroom teacher and counts only assistants', () => {
        const kpi = classStaffKpis([
            { role: 'homeroom', user: { name: 'Ada Demo' } },
            { role: 'assistant', user: { name: 'Bo Demo' } },
            { role: 'assistant', user: { name: 'Cy Demo' } },
        ]);
        expect(kpi).toEqual({ homeroom: 'Ada Demo', assistants: 2 });
    });

    it('shows no homeroom when only assistants are assigned', () => {
        expect(classStaffKpis([{ role: 'assistant', user: { name: 'Bo Demo' } }])).toEqual({ homeroom: null, assistants: 1 });
    });

    it('lists two homeroom teachers and handles an empty class', () => {
        expect(
            classStaffKpis([
                { role: 'homeroom', user: { name: 'A' } },
                { role: 'homeroom', user: { name: 'B' } },
            ]).homeroom,
        ).toBe('A, B');
        expect(classStaffKpis([])).toEqual({ homeroom: null, assistants: 0 });
    });
});

describe('assignmentKpis', () => {
    it('counts distinct teachers and subjects, not rows', () => {
        const rows = [
            { user: { id: 1 }, subject: { id: 10 } },
            { user: { id: 1 }, subject: { id: 11 } },
            { user: { id: 2 }, subject: { id: 10 } },
        ];
        expect(assignmentKpis(rows)).toEqual({ assignments: 3, teachers: 2, subjects: 2 });
    });

    it('ignores rows with a missing teacher or subject when counting people and subjects', () => {
        expect(
            assignmentKpis([
                { user: null, subject: undefined },
                { user: { id: 3 }, subject: { id: 4 } },
            ]),
        ).toEqual({
            assignments: 2,
            teachers: 1,
            subjects: 1,
        });
    });
});

describe('enrolmentKpis', () => {
    it('counts distinct pupils and subjects, not rows', () => {
        const rows = [
            { student: { id: 1 }, subject: { id: 5 } },
            { student: { id: 1 }, subject: { id: 6 } },
            { student: { id: 2 }, subject: { id: 5 } },
        ];
        expect(enrolmentKpis(rows)).toEqual({ enrolments: 3, students: 2, subjects: 2 });
    });

    it('is all zeros for an empty list', () => {
        expect(enrolmentKpis([])).toEqual({ enrolments: 0, students: 0, subjects: 0 });
    });
});
