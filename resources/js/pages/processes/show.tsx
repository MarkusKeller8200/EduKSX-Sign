import { Link } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    buttonClasses,
    Timeline,
} from '@eduksx/ui';
import { Bell, FileText } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { PageBand, PageSection } from '@/components/page-layout';
import { useAction } from '@/hooks/use-action';
import AppShell from '@/layouts/app-shell';
import { api } from '@/lib/api';
import { date, dateTime } from '@/lib/format';
import { STATUS_VARIANT } from '@/lib/status';
import type { SignatureProcess } from '@/types/shared';

export default function ProcessPage({
    process: p,
}: {
    process: SignatureProcess;
}) {
    const [withdrawing, setWithdrawing] = useState(false);
    const { busy, run } = useAction();
    const running = p.status === 'running';
    const waiting = running && p.participants.every((x) => x.acted_at !== null);
    const declined = p.participants.find((x) => x.decline_reason);

    return (
        <AppShell title={p.title}>
            <PageBand
                title={p.title}
                back={{ href: '/prozesse', label: 'Signaturprozesse' }}
                badges={
                    <>
                        <Badge variant={STATUS_VARIANT[p.status]}>
                            {p.status_label}
                        </Badge>
                        <span className="text-sm text-muted-foreground">
                            {p.number}, {p.signature_level_label}
                        </span>
                        {p.is_test ? (
                            <Badge variant="warning">
                                Test, ohne Rechtswirkung
                            </Badge>
                        ) : null}
                    </>
                }
                actions={
                    <>
                        {running && !waiting ? (
                            <>
                                <Button
                                    variant="outline"
                                    onClick={() => setWithdrawing(true)}
                                >
                                    Zurückziehen
                                </Button>
                                <Button
                                    icon={<Bell aria-hidden />}
                                    loading={busy}
                                    onClick={() =>
                                        void run(
                                            () =>
                                                api(
                                                    'POST',
                                                    `/org/signature-processes/${p.id}/reminder`,
                                                ),
                                            'Erinnerung verschickt.',
                                        )
                                    }
                                >
                                    Erinnern
                                </Button>
                            </>
                        ) : null}
                        {p.result_document_id ? (
                            <Link
                                href={`/ablage/dokument/${p.result_document_id}`}
                                className={buttonClasses()}
                            >
                                <FileText className="size-4" aria-hidden />
                                Unterschriebenes Dokument
                            </Link>
                        ) : null}
                    </>
                }
            />
            {declined ? (
                <Alert variant="destructive">
                    {declined.display_name} hat abgelehnt: «
                    {declined.decline_reason}». Das Dokument ist wieder
                    bearbeitbar.
                </Alert>
            ) : null}
            {p.status === 'failed' ? (
                <Alert variant="destructive">
                    Der Prozess ist gescheitert. Das Dokument ist wieder
                    bearbeitbar, bitte starten Sie einen neuen Prozess.
                </Alert>
            ) : null}
            {waiting ? (
                <Alert variant="info">
                    Alle haben unterschrieben. Das Ergebnis wird erstellt.
                </Alert>
            ) : null}
            <PageSection title="Beteiligte" panel={false}>
                <ol className="divide-y divide-border rounded-lg border border-border bg-card">
                    {p.participants.map((x) => (
                        <li
                            key={x.position}
                            className="flex flex-wrap items-center gap-x-4 gap-y-1 p-4"
                        >
                            <span className="min-w-0 flex-1">
                                <span className="block font-medium wrap-anywhere">
                                    {x.display_name}
                                </span>
                                <span className="block text-sm wrap-anywhere text-muted-foreground">
                                    {x.role_label}, {x.email}
                                </span>
                            </span>
                            <span className="flex items-center gap-2 text-sm">
                                {x.acted_at ? dateTime(x.acted_at) : null}
                                <Badge variant={STATUS_VARIANT[x.status]}>
                                    {x.status_label}
                                </Badge>
                            </span>
                        </li>
                    ))}
                </ol>
            </PageSection>
            <PageSection title="Angaben">
                <Fact label="Dokument">
                    {p.document_id ? (
                        <Link
                            href={`/ablage/dokument/${p.document_id}`}
                            className="underline underline-offset-4"
                        >
                            {p.source_name}
                        </Link>
                    ) : (
                        p.source_name
                    )}
                </Fact>
                <Fact label="Frist">{date(p.due_on)}</Fact>
                <Fact label="Gesendet">{dateTime(p.sent_at)}</Fact>
                <Fact label="Abgeschlossen">{dateTime(p.completed_at)}</Fact>
                {p.message ? <Fact label="Nachricht">{p.message}</Fact> : null}
                {p.result_sha256 ? (
                    <Fact label="Prüfsumme (SHA-256)">
                        <span className="font-mono text-xs break-all">
                            {p.result_sha256}
                        </span>
                    </Fact>
                ) : null}
            </PageSection>
            <PageSection title="Ablauf" panel={false}>
                <Timeline
                    label="Ablauf"
                    sort={false}
                    entries={(p.events ?? []).map((e, index) => ({
                        id: String(index),
                        title: e.text,
                        date: e.occurred_at,
                        dateLabel: dateTime(e.occurred_at),
                    }))}
                />
                {p.status !== 'draft' ? (
                    <p>
                        <a
                            href={`/api/v1/org/signature-processes/${p.id}/protocol`}
                            className="text-sm underline underline-offset-4"
                        >
                            Signaturprotokoll als PDF
                        </a>
                    </p>
                ) : null}
            </PageSection>
            <AlertDialog
                open={withdrawing}
                onOpenChange={setWithdrawing}
                title="Prozess zurückziehen?"
                description="Offene Anfragen verschwinden, bereits geleistete Unterschriften verfallen. Das Dokument ist danach wieder bearbeitbar."
                confirmLabel="Zurückziehen"
                onConfirm={async () => {
                    await run(
                        () =>
                            api(
                                'POST',
                                `/org/signature-processes/${p.id}/withdrawal`,
                                undefined,
                                p,
                            ),
                        'Zurückgezogen.',
                    );
                    setWithdrawing(false);
                }}
            />
        </AppShell>
    );
}

function Fact({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <div className="min-w-0 text-sm">
            <p className="text-muted-foreground">{label}</p>
            <p className="wrap-anywhere whitespace-pre-line">{children}</p>
        </div>
    );
}
