import { useForm } from '@inertiajs/react';
import { Alert, Button, buttonClasses, Field, Input } from '@eduksx/ui';
import { KeyRound } from '@eduksx/ui/lucide';
import { useState } from 'react';
import PlainLayout from '@/layouts/plain-layout';
import { passkeysSupported, signInWithPasskey } from '@/lib/passkey';

export default function Login({
    passkeys,
    school,
    federated,
    failure,
}: {
    passkeys: boolean;
    school: { label: string; url: string } | null;
    /** Schulkonto für alle; das Passwort gilt nur noch für Notfallkonten */
    federated: boolean;
    failure: string | null;
}) {
    const form = useForm({ email: '', password: '' });
    const [failed, setFailed] = useState(false);
    const [waiting, setWaiting] = useState(false);

    const withPasskey = async (): Promise<void> => {
        setFailed(false);
        setWaiting(true);
        try {
            window.location.assign(await signInWithPasskey());
        } catch {
            setFailed(true);
            setWaiting(false);
        }
    };

    return (
        <PlainLayout title="Anmelden" narrow>
            {failure ? (
                <Alert variant="destructive" announce>
                    {failure}
                </Alert>
            ) : null}
            {school ? (
                <div className="flex flex-col gap-3 border-b border-border pb-5">
                    <a href={school.url} className={buttonClasses({})}>
                        Mit {school.label} anmelden
                    </a>
                    {federated ? (
                        <p className="text-sm text-muted-foreground">
                            Die Anmeldung mit Passwort gilt nur noch für
                            Notfallkonten.
                        </p>
                    ) : null}
                </div>
            ) : null}
            <form
                className="flex flex-col gap-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post('/anmelden', {
                        onError: () => form.reset('password'),
                    });
                }}
            >
                <Field
                    label="E-Mail-Adresse"
                    error={form.errors.email}
                    required
                >
                    <Input
                        type="email"
                        name="email"
                        autoComplete="username"
                        value={form.data.email}
                        onChange={(e) => form.setData('email', e.target.value)}
                    />
                </Field>
                <Field label="Passwort" error={form.errors.password} required>
                    <Input
                        type="password"
                        name="password"
                        autoComplete="current-password"
                        value={form.data.password}
                        onChange={(e) =>
                            form.setData('password', e.target.value)
                        }
                    />
                </Field>
                <Button
                    type="submit"
                    variant={school ? 'outline' : 'default'}
                    loading={form.processing}
                >
                    Weiter
                </Button>
            </form>
            {passkeys && passkeysSupported() ? (
                <div className="flex flex-col gap-3 border-t border-border pt-5">
                    <Button
                        variant="outline"
                        icon={<KeyRound aria-hidden />}
                        loading={waiting}
                        onClick={() => void withPasskey()}
                    >
                        Mit Passkey anmelden
                    </Button>
                    {failed ? (
                        <Alert variant="destructive" announce>
                            Die Anmeldung mit Passkey hat nicht geklappt. Bitte
                            nochmals versuchen oder das Passwort verwenden.
                        </Alert>
                    ) : null}
                </div>
            ) : null}
            <p className="text-sm text-muted-foreground">
                Konto oder Passwort vergessen? Die Administration Ihrer Schule
                setzt den Zugang zurück.
            </p>
        </PlainLayout>
    );
}
