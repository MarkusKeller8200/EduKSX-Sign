import { router, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    Checkbox,
    Dialog,
    Field,
    FileDrop,
    FileList,
    FolderTree,
    formatFileSize,
    Input,
    MoreMenu,
    NativeSelect,
    Progress,
} from '@eduksx/ui';
import type { FileEntry, MenuItem } from '@eduksx/ui';
import { FolderPlus, Search, Upload } from '@eduksx/ui/lucide';
import { useState } from 'react';
import FolderSelect from '@/components/folder-select';
import { PageBand } from '@/components/page-layout';
import { useAction } from '@/hooks/use-action';
import AppShell from '@/layouts/app-shell';
import { api, messageOf, upload } from '@/lib/api';
import { dateTime } from '@/lib/format';
import { folderTree, ROOT } from '@/lib/folders';
import { STATUS_VARIANT } from '@/lib/status';
import type { Folder, SharedProps, SignDocument } from '@/types/shared';

type Props = {
    folders: Folder[];
    documents: SignDocument[];
    folderId: string | null;
    search: string;
    usage: { used: number; quota: number; maxUpload: number };
    virusScan: boolean;
    signatureAvailable: boolean;
    sealLevels: string[];
};

type Open =
    | { kind: 'upload' }
    | { kind: 'folder' }
    | { kind: 'edit-folder'; folder: Folder }
    | { kind: 'delete-folder'; folder: Folder; contents: string }
    | { kind: 'edit'; document: SignDocument }
    | { kind: 'delete'; document: SignDocument }
    | { kind: 'seal'; document: SignDocument };

const TYPES: Record<string, string> = {
    pdf: 'PDF',
    word: 'Word',
    excel: 'Excel',
    image: 'Bild',
    text: 'Text',
    other: 'andere',
};

export default function Storage({
    folders,
    documents,
    folderId,
    search,
    usage,
    virusScan,
    signatureAvailable,
    sealLevels,
}: Props) {
    const { auth } = usePage<SharedProps>().props;
    const can = auth?.can ?? {};
    const [open, setOpen] = useState<Open | null>(null);
    const [query, setQuery] = useState(search);
    const { busy, run } = useAction();
    const close = (): void => setOpen(null);
    const folder = folders.find((f) => f.id === folderId);
    const title =
        search === '' ? (folder?.name ?? 'Meine Ablage') : `Suche «${search}»`;

    const start = async (document: SignDocument): Promise<void> => {
        await run(
            async () => {
                const process = await api<{ id: string }>(
                    'POST',
                    '/org/signature-processes',
                    { document_id: document.id },
                );
                router.visit(`/prozesse/${process.id}/bearbeiten`);
            },
            undefined,
            false,
        );
    };
    const actions = (document: SignDocument): MenuItem[] => {
        const base = `/api/v1/me/documents/${document.id}/content?download=1`;
        const convertible = ['pdf', 'word', 'excel', 'text', 'image'].includes(
            document.document_type,
        );

        return [
            {
                id: 'download',
                label: 'Herunterladen',
                onSelect: () => window.location.assign(base),
            },
            ...(can['documents.write']
                ? [
                      {
                          id: 'edit',
                          label: 'Umbenennen oder verschieben',
                          disabled: document.is_locked,
                          onSelect: () => setOpen({ kind: 'edit', document }),
                      },
                      {
                          id: 'copy',
                          label: 'Kopie anlegen',
                          onSelect: () =>
                              void run(
                                  () =>
                                      api(
                                          'POST',
                                          `/me/documents/${document.id}/copy`,
                                      ),
                                  'Kopie angelegt.',
                              ),
                      },
                      {
                          id: 'pdfa',
                          label: 'In PDF/A umwandeln',
                          disabled: !convertible || document.is_locked,
                          onSelect: () =>
                              void run(
                                  () =>
                                      api(
                                          'POST',
                                          `/me/documents/${document.id}/pdfa-conversion`,
                                      ),
                                  'PDF/A-Fassung angelegt.',
                              ),
                      },
                  ]
                : []),
            ...(can['processes.write'] && signatureAvailable && convertible
                ? [
                      {
                          id: 'sign',
                          label: 'Unterschriften einholen',
                          separatorBefore: true,
                          disabled: document.is_locked,
                          onSelect: () => void start(document),
                      },
                  ]
                : []),
            ...(can['seals.write'] && sealLevels.length > 0 && convertible
                ? [
                      {
                          id: 'seal',
                          label: 'Mit dem Siegel der Schule versehen',
                          disabled: document.status === 'in_signing',
                          onSelect: () => setOpen({ kind: 'seal', document }),
                      },
                  ]
                : []),
            ...(can['documents.write']
                ? [
                      {
                          id: 'delete',
                          label: 'Löschen',
                          destructive: true,
                          separatorBefore: true,
                          disabled: document.status === 'in_signing',
                          onSelect: () => setOpen({ kind: 'delete', document }),
                      },
                  ]
                : []),
        ];
    };
    const byId = new Map(documents.map((d) => [d.id, d]));
    const files: FileEntry[] = documents.map((d) => ({
        id: d.id,
        name: d.name,
        type: TYPES[d.document_type] ?? d.document_type,
        size: d.size_bytes,
        modified: dateTime(d.content_changed_at),
        badge:
            d.status !== 'editable' || d.sync_status === 'conflict' ? (
                <span className="flex gap-1">
                    {d.status !== 'editable' ? (
                        <Badge variant={STATUS_VARIANT[d.status]}>
                            {d.status_label}
                        </Badge>
                    ) : null}
                    {d.sync_status === 'conflict' ? (
                        <Badge variant="warning">Konflikt</Badge>
                    ) : null}
                </span>
            ) : undefined,
    }));

    return (
        <AppShell title={title}>
            <PageBand
                title={title}
                actions={
                    can['documents.write'] ? (
                        <>
                            <Button
                                variant="outline"
                                icon={<FolderPlus aria-hidden />}
                                onClick={() => setOpen({ kind: 'folder' })}
                            >
                                Neuer Ordner
                            </Button>
                            <Button
                                icon={<Upload aria-hidden />}
                                onClick={() => setOpen({ kind: 'upload' })}
                            >
                                Hochladen
                            </Button>
                        </>
                    ) : null
                }
            >
                {formatFileSize(usage.used)} von {formatFileSize(usage.quota)}{' '}
                belegt. Diese Ablage sehen nur Sie.
            </PageBand>
            {!virusScan ? (
                <Alert variant="info">
                    Dateien werden hier nicht auf Viren geprüft. Laden Sie nur
                    Dokumente aus sicherer Quelle hoch.
                </Alert>
            ) : null}
            <div className="grid items-start gap-6 lg:grid-cols-[16rem_minmax(0,1fr)]">
                <aside className="flex min-w-0 flex-col gap-4">
                    <form
                        role="search"
                        className="flex gap-2"
                        onSubmit={(event) => {
                            event.preventDefault();
                            router.get(
                                '/ablage',
                                query.trim() ? { suche: query.trim() } : {},
                            );
                        }}
                    >
                        <Input
                            type="search"
                            aria-label="Dokumente nach Namen suchen"
                            placeholder="Name suchen"
                            value={query}
                            onChange={(e) => setQuery(e.target.value)}
                        />
                        <Button
                            type="submit"
                            variant="outline"
                            size="icon"
                            aria-label="Suchen"
                            icon={<Search aria-hidden />}
                        />
                    </form>
                    <FolderTree
                        label="Ordner"
                        folders={folderTree(folders)}
                        selected={folderId ?? ROOT}
                        defaultExpanded={[
                            ROOT,
                            ...folders
                                .filter((f) => f.parent_id === null)
                                .map((f) => f.id),
                        ]}
                        onSelect={(id) =>
                            router.get(
                                '/ablage',
                                id === ROOT ? {} : { ordner: id },
                            )
                        }
                    />
                    {folder &&
                    !folder.system_folder &&
                    can['documents.write'] ? (
                        <div className="flex flex-wrap gap-2">
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    setOpen({ kind: 'edit-folder', folder })
                                }
                            >
                                Ordner ändern
                            </Button>
                            <Button
                                size="sm"
                                variant="outline"
                                loading={busy}
                                onClick={() =>
                                    void run(
                                        async () => {
                                            const { contents } = await api<{
                                                contents: {
                                                    folders: number;
                                                    documents: number;
                                                };
                                            }>(
                                                'GET',
                                                `/me/folders/${folder.id}`,
                                            );
                                            setOpen({
                                                kind: 'delete-folder',
                                                folder,
                                                contents:
                                                    contents.documents +
                                                        contents.folders ===
                                                    0
                                                        ? 'Der Ordner ist leer.'
                                                        : `Damit verschwinden auch ${contents.documents} Dokumente und ${contents.folders} Unterordner.`,
                                            });
                                        },
                                        undefined,
                                        false,
                                    )
                                }
                            >
                                Ordner löschen
                            </Button>
                        </div>
                    ) : null}
                </aside>
                <FileList
                    caption={`Dokumente in «${title}»`}
                    files={files}
                    onOpen={(id) => router.visit(`/ablage/dokument/${id}`)}
                    actions={(file) => {
                        const document = byId.get(file.id);

                        return document ? (
                            <MoreMenu
                                label={`Aktionen für ${file.name}`}
                                items={actions(document)}
                            />
                        ) : null;
                    }}
                    empty={
                        search === ''
                            ? 'In diesem Ordner liegt noch kein Dokument. Mit «Hochladen» legen Sie eines ab.'
                            : 'Kein Dokument mit diesem Namen gefunden.'
                    }
                />
            </div>

            {open?.kind === 'upload' ? (
                <UploadDialog
                    folder={folder}
                    maxSize={usage.maxUpload}
                    onClose={close}
                />
            ) : null}
            {open?.kind === 'folder' ? (
                <NameDialog
                    title="Neuer Ordner"
                    folders={folders}
                    parent={folder?.id ?? ''}
                    name=""
                    submit="Anlegen"
                    onClose={close}
                    onSubmit={(name, parent) =>
                        api('POST', '/me/folders', {
                            name,
                            parent_id: parent || null,
                        })
                    }
                />
            ) : null}
            {open?.kind === 'edit-folder' ? (
                <NameDialog
                    title="Ordner ändern"
                    folders={folders}
                    exclude={open.folder.id}
                    parent={open.folder.parent_id ?? ''}
                    name={open.folder.name}
                    submit="Speichern"
                    onClose={close}
                    onSubmit={(name, parent) =>
                        api(
                            'PATCH',
                            `/me/folders/${open.folder.id}`,
                            { name, parent_id: parent || null },
                            open.folder,
                        )
                    }
                />
            ) : null}
            {open?.kind === 'edit' ? (
                <NameDialog
                    title="Umbenennen oder verschieben"
                    folders={folders}
                    parent={open.document.folder_id ?? ''}
                    name={open.document.name}
                    submit="Speichern"
                    onClose={close}
                    onSubmit={(name, parent) =>
                        api(
                            'PATCH',
                            `/me/documents/${open.document.id}`,
                            { name, folder_id: parent || null },
                            open.document,
                        )
                    }
                />
            ) : null}
            {open?.kind === 'delete' ? (
                <AlertDialog
                    open
                    onOpenChange={close}
                    title={`«${open.document.name}» löschen?`}
                    description={
                        open.document.status === 'editable'
                            ? 'Das Dokument und alle Versionen verschwinden endgültig.'
                            : 'Das unterschriebene Dokument verschwindet endgültig aus Ihrer Ablage. Bitte vorher prüfen, ob es aufbewahrt werden muss.'
                    }
                    confirmLabel="Löschen"
                    onConfirm={async () => {
                        await run(
                            () =>
                                api(
                                    'DELETE',
                                    `/me/documents/${open.document.id}`,
                                    undefined,
                                    open.document,
                                ),
                            'Gelöscht.',
                        );
                        close();
                    }}
                />
            ) : null}
            {open?.kind === 'delete-folder' ? (
                <AlertDialog
                    open
                    onOpenChange={close}
                    title={`Ordner «${open.folder.name}» löschen?`}
                    description={`${open.contents} Das lässt sich nicht rückgängig machen.`}
                    confirmLabel="Löschen"
                    onConfirm={async () => {
                        const ok = await run(
                            () =>
                                api(
                                    'DELETE',
                                    `/me/folders/${open.folder.id}`,
                                    undefined,
                                    open.folder,
                                ),
                            'Ordner gelöscht.',
                            false,
                        );
                        close();
                        if (ok) {
                            router.get('/ablage');
                        }
                    }}
                />
            ) : null}
            {open?.kind === 'seal' ? (
                <SealDialog
                    document={open.document}
                    levels={sealLevels}
                    onClose={close}
                />
            ) : null}
        </AppShell>
    );
}

function UploadDialog({
    folder,
    maxSize,
    onClose,
}: {
    folder?: Folder;
    maxSize: number;
    onClose: () => void;
}) {
    const [files, setFiles] = useState<File[]>([]);
    const [progress, setProgress] = useState<{
        name: string;
        percent: number;
    } | null>(null);
    const [errors, setErrors] = useState<string[]>([]);

    const send = async (): Promise<void> => {
        const failed: File[] = [];
        const messages: string[] = [];
        for (const file of files) {
            const form = new FormData();
            form.append('file', file);
            if (folder) {
                form.append('folder_id', folder.id);
            }
            setProgress({ name: file.name, percent: 0 });
            try {
                await upload('/me/documents/upload', form, (percent) =>
                    setProgress({ name: file.name, percent }),
                );
            } catch (error) {
                failed.push(file);
                messages.push(`${file.name}: ${messageOf(error)}`);
            }
        }
        setProgress(null);
        setFiles(failed);
        setErrors(messages);
        router.reload();
        if (failed.length === 0) {
            onClose();
        }
    };

    return (
        <Dialog
            open
            onOpenChange={(value) => {
                if (!value && !progress) {
                    onClose();
                }
            }}
            title="Dokumente hochladen"
            description={`Ziel: ${folder?.name ?? 'Meine Ablage'}`}
            footer={
                <>
                    <Button
                        variant="outline"
                        disabled={progress !== null}
                        onClick={onClose}
                    >
                        Abbrechen
                    </Button>
                    <Button
                        disabled={files.length === 0}
                        loading={progress !== null}
                        onClick={() => void send()}
                    >
                        Hochladen
                    </Button>
                </>
            }
        >
            <div className="flex flex-col gap-4">
                <FileDrop
                    multiple
                    files={files}
                    onFilesChange={setFiles}
                    maxSize={maxSize}
                    typeLabel="PDF, Word, Excel, Bilder und Text"
                    disabled={progress !== null}
                />
                {progress ? (
                    <Progress
                        value={progress.percent}
                        label={`${progress.name} wird hochgeladen`}
                    />
                ) : null}
                {errors.map((message) => (
                    <Alert key={message} variant="destructive" announce>
                        {message}
                    </Alert>
                ))}
            </div>
        </Dialog>
    );
}

function NameDialog({
    title,
    folders,
    exclude,
    parent: initialParent,
    name: initialName,
    submit,
    onSubmit,
    onClose,
}: {
    title: string;
    folders: Folder[];
    exclude?: string;
    parent: string;
    name: string;
    submit: string;
    onSubmit: (name: string, parent: string) => Promise<unknown>;
    onClose: () => void;
}) {
    const [name, setName] = useState(initialName);
    const [parent, setParent] = useState(initialParent);
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const send = async (): Promise<void> => {
        setBusy(true);
        try {
            await onSubmit(name.trim(), parent);
            router.reload();
            onClose();
        } catch (e) {
            setError(messageOf(e));
            setBusy(false);
        }
    };

    return (
        <Dialog
            open
            onOpenChange={onClose}
            title={title}
            footer={
                <>
                    <Button variant="outline" onClick={onClose}>
                        Abbrechen
                    </Button>
                    <Button type="submit" form="name-form" loading={busy}>
                        {submit}
                    </Button>
                </>
            }
        >
            <form
                id="name-form"
                className="flex flex-col gap-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    void send();
                }}
            >
                <Field label="Name" error={error} required>
                    <Input
                        value={name}
                        maxLength={150}
                        autoFocus
                        onChange={(e) => setName(e.target.value)}
                    />
                </Field>
                <Field label="Ablegen in">
                    <FolderSelect
                        folders={folders}
                        exclude={exclude}
                        value={parent}
                        onChange={setParent}
                    />
                </Field>
            </form>
        </Dialog>
    );
}

const SEAL_LEVELS: Record<string, string> = {
    advanced: 'fortgeschritten',
    qualified: 'qualifiziert (geregelt)',
};

export function SealDialog({
    document,
    levels,
    onClose,
}: {
    document: SignDocument;
    levels: string[];
    onClose: () => void;
}) {
    const [level, setLevel] = useState(levels[0]);
    const [visible, setVisible] = useState(true);
    const { busy, run } = useAction();

    return (
        <Dialog
            open
            onOpenChange={onClose}
            title="Mit dem Siegel der Schule versehen"
            description={`Neben «${document.name}» entsteht eine versiegelte, gesperrte Fassung.`}
            footer={
                <>
                    <Button variant="outline" onClick={onClose}>
                        Abbrechen
                    </Button>
                    <Button
                        loading={busy}
                        onClick={() =>
                            void run(
                                () =>
                                    api('POST', '/org/seals', {
                                        document_id: document.id,
                                        seal_level: level,
                                        is_visible: visible,
                                    }),
                                'Versiegelte Fassung angelegt.',
                            ).then((ok) => {
                                if (ok) {
                                    onClose();
                                }
                            })
                        }
                    >
                        Versiegeln
                    </Button>
                </>
            }
        >
            <div className="flex flex-col gap-4">
                <Field label="Stufe">
                    <NativeSelect
                        value={level}
                        onChange={(e) => setLevel(e.target.value)}
                    >
                        {levels.map((value) => (
                            <option key={value} value={value}>
                                {SEAL_LEVELS[value]}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Checkbox
                    label="Siegel auf der ersten Seite zeigen"
                    checked={visible}
                    onChange={(e) => setVisible(e.target.checked)}
                />
            </div>
        </Dialog>
    );
}
