import { useForm } from '@inertiajs/react';
import { Button, Field, Input } from '@eduksx/ui';

/** Eingabe des Codes aus der Authenticator-App. */
export default function CodeForm({
    action,
    hint,
    submit,
}: {
    action: string;
    hint?: string;
    submit: string;
}) {
    const form = useForm({ code: '' });

    return (
        <form
            className="flex flex-col gap-4"
            onSubmit={(event) => {
                event.preventDefault();
                form.post(action, { onError: () => form.reset() });
            }}
        >
            <Field label="Code" hint={hint} error={form.errors.code} required>
                <Input
                    name="code"
                    autoComplete="one-time-code"
                    inputMode="text"
                    maxLength={20}
                    autoFocus
                    value={form.data.code}
                    onChange={(e) => form.setData('code', e.target.value)}
                />
            </Field>
            <Button type="submit" loading={form.processing}>
                {submit}
            </Button>
        </form>
    );
}
