import { Alert, Button, IconButton, NativeSelect, Spinner } from '@eduksx/ui';
import { Bold, Italic, Underline } from '@eduksx/ui/lucide';
import { useEffect, useRef, useState } from 'react';
import { useAction } from '@/hooks/use-action';
import { api, messageOf } from '@/lib/api';
import type { SignDocument } from '@/types/shared';

type Run = { text: string; bold: boolean; italic: boolean; underline: boolean };
type Paragraph = {
    index: number | null;
    style: string;
    editable?: boolean;
    runs: Run[];
};
type Content = { paragraphs: Paragraph[]; styles: string[] };

const STYLE_LABELS: Record<string, string> = {
    text: 'Text',
    heading1: 'Überschrift 1',
    heading2: 'Überschrift 2',
    heading3: 'Überschrift 3',
};
const STYLE_CLASSES: Record<string, string> = {
    text: 'my-2',
    heading1: 'mt-5 mb-2 text-2xl font-semibold',
    heading2: 'mt-4 mb-2 text-xl font-semibold',
    heading3: 'mt-3 mb-1 text-lg font-semibold',
};

function block(paragraph: Paragraph): HTMLParagraphElement {
    const p = document.createElement('p');
    p.dataset.style = paragraph.style;
    p.className = STYLE_CLASSES[paragraph.style] ?? 'my-2';
    if (paragraph.index !== null) {
        p.dataset.index = String(paragraph.index);
    }
    if (paragraph.editable === false) {
        p.contentEditable = 'false';
        p.dataset.fixed = 'true';
        p.className += ' rounded-sm bg-muted px-2 py-1 text-muted-foreground';
        p.title = 'Enthält Elemente, die sich nur in Word bearbeiten lassen';
    }
    for (const run of paragraph.runs) {
        const span = document.createElement('span');
        span.textContent = run.text;
        span.style.fontWeight = run.bold ? 'bold' : '';
        span.style.fontStyle = run.italic ? 'italic' : '';
        span.style.textDecorationLine = run.underline ? 'underline' : '';
        p.append(span);
    }
    if (p.textContent === '') {
        p.append(document.createElement('br'));
    }

    return p;
}

type Format = Omit<Run, 'text'>;

function runsOf(node: Node, format: Format, base: number, into: Run[]): void {
    for (const child of node.childNodes) {
        if (child instanceof Text) {
            const text = child.data.replaceAll('\u00a0', ' ');
            const last = into.at(-1);
            if (
                last &&
                last.bold === format.bold &&
                last.italic === format.italic &&
                last.underline === format.underline
            ) {
                last.text += text;
            } else if (text !== '') {
                into.push({ text, ...format });
            }
        } else if (child instanceof HTMLElement && child.tagName !== 'BR') {
            const { fontWeight, fontStyle, textDecorationLine } = child.style;
            const tag = child.tagName;
            runsOf(
                child,
                {
                    bold:
                        tag === 'B' || tag === 'STRONG'
                            ? true
                            : fontWeight
                              ? fontWeight === 'bold' ||
                                Number(fontWeight) > base
                              : format.bold,
                    italic:
                        tag === 'I' ||
                        tag === 'EM' ||
                        (fontStyle ? fontStyle === 'italic' : format.italic),
                    underline:
                        tag === 'U' ||
                        format.underline ||
                        textDecorationLine.includes('underline'),
                },
                base,
                into,
            );
        }
    }
}

function read(root: HTMLElement): Paragraph[] {
    const used = new Set<number>();
    const result: Paragraph[] = [];
    for (const element of root.children) {
        if (!(element instanceof HTMLElement)) {
            continue;
        }
        // Beim Teilen eines Absatzes übernimmt der Browser die Nummer: Sie gilt nur für den ersten Teil
        const raw = element.dataset.index;
        const index =
            raw !== undefined && !used.has(Number(raw)) ? Number(raw) : null;
        if (index !== null) {
            used.add(index);
        }
        const runs: Run[] = [];
        runsOf(
            element,
            { bold: false, italic: false, underline: false },
            600,
            runs,
        );
        result.push({ index, style: element.dataset.style ?? 'text', runs });
    }

    return result;
}

/** Text eines Word-Dokuments direkt im Browser bearbeiten; Tabellen, Bilder und Layout bleiben unverändert. */
export default function WordEditor({
    document: file,
    onDone,
}: {
    document: SignDocument;
    onDone: () => void;
}) {
    const root = useRef<HTMLDivElement>(null);
    const [content, setContent] = useState<Content | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [dirty, setDirty] = useState(false);
    const [style, setStyle] = useState('text');
    const { busy, run } = useAction();

    useEffect(() => {
        let gone = false;
        api<Content>('GET', `/me/documents/${file.id}/word-content`).then(
            (value) => {
                if (!gone) {
                    setContent(value);
                }
            },
            (e: unknown) => {
                if (!gone) {
                    setError(messageOf(e));
                }
            },
        );

        return () => {
            gone = true;
        };
    }, [file.id]);

    useEffect(() => {
        if (content) {
            root.current?.replaceChildren(...content.paragraphs.map(block));
        }
    }, [content]);

    useEffect(() => {
        if (!dirty) {
            return;
        }
        const warn = (event: BeforeUnloadEvent): void => event.preventDefault();
        window.addEventListener('beforeunload', warn);

        return () => window.removeEventListener('beforeunload', warn);
    }, [dirty]);

    const activeBlock = (): HTMLElement | null => {
        const node = window.getSelection()?.anchorNode;
        const element = node instanceof Element ? node : node?.parentElement;
        const found = element?.closest<HTMLElement>('p[data-style], div');

        return found && root.current?.contains(found) && found !== root.current
            ? found
            : null;
    };
    const format = (command: 'bold' | 'italic' | 'underline'): void => {
        root.current?.focus();
        document.execCommand('styleWithCSS', false, 'true');
        document.execCommand(command);
        setDirty(true);
    };
    const save = async (): Promise<void> => {
        if (!root.current) {
            return;
        }
        const paragraphs = read(root.current);
        const ok = await run(
            () =>
                api(
                    'PUT',
                    `/me/documents/${file.id}/word-content`,
                    { paragraphs },
                    file,
                ),
            'Gespeichert als neue Version.',
        );
        if (ok) {
            setDirty(false);
            onDone();
        }
    };

    if (error) {
        return (
            <Alert variant="destructive" announce>
                {error}
            </Alert>
        );
    }

    return (
        <div className="flex flex-col gap-3">
            <div
                role="toolbar"
                aria-label="Text formatieren"
                className="sticky top-13 z-10 flex flex-wrap items-center gap-2 rounded-md border border-border bg-background p-2"
            >
                <NativeSelect
                    aria-label="Absatzart"
                    className="w-40"
                    value={style}
                    onChange={(e) => {
                        const active = activeBlock();
                        setStyle(e.target.value);
                        if (active && !active.dataset.fixed) {
                            active.dataset.style = e.target.value;
                            active.className =
                                STYLE_CLASSES[e.target.value] ?? 'my-2';
                            setDirty(true);
                        }
                    }}
                >
                    {(content?.styles ?? ['text']).map((s) => (
                        <option key={s} value={s}>
                            {STYLE_LABELS[s] ?? s}
                        </option>
                    ))}
                </NativeSelect>
                <IconButton
                    label="Fett"
                    icon={<Bold aria-hidden />}
                    variant="ghost"
                    onClick={() => format('bold')}
                />
                <IconButton
                    label="Kursiv"
                    icon={<Italic aria-hidden />}
                    variant="ghost"
                    onClick={() => format('italic')}
                />
                <IconButton
                    label="Unterstrichen"
                    icon={<Underline aria-hidden />}
                    variant="ghost"
                    onClick={() => format('underline')}
                />
                <div className="ml-auto flex gap-2">
                    <Button variant="outline" onClick={onDone}>
                        {dirty ? 'Verwerfen' : 'Schliessen'}
                    </Button>
                    <Button
                        loading={busy}
                        disabled={!dirty}
                        onClick={() => void save()}
                    >
                        Speichern
                    </Button>
                </div>
            </div>
            {content === null ? (
                <Spinner label="Text wird geladen" showLabel />
            ) : null}
            <div
                ref={root}
                role="textbox"
                aria-multiline
                aria-label={`Text von ${file.name}`}
                contentEditable={content !== null}
                suppressContentEditableWarning
                className="mx-auto min-h-96 w-full max-w-3xl rounded-md border border-border bg-card p-6 leading-relaxed whitespace-pre-wrap focus-visible:outline-2 focus-visible:outline-ring sm:p-10"
                onInput={() => setDirty(true)}
                onKeyUp={() => setStyle(activeBlock()?.dataset.style ?? 'text')}
                onMouseUp={() =>
                    setStyle(activeBlock()?.dataset.style ?? 'text')
                }
                onPaste={(event) => {
                    // nur Text einfügen: Gestaltung aus anderen Programmen passt nicht ins Dokument
                    event.preventDefault();
                    document.execCommand(
                        'insertText',
                        false,
                        event.clipboardData.getData('text/plain'),
                    );
                }}
            />
            <p className="text-sm text-muted-foreground">
                Grau hinterlegte Absätze enthalten Tabellen, Bilder oder Felder.
                Sie bleiben beim Speichern unverändert.
            </p>
        </div>
    );
}
