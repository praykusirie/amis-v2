import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

interface Props {
    id: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    hint: string;
}

export default function ReasonField({ id, value, onChange, error, hint }: Props) {
    return (
        <div className="max-w-xl space-y-1">
            <Label htmlFor={id}>Reason</Label>
            <Textarea id={id} value={value} onChange={(e) => onChange(e.target.value)} maxLength={500} />
            <p className="text-muted-foreground text-xs">{hint}</p>
            <InputError message={error} />
        </div>
    );
}
