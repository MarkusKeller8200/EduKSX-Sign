import { Alert, IconButton, Spinner } from '@eduksx/ui';
import { ZoomIn, ZoomOut } from '@eduksx/ui/lucide';
import type { PDFDocumentProxy, PDFPageProxy } from 'pdfjs-dist';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { openPdf } from '@/lib/pdf';

export type PageSize = { width: number; height: number };

/**
 * PDF-Seiten untereinander. Gezeichnet wird eine Seite erst, wenn sie in Sicht kommt. `overlay` liegt genau über der
 * Seite; Lage und Grösse darin in Prozent, damit sie bei jeder Vergrösserung stimmen.
 */
export default function PdfView({
    url,
    label,
    overlay,
    onReady,
    showForms = false,
    toolbar,
}: {
    url: string;
    label: string;
    overlay?: (pageIndex: number, size: PageSize) => ReactNode;
    onReady?: (pdf: PDFDocumentProxy) => void;
    /** Formularfelder nicht ins Bild zeichnen, weil `overlay` Eingabefelder darüberlegt */
    showForms?: boolean;
    toolbar?: ReactNode;
}) {
    const [state, setState] = useState<{
        url: string;
        pages: PDFPageProxy[];
        failed: boolean;
    } | null>(null);
    const [zoom, setZoom] = useState(1);
    const ready = useRef(onReady);
    useEffect(() => {
        ready.current = onReady;
    });

    useEffect(() => {
        let gone = false;
        let pdf: PDFDocumentProxy | undefined;
        const load = async (): Promise<void> => {
            pdf = await openPdf(url);
            const pages: PDFPageProxy[] = [];
            for (let number = 1; number <= pdf.numPages; number++) {
                pages.push(await pdf.getPage(number));
                if (number === 1 && !gone) {
                    // die erste Seite sofort zeigen, auch wenn der Rest noch lädt
                    setState({ url, pages: [...pages], failed: false });
                }
            }
            if (!gone) {
                setState({ url, pages, failed: false });
                ready.current?.(pdf);
            }
        };
        load().catch(() => {
            if (!gone) {
                setState({ url, pages: [], failed: true });
            }
        });

        return () => {
            gone = true;
            void pdf?.loadingTask.destroy();
        };
    }, [url]);

    const current = state?.url === url ? state : null;

    return (
        <section aria-label={label} className="flex min-w-0 flex-col gap-3">
            <div className="sticky top-13 z-10 flex flex-wrap items-center gap-2 rounded-md border border-border bg-background p-2">
                {toolbar}
                <div className="ml-auto flex items-center gap-1">
                    <IconButton
                        size="icon-sm"
                        label="Verkleinern"
                        icon={<ZoomOut aria-hidden />}
                        disabled={zoom <= 0.5}
                        onClick={() => setZoom((z) => Math.max(0.5, z - 0.25))}
                    />
                    <span className="w-12 text-center text-sm tabular-nums">
                        {Math.round(zoom * 100)} %
                    </span>
                    <IconButton
                        size="icon-sm"
                        label="Vergrössern"
                        icon={<ZoomIn aria-hidden />}
                        disabled={zoom >= 3}
                        onClick={() => setZoom((z) => Math.min(3, z + 0.25))}
                    />
                </div>
            </div>
            {current === null ? (
                <div className="flex justify-center p-10">
                    <Spinner label="Dokument wird geladen" showLabel />
                </div>
            ) : null}
            {current?.failed ? (
                <Alert variant="destructive" announce>
                    Das Dokument lässt sich hier nicht anzeigen. Sie können es
                    herunterladen.
                </Alert>
            ) : null}
            <div className="flex flex-col gap-4 overflow-x-auto pb-2">
                {current?.pages.map((page, index) => (
                    <Page
                        key={index}
                        page={page}
                        index={index}
                        count={current.pages.length}
                        zoom={zoom}
                        forms={showForms}
                    >
                        {overlay?.(index, sizeOf(page))}
                    </Page>
                ))}
            </div>
        </section>
    );
}

const sizeOf = (page: PDFPageProxy): PageSize => {
    const { width, height } = page.getViewport({ scale: 1 });

    return { width, height };
};

function Page({
    page,
    index,
    count,
    zoom,
    forms,
    children,
}: {
    page: PDFPageProxy;
    index: number;
    count: number;
    zoom: number;
    forms: boolean;
    children?: ReactNode;
}) {
    const box = useRef<HTMLDivElement>(null);
    const canvas = useRef<HTMLCanvasElement>(null);
    const [visible, setVisible] = useState(false);
    const [width, setWidth] = useState(0);
    const size = sizeOf(page);

    useEffect(() => {
        const element = box.current;
        if (!element) {
            return;
        }
        const seen = new IntersectionObserver(
            (entries) => {
                if (entries.some((e) => e.isIntersecting)) {
                    setVisible(true);
                }
            },
            { rootMargin: '600px' },
        );
        const sized = new ResizeObserver(() =>
            setWidth(Math.round(element.clientWidth)),
        );
        seen.observe(element);
        sized.observe(element);

        return () => {
            seen.disconnect();
            sized.disconnect();
        };
    }, []);

    useEffect(() => {
        const target = canvas.current;
        if (!visible || width === 0 || !target) {
            return;
        }
        const scale =
            (width / page.getViewport({ scale: 1 }).width) *
            Math.min(window.devicePixelRatio || 1, 2);
        const viewport = page.getViewport({ scale });
        const buffer = document.createElement('canvas');
        buffer.width = Math.floor(viewport.width);
        buffer.height = Math.floor(viewport.height);
        const task = page.render({
            canvas: buffer,
            viewport,
            // 2 = ENABLE_FORMS: Felder weglassen, 1 = ENABLE: mit Inhalt zeichnen
            annotationMode: forms ? 2 : 1,
        });
        task.promise.then(
            () => {
                target.width = buffer.width;
                target.height = buffer.height;
                target.getContext('2d')?.drawImage(buffer, 0, 0);
            },
            () => undefined, // abgebrochen, weil sich die Grösse geändert hat
        );

        return () => task.cancel();
    }, [page, visible, width, forms]);

    return (
        <figure
            className="mx-auto shrink-0"
            style={{ width: `min(${zoom * 100}%, ${zoom * 56}rem)` }}
        >
            <div
                ref={box}
                data-page={index}
                className="relative bg-white shadow-md ring-1 ring-border"
                style={{
                    aspectRatio: `${size.width} / ${size.height}`,
                    // Schrift im `overlay` in Prozent der Seitenbreite (cqw)
                    containerType: 'inline-size',
                }}
            >
                <canvas
                    ref={canvas}
                    role="img"
                    aria-label={`Seite ${index + 1} von ${count}`}
                    className="absolute inset-0 size-full"
                />
                {children}
            </div>
            <figcaption className="pt-1 text-center text-xs text-muted-foreground">
                Seite {index + 1} von {count}
            </figcaption>
        </figure>
    );
}
