import { decode, LINE, pathOf } from '@/lib/handwriting';

const INK = 'rgb(20 20 20)';

/** Schrift wie im fertigen PDF (DejaVu Sans, app/Pdf/Overlay.php); Verdana hat fast dieselben Masse. */
export const PDF_FONT = '"DejaVu Sans", Verdana, sans-serif';

/** Punkt des PDF als CSS-Länge, die mit der Vergrösserung der Seite wächst (Seite ist ein Container). */
export const points = (size: number, pageWidth: number): string =>
    `${(size / pageWidth) * 100}cqw`;

const TICK = 'M15 55L40 80L85 20';

export function Tick() {
    return (
        <svg viewBox="0 0 100 100" className="size-full" aria-hidden>
            <path d={TICK} fill="none" stroke={INK} strokeWidth={100 / 9} />
        </svg>
    );
}

export function TickBox({ checked }: { checked: boolean }) {
    return (
        <svg viewBox="0 0 100 100" className="size-full" aria-hidden>
            <rect
                x="4"
                y="4"
                width="92"
                height="92"
                fill="none"
                stroke={INK}
                strokeWidth="8"
            />
            {checked ? (
                <path
                    d={TICK}
                    transform="translate(10 10) scale(0.8)"
                    fill="none"
                    stroke={INK}
                    strokeWidth={100 / 9}
                />
            ) : null}
        </svg>
    );
}

export function SignatureMark({
    content,
    fontSize,
}: {
    content: string;
    fontSize: string;
}) {
    const drawing = decode(content);
    if (!drawing) {
        return (
            <span
                className="size-full overflow-hidden italic"
                style={{ fontFamily: PDF_FONT, fontSize, lineHeight: 1.25 }}
            >
                {content}
            </span>
        );
    }

    return (
        <svg
            viewBox={`0 0 ${drawing.width} ${drawing.height}`}
            className="size-full"
            aria-hidden
        >
            {drawing.strokes.map((stroke, index) => (
                <path
                    key={index}
                    d={pathOf(stroke)}
                    fill="none"
                    stroke={INK}
                    strokeWidth={LINE}
                    strokeLinecap="round"
                    strokeLinejoin="round"
                />
            ))}
        </svg>
    );
}
