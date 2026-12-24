/** Unterschrift als Text, gleiche Regeln wie app/Pdf/Handwriting.php: Name oder «strokes:BREITExHÖHE;x,y x,y|x,y». */
export type Point = [number, number];
export type Drawing = { width: number; height: number; strokes: Point[][] };

/** Breite und Höhe der Zeichenfläche in eigenen Einheiten */
export const PAD = { width: 1000, height: 360 };
export const LINE = 6;
export const MAX_NAME = 100;
const MAX_LENGTH = 20000;
const PREFIX = 'strokes:';

const write = ({ width, height, strokes }: Drawing): string =>
    `${PREFIX}${width}x${height};${strokes
        .map((s) => s.map((p) => p.join(',')).join(' '))
        .join('|')}`;

/** Leeren Rand abschneiden und als Text schreiben; sehr lange Zeichnungen verlieren Zwischenpunkte. */
export function encode(strokes: Point[][]): string {
    const all = strokes.flat();
    const left = Math.min(...all.map((p) => p[0])) - LINE;
    const top = Math.min(...all.map((p) => p[1])) - LINE;
    const drawing: Drawing = {
        width: Math.round(Math.max(...all.map((p) => p[0])) + LINE - left),
        height: Math.round(Math.max(...all.map((p) => p[1])) + LINE - top),
        strokes: strokes.map((s) =>
            s.map(([x, y]): Point => [
                Math.round(x - left),
                Math.round(y - top),
            ]),
        ),
    };
    let text = write(drawing);
    while (
        text.length > MAX_LENGTH &&
        drawing.strokes.some((s) => s.length > 2)
    ) {
        drawing.strokes = drawing.strokes.map((s) =>
            s.filter((_, i) => i % 2 === 0 || i === s.length - 1),
        );
        text = write(drawing);
    }

    return text;
}

export function decode(content: string): Drawing | null {
    const match = /^strokes:(\d+)x(\d+);(.+)$/.exec(content);
    if (!match) {
        return null;
    }

    return {
        width: Number(match[1]),
        height: Number(match[2]),
        strokes: (match[3] ?? '').split('|').map((stroke) =>
            stroke.split(' ').map((point): Point => {
                const [x, y] = point.split(',').map(Number);

                return [x ?? 0, y ?? 0];
            }),
        ),
    };
}

export const pathOf = (stroke: Point[]): string =>
    // ein einzelner Punkt braucht zwei Enden, damit er sichtbar ist
    `M${(stroke.length === 1 ? [stroke[0], stroke[0]] : stroke).map((p) => p?.join(' ')).join('L')}`;
