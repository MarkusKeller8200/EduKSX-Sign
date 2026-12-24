import { Button, Checkbox, Dialog, Field, Input, Tabs } from '@eduksx/ui';
import { Eraser, PenLine, Save, Type, Undo2 } from '@eduksx/ui/lucide';
import type { PointerEvent } from 'react';
import { useEffect, useRef, useState } from 'react';
import { PDF_FONT } from '@/components/annotation-marks';
import SignaturePreview from '@/components/signature-preview';
import { useAction } from '@/hooks/use-action';
import { api } from '@/lib/api';
import { encode, LINE, MAX_NAME, PAD, pathOf } from '@/lib/handwriting';
import type { Point } from '@/lib/handwriting';

/**
 * Unterschrift mit Finger, Stift oder Maus zeichnen oder als Name schreiben. Im Konto gespeichert wird sie nur, wenn die
 * Person das ankreuzt (SG8).
 */
export default function SignatureDialog({
    name,
    onDone,
    onClose,
}: {
    name: string;
    onDone: (content: string) => void;
    onClose: () => void;
}) {
    const [mode, setMode] = useState('draw');
    const [strokes, setStrokes] = useState<Point[][]>([]);
    const [text, setText] = useState(name);
    const [saved, setSaved] = useState<string | null>(null);
    const [keep, setKeep] = useState(false);
    const { busy, run } = useAction();
    useEffect(() => {
        let open = true;
        // ohne gespeicherte Unterschrift oder Verbindung bleibt es beim Zeichnen
        api<{ content: string | null }>('GET', '/me/saved-signature').then(
            ({ content }) => {
                if (open && content) {
                    setSaved(content);
                    setMode('saved');
                }
            },
            () => undefined,
        );

        return () => {
            open = false;
        };
    }, []);
    const content =
        mode === 'saved'
            ? (saved ?? '')
            : mode === 'draw'
              ? strokes.length > 0
                  ? encode(strokes)
                  : ''
              : text.trim();
    const done = async (): Promise<void> => {
        if (
            keep &&
            mode !== 'saved' &&
            !(await run(
                () => api('PUT', '/me/saved-signature', { content }),
                'Unterschrift im Konto gespeichert.',
                false,
            ))
        ) {
            return;
        }
        onDone(content);
    };

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open) {
                    onClose();
                }
            }}
            size="lg"
            title="Unterschrift einfügen"
            description="Danach klicken Sie auf die Stelle im Dokument."
            footer={
                <>
                    <Button variant="outline" onClick={onClose}>
                        Abbrechen
                    </Button>
                    <Button
                        disabled={content === ''}
                        loading={busy}
                        onClick={() => void done()}
                    >
                        Übernehmen
                    </Button>
                </>
            }
        >
            <div className="flex flex-col gap-4">
                <Tabs
                    label="Art der Unterschrift"
                    value={mode}
                    onValueChange={setMode}
                    tabs={[
                        ...(saved
                            ? [
                                  {
                                      id: 'saved',
                                      title: 'Gespeichert',
                                      icon: <Save aria-hidden />,
                                      content: (
                                          <SignaturePreview content={saved} />
                                      ),
                                  },
                              ]
                            : []),
                        {
                            id: 'draw',
                            title: 'Zeichnen',
                            icon: <PenLine aria-hidden />,
                            content: (
                                <DrawingPad
                                    strokes={strokes}
                                    onChange={setStrokes}
                                />
                            ),
                        },
                        {
                            id: 'type',
                            title: 'Als Text',
                            icon: <Type aria-hidden />,
                            content: (
                                <div className="flex flex-col gap-3">
                                    <Field label="Name">
                                        <Input
                                            value={text}
                                            maxLength={MAX_NAME}
                                            autoComplete="off"
                                            onChange={(e) =>
                                                setText(e.target.value)
                                            }
                                        />
                                    </Field>
                                    <p
                                        aria-hidden
                                        className="truncate rounded-md border border-border bg-white p-4 text-2xl text-black italic"
                                        style={{ fontFamily: PDF_FONT }}
                                    >
                                        {text || ' '}
                                    </p>
                                </div>
                            ),
                        },
                    ]}
                />
                {mode === 'saved' ? null : (
                    <Checkbox
                        checked={keep}
                        onChange={(e) => setKeep(e.target.checked)}
                        label={
                            saved
                                ? 'Gespeicherte Unterschrift durch diese ersetzen'
                                : 'In meinem Konto speichern'
                        }
                        hint="Freiwillig. Nur Sie können sie verwenden und unter «Mein Konto» jederzeit löschen."
                    />
                )}
                <p className="text-sm text-muted-foreground">
                    Diese Unterschrift ist nur ein sichtbares Zeichen. Wer
                    unterschrieben hat, wird nicht geprüft. Braucht das Dokument
                    eine geprüfte Unterschrift, wählen Sie «Unterschriften
                    einholen».
                </p>
            </div>
        </Dialog>
    );
}

function DrawingPad({
    strokes,
    onChange,
}: {
    strokes: Point[][];
    onChange: (strokes: Point[][]) => void;
}) {
    const [current, setCurrent] = useState<Point[]>([]);
    const active = useRef<{ id: number; points: Point[] } | null>(null);
    // Wer mit dem Stift schreibt, legt oft die Hand auf: danach zählt Berührung nicht mehr
    const pen = useRef(false);

    const add = (event: PointerEvent<SVGSVGElement>): void => {
        const stroke = active.current;
        if (!stroke) {
            return;
        }
        const area = event.currentTarget.getBoundingClientRect();
        const native = event.nativeEvent;
        const moves = native.getCoalescedEvents?.() ?? [];
        for (const e of moves.length > 0 ? moves : [native]) {
            const at = (value: number, max: number): number =>
                Math.round(Math.min(max - LINE, Math.max(LINE, value * max)));
            const point: Point = [
                at((e.clientX - area.left) / area.width, PAD.width),
                at((e.clientY - area.top) / area.height, PAD.height),
            ];
            const last = stroke.points.at(-1);
            if (
                !last ||
                Math.hypot(point[0] - last[0], point[1] - last[1]) >= 3
            ) {
                stroke.points.push(point);
            }
        }
        setCurrent([...stroke.points]);
    };
    const end = (event: PointerEvent<SVGSVGElement>): void => {
        const stroke = active.current;
        if (stroke?.id !== event.pointerId) {
            return;
        }
        active.current = null;
        setCurrent([]);
        onChange([...strokes, stroke.points]);
    };

    return (
        <div className="flex flex-col gap-2">
            <svg
                viewBox={`0 0 ${PAD.width} ${PAD.height}`}
                role="img"
                aria-label="Zeichenfläche. Ohne Maus, Finger oder Stift wählen Sie «Als Text»."
                className="w-full cursor-crosshair touch-none rounded-md border border-input bg-white select-none"
                onPointerDown={(event) => {
                    if (event.pointerType === 'pen') {
                        if (!pen.current) {
                            // die Hand lag schon vor dem Stift auf
                            active.current = null;
                        }
                        pen.current = true;
                    }
                    if (
                        active.current ||
                        event.button !== 0 ||
                        (pen.current && event.pointerType === 'touch')
                    ) {
                        return;
                    }
                    event.preventDefault();
                    event.currentTarget.setPointerCapture(event.pointerId);
                    active.current = { id: event.pointerId, points: [] };
                    add(event);
                }}
                onPointerMove={(event) => {
                    if (active.current?.id === event.pointerId) {
                        add(event);
                    }
                }}
                onPointerUp={end}
                onPointerCancel={end}
            >
                <line
                    x1="60"
                    x2={PAD.width - 60}
                    y1={PAD.height * 0.75}
                    y2={PAD.height * 0.75}
                    stroke="rgb(180 180 180)"
                    strokeWidth="2"
                    strokeDasharray="8 8"
                />
                {[...strokes, ...(current.length > 0 ? [current] : [])].map(
                    (stroke, index) => (
                        <path
                            key={index}
                            d={pathOf(stroke)}
                            fill="none"
                            stroke="rgb(20 20 20)"
                            strokeWidth={LINE}
                            strokeLinecap="round"
                            strokeLinejoin="round"
                        />
                    ),
                )}
            </svg>
            <div className="flex flex-wrap items-center gap-2">
                <span className="mr-auto text-sm text-muted-foreground">
                    Mit Finger, Stift oder Maus schreiben.
                </span>
                <Button
                    size="sm"
                    variant="outline"
                    icon={<Undo2 aria-hidden />}
                    disabled={strokes.length === 0}
                    onClick={() => onChange(strokes.slice(0, -1))}
                >
                    Letzter Strich zurück
                </Button>
                <Button
                    size="sm"
                    variant="outline"
                    icon={<Eraser aria-hidden />}
                    disabled={strokes.length === 0}
                    onClick={() => onChange([])}
                >
                    Leeren
                </Button>
            </div>
        </div>
    );
}
