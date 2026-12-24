import { router, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    buttonClasses,
    CodeBlock,
} from '@eduksx/ui';
import { useState } from 'react';
import { PageBand, PageSection } from '@/components/page-layout';
import AppShell from '@/layouts/app-shell';
import { date } from '@/lib/format';
import type { SharedProps } from '@/types/shared';

export default function LoginMode({
    mode,
    provider,
    probe,
    emergency,
    accounts,
    grace_ends_at,
}: {
    mode: 'local' | 'federated';
    provider: { label: string; url: string } | null;
    probe: boolean;
    emergency: { ready: number; needed: number };
    accounts: { total: number; linked: number };
    grace_ends_at: string | null;
}) {
    const { errors } = usePage<SharedProps>().props;
    const [asking, setAsking] = useState(false);
    const federated = mode === 'federated';
    const steps = [
        {
            id: 'provider',
            label: 'Schulkonto auf dem Server eingerichtet',
            done: provider !== null,
        },
        {
            id: 'emergency',
            label: `Notfallkonten bereit: ${emergency.ready} von ${emergency.needed}`,
            done: emergency.ready >= emergency.needed,
        },
        {
            id: 'probe',
            label: 'Probeanmeldung mit dem Schulkonto, höchstens 10 Minuten alt',
            done: probe,
        },
    ];

    return (
        <AppShell title="Anmeldung">
            <PageBand title="Anmeldung">
                {federated
                    ? 'Alle melden sich mit dem Schulkonto an. Mit Passwort geht es nur noch für Notfallkonten.'
                    : 'Alle melden sich mit E-Mail-Adresse, Passwort und Code an, oder mit einem Passkey.'}
            </PageBand>
            {errors.mode ? (
                <Alert variant="destructive" announce>
                    {errors.mode}
                </Alert>
            ) : null}
            {provider ? (
                <PageSection
                    title="Verknüpfte Konten"
                    description="Jede Person verknüpft ihr Konto einmal selbst: bei der ersten Anmeldung mit dem Schulkonto oder unter «Mein Konto»."
                    panel={false}
                >
                    <p className="text-sm">
                        {accounts.linked} von {accounts.total} aktiven Konten
                        sind verknüpft.
                        {grace_ends_at
                            ? ` Die Frist läuft bis ${date(grace_ends_at)}.`
                            : ''}
                    </p>
                </PageSection>
            ) : null}
            {federated ? (
                <PageSection
                    title="Zurück zu Passwort und Code"
                    description="Danach melden sich wieder alle mit ihrem Passwort an."
                    panel={false}
                >
                    <Button
                        variant="outline"
                        className="w-fit"
                        onClick={() => setAsking(true)}
                    >
                        Auf Passwort umstellen
                    </Button>
                </PageSection>
            ) : (
                <PageSection
                    title="Auf das Schulkonto umstellen"
                    description="Erst wenn alle drei Punkte erfüllt sind, lässt sich umstellen."
                    panel={false}
                >
                    <ul className="divide-y divide-border rounded-lg border border-border bg-card text-sm">
                        {steps.map((step) => (
                            <li
                                key={step.id}
                                className="flex items-center justify-between gap-3 p-4"
                            >
                                <span>{step.label}</span>
                                <Badge
                                    variant={step.done ? 'success' : 'outline'}
                                >
                                    {step.done ? 'erledigt' : 'offen'}
                                </Badge>
                            </li>
                        ))}
                    </ul>
                    {emergency.ready < emergency.needed ? (
                        <CodeBlock
                            title="Notfallkonto auf dem Server anlegen"
                            code="php artisan sign:notfallkonto notfall1@schule.example"
                        />
                    ) : null}
                    <div className="flex flex-wrap gap-3">
                        {provider ? (
                            <a
                                href={provider.url}
                                className={buttonClasses({
                                    variant: 'outline',
                                })}
                            >
                                Probeanmeldung starten
                            </a>
                        ) : null}
                        <Button
                            disabled={steps.some((step) => !step.done)}
                            onClick={() => setAsking(true)}
                        >
                            Auf Schulkonto umstellen
                        </Button>
                    </div>
                </PageSection>
            )}
            <AlertDialog
                open={asking}
                onOpenChange={() => setAsking(false)}
                title={
                    federated
                        ? 'Auf Passwort umstellen?'
                        : 'Auf Schulkonto umstellen?'
                }
                description={
                    federated
                        ? 'Alle Konten melden sich danach wieder mit Passwort und Code an.'
                        : 'Alle anderen Personen werden abgemeldet und melden sich ab dann mit dem Schulkonto an.'
                }
                confirmLabel="Umstellen"
                onConfirm={() => {
                    setAsking(false);
                    router.put('/admin/anmeldung', {
                        mode: federated ? 'local' : 'federated',
                    });
                }}
            />
        </AppShell>
    );
}
