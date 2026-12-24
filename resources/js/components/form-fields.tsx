import type { PDFDocumentProxy } from 'pdfjs-dist';
import { useEffect, useState } from 'react';
import type { PageSize } from '@/components/pdf-view';

type Widget = {
    id: string;
    page: number;
    name: string;
    kind: 'text' | 'checkbox' | 'radio' | 'choice';
    rect: [number, number, number, number];
    value: string;
    checked: boolean;
    multiline: boolean;
    readOnly: boolean;
    maxLength?: number;
    options: { value: string; label: string }[];
    exportValue: string;
};

type RawWidget = {
    subtype?: string;
    id: string;
    fieldName?: string;
    alternativeText?: string;
    fieldType?: string;
    rect: number[];
    fieldValue?: string | string[] | null;
    multiLine?: boolean;
    readOnly?: boolean;
    hidden?: boolean;
    maxLen?: number | null;
    checkBox?: boolean;
    radioButton?: boolean;
    exportValue?: string;
    buttonValue?: string;
    options?: { exportValue: string; displayValue: string }[];
};

/** Formularfelder eines PDF als bedienbare Eingaben; gespeichert wird mit `pdf.saveDocument()` als neue Fassung. */
export function useFormWidgets(pdf: PDFDocumentProxy | null): Widget[] {
    const [widgets, setWidgets] = useState<Widget[]>([]);
    useEffect(() => {
        let gone = false;
        const read = async (): Promise<void> => {
            const found: Widget[] = [];
            for (let number = 1; pdf && number <= pdf.numPages; number++) {
                const page = await pdf.getPage(number);
                const viewport = page.getViewport({ scale: 1 });
                const list = (await page.getAnnotations({
                    intent: 'display',
                })) as RawWidget[];
                for (const raw of list) {
                    const kind =
                        raw.fieldType === 'Tx'
                            ? 'text'
                            : raw.fieldType === 'Ch'
                              ? 'choice'
                              : raw.checkBox
                                ? 'checkbox'
                                : raw.radioButton
                                  ? 'radio'
                                  : null;
                    if (raw.subtype !== 'Widget' || !kind || raw.hidden) {
                        continue;
                    }
                    const [x1, y1] = viewport.convertToViewportPoint(
                        raw.rect[0],
                        raw.rect[1],
                    ) as [number, number];
                    const [x2, y2] = viewport.convertToViewportPoint(
                        raw.rect[2],
                        raw.rect[3],
                    ) as [number, number];
                    const value = Array.isArray(raw.fieldValue)
                        ? (raw.fieldValue[0] ?? '')
                        : (raw.fieldValue ?? '');
                    const exportValue =
                        (kind === 'radio'
                            ? raw.buttonValue
                            : raw.exportValue) ?? 'Yes';
                    found.push({
                        id: raw.id,
                        page: number - 1,
                        name: raw.alternativeText || raw.fieldName || 'Feld',
                        kind,
                        rect: [
                            Math.min(x1, x2),
                            Math.min(y1, y2),
                            Math.abs(x2 - x1),
                            Math.abs(y2 - y1),
                        ],
                        value,
                        checked: value === exportValue && value !== 'Off',
                        multiline: raw.multiLine ?? false,
                        readOnly: raw.readOnly ?? false,
                        maxLength: raw.maxLen || undefined,
                        options: (raw.options ?? []).map((o) => ({
                            value: o.exportValue,
                            label: o.displayValue,
                        })),
                        exportValue,
                    });
                }
            }
            if (!gone) {
                setWidgets(found);
            }
        };
        void read();

        return () => {
            gone = true;
        };
    }, [pdf]);

    return widgets;
}

export function FormFields({
    pdf,
    widgets,
    page,
    size,
    disabled,
    onEdit,
}: {
    pdf: PDFDocumentProxy;
    widgets: Widget[];
    page: number;
    size: PageSize;
    disabled: boolean;
    onEdit: () => void;
}) {
    const store = (id: string, value: string | boolean): void => {
        pdf.annotationStorage.setValue(id, { value });
        onEdit();
    };

    return widgets
        .filter((w) => w.page === page)
        .map((w) => {
            const common = {
                'aria-label': w.name,
                title: w.name,
                disabled: disabled || w.readOnly,
                className:
                    'absolute border border-sky-700/50 bg-sky-100/70 text-black focus-visible:outline-2 focus-visible:outline-ring',
                style: {
                    left: `${(w.rect[0] / size.width) * 100}%`,
                    top: `${(w.rect[1] / size.height) * 100}%`,
                    width: `${(w.rect[2] / size.width) * 100}%`,
                    height: `${(w.rect[3] / size.height) * 100}%`,
                    fontSize: 'clamp(9px, 1.4cqw, 16px)',
                },
            };
            switch (w.kind) {
                case 'checkbox':
                    return (
                        <input
                            key={w.id}
                            type="checkbox"
                            defaultChecked={w.checked}
                            onChange={(e) => store(w.id, e.target.checked)}
                            {...common}
                        />
                    );
                case 'radio':
                    return (
                        <input
                            key={w.id}
                            type="radio"
                            name={`pdf-${w.name}`}
                            defaultChecked={w.checked}
                            onChange={(e) => {
                                for (const other of widgets) {
                                    if (
                                        other.kind === 'radio' &&
                                        other.name === w.name
                                    ) {
                                        store(
                                            other.id,
                                            other.id === w.id &&
                                                e.target.checked,
                                        );
                                    }
                                }
                            }}
                            {...common}
                        />
                    );
                case 'choice':
                    return (
                        <select
                            key={w.id}
                            defaultValue={w.value}
                            onChange={(e) => store(w.id, e.target.value)}
                            {...common}
                        >
                            {w.options.some(
                                (o) => o.value === w.value,
                            ) ? null : (
                                <option value={w.value}>{w.value}</option>
                            )}
                            {w.options.map((o) => (
                                <option key={o.value} value={o.value}>
                                    {o.label}
                                </option>
                            ))}
                        </select>
                    );
                default:
                    return w.multiline ? (
                        <textarea
                            key={w.id}
                            defaultValue={w.value}
                            maxLength={w.maxLength}
                            onChange={(e) => store(w.id, e.target.value)}
                            {...common}
                        />
                    ) : (
                        <input
                            key={w.id}
                            type="text"
                            defaultValue={w.value}
                            maxLength={w.maxLength}
                            onChange={(e) => store(w.id, e.target.value)}
                            {...common}
                        />
                    );
            }
        });
}
