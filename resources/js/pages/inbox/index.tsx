import { Link, router } from '@inertiajs/react';
import {
    Badge,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
    TaskInbox,
} from '@eduksx/ui';
import { PageBand, PageSection, TablePanel } from '@/components/page-layout';
import AppShell from '@/layouts/app-shell';
import { date, isOverdue } from '@/lib/format';
import { STATUS_VARIANT } from '@/lib/status';
import type { SignRequest } from '@/types/shared';

export default function Inbox({ requests }: { requests: SignRequest[] }) {
    const open = requests.filter((r) => r.status === 'open');
    const done = requests.filter((r) => r.status !== 'open');

    return (
        <AppShell title="Zu unterschreiben">
            <PageBand title="Zu unterschreiben">
                Dokumente, die auf Ihre Unterschrift oder Genehmigung warten.
            </PageBand>
            <TaskInbox
                title="Offen"
                tasks={open.map((r) => ({
                    id: r.id,
                    kind: r.participant_role === 'signer' ? 'sign' : 'approve',
                    title: r.title,
                    module: 'sign',
                    moduleLabel: r.source_module ?? 'Sign',
                    from: r.sender,
                    due: r.due_on ?? undefined,
                    dueLabel: r.due_on ? date(r.due_on) : undefined,
                    overdue: isOverdue(r.due_on),
                    onOpen: () => router.visit(`/eingang/${r.id}`),
                }))}
            />
            {done.length > 0 ? (
                <PageSection title="Erledigt" panel={false}>
                    <TablePanel>
                        <Table scrollLabel="Erledigte Anfragen">
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Titel</TableHead>
                                    <TableHead>Von</TableHead>
                                    <TableHead>Erhalten</TableHead>
                                    <TableHead>Stand</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {done.map((r) => (
                                    <TableRow key={r.id}>
                                        <TableCell>
                                            <Link
                                                href={`/eingang/${r.id}`}
                                                className="font-medium underline-offset-4 hover:underline"
                                            >
                                                {r.title}
                                            </Link>
                                        </TableCell>
                                        <TableCell>{r.sender}</TableCell>
                                        <TableCell>
                                            {date(r.received_at)}
                                        </TableCell>
                                        <TableCell>
                                            <Badge
                                                variant={
                                                    STATUS_VARIANT[r.status]
                                                }
                                            >
                                                {r.status_label}
                                            </Badge>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </TablePanel>
                </PageSection>
            ) : null}
        </AppShell>
    );
}
