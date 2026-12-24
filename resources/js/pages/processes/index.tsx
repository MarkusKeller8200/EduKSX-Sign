import { Link } from '@inertiajs/react';
import {
    Badge,
    buttonClasses,
    NativeSelect,
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { useState } from 'react';
import { PageBand, TablePanel } from '@/components/page-layout';
import AppShell from '@/layouts/app-shell';
import { date, isOverdue } from '@/lib/format';
import { STATUS_VARIANT } from '@/lib/status';
import type { SignatureProcess } from '@/types/shared';

export default function Processes({
    processes,
}: {
    processes: SignatureProcess[];
}) {
    const [status, setStatus] = useState('');
    const states = new Map(processes.map((p) => [p.status, p.status_label]));
    const shown = processes.filter((p) => !status || p.status === status);

    return (
        <AppShell title="Signaturprozesse">
            <PageBand
                title="Signaturprozesse"
                actions={
                    <Link href="/ablage" className={buttonClasses()}>
                        Dokument wählen
                    </Link>
                }
            >
                Dokumente, für die Sie Unterschriften einholen. Einen neuen
                Prozess starten Sie beim Dokument in Ihrer Ablage.
            </PageBand>
            {states.size > 1 ? (
                <label className="flex items-center gap-2 text-sm">
                    Stand
                    <NativeSelect
                        className="w-48"
                        value={status}
                        onChange={(e) => setStatus(e.target.value)}
                    >
                        <option value="">alle</option>
                        {[...states].map(([key, label]) => (
                            <option key={key} value={key}>
                                {label}
                            </option>
                        ))}
                    </NativeSelect>
                </label>
            ) : null}
            <TablePanel>
                <Table scrollLabel="Signaturprozesse">
                    <TableHeader>
                        <TableRow>
                            <TableHead>Titel</TableHead>
                            <TableHead>Stand</TableHead>
                            <TableHead>Erledigt</TableHead>
                            <TableHead>Frist</TableHead>
                            <TableHead>Nummer</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {shown.length === 0 ? (
                            <TableEmpty colSpan={5}>
                                Noch keine Prozesse.
                            </TableEmpty>
                        ) : null}
                        {shown.map((p) => (
                            <TableRow key={p.id}>
                                <TableCell>
                                    <Link
                                        href={`/prozesse/${p.id}`}
                                        className="font-medium underline-offset-4 hover:underline"
                                    >
                                        {p.title}
                                    </Link>
                                </TableCell>
                                <TableCell>
                                    <Badge variant={STATUS_VARIANT[p.status]}>
                                        {p.status_label}
                                    </Badge>
                                </TableCell>
                                <TableCell>
                                    {
                                        p.participants.filter(
                                            (x) => x.acted_at !== null,
                                        ).length
                                    }{' '}
                                    von {p.participants.length}
                                </TableCell>
                                <TableCell>
                                    {date(p.due_on)}
                                    {p.status === 'running' &&
                                    isOverdue(p.due_on) ? (
                                        <Badge
                                            variant="warning"
                                            className="ml-2"
                                        >
                                            überfällig
                                        </Badge>
                                    ) : null}
                                </TableCell>
                                <TableCell className="whitespace-nowrap text-muted-foreground">
                                    {p.number}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </TablePanel>
        </AppShell>
    );
}
