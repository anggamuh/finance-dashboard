// Emphasize the narrow gaps between vertical bars. Average along the bars
// first so a noisy camera pixel is less likely to become a false edge.
// Work on a disposable decoder buffer, never the camera preview.
export function sharpenBars(image, strength) {
    const { width, height, data } = image;
    if (!strength || width < 3 || height < 3) return image;
    const stride = 4 * width;
    const row = new Uint8Array(width);
    const previous = new Uint8Array(width);
    for (let x = 0; x < width; x++) previous[x] = data[4 * x + 1];
    for (let y = 1; y < height - 1; y++) {
        const start = y * stride;
        for (let x = 0; x < width; x++) {
            const i = start + 4 * x + 1;
            const green = data[i];
            row[x] = (previous[x] + 2 * green + data[i + stride] + 2) >> 2;
            previous[x] = green;
        }
        for (let x = 1; x < width - 1; x++) {
            const i = start + 4 * x;
            const edge = 2 * row[x] - row[x - 1] - row[x + 1];
            // ImageData clamps values outside 0–255.
            data[i] = data[i + 1] = data[i + 2] = row[x] + strength * edge;
        }
    }
    return image;
}

// The first two misses already tried the centre and the whole preview.
// Cycle back to unmodified full detail for coloured or noisy labels.
export function detailStrength(misses) {
    return [3, 6, 0][Math.floor(misses / 3) % 3];
}
