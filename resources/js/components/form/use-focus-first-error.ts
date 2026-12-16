import { useEffect } from 'react';

/** After a failed submit, focus the first invalid field in page order (Inertia gives a fresh errors object each time). */
export function useFocusFirstError(errors: Record<string, string | undefined>) {
    useEffect(() => {
        const fields = Object.keys(errors)
            .filter((k) => errors[k])
            .map((k) => document.getElementById(k))
            .filter((el): el is HTMLElement => el !== null);
        fields.sort((a, b) => (a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1));
        fields[0]?.focus();
    }, [errors]);
}
