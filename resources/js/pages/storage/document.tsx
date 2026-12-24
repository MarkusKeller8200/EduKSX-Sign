import { Link, router, usePage } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Button,
    buttonClasses,
    formatFileSize,
    IconButton,
    MoreMenu,
    Sheet,
} from '@eduksx/ui';
import type { MenuItem } from '@eduksx/ui';
import {
    Calendar,
    Check,
    Download,
    History,
    MessageSquareText,
    Pencil,
    Send,
    Type,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import type { PDFDocumentProxy } from 'pdfjs-dist';
import { useEffect, useState } from 'react';
import { FormFields, useFormWidgets } from '@/components/form-fields';
import PageBox, { PlaceLayer } from '@/components/page-box';
import { PageBand } from '@/components/page-layout';
import PdfView from '@/components/pdf-view';
import WordEditor from '@/components/word-editor';
import { useAction } from '@/hooks/use-action';
import AppShell from '@/layouts/app-shell';
import { api } from '@/lib/api';
import { dateTime, today } from '@/lib/format';
import { STATUS_VARIANT } from '@/lib/status';
import { SealDialog } from '@/pages/storage/index';
import type {
    Annotation,
    AnnotationType,
    SharedProps,
    SignDocument,
} from '@/types/shared';

type Props = {
    document: SignDocument;
    pageCount: number | null;
    annotations: Annotation[];
    folderName: string | null;
    process: {
        id: string;
        number: string;
        status: string;
        status_label: string;
    } | null;
    signatureAvailable: boolean;
    sealAvailable: boolean;
};

type Version = {
    version_number: number;
    origin_label: string;
    created_at: string;
    size_bytes: number;
    pdfa_level: string | null;
    sha256: string;
};

const TOOLS: {
    type: AnnotationType;
    label: string;
    icon: LucideIcon;
    size: [number, number];
}[] = [
    { type: 'text', label: 'Text', icon: Type, size: [30, 3] },
    { type: 'checkmark', label: 'Haken', icon: Check, size: [4, 3] },
    { type: 'date', label: 'Datum', icon: Calendar, size: [16, 3] },
    {
        type: 'comment',
        label: 'Kommentar',
        icon: MessageSquareText,
        size: [30, 6],
    },
];
const LABEL = Object.fromEntries(TOOLS.map((t) => [t.type, t.label]));

export default function DocumentPage(props: Props) {
    const { document } = props;

    // Neue Fassung: Ansicht und Eingaben frisch aufbauen
    return (
        <AppShell title={document.name} full>
            <Content
                key={`${document.id}.${document.lock_version}`}
                {...props}
            />
        </AppShell>
    );
}

function Content({
    document,
    annotations: saved,
    folderName,
    process,
    signatureAvailable,
    sealAvailable,
}: Props) {
    const { auth } = usePage<SharedProps>().props;
    const can = auth?.can ?? {};
    const isPdf = document.document_type === 'pdf';
    const isWord = document.name.toLowerCase().endsWith('.docx');
    const editable = !document.is_locked && Boolean(can['documents.write']);
    const [annotations, setAnnotations] = useState(saved);
    const [tool, setTool] = useState<AnnotationType | null>(null);
    const [selected, setSelected] = useState<number | null>(null);
    const [annotated, setAnnotated] = useState(false);
    const [filled, setFilled] = useState(false);
    const [pdf, setPdf] = useState<PDFDocumentProxy | null>(null);
    const [mode, setMode] = useState<'view' | 'word'>('view');
    const [versions, setVersions] = useState<Version[] | null>(null);
    const [sealing, setSealing] = useState(false);
    const { busy, run } = useAction();
    const widgets = useFormWidgets(isPdf ? pdf : null);
    const dirty = annotated || filled;
    const base = `/api/v1/me/documents/${document.id}/content`;

    useEffect(() => {
        if (!dirty) {
            return;
        }
        const warn = (event: BeforeUnloadEvent): void => event.preventDefault();
        window.addEventListener('beforeunload', warn);

        return () => window.removeEventListener('beforeunload', warn);
    }, [dirty]);

    const change = (next: Annotation[]): void => {
        setAnnotations(next);
        setAnnotated(true);
    };
    const place = (page: number, x: number, y: number): void => {
        const kind = TOOLS.find((t) => t.type === tool);
        if (!kind) {
            return;
        }
        const [width, height] = kind.size;
        change([
            ...annotations,
            {
                annotation_type: kind.type,
                page_index: page,
                x_percent: Math.min(x, 100 - width),
                y_percent: Math.max(0, Math.min(y - height / 2, 100 - height)),
                width_percent: width,
                height_percent: height,
                content:
                    kind.type === 'date'
                        ? today().split('-').reverse().join('.')
                        : kind.type === 'checkmark'
                          ? null
                          : '',
            },
        ]);
        setSelected(annotations.length);
        setTool(null);
    };
    const save = async (): Promise<void> => {
        const ok = await run(async () => {
            let current: SignDocument = document;
            if (filled && pdf) {
                const form = new FormData();
                const bytes = await pdf.saveDocument();
                form.append(
                    'file',
                    new Blob([bytes as Uint8Array<ArrayBuffer>], {
                        type: 'application/pdf',
                    }),
                    document.name,
                );
                current = await api<SignDocument>(
                    'POST',
                    `/me/documents/${document.id}/content`,
                    form,
                    document,
                );
            }
            if (annotated) {
                await api(
                    'PUT',
                    `/me/documents/${document.id}/annotations`,
                    {
                        annotations: annotations.filter(
                            (a) =>
                                a.annotation_type === 'checkmark' ||
                                (a.content ?? '').trim() !== '',
                        ),
                    },
                    current,
                );
            }
        }, 'Gespeichert.');
        if (ok) {
            setAnnotated(false);
            setFilled(false);
        }
    };
    const menu: MenuItem[] = [
        {
            id: 'versions',
            label: 'Versionen anzeigen',
            icon: <History aria-hidden />,
            onSelect: () =>
                void run(
                    async () =>
                        setVersions(
                            await api<Version[]>(
                                'GET',
                                `/me/documents/${document.id}/versions`,
                            ),
                        ),
                    undefined,
                    false,
                ),
        },
        ...(can['documents.write'] && document.document_type !== 'other'
            ? [
                  {
                      id: 'pdfa',
                      label: 'In PDF/A umwandeln',
                      disabled: document.is_locked,
                      onSelect: () =>
                          void run(
                              async () => {
                                  const result = await api<SignDocument>(
                                      'POST',
                                      `/me/documents/${document.id}/pdfa-conversion`,
                                  );
                                  router.visit(`/ablage/dokument/${result.id}`);
                              },
                              'PDF/A-Fassung angelegt.',
                              false,
                          ),
                  },
              ]
            : []),
        ...(can['seals.write'] && sealAvailable
            ? [
                  {
                      id: 'seal',
                      label: 'Mit dem Siegel der Schule versehen',
                      disabled: document.status === 'in_signing',
                      onSelect: () => setSealing(true),
                  },
              ]
            : []),
    ];

    return (
        <>
            <PageBand
                title={document.name}
                back={{
                    href: document.folder_id
                        ? `/ablage?ordner=${document.folder_id}`
                        : '/ablage',
                    label: folderName ?? 'Meine Ablage',
                }}
                badges={
                    <>
                        <Badge variant={STATUS_VARIANT[document.status]}>
                            {document.status_label}
                        </Badge>
                        <span className="text-sm text-muted-foreground">
                            {formatFileSize(document.size_bytes)}, Version{' '}
                            {document.current_version} vom{' '}
                            {dateTime(document.content_changed_at)}
                        </span>
                        {process ? (
                            <Link
                                href={`/prozesse/${process.id}`}
                                className="text-sm underline underline-offset-4"
                            >
                                Prozess {process.number}, {process.status_label}
                            </Link>
                        ) : null}
                    </>
                }
                actions={
                    <>
                        <a
                            href={`${base}?download=1`}
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            <Download className="size-4" aria-hidden />
                            Herunterladen
                        </a>
                        {can['processes.write'] &&
                        signatureAvailable &&
                        !document.is_locked &&
                        document.document_type !== 'other' ? (
                            <Button
                                icon={<Send aria-hidden />}
                                loading={busy}
                                disabled={dirty}
                                onClick={() =>
                                    void run(
                                        async () => {
                                            const created = await api<{
                                                id: string;
                                            }>(
                                                'POST',
                                                '/org/signature-processes',
                                                { document_id: document.id },
                                            );
                                            router.visit(
                                                `/prozesse/${created.id}/bearbeiten`,
                                            );
                                        },
                                        undefined,
                                        false,
                                    )
                                }
                            >
                                Unterschriften einholen
                            </Button>
                        ) : null}
                        <MoreMenu items={menu} label="Weitere Aktionen" />
                    </>
                }
            />
            {document.is_locked ? (
                <Alert variant="info">
                    {document.status === 'in_signing'
                        ? 'Das Dokument ist zur Unterschrift unterwegs und bis zum Abschluss gesperrt.'
                        : 'Das Dokument ist gesperrt, damit Unterschrift und Siegel gültig bleiben. Zum Weiterarbeiten legen Sie in der Ablage eine Kopie an.'}
                </Alert>
            ) : null}
            {mode === 'word' ? (
                <WordEditor
                    document={document}
                    onDone={() => {
                        setMode('view');
                        router.reload();
                    }}
                />
            ) : document.document_type === 'other' ? (
                <Alert variant="info">
                    Diese Dateiart lässt sich hier nicht anzeigen. Sie können
                    die Datei herunterladen.
                </Alert>
            ) : document.document_type === 'image' ? (
                <img
                    src={base}
                    alt={document.name}
                    className="mx-auto max-h-[80vh] max-w-full rounded-md border border-border object-contain"
                />
            ) : (
                <PdfView
                    url={`${base}?${isPdf ? '' : 'format=pdf&'}version_number=${document.current_version}`}
                    label={`Ansicht von ${document.name}`}
                    onReady={setPdf}
                    showForms={editable && isPdf}
                    toolbar={
                        editable && (isPdf || isWord) ? (
                            <>
                                {isPdf
                                    ? TOOLS.map((t) => (
                                          <IconButton
                                              key={t.type}
                                              label={`${t.label} einfügen`}
                                              icon={<t.icon aria-hidden />}
                                              variant="ghost"
                                              pressed={tool === t.type}
                                              onClick={() =>
                                                  setTool(
                                                      tool === t.type
                                                          ? null
                                                          : t.type,
                                                  )
                                              }
                                          />
                                      ))
                                    : null}
                                {isPdf ? (
                                    <Button
                                        size="sm"
                                        disabled={!dirty}
                                        loading={busy}
                                        onClick={() => void save()}
                                    >
                                        Speichern
                                    </Button>
                                ) : (
                                    <Button
                                        size="sm"
                                        icon={<Pencil aria-hidden />}
                                        onClick={() => setMode('word')}
                                    >
                                        Text bearbeiten
                                    </Button>
                                )}
                                {tool ? (
                                    <span role="status" className="text-sm">
                                        Auf die gewünschte Stelle klicken.
                                    </span>
                                ) : null}
                            </>
                        ) : null
                    }
                    overlay={
                        isPdf
                            ? (page, size) => (
                                  <>
                                      {pdf && editable ? (
                                          <FormFields
                                              pdf={pdf}
                                              widgets={widgets}
                                              page={page}
                                              size={size}
                                              disabled={false}
                                              onEdit={() => setFilled(true)}
                                          />
                                      ) : null}
                                      {annotations.map((a, index) =>
                                          a.page_index === page &&
                                          a.annotation_type !==
                                              'signature_field' ? (
                                              <Mark
                                                  key={index}
                                                  annotation={a}
                                                  disabled={!editable}
                                                  selected={selected === index}
                                                  onSelect={() =>
                                                      setSelected(index)
                                                  }
                                                  onChange={(next) =>
                                                      change(
                                                          annotations.map(
                                                              (x, i) =>
                                                                  i === index
                                                                      ? next
                                                                      : x,
                                                          ),
                                                      )
                                                  }
                                                  onRemove={() => {
                                                      change(
                                                          annotations.filter(
                                                              (_, i) =>
                                                                  i !== index,
                                                          ),
                                                      );
                                                      setSelected(null);
                                                  }}
                                              />
                                          ) : null,
                                      )}
                                      {tool ? (
                                          <PlaceLayer
                                              label={`${LABEL[tool]} auf Seite ${page + 1} einfügen`}
                                              onPlace={(x, y) =>
                                                  place(page, x, y)
                                              }
                                          />
                                      ) : null}
                                  </>
                              )
                            : undefined
                    }
                />
            )}
            <Sheet
                open={versions !== null}
                onOpenChange={() => setVersions(null)}
                title="Versionen"
                description="Jede Änderung wird als neue Version gespeichert."
            >
                <ul className="flex flex-col gap-3">
                    {versions?.map((v) => (
                        <li
                            key={v.version_number}
                            className="flex flex-col gap-2 rounded-md border border-border p-3 text-sm"
                        >
                            <span className="font-medium">
                                Version {v.version_number}, {v.origin_label}
                                {v.version_number === document.current_version
                                    ? ' (aktuell)'
                                    : ''}
                            </span>
                            <span className="text-muted-foreground">
                                {dateTime(v.created_at)},{' '}
                                {formatFileSize(v.size_bytes)}
                                {v.pdfa_level ? `, ${v.pdfa_level}` : ''}
                            </span>
                            <span className="flex flex-wrap gap-2">
                                <a
                                    className={buttonClasses({
                                        variant: 'outline',
                                        size: 'sm',
                                    })}
                                    href={`${base}?download=1&version_number=${v.version_number}`}
                                >
                                    Herunterladen
                                </a>
                                {editable &&
                                v.version_number !==
                                    document.current_version ? (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        loading={busy}
                                        onClick={() =>
                                            void run(async () => {
                                                await api(
                                                    'POST',
                                                    `/me/documents/${document.id}/versions/${v.version_number}/restoration`,
                                                    undefined,
                                                    document,
                                                );
                                                setVersions(null);
                                            }, `Version ${v.version_number} wiederhergestellt.`)
                                        }
                                    >
                                        Wiederherstellen
                                    </Button>
                                ) : null}
                            </span>
                        </li>
                    ))}
                </ul>
            </Sheet>
            {sealing ? (
                <SealDialog
                    document={document}
                    onClose={() => setSealing(false)}
                />
            ) : null}
        </>
    );
}

function Mark({
    annotation: a,
    disabled,
    selected,
    onSelect,
    onChange,
    onRemove,
}: {
    annotation: Annotation;
    disabled: boolean;
    selected: boolean;
    onSelect: () => void;
    onChange: (next: Annotation) => void;
    onRemove: () => void;
}) {
    const label = LABEL[a.annotation_type] ?? 'Anmerkung';

    return (
        <PageBox
            box={a}
            label={label}
            minWidth={2}
            minHeight={1}
            disabled={disabled}
            selected={selected}
            className={
                a.annotation_type === 'comment'
                    ? 'border-amber-500 bg-amber-100'
                    : 'border-transparent hover:border-sky-600'
            }
            onSelect={onSelect}
            onRemove={onRemove}
            onChange={(box) => onChange({ ...a, ...box })}
        >
            {a.annotation_type === 'checkmark' ? (
                <Check className="mx-auto size-full" aria-hidden />
            ) : (
                <textarea
                    aria-label={`${label}, Inhalt`}
                    disabled={disabled}
                    value={a.content ?? ''}
                    maxLength={2000}
                    placeholder={disabled ? '' : label}
                    autoFocus={selected && (a.content ?? '') === ''}
                    // Verschieben am Rand, Schreiben in der Mitte
                    onPointerDown={(e) => e.stopPropagation()}
                    onFocus={onSelect}
                    onChange={(e) =>
                        onChange({ ...a, content: e.target.value })
                    }
                    className="m-0.5 size-[calc(100%-0.25rem)] resize-none bg-transparent leading-tight text-black outline-none placeholder:text-neutral-500"
                    style={{ fontSize: 'clamp(8px, 1.2cqw, 14px)' }}
                />
            )}
        </PageBox>
    );
}
