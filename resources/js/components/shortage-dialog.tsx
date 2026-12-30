import { t } from '@/lib/i18n';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';

type Props = {
    /** Una riga per ogni taglia che non basta; se manca, la finestra è chiusa. */
    message: string | undefined;
    processing: boolean;
    onCancel: () => void;
    onConfirm: () => void;
};

/** L'avviso quando escono più pezzi di quelli che risultano. */
export function ShortageDialog({
    message,
    processing,
    onCancel,
    onConfirm,
}: Props) {
    return (
        <Dialog
            open={message !== undefined}
            onOpenChange={(open) => !open && onCancel()}
        >
            <DialogContent>
                <DialogTitle>{t('I pezzi non bastano')}</DialogTitle>
                <DialogDescription className="max-h-60 overflow-y-auto whitespace-pre-line">
                    {message}
                </DialogDescription>
                <p className="text-sm">
                    {t(
                        'Se i pezzi ci sono davvero puoi proseguire: la giacenza andrà sotto zero, finché non si corregge con una rettifica o un inventario.',
                    )}
                </p>
                <DialogFooter className="gap-2">
                    <Button variant="secondary" onClick={onCancel}>
                        {t('Torna al modulo')}
                    </Button>
                    <Button disabled={processing} onClick={onConfirm}>
                        {t('Prosegui lo stesso')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
