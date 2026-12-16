import { FormField } from '@/components/form/form-field';
import { Input } from '@/components/ui/input';
import { type HTMLInputTypeAttribute } from 'react';

interface Props {
    id: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    required?: boolean;
    helper?: string;
    type?: HTMLInputTypeAttribute;
    maxLength?: number;
    placeholder?: string;
    autoComplete?: string;
    inputMode?: 'numeric' | 'tel' | 'email' | 'text';
}

/** FormField around a text Input, 44 px tall on phones. */
export function TextField({ id, label, value, onChange, error, required, helper, type, maxLength, placeholder, autoComplete, inputMode }: Props) {
    return (
        <FormField id={id} label={label} required={required} helper={helper} error={error}>
            <Input
                type={type}
                value={value}
                onChange={(e) => onChange(e.target.value)}
                required={required}
                maxLength={maxLength}
                placeholder={placeholder}
                autoComplete={autoComplete}
                inputMode={inputMode}
                className="max-md:h-11"
            />
        </FormField>
    );
}
