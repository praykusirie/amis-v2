import { FormField } from '@/components/form/form-field';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';

/** Radix Select cannot hold value="" on an item, so "nothing chosen" is the empty string outside and this sentinel inside. */
const NONE = '__none__';

interface Props {
    id: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    options: { value: string; label: string }[];
    placeholder: string;
    required?: boolean;
    helper?: string;
    error?: string;
    /** Adds a "None" row so an optional value can be cleared. */
    clearLabel?: string;
}

export function SelectField({ id, label, value, onChange, options, placeholder, required, helper, error, clearLabel }: Props) {
    return (
        <FormField id={id} label={label} required={required} helper={helper} error={error}>
            {(control) => (
                <Select value={value} onValueChange={(v) => onChange(v === NONE ? '' : v)}>
                    <SelectTrigger {...control} className="w-full max-md:h-11">
                        <SelectValue placeholder={placeholder} />
                    </SelectTrigger>
                    <SelectContent>
                        {clearLabel && <SelectItem value={NONE}>{clearLabel}</SelectItem>}
                        {options.map((o) => (
                            <SelectItem key={o.value} value={o.value}>
                                {o.label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            )}
        </FormField>
    );
}
