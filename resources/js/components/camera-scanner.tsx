import { t } from '@/lib/i18n';
import { Camera } from 'lucide-react';
import { useEffect, useEffectEvent, useRef, useState } from 'react';
import { TillDialog } from '@/components/till-dialog';
import { Button } from '@/components/ui/button';
import {
    cameraProblem,
    canScanWithCamera,
    createQrDetector,
} from '@/lib/qr-camera';
import { scanCode } from '@/lib/scan';

/** Tra un tentativo e l'altro: abbastanza per leggere subito senza scaldare il telefono. */
const EVERY_MS = 120;

/** Lo stesso codice conta di nuovo solo dopo essere uscito dall'inquadratura. */
const GONE_AFTER_MS = 1200;

type Props = {
    onCode: (code: string) => void;
    /** Resta aperta e legge un codice dopo l'altro; altrimenti si chiude al primo. */
    continuous?: boolean;
    /** Dove va il cursore quando si chiude. */
    onClosed?: () => void;
};

/**
 * Il pulsante che apre la fotocamera per leggere un QR. Compare solo dove il
 * browser sa farlo da solo.
 */
export function CameraButton({ onCode, continuous = false, onClosed }: Props) {
    const [available, setAvailable] = useState(false);
    const [open, setOpen] = useState(false);

    useEffect(() => {
        let current = true;
        void canScanWithCamera().then((can) => current && setAvailable(can));

        return () => {
            current = false;
        };
    }, []);

    if (!available) {
        return null;
    }

    return (
        <>
            <Button
                type="button"
                variant="outline"
                size="icon"
                className="shrink-0"
                aria-label={t('Leggi il QR con la fotocamera')}
                onClick={() => setOpen(true)}
            >
                <Camera />
            </Button>
            {open && (
                <TillDialog
                    title={t('Inquadra il QR')}
                    description={
                        continuous
                            ? t(
                                  'Ogni lettura aggiunge un pezzo. Per rileggere lo stesso codice, spostati e inquadralo di nuovo.',
                              )
                            : undefined
                    }
                    onClose={() => setOpen(false)}
                    onClosed={() => onClosed?.()}
                >
                    <CameraView
                        onCode={(code) => {
                            if (!continuous) {
                                setOpen(false);
                            }

                            onCode(code);
                        }}
                    />
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => setOpen(false)}
                    >
                        {t('Chiudi')}
                    </Button>
                </TillDialog>
            )}
        </>
    );
}

function CameraView({ onCode }: Pick<Props, 'onCode'>) {
    const video = useRef<HTMLVideoElement>(null);
    const [problem, setProblem] = useState<string | null>(null);
    const [message, setMessage] = useState(t('Avvio la fotocamera…'));

    const found = useEffectEvent((text: string) => {
        const code = scanCode(text);

        if (code === null) {
            setMessage(t('Questo QR non è del negozio.'));

            return;
        }

        // Nel rumore del negozio un tocco si sente meglio di un suono.
        navigator.vibrate?.(60);
        setMessage(t('Letto :code', { code: code.toUpperCase() }));
        onCode(code);
    });

    useEffect(() => {
        let stopped = false;
        let stream: MediaStream | null = null;
        let timer: number | undefined;
        let last = { text: '', at: 0 };

        const start = async () => {
            try {
                stream = await navigator.mediaDevices.getUserMedia({
                    audio: false,
                    video: { facingMode: 'environment' },
                });

                const element = video.current;

                // Chiusa mentre il browser chiedeva il permesso.
                if (stopped || !element) {
                    stream.getTracks().forEach((track) => track.stop());

                    return;
                }

                element.srcObject = stream;
                await element.play();
                setMessage(t('Tieni il QR al centro.'));
                void look(element, createQrDetector());
            } catch (error) {
                if (!stopped) {
                    setProblem(cameraProblem(error));
                }
            }
        };

        const look = async (
            element: HTMLVideoElement,
            detector: ReturnType<typeof createQrDetector>,
        ) => {
            try {
                const text = (await detector.detect(element))[0]?.rawValue;
                const now = Date.now();

                if (text !== undefined && !stopped) {
                    const isNew =
                        text !== last.text || now - last.at > GONE_AFTER_MS;
                    last = { text, at: now };

                    if (isNew) {
                        found(text);
                    }
                }
            } catch {
                // Un'immagine non ancora pronta: vale la prossima.
            }

            if (!stopped) {
                timer = window.setTimeout(
                    () => void look(element, detector),
                    EVERY_MS,
                );
            }
        };

        void start();

        return () => {
            stopped = true;
            window.clearTimeout(timer);
            stream?.getTracks().forEach((track) => track.stop());
        };
    }, []);

    if (problem !== null) {
        return (
            <p role="alert" className="text-sm text-destructive">
                {problem}
            </p>
        );
    }

    return (
        <div className="flex flex-col gap-3">
            <video
                ref={video}
                muted
                playsInline
                aria-label={t('Immagine della fotocamera')}
                className="aspect-square max-h-[60svh] w-full rounded-xl bg-muted object-cover"
            />
            <p role="status" className="text-center text-sm font-medium">
                {message}
            </p>
        </div>
    );
}
