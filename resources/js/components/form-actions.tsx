import { t } from '@/lib/i18n';
import type { InertiaLinkProps } from '@inertiajs/react';
import { Link, router } from '@inertiajs/react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';

type Props = {
    submitLabel: string;
    processing: boolean;
    cancelHref: NonNullable<InertiaLinkProps['href']>;
    /** Se manca, il pulsante Elimina non compare. */
    deletion?: { url: string; title: string };
};

/** Salva, Annulla ed Elimina in fondo a un modulo. */
export function FormActions({
    submitLabel,
    processing,
    cancelHref,
    deletion,
}: Props) {
    return (
        <div className="flex flex-col gap-2 sm:flex-row">
            <Button type="submit" disabled={processing}>
                {processing && <Spinner />}
                {submitLabel}
            </Button>
            <Button variant="secondary" asChild>
                <Link href={cancelHref}>{t('Annulla')}</Link>
            </Button>
            {deletion && (
                <div className="flex flex-col sm:ml-auto">
                    <ConfirmDialog
                        trigger={
                            <Button type="button" variant="outline">
                                {t('Elimina')}
                            </Button>
                        }
                        title={deletion.title}
                        description={t("L'operazione non si può annullare.")}
                        confirmLabel={t('Elimina')}
                        destructive
                        onConfirm={() => router.delete(deletion.url)}
                    />
                </div>
            )}
        </div>
    );
}
