import type { PDFDocumentProxy } from 'pdfjs-dist';
import workerUrl from 'pdfjs-dist/build/pdf.worker.min.mjs?url';

/** pdf.js erst laden, wenn ein PDF angezeigt wird; Decoder und Schriften kommen von der eigenen Adresse. */
export async function openPdf(data: ArrayBuffer): Promise<PDFDocumentProxy> {
    const pdfjs = await import('pdfjs-dist');
    pdfjs.GlobalWorkerOptions.workerSrc = workerUrl;

    return pdfjs.getDocument({
        data,
        wasmUrl: '/vendor/pdfjs/wasm/',
        standardFontDataUrl: '/vendor/pdfjs/standard_fonts/',
        cMapUrl: '/vendor/pdfjs/cmaps/',
        cMapPacked: true,
    }).promise;
}
