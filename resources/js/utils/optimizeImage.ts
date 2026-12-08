const MAX_DIMENSION = 800;
const OUTPUT_QUALITY = 0.86;

/**
 * Shrinks a portrait before upload so large phone or studio photos stay well under
 * the server's size limit. Falls back to the original file when the browser cannot
 * decode or re-encode it, letting server validation report any problem.
 */
export async function optimizeImage(file: File): Promise<File> {
    if (!file.type.startsWith('image/')) {
        return file;
    }

    try {
        const bitmap = await createImageBitmap(file);
        const scale = Math.min(1, MAX_DIMENSION / Math.max(bitmap.width, bitmap.height));
        const width = Math.max(1, Math.round(bitmap.width * scale));
        const height = Math.max(1, Math.round(bitmap.height * scale));
        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        const context = canvas.getContext('2d');
        if (!context) {
            bitmap.close();

            return file;
        }

        context.drawImage(bitmap, 0, 0, width, height);
        bitmap.close();

        const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/webp', OUTPUT_QUALITY))
            ?? await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/jpeg', OUTPUT_QUALITY));
        if (!blob || blob.size >= file.size) {
            return file;
        }

        const extension = blob.type === 'image/webp' ? 'webp' : 'jpg';
        const baseName = file.name.replace(/\.[^.]+$/, '') || 'candidate-photo';

        return new File([blob], `${baseName}.${extension}`, { type: blob.type, lastModified: Date.now() });
    } catch {
        return file;
    }
}
