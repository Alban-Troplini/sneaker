const MAX_SIDE = 1200;
const QUALITY = 0.85;

/**
 * Riduce la foto prima dell'invio: quelle del telefono pesano anche 10 MB,
 * mentre PHP ne accetta 2. Se il browser non sa leggerla la manda com'è
 * e decide il server.
 */
export async function shrinkPhoto(file: File): Promise<File> {
    try {
        const bitmap = await createImageBitmap(file);
        const scale = Math.min(
            1,
            MAX_SIDE / Math.max(bitmap.width, bitmap.height),
        );
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);

        const context = canvas.getContext('2d');

        if (!context) {
            return file;
        }

        // Il JPEG non ha trasparenza: senza sfondo diventerebbe nera.
        context.fillStyle = '#fff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        bitmap.close();

        const blob = await new Promise<Blob | null>((resolve) => {
            canvas.toBlob(resolve, 'image/jpeg', QUALITY);
        });

        return blob
            ? new File([blob], 'foto.jpg', { type: 'image/jpeg' })
            : file;
    } catch {
        return file;
    }
}
