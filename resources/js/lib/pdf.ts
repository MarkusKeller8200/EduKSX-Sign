import type { PDFDocumentProxy } from 'pdfjs-dist';
import workerUrl from 'pdfjs-dist/build/pdf.worker.min.mjs?url';

/**
 * pdf.js erst laden, wenn ein PDF angezeigt wird; Decoder und Schriften kommen von der eigenen Adresse. Die Datei kommt im
 * Strom und in Ausschnitten, damit die erste Seite einer grossen Datei nicht auf den Rest wartet.
 */
export async function openPdf(url: string): Promise<PDFDocumentProxy> {
    const pdfjs = await import('pdfjs-dist');
    pdfjs.GlobalWorkerOptions.workerSrc = workerUrl;

    return pdfjs.getDocument({
        url: new URL(url, window.location.href).href,
        rangeChunkSize: 512 * 1024,
        wasmUrl: '/vendor/pdfjs/wasm/',
        standardFontDataUrl: '/vendor/pdfjs/standard_fonts/',
        cMapUrl: '/vendor/pdfjs/cmaps/',
        cMapPacked: true,
    }).promise;
}
