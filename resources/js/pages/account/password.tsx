import { useForm } from '@inertiajs/react';
import { Alert, Button, Field, Input } from '@eduksx/ui';
import PlainLayout from '@/layouts/plain-layout';

export default function Password({ first }: { first: boolean }) {
    const form = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });
    const field = (
        name: keyof typeof form.data,
        label: string,
        autoComplete: string,
        hint?: string,
    ) => (
        <Field label={label} hint={hint} error={form.errors[name]} required>
            <Input
                type="password"
                name={name}
                autoComplete={autoComplete}
                value={form.data[name]}
                onChange={(e) => form.setData(name, e.target.value)}
            />
        </Field>
    );

    return (
        <PlainLayout title="Eigenes Passwort wählen" narrow>
            {first ? (
                <Alert variant="info">
                    Sie sind mit einem Startpasswort angemeldet. Bitte wählen
                    Sie zuerst ein eigenes.
                </Alert>
            ) : null}
            <form
                className="flex flex-col gap-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.put('/konto/passwort', {
                        onError: () => form.reset(),
                    });
                }}
            >
                {field(
                    'current_password',
                    first ? 'Startpasswort' : 'Bisheriges Passwort',
                    'current-password',
                )}
                {field(
                    'password',
                    'Neues Passwort',
                    'new-password',
                    'Am besten mehrere Wörter, die nur Sie kennen.',
                )}
                {field(
                    'password_confirmation',
                    'Neues Passwort wiederholen',
                    'new-password',
                )}
                <Button type="submit" loading={form.processing}>
                    Speichern
                </Button>
            </form>
        </PlainLayout>
    );
}
