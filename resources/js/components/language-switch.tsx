import { router, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { language, t } from '@/lib/i18n';
import { update } from '@/routes/language';

type Props = {
    /** Cosa si è già toccato nella pagina, da ritrovare dopo il cambio. */
    keep?: { persona: number | null; cassa: number | null };
};

/** IT / SQ, per le pagine prima dell'accesso. */
export function LanguageSwitch({ keep }: Props) {
    const { languages } = usePage().props;

    return (
        <div
            role="group"
            aria-label={t('Lingua')}
            className="flex justify-center gap-2"
        >
            {languages.map(({ code, name }) => (
                <Button
                    key={code}
                    type="button"
                    variant={code === language ? 'default' : 'outline'}
                    className="h-11 min-w-14 uppercase"
                    lang={code}
                    aria-label={name}
                    aria-pressed={code === language}
                    onClick={() =>
                        router.put(update.url(), { language: code, ...keep })
                    }
                >
                    {code}
                </Button>
            ))}
        </div>
    );
}
