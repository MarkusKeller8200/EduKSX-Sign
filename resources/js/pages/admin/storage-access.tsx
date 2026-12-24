import { Link, useForm } from '@inertiajs/react';
import { Button, Field, NativeSelect, Textarea } from '@eduksx/ui';
import { PageBand, PageSection } from '@/components/page-layout';
import AppShell from '@/layouts/app-shell';
import { dateTime } from '@/lib/format';

export default function StorageAccess({
    people,
    grants,
    hours,
}: {
    people: { id: string; name: string; email: string; is_active: boolean }[];
    grants: {
        id: string;
        owner_name: string;
        grantee_name: string;
        reason: string;
        created_at: string;
        ends_at: string;
        is_open: boolean;
    }[];
    hours: number;
}) {
    const form = useForm({ owner_id: '', reason: '' });

    return (
        <AppShell title="Zugriff auf eine Ablage">
            <PageBand title="Zugriff auf eine Ablage">
                Für Ausnahmen, zum Beispiel nach einem Austritt. Der Zugriff ist
                nur lesend, endet nach {hours} Stunden, steht im
                Sicherheitsprotokoll und ist für die Person sichtbar.
            </PageBand>
            <PageSection title="Ablage öffnen">
                <form
                    className="flex flex-col gap-4 sm:col-span-2"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post('/admin/ablage-zugriff');
                    }}
                >
                    <Field label="Person" error={form.errors.owner_id} required>
                        <NativeSelect
                            value={form.data.owner_id}
                            onChange={(e) =>
                                form.setData('owner_id', e.target.value)
                            }
                        >
                            <option value="">Bitte wählen</option>
                            {people.map((p) => (
                                <option key={p.id} value={p.id}>
                                    {p.name}, {p.email}
                                    {p.is_active ? '' : ' (gesperrt)'}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field
                        label="Begründung"
                        hint="Anlass und Auftrag, mindestens zehn Zeichen. Keine Einzelheiten über die Person."
                        error={form.errors.reason}
                        required
                    >
                        <Textarea
                            value={form.data.reason}
                            maxLength={500}
                            onChange={(e) =>
                                form.setData('reason', e.target.value)
                            }
                        />
                    </Field>
                    <Button
                        type="submit"
                        className="w-fit"
                        loading={form.processing}
                    >
                        Ablage öffnen
                    </Button>
                </form>
            </PageSection>
            <PageSection title="Bisherige Zugriffe" panel={false}>
                {grants.length === 0 ? (
                    <p className="text-sm">Noch keine.</p>
                ) : (
                    <ul className="divide-y divide-border rounded-lg border border-border bg-card text-sm">
                        {grants.map((g) => (
                            <li
                                key={g.id}
                                className="flex flex-wrap items-center gap-3 p-4"
                            >
                                <span className="min-w-60 flex-1">
                                    <span className="font-medium">
                                        {g.grantee_name} bei {g.owner_name}
                                    </span>
                                    , {dateTime(g.created_at)} bis{' '}
                                    {dateTime(g.ends_at)}
                                    <span className="block wrap-anywhere text-muted-foreground">
                                        {g.reason}
                                    </span>
                                </span>
                                {g.is_open ? (
                                    <Link
                                        href={`/admin/ablage-zugriff/${g.id}`}
                                        className="underline underline-offset-4"
                                    >
                                        Öffnen
                                    </Link>
                                ) : null}
                            </li>
                        ))}
                    </ul>
                )}
            </PageSection>
        </AppShell>
    );
}
