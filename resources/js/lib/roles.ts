import { t } from '@/lib/i18n';

const labels: Record<string, string> = {
    admin: t('Amministratore'),
    venditore: t('Venditore'),
};

export function roleLabel(name: string): string {
    return labels[name] ?? name;
}
