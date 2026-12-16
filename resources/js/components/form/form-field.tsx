import InputError from '@/components/input-error';
import { Field, FieldDescription, FieldLabel } from '@/components/ui/field';
import { cn } from '@/lib/utils';
import { cloneElement, type ReactElement } from 'react';

export interface ControlProps {
    id: string;
    'aria-invalid': boolean;
    'aria-describedby'?: string;
}

interface Props {
    id: string;
    label: string;
    required?: boolean;
    /** One line that saves a support call, e.g. a phone format. */
    helper?: string;
    error?: string;
    className?: string;
    /** The control. It receives id, aria-invalid and aria-describedby. */
    children: ReactElement<Partial<ControlProps>> | ((props: ControlProps) => ReactElement);
}

/** Label above, optional helper, control, inline error below. Every form field goes through this. */
export function FormField({ id, label, required, helper, error, className, children }: Props) {
    const describedBy = [helper && `${id}-helper`, error && `${id}-error`].filter(Boolean).join(' ') || undefined;
    const control: ControlProps = { id, 'aria-invalid': !!error, 'aria-describedby': describedBy };

    return (
        <Field className={cn('gap-1.5', className)} data-invalid={!!error}>
            <FieldLabel htmlFor={id}>
                {label}
                {required && (
                    <>
                        <span aria-hidden className="text-destructive">
                            *
                        </span>
                        <span className="sr-only">(required)</span>
                    </>
                )}
            </FieldLabel>
            {typeof children === 'function' ? children(control) : cloneElement(children, control)}
            {helper && <FieldDescription id={`${id}-helper`}>{helper}</FieldDescription>}
            <InputError id={`${id}-error`} message={error} />
        </Field>
    );
}
