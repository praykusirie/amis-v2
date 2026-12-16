import InputError from '@/components/input-error';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';

interface Props {
    id: string;
    label: string;
    checked: boolean;
    onChange: (checked: boolean) => void;
    helper?: string;
    error?: string;
}

/** A yes/no field. The whole row is the click target (44 px). */
export function CheckField({ id, label, checked, onChange, helper, error }: Props) {
    const describedBy = [helper && `${id}-helper`, error && `${id}-error`].filter(Boolean).join(' ') || undefined;

    return (
        <div className="space-y-1">
            <div className="flex min-h-11 items-center gap-3">
                <Checkbox
                    id={id}
                    checked={checked}
                    onCheckedChange={(c) => onChange(c === true)}
                    aria-invalid={!!error}
                    aria-describedby={describedBy}
                />
                <Label htmlFor={id} className="flex-1 py-2">
                    {label}
                </Label>
            </div>
            {helper && (
                <p id={`${id}-helper`} className="text-muted-foreground text-sm">
                    {helper}
                </p>
            )}
            <InputError id={`${id}-error`} message={error} />
        </div>
    );
}
