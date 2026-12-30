import { t } from '@/lib/i18n';

/**
 * Il lettore di QR già compreso nel browser: c'è in Chrome su Android. Dove
 * manca il pulsante della fotocamera non compare e resta il campo di sempre.
 */
type Detector = {
    detect: (source: HTMLVideoElement) => Promise<{ rawValue: string }[]>;
};

type DetectorClass = {
    new (options: { formats: string[] }): Detector;
    getSupportedFormats: () => Promise<string[]>;
};

function detectorClass(): DetectorClass | undefined {
    return (window as { BarcodeDetector?: DetectorClass }).BarcodeDetector;
}

let supported: Promise<boolean> | null = null;

/** Vero se questo dispositivo sa leggere i QR e può chiedere la fotocamera. */
export function canScanWithCamera(): Promise<boolean> {
    supported ??= (async () => {
        const Detector = detectorClass();

        // Senza HTTPS il browser nasconde la fotocamera alle pagine.
        if (
            !Detector ||
            typeof navigator.mediaDevices?.getUserMedia !== 'function'
        ) {
            return false;
        }

        try {
            return (await Detector.getSupportedFormats()).includes('qr_code');
        } catch {
            return false;
        }
    })();

    return supported;
}

export function createQrDetector(): Detector {
    const Detector = detectorClass();

    if (!Detector) {
        throw new Error('BarcodeDetector non disponibile');
    }

    return new Detector({ formats: ['qr_code'] });
}

/** Perché la fotocamera non parte, in parole semplici. */
export function cameraProblem(error: unknown): string {
    const name = error instanceof DOMException ? error.name : '';

    if (name === 'NotAllowedError') {
        return t(
            'La fotocamera non è permessa. Tocca il lucchetto accanto all’indirizzo per permetterla, oppure scrivi il codice nel campo.',
        );
    }

    if (name === 'NotFoundError' || name === 'OverconstrainedError') {
        return t(
            'Questo dispositivo non ha una fotocamera. Scrivi il codice nel campo.',
        );
    }

    if (name === 'NotReadableError') {
        return t(
            'Un’altra app sta usando la fotocamera. Chiudila e riprova, oppure scrivi il codice nel campo.',
        );
    }

    return t('La fotocamera non parte. Scrivi il codice nel campo.');
}
