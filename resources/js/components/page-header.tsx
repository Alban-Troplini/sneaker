import type { ReactNode } from 'react';

type Props = {
    title: string;
    description?: string;
    /** Pulsanti principali: a tutta larghezza su telefono, a destra da tablet. */
    actions?: ReactNode;
};

export function PageHeader({ title, description, actions }: Props) {
    return (
        <header className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
            <div className="min-w-0 space-y-1">
                <h1 className="text-2xl font-semibold tracking-tight">
                    {title}
                </h1>
                {description && (
                    <p className="text-sm text-muted-foreground">
                        {description}
                    </p>
                )}
            </div>
            {actions && (
                <div className="flex flex-col gap-2 sm:flex-row md:max-w-2/3 md:shrink-0 md:flex-wrap md:justify-end">
                    {actions}
                </div>
            )}
        </header>
    );
}
