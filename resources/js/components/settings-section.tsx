import type { ReactNode } from 'react';

type Props = { title: string; description: string; children: ReactNode };

/** Un riquadro delle impostazioni, con il suo pulsante per salvare. */
export function SettingsSection({ title, description, children }: Props) {
    return (
        <section className="grid gap-5 rounded-xl border bg-card p-4 md:p-6">
            <div className="space-y-1">
                <h2 className="text-lg font-semibold">{title}</h2>
                <p className="text-sm text-muted-foreground">{description}</p>
            </div>
            {children}
        </section>
    );
}
