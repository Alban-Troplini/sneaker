import { t } from '@/lib/i18n';
import { useEffect, useRef, useState } from 'react';
import InputError from '@/components/input-error';
import { ProductPhoto } from '@/components/product-photo';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { shrinkPhoto } from '@/lib/image';

type Props = {
    /** La foto già salvata, se c'è e non è stata tolta. */
    savedUrl: string | null;
    file: File | null;
    onChange: (file: File | null) => void;
    onRemove: () => void;
    error?: string;
};

export function PhotoField({
    savedUrl,
    file,
    onChange,
    onRemove,
    error,
}: Props) {
    const input = useRef<HTMLInputElement>(null);
    const [preview, setPreview] = useState<string | null>(null);

    useEffect(() => () => revoke(preview), [preview]);

    const choose = async (chosen: File | undefined) => {
        if (!chosen) {
            return;
        }

        const photo = await shrinkPhoto(chosen);
        setPreview(URL.createObjectURL(photo));
        onChange(photo);
    };

    const url = file ? preview : savedUrl;

    return (
        <div className="grid gap-2">
            <Label htmlFor="photo">{t('Foto (facoltativa)')}</Label>
            <div className="flex items-center gap-4">
                <ProductPhoto
                    url={url}
                    alt={t('Foto del prodotto')}
                    className="size-28"
                />
                <div className="flex flex-col gap-2">
                    <input
                        ref={input}
                        id="photo"
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        className="sr-only"
                        tabIndex={-1}
                        onChange={(event) => {
                            void choose(event.target.files?.[0]);
                            event.target.value = '';
                        }}
                    />
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => input.current?.click()}
                    >
                        {url ? t('Cambia foto') : t('Aggiungi foto')}
                    </Button>
                    {url && (
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={onRemove}
                        >
                            {t('Togli foto')}
                        </Button>
                    )}
                </div>
            </div>
            <InputError message={error} />
        </div>
    );
}

function revoke(url: string | null): void {
    if (url) {
        URL.revokeObjectURL(url);
    }
}
