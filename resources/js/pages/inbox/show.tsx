import {
    Alert,
    Badge,
    Button,
    Checkbox,
    Dialog,
    Field,
    Input,
    Textarea,
} from '@eduksx/ui';
import { useEffect, useState } from 'react';
import PageBox from '@/components/page-box';
import { PageBand } from '@/components/page-layout';
import PdfView from '@/components/pdf-view';
import { useAction } from '@/hooks/use-action';
import AppShell from '@/layouts/app-shell';
import { api } from '@/lib/api';
import { date, isOverdue } from '@/lib/format';
import { STATUS_VARIANT } from '@/lib/status';
import type { SignRequest } from '@/types/shared';

export default function RequestPage({
    request: r,
    account,
}: {
    request: SignRequest;
    account: string;
}) {
    const [action, setAction] = useState<'sign' | 'decline' | null>(null);
    const [read, setRead] = useState(false);
    const [code, setCode] = useState('');
    const [sent, setSent] = useState(false);
    const [reason, setReason] = useState('');
    const { busy, run } = useAction();
    const signer = r.participant_role === 'signer';
    const open = r.status === 'open';
    const path = `/me/signature-requests/${r.id}`;

    useEffect(() => {
        if (open) {
            // hält fest, dass die Anfrage geöffnet wurde (Protokoll)
            api('GET', path).catch(() => undefined);
        }
    }, [open, path]);

    const start = (): void => {
        setAction('sign');
        if (r.needs_code && !sent) {
            void run(
                () => api('POST', `${path}/verification-code`),
                undefined,
                false,
            ).then(setSent);
        }
    };
    const answer = async (body: object, done: string): Promise<void> => {
        if (await run(() => api('POST', `${path}/signing`, body), done)) {
            setAction(null);
        }
    };

    return (
        <AppShell title={r.title} full>
            <PageBand
                title={r.title}
                back={{ href: '/eingang', label: 'Zu unterschreiben' }}
                badges={
                    <>
                        <Badge variant={STATUS_VARIANT[r.status]}>
                            {r.status_label}
                        </Badge>
                        <span className="text-sm text-muted-foreground">
                            Von {r.sender}
                            {r.due_on ? `, bis ${date(r.due_on)}` : ''},{' '}
                            {r.signature_level_label}
                        </span>
                        {open && isOverdue(r.due_on) ? (
                            <Badge variant="warning">überfällig</Badge>
                        ) : null}
                    </>
                }
                actions={
                    open && !r.signs_at_provider ? (
                        <>
                            <Button
                                variant="outline"
                                onClick={() => setAction('decline')}
                            >
                                Ablehnen
                            </Button>
                            <Button onClick={start}>
                                {signer ? 'Unterschreiben' : 'Genehmigen'}
                            </Button>
                        </>
                    ) : null
                }
            >
                {r.message ? (
                    <span className="whitespace-pre-line">{r.message}</span>
                ) : null}
            </PageBand>
            {open && r.signs_at_provider ? (
                <Alert variant="info">
                    Unterschrieben wird beim Signaturdienst. Die Einladung dazu
                    kommt per E-Mail an {account}.
                </Alert>
            ) : null}
            <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_18rem]">
                {r.is_readable ? (
                    <PdfView
                        url={`/api/v1${path}/content`}
                        label={`Dokument ${r.title}`}
                        overlay={(page) =>
                            r.fields
                                ?.filter((f) => open && f.page_index === page)
                                .map((f, index) => (
                                    <PageBox
                                        key={index}
                                        box={f}
                                        label="Ihr Unterschriftsfeld"
                                        disabled
                                        className="border-sky-600 bg-sky-100/60"
                                    >
                                        <span className="w-full truncate px-1 text-center text-xs font-medium">
                                            Hier unterschreiben Sie
                                        </span>
                                    </PageBox>
                                ))
                        }
                    />
                ) : (
                    <Alert variant="info">
                        Der Prozess ist ohne Ergebnis beendet. Das Dokument ist
                        darum nicht mehr einsehbar.
                    </Alert>
                )}
                <aside
                    aria-label="Beteiligte"
                    className="rounded-lg border border-border bg-card p-4"
                >
                    <h2 className="mb-3 font-semibold">Beteiligte</h2>
                    <ul className="flex flex-col gap-3 text-sm">
                        {r.participants?.map((p, index) => (
                            <li
                                key={index}
                                className="flex flex-wrap items-center justify-between gap-2"
                            >
                                <span className="wrap-anywhere">
                                    {p.display_name}
                                    <span className="block text-muted-foreground">
                                        {p.role_label}
                                    </span>
                                </span>
                                <Badge variant={STATUS_VARIANT[p.status]}>
                                    {p.status_label}
                                </Badge>
                            </li>
                        ))}
                    </ul>
                </aside>
            </div>
            <Dialog
                open={action === 'sign'}
                onOpenChange={() => setAction(null)}
                title={
                    signer ? 'Dokument unterschreiben' : 'Dokument genehmigen'
                }
                description={r.title}
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setAction(null)}
                        >
                            Abbrechen
                        </Button>
                        <Button
                            loading={busy}
                            disabled={
                                !read ||
                                (r.needs_code === true &&
                                    code.trim().length < 6)
                            }
                            onClick={() =>
                                void answer(
                                    {
                                        verification_code: r.needs_code
                                            ? code.trim()
                                            : null,
                                    },
                                    signer ? 'Unterschrieben.' : 'Genehmigt.',
                                )
                            }
                        >
                            {signer ? 'Jetzt unterschreiben' : 'Genehmigen'}
                        </Button>
                    </>
                }
            >
                <div className="flex flex-col gap-4">
                    {r.is_test && signer ? (
                        <Alert variant="warning">
                            Testbetrieb: Diese Unterschrift gilt rechtlich
                            nicht.
                        </Alert>
                    ) : null}
                    <Checkbox
                        label="Ich habe das Dokument gelesen."
                        checked={read}
                        onChange={(e) => setRead(e.target.checked)}
                    />
                    {r.needs_code ? (
                        <>
                            <Field
                                label="Bestätigungscode"
                                hint={
                                    sent
                                        ? `Der Code ist an ${account} unterwegs und gilt zehn Minuten.`
                                        : undefined
                                }
                                required
                            >
                                <Input
                                    inputMode="numeric"
                                    autoComplete="one-time-code"
                                    maxLength={6}
                                    value={code}
                                    onChange={(e) => setCode(e.target.value)}
                                />
                            </Field>
                            <Button
                                variant="link"
                                className="w-fit px-0"
                                disabled={busy}
                                onClick={() =>
                                    void run(
                                        () =>
                                            api(
                                                'POST',
                                                `${path}/verification-code`,
                                            ),
                                        'Neuer Code verschickt.',
                                        false,
                                    ).then((ok) => setSent(ok || sent))
                                }
                            >
                                Neuen Code senden
                            </Button>
                        </>
                    ) : null}
                </div>
            </Dialog>
            <Dialog
                open={action === 'decline'}
                onOpenChange={() => setAction(null)}
                title="Anfrage ablehnen"
                description="Damit endet der Prozess für alle. Den Grund sieht die Person, die angefragt hat."
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setAction(null)}
                        >
                            Abbrechen
                        </Button>
                        <Button
                            variant="destructive"
                            loading={busy}
                            disabled={reason.trim().length < 3}
                            onClick={() =>
                                void answer(
                                    {
                                        is_declined: true,
                                        decline_reason: reason.trim(),
                                    },
                                    'Abgelehnt.',
                                )
                            }
                        >
                            Ablehnen
                        </Button>
                    </>
                }
            >
                <Field label="Grund" required>
                    <Textarea
                        value={reason}
                        maxLength={500}
                        onChange={(e) => setReason(e.target.value)}
                    />
                </Field>
            </Dialog>
        </AppShell>
    );
}
