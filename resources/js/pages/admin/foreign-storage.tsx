import { router } from '@inertiajs/react';
import {
    Alert,
    Button,
    buttonClasses,
    formatFileSize,
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { PageBand, TablePanel } from '@/components/page-layout';
import AppShell from '@/layouts/app-shell';
import { dateTime } from '@/lib/format';
import { folderPaths } from '@/lib/folders';
import type { Folder, SignDocument } from '@/types/shared';

export default function ForeignStorage({
    grant,
    folders,
    documents,
}: {
    grant: {
        id: string;
        owner_name: string;
        reason: string;
        expires_at: string;
    };
    folders: Folder[];
    documents: SignDocument[];
}) {
    const paths = new Map(folderPaths(folders).map((p) => [p.id, p.label]));
    const base = `/admin/ablage-zugriff/${grant.id}`;

    return (
        <AppShell title={`Ablage von ${grant.owner_name}`}>
            <PageBand
                title={`Ablage von ${grant.owner_name}`}
                back={{
                    href: '/admin/ablage-zugriff',
                    label: 'Zugriff auf eine Ablage',
                }}
                actions={
                    <>
                        <a
                            href={`${base}/export`}
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            Alles herunterladen
                        </a>
                        <Button onClick={() => router.delete(base)}>
                            Zugriff beenden
                        </Button>
                    </>
                }
            />
            <Alert variant="warning">
                Sie sehen eine fremde Ablage bis {dateTime(grant.expires_at)}.
                Jede geöffnete Datei wird protokolliert. Begründung: «
                {grant.reason}»
            </Alert>
            <TablePanel>
                <Table scrollLabel="Dokumente">
                    <TableHeader>
                        <TableRow>
                            <TableHead>Name</TableHead>
                            <TableHead>Ordner</TableHead>
                            <TableHead>Stand</TableHead>
                            <TableHead numeric>Grösse</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {documents.length === 0 ? (
                            <TableEmpty colSpan={4}>
                                Die Ablage ist leer.
                            </TableEmpty>
                        ) : null}
                        {documents.map((d) => (
                            <TableRow key={d.id}>
                                <TableCell>
                                    <a
                                        href={`${base}/dokumente/${d.id}`}
                                        className="font-medium underline-offset-4 hover:underline"
                                    >
                                        {d.name}
                                    </a>
                                </TableCell>
                                <TableCell>
                                    {d.folder_id
                                        ? paths.get(d.folder_id)
                                        : 'Meine Ablage'}
                                </TableCell>
                                <TableCell>{d.status_label}</TableCell>
                                <TableCell numeric>
                                    {formatFileSize(d.size_bytes)}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </TablePanel>
        </AppShell>
    );
}
