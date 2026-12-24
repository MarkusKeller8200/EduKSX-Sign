import { Link, useForm } from '@inertiajs/react';
import { Button, Field, Input } from '@eduksx/ui';
import { PageBand, PageSection } from '@/components/page-layout';
import AppShell from '@/layouts/app-shell';

export default function Operator({
    fields,
    values,
}: {
    fields: { key: string; label: string; hint: string; max: number }[];
    values: Record<string, string>;
}) {
    const form = useForm(values);

    return (
        <AppShell title="Angaben der Schule">
            <PageBand title="Angaben der Schule">
                Diese Angaben stehen öffentlich im{' '}
                <Link
                    href="/impressum"
                    className="underline underline-offset-4"
                >
                    Impressum
                </Link>{' '}
                und unter{' '}
                <Link
                    href="/datenschutz"
                    className="underline underline-offset-4"
                >
                    Datenschutz
                </Link>
                .
            </PageBand>
            <PageSection title="Betrieb">
                <form
                    className="flex flex-col gap-4 sm:col-span-2"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.put('/admin/angaben', { preserveScroll: true });
                    }}
                >
                    {fields.map((field) => (
                        <Field
                            key={field.key}
                            label={field.label}
                            hint={field.hint || undefined}
                            error={form.errors[field.key]}
                        >
                            <Input
                                value={form.data[field.key]}
                                maxLength={field.max}
                                onChange={(e) =>
                                    form.setData(field.key, e.target.value)
                                }
                            />
                        </Field>
                    ))}
                    <Button
                        type="submit"
                        className="w-fit"
                        loading={form.processing}
                    >
                        Speichern
                    </Button>
                </form>
            </PageSection>
        </AppShell>
    );
}
