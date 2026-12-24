import { Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    Button,
    buttonClasses,
    DeleteButton,
    Field,
    Input,
    NativeSelect,
} from '@eduksx/ui';
import { useEffect, useState } from 'react';
import { PageBand, PageSection } from '@/components/page-layout';
import SignaturePreview from '@/components/signature-preview';
import { useAction } from '@/hooks/use-action';
import AppShell from '@/layouts/app-shell';
import { api } from '@/lib/api';
import { date, dateTime } from '@/lib/format';
import { createPasskey, passkeysSupported } from '@/lib/passkey';
import type { SharedProps } from '@/types/shared';

type Passkey = {
    id: string;
    label: string;
    last_used_on?: string | null;
};

type School = { label: string; linked: boolean; removable: boolean };

export default function Account({
    account,
    school,
    passkeys,
    preferences,
    levels,
    jurisdictions,
    grants,
}: {
    account: { name: string; email: string; role: string };
    school: School | null;
    passkeys: Passkey[] | null;
    preferences: { signature_level: string; jurisdiction: string };
    levels: Record<string, string>;
    jurisdictions: Record<string, string>;
    grants: {
        id: string;
        grantee_name: string;
        reason: string;
        created_at: string;
        ends_at: string;
    }[];
}) {
    const [values, setValues] = useState(preferences);
    const { busy, run } = useAction();

    return (
        <AppShell title="Mein Konto">
            <PageBand title="Mein Konto">
                {account.name}, {account.email}, {account.role}
            </PageBand>
            <PageSection
                title="Voreinstellungen"
                description="Damit beginnt jeder neue Signaturprozess. Beim einzelnen Prozess lässt sich beides ändern."
            >
                <Field label="Stufe der Unterschrift">
                    <NativeSelect
                        value={values.signature_level}
                        onChange={(e) =>
                            setValues({
                                ...values,
                                signature_level: e.target.value,
                            })
                        }
                    >
                        {Object.entries(levels).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field label="Rechtsraum">
                    <NativeSelect
                        value={values.jurisdiction}
                        onChange={(e) =>
                            setValues({
                                ...values,
                                jurisdiction: e.target.value,
                            })
                        }
                    >
                        {Object.entries(jurisdictions).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <div className="sm:col-span-2">
                    <Button
                        loading={busy}
                        onClick={() =>
                            void run(
                                () =>
                                    api(
                                        'PUT',
                                        '/me/signing-preferences',
                                        values,
                                    ),
                                'Gespeichert.',
                            )
                        }
                    >
                        Speichern
                    </Button>
                </div>
            </PageSection>
            <SavedSignature />
            <PageSection title="Passwort" panel={false}>
                <Link
                    href="/konto/passwort"
                    className={buttonClasses({
                        variant: 'outline',
                        className: 'w-fit',
                    })}
                >
                    Passwort ändern
                </Link>
            </PageSection>
            {school ? <SchoolAccount school={school} /> : null}
            {passkeys ? <Passkeys passkeys={passkeys} /> : null}
            <PageSection
                title="Zugriffe auf Ihre Ablage"
                description="Die Administration kann Ihre Ablage nur mit Begründung, lesend und für kurze Zeit öffnen. Jeder Zugriff steht hier."
                panel={false}
            >
                {grants.length === 0 ? (
                    <p className="text-sm">Bisher hat niemand zugegriffen.</p>
                ) : (
                    <ul className="divide-y divide-border rounded-lg border border-border bg-card text-sm">
                        {grants.map((g) => (
                            <li key={g.id} className="p-4">
                                <span className="font-medium">
                                    {g.grantee_name}
                                </span>
                                , {dateTime(g.created_at)} bis{' '}
                                {dateTime(g.ends_at)}
                                <span className="block wrap-anywhere text-muted-foreground">
                                    {g.reason}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </PageSection>
            <PageSection
                title="Meine Daten"
                description="Alle Dokumente und Angaben zu Ihrem Konto als ZIP-Datei. Vor dem Herunterladen fragt EduKSX-Sign nach einem Code."
                panel={false}
            >
                <a
                    href="/konto/export"
                    className={buttonClasses({
                        variant: 'outline',
                        className: 'w-fit',
                    })}
                >
                    Daten herunterladen
                </a>
            </PageSection>
        </AppShell>
    );
}

function SchoolAccount({ school }: { school: School }) {
    const { errors } = usePage<SharedProps>().props;

    return (
        <PageSection
            title={school.label}
            description={
                school.linked
                    ? 'Ihr Konto ist verknüpft. Sie können sich damit anmelden.'
                    : 'Verknüpfen Sie Ihr Konto einmal, danach melden Sie sich mit dem Schulkonto an. Nach der Anmeldung dort bestätigen Sie die Verknüpfung mit Ihrem Passwort.'
            }
            panel={false}
        >
            {errors.school ? (
                <Alert variant="destructive" announce>
                    {errors.school}
                </Alert>
            ) : null}
            {!school.linked ? (
                <Button
                    variant="outline"
                    className="w-fit"
                    onClick={() => router.post('/konto/schulkonto')}
                >
                    Verknüpfen
                </Button>
            ) : school.removable ? (
                <Button
                    variant="outline"
                    className="w-fit"
                    onClick={() => router.delete('/konto/schulkonto')}
                >
                    Verknüpfung lösen und abmelden
                </Button>
            ) : null}
        </PageSection>
    );
}

function SavedSignature() {
    const [content, setContent] = useState<string | null>(null);
    const { run } = useAction();
    useEffect(() => {
        api<{ content: string | null }>('GET', '/me/saved-signature').then(
            (saved) => setContent(saved.content),
            () => undefined,
        );
    }, []);

    return (
        <PageSection
            title="Gespeicherte Unterschrift"
            description="Freiwillig, für das Einfügen in PDF-Dokumente. Nur Sie sehen sie. Sie ist ein sichtbares Zeichen und beweist nicht, wer unterschrieben hat."
            panel={false}
        >
            {content ? (
                <div className="flex max-w-xl flex-col items-start gap-3">
                    <SignaturePreview content={content} />
                    <DeleteButton
                        itemName="Gespeichert"
                        itemKind="Unterschrift"
                        consequence="Dokumente, in denen sie schon steht, bleiben unverändert."
                        size="sm"
                        onDelete={() =>
                            void run(
                                () => api('DELETE', '/me/saved-signature'),
                                'Unterschrift gelöscht.',
                                false,
                            ).then((ok) => {
                                if (ok) {
                                    setContent(null);
                                }
                            })
                        }
                    />
                </div>
            ) : (
                <p className="text-sm">
                    Keine Unterschrift gespeichert. Beim Einfügen einer
                    Unterschrift in ein PDF können Sie sie speichern.
                </p>
            )}
        </PageSection>
    );
}

function Passkeys({ passkeys }: { passkeys: Passkey[] }) {
    const form = useForm({ label: '', credential: '' });
    const [failed, setFailed] = useState(false);
    const add = async (): Promise<void> => {
        setFailed(false);
        try {
            const credential = await createPasskey();
            form.transform((data) => ({ ...data, credential }));
            form.post('/konto/passkeys', {
                preserveScroll: true,
                onSuccess: () => form.reset(),
            });
        } catch {
            setFailed(true);
        }
    };

    return (
        <PageSection
            title="Passkeys"
            description="Anmelden mit Fingerabdruck, Gesicht oder PIN statt mit Passwort und Code."
            panel={false}
        >
            {passkeys.length > 0 ? (
                <ul className="divide-y divide-border rounded-lg border border-border bg-card text-sm">
                    {passkeys.map((p) => (
                        <li
                            key={p.id}
                            className="flex items-center justify-between gap-3 p-4"
                        >
                            <span>
                                <span className="block font-medium">
                                    {p.label}
                                </span>
                                <span className="text-muted-foreground">
                                    Zuletzt verwendet: {date(p.last_used_on)}
                                </span>
                            </span>
                            <DeleteButton
                                itemName={p.label}
                                itemKind="Passkey"
                                size="sm"
                                onDelete={() =>
                                    router.delete(`/konto/passkeys/${p.id}`, {
                                        preserveScroll: true,
                                    })
                                }
                            />
                        </li>
                    ))}
                </ul>
            ) : null}
            {passkeysSupported() ? (
                <form
                    className="flex max-w-xl flex-wrap items-end gap-3"
                    onSubmit={(event) => {
                        event.preventDefault();
                        void add();
                    }}
                >
                    <Field
                        label="Name des Geräts"
                        className="min-w-60 flex-1"
                        error={form.errors.label}
                        required
                    >
                        <Input
                            value={form.data.label}
                            maxLength={60}
                            onChange={(e) =>
                                form.setData('label', e.target.value)
                            }
                        />
                    </Field>
                    <Button
                        type="submit"
                        variant="outline"
                        loading={form.processing}
                    >
                        Passkey einrichten
                    </Button>
                </form>
            ) : (
                <p className="text-sm text-muted-foreground">
                    Dieser Browser unterstützt keine Passkeys.
                </p>
            )}
            {failed ? (
                <Alert variant="destructive" announce>
                    Der Passkey liess sich nicht einrichten. Laden Sie die Seite
                    neu und bestätigen Sie zuerst Ihre Identität mit einem Code.
                </Alert>
            ) : null}
        </PageSection>
    );
}
