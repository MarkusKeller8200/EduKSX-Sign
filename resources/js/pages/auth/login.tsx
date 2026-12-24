import { useForm } from '@inertiajs/react';
import { Alert, Button, Field, Input } from '@eduksx/ui';
import { KeyRound } from '@eduksx/ui/lucide';
import { useState } from 'react';
import PlainLayout from '@/layouts/plain-layout';
import { passkeysSupported, signInWithPasskey } from '@/lib/passkey';

export default function Login({ passkeys }: { passkeys: boolean }) {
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
                <Button type="submit" loading={form.processing}>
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
