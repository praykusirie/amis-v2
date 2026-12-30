import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { type LucideIcon } from 'lucide-react';
import { type ReactNode } from 'react';

interface Props {
    /** The button label and the dialog title, for example "Assign teacher". */
    label: string;
    description: string;
    icon: LucideIcon;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** The form. The page owns its fields, saving and errors; this only holds it. */
    children: ReactNode;
    /** A wider pop-up for forms with several parts. */
    wide?: boolean;
}

/** The header button that opens an assign form in a pop-up. The trigger is a real button, so focus returns to it when the pop-up closes. */
export function AssignDialog({ label, description, icon: Icon, open, onOpenChange, children, wide }: Props) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogTrigger asChild>
                <Button className="max-md:h-11">
                    <Icon aria-hidden /> {label}
                </Button>
            </DialogTrigger>
            <DialogContent className={cn('max-h-[90vh] overflow-y-auto', wide ? 'sm:max-w-2xl' : 'sm:max-w-md')}>
                <DialogHeader>
                    <DialogTitle>{label}</DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>
                {children}
            </DialogContent>
        </Dialog>
    );
}
