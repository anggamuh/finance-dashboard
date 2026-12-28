import { prepareZXingModule, readBarcodes } from 'zxing-wasm/reader';
import wasmUrl from 'zxing-wasm/reader/zxing_reader.wasm?url';

prepareZXingModule({ overrides: { locateFile: () => wasmUrl } });
self.onmessage = async ({ data: { image, options } }) => {
    try {
        const hits = await readBarcodes(image, options);
        self.postMessage(
            hits.map(({ text, position }) => ({ text, position })),
        );
    } catch {
        self.postMessage(null);
    }
};
