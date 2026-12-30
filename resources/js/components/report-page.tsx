import { t } from '@/lib/i18n';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { FormField } from '@/components/form-field';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { periodNames, periodQuery } from '@/lib/reports';
import { cn } from '@/lib/utils';
import { anomalies, index, margins, returns, sellers } from '@/routes/reports';
import type { Permission, ReportPeriod, ReportPeriodKind } from '@/types';

const sections = {
    vendite: { title: t('Vendite'), route: index },
    venditori: { title: t('Venditori'), route: sellers },
    margini: { title: t('Margini'), route: margins, permission: 'costs.view' },
    resi: { title: t('Resi'), route: returns },
    anomalie: { title: t('Anomalie'), route: anomalies },
} satisfies Record<
    string,
    { title: string; route: typeof index; permission?: Permission }
>;

type Section = keyof typeof sections;

type Props = {
    section: Section;
    title: string;
    description: string;
    period: ReportPeriod;
    /** I filtri della pagina, che restano cambiando periodo e vanno nel CSV. */
    query?: Record<string, string | number>;
    /** Falso per chi vede solo i propri numeri: le altre pagine non sono per lui. */
    all?: boolean;
    children: ReactNode;
};

/** Ciò che i report hanno in comune: pagine, periodo ed esportazione. */
export function ReportPage({
    section,
    title,
    description,
    period,
    query = {},
    all = true,
    children,
}: Props) {
    const { auth } = usePage().props;
    const { route } = sections[section];

    return (
        <>
            <Head title={title} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={title}
                    description={description}
                    actions={
                        <Button variant="outline" size="lg" asChild>
                            {/* Un file si scarica: non è una pagina da aprire con Inertia. */}
                            <a
                                href={route.url({
                                    query: {
                                        ...periodQuery(period),
                                        ...query,
                                        formato: 'csv',
                                    },
                                })}
                                download
                            >
                                <Download />
                                {t('Esporta CSV')}
                            </a>
                        </Button>
                    }
                />
                {all && (
                    <nav
                        aria-label={t('Report')}
                        className="flex flex-wrap gap-x-1 border-b"
                    >
                        {Object.entries(sections).map(([key, item]) =>
                            'permission' in item &&
                            !auth.user.permissions.includes(
                                item.permission,
                            ) ? null : (
                                <Link
                                    key={key}
                                    href={item.route({
                                        query: periodQuery(period),
                                    })}
                                    aria-current={
                                        key === section ? 'page' : undefined
                                    }
                                    className={cn(
                                        '-mb-px inline-flex min-h-11 items-center rounded-t-md border-b-2 border-transparent px-3 text-sm outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50',
                                        key === section
                                            ? 'border-primary font-semibold'
                                            : 'text-muted-foreground hover:text-foreground',
                                    )}
                                >
                                    {item.title}
                                </Link>
                            ),
                        )}
                    </nav>
                )}
                <PeriodPicker
                    key={`${period.kind}${period.from}${period.to}`}
                    period={period}
                    href={(next) => route.url({ query: { ...next, ...query } })}
                />
                {children}
            </div>
        </>
    );
}

function PeriodPicker({
    period,
    href,
}: {
    period: ReportPeriod;
    href: (query: Record<string, string>) => string;
}) {
    const [choosing, setChoosing] = useState(period.kind === 'date');
    const [from, setFrom] = useState(period.from);
    const [to, setTo] = useState(period.to);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(href(periodQuery({ kind: 'date', from, to })));
    };

    return (
        <section aria-label={t('Periodo')} className="flex flex-col gap-3">
            <div className="grid grid-cols-3 gap-2 sm:flex sm:flex-wrap">
                {(Object.keys(periodNames) as ReportPeriodKind[]).map((kind) =>
                    kind === 'date' ? (
                        <Button
                            key={kind}
                            type="button"
                            variant={
                                period.kind === kind ? 'default' : 'outline'
                            }
                            className="h-11"
                            aria-expanded={choosing}
                            onClick={() => setChoosing(!choosing)}
                        >
                            {periodNames[kind]}…
                        </Button>
                    ) : (
                        <Button
                            key={kind}
                            variant={
                                period.kind === kind ? 'default' : 'outline'
                            }
                            className="h-11"
                            asChild
                        >
                            <Link
                                href={href({ periodo: kind })}
                                aria-current={
                                    period.kind === kind ? 'true' : undefined
                                }
                            >
                                {periodNames[kind]}
                            </Link>
                        </Button>
                    ),
                )}
            </div>
            {choosing && (
                <form
                    onSubmit={submit}
                    className="grid grid-cols-2 items-end gap-2 sm:flex"
                >
                    <FormField label={t('Dal')} id="dal">
                        <Input
                            id="dal"
                            type="date"
                            required
                            className="h-11"
                            value={from}
                            onChange={(event) => setFrom(event.target.value)}
                        />
                    </FormField>
                    <FormField label={t('Al')} id="al">
                        <Input
                            id="al"
                            type="date"
                            required
                            className="h-11"
                            value={to}
                            onChange={(event) => setTo(event.target.value)}
                        />
                    </FormField>
                    <Button
                        type="submit"
                        size="lg"
                        className="col-span-2 sm:col-span-1"
                    >
                        {t('Mostra')}
                    </Button>
                </form>
            )}
            <p className="text-sm">
                <span className="inline-block font-medium first-letter:uppercase">
                    {period.label}
                </span>
                {period.running && `, ${t('fino ad adesso')}`}
            </p>
        </section>
    );
}

/** Un titolo di sezione con la sua spiegazione. */
export function ReportSection({
    id,
    title,
    description,
    children,
}: {
    id: string;
    title: string;
    description?: string;
    children: ReactNode;
}) {
    return (
        <section
            id={id}
            aria-labelledby={`${id}-titolo`}
            className="flex flex-col gap-3"
        >
            <div className="space-y-1">
                <h2 id={`${id}-titolo`} className="text-lg font-semibold">
                    {title}
                </h2>
                {description && (
                    <p className="text-sm text-muted-foreground">
                        {description}
                    </p>
                )}
            </div>
            {children}
        </section>
    );
}
