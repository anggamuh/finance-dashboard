import { sharpenBars } from './clarity.js';
import { prepareZXingModule, readBarcodes } from 'zxing-wasm/reader';
import wasmUrl from 'zxing-wasm/reader/zxing_reader.wasm?url';

prepareZXingModule({ overrides: { locateFile: () => wasmUrl } });
self.onmessage = async ({ data: { image, options, strength } }) => {
    try {
        const hits = await readBarcodes(sharpenBars(image, strength), options);
        self.postMessage(
            hits.map(({ text, position }) => ({ text, position })),
        );
    } catch {
        self.postMessage(null);
    }
};
