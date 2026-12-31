import { FileField } from '@/components/form/file-field';
import { FormField } from '@/components/form/form-field';
import { TextField } from '@/components/form/text-field';
import { Textarea } from '@/components/ui/textarea';

export interface PaperData {
    title: string;
    copies_required: string;
    printing_instructions: string;
    needed_by: string;
    file: File | null;
}

export interface PaperLimits {
    max_mb: string;
    types: string[];
    max_copies: number;
}

interface Props {
    data: PaperData;
    set: (values: Partial<PaperData>) => void;
    errors: Record<string, string | undefined>;
    limits: PaperLimits;
    fileLabel: string;
}

export function isOverSize(file: File | null, limits: PaperLimits): boolean {
    return file !== null && file.size > Number(limits.max_mb) * 1048576;
}

/** What every job sent to print carries, on the exam form and the worksheet form alike. */
export function PaperFields({ data, set, errors, limits, fileLabel }: Props) {
    return (
        <>
            <TextField
                id="title"
                label="Title"
                required
                maxLength={255}
                value={data.title}
                onChange={(v) => set({ title: v })}
                error={errors.title}
            />
            <TextField
                id="copies_required"
                label="Copies"
                type="number"
                inputMode="numeric"
                required
                helper={`1 to ${limits.max_copies}.`}
                value={data.copies_required}
                onChange={(v) => set({ copies_required: v })}
                error={errors.copies_required}
            />
            <TextField
                id="needed_by"
                label="Needed by"
                type="date"
                required
                value={data.needed_by}
                onChange={(v) => set({ needed_by: v })}
                error={errors.needed_by}
            />
            <FormField id="printing_instructions" label="Printing instructions" error={errors.printing_instructions}>
                {(c) => (
                    <Textarea
                        {...c}
                        rows={3}
                        maxLength={2000}
                        value={data.printing_instructions}
                        onChange={(e) => set({ printing_instructions: e.target.value })}
                    />
                )}
            </FormField>
            <FileField
                id="file"
                label={fileLabel}
                files={data.file ? [data.file] : []}
                onChange={(files) => set({ file: files.at(-1) ?? null })}
                maxFiles={1}
                limitsText={`At most ${limits.max_mb} MB.`}
                typesText={limits.types.join(', ').toUpperCase()}
                accept={limits.types.map((t) => `.${t}`).join(',')}
                error={errors.file ?? (isOverSize(data.file, limits) ? `The file is larger than ${limits.max_mb} MB.` : undefined)}
            />
        </>
    );
}
