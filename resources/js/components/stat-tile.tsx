import type { InertiaLinkProps } from '@inertiajs/react';
import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

type Props = {
    label: string;
    value: ReactNode;
    /** Cosa vuol dire il numero, o con cosa si confronta. */
    children?: ReactNode;
    /** Qualcosa da controllare: lo dice il testo, il colore lo fa notare. */
    alert?: boolean;
    /** La pagina con il dettaglio: allora si tocca tutto il riquadro. */
    href?: NonNullable<InertiaLinkProps['href']>;
};

/** Un numero grande con la sua spiegazione. */
export function StatTile({ label, value, children, alert, href }: Props) {
    const content = (
        <>
            <span className="flex items-center justify-between gap-2 text-sm text-muted-foreground">
                {label}
                {href && (
                    <ChevronRight
                        aria-hidden="true"
                        className="size-4 shrink-0"
                    />
                )}
            </span>
            <span className="text-2xl font-semibold tracking-tight wrap-anywhere tabular-nums">
                {value}
            </span>
            {children && (
                <span className="flex flex-col gap-0.5 text-sm wrap-anywhere text-muted-foreground">
                    {children}
                </span>
            )}
        </>
    );
    const className = cn(
        'flex min-w-0 flex-col gap-1 rounded-xl border bg-card p-4',
        alert && 'border-warning-foreground/40 bg-warning',
    );

    return href ? (
        <Link
            href={href}
            className={cn(
                className,
                'outline-none hover:border-ring focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50',
            )}
        >
            {content}
        </Link>
    ) : (
        <div className={className}>{content}</div>
    );
}
