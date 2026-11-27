import { useId } from 'react';
import type { ReactNode, SelectHTMLAttributes } from 'react';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

export function QuestionField({
    label,
    error,
    children,
}: {
    label: string;
    error?: string;
    children: (id: string) => ReactNode;
}) {
    const id = useId();

    return (
        <div className="min-w-0 space-y-2">
            <Label htmlFor={id}>{label}</Label>
            {children(id)}
            <InputError message={error} />
        </div>
    );
}

export function QuestionSelect({
    className,
    ...props
}: SelectHTMLAttributes<HTMLSelectElement>) {
    return (
        <select
            {...props}
            className={cn(
                'h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs focus-visible:ring-2 focus-visible:ring-ring',
                className,
            )}
        />
    );
}
