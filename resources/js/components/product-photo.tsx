import { ImageOff } from 'lucide-react';
import { cn } from '@/lib/utils';

type Props = {
    url: string | null;
    /** Vuoto se accanto c'è già il nome del prodotto. */
    alt?: string;
    className?: string;
};

export function ProductPhoto({ url, alt = '', className }: Props) {
    const box = cn('size-14 shrink-0 rounded-md border bg-white', className);

    if (url === null) {
        return (
            <div
                className={cn(
                    box,
                    'flex items-center justify-center bg-muted text-muted-foreground',
                )}
            >
                <ImageOff className="size-5" aria-hidden="true" />
            </div>
        );
    }

    return (
        <img
            src={url}
            alt={alt}
            loading="lazy"
            className={cn(box, 'object-contain')}
        />
    );
}
