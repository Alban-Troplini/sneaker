import type { InertiaLinkProps } from '@inertiajs/react';
import { Link } from '@inertiajs/react';

type Props = {
    href: NonNullable<InertiaLinkProps['href']>;
    label: string;
    detail?: string;
};

/** Prima colonna di un elenco: apre la modifica della riga. */
export function RowLink({ href, label, detail }: Props) {
    return (
        <Link
            href={href}
            className="flex min-h-11 min-w-0 flex-col justify-center"
            aria-label={`Modifica ${label}`}
        >
            <span className="font-medium wrap-break-word text-primary underline underline-offset-4">
                {label}
            </span>
            {detail && (
                <span className="text-xs wrap-break-word text-muted-foreground">
                    {detail}
                </span>
            )}
        </Link>
    );
}
