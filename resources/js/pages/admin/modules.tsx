import { router, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Button,
    Checkbox,
    CodeBlock,
    DeleteButton,
    Dialog,
    Field,
    Input,
    NativeSelect,
} from '@eduksx/ui';
import { Plus } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { PageBand } from '@/components/page-layout';
import AppShell from '@/layouts/app-shell';
import { date } from '@/lib/format';
import type { SharedProps } from '@/types/shared';

type Access = {
    id: string;
    name: string;
    purpose: string;
    is_active: boolean;
    scopes: string[];
    tokens: {
        id: string;
        name: string;
        prefix: string;
        expires_at: string | null;
        last_used_at: string | null;
    }[];
};

export default function Modules({
    accounts,
    scopes,
    plainToken,
    sealsAllowed,
}: {
    accounts: Access[];
    scopes: Record<string, string>;
    plainToken: string | null;
    sealsAllowed: boolean;
}) {
    const { errors } = usePage<SharedProps>().props;
    const [creating, setCreating] = useState(false);
    const [issuing, setIssuing] = useState<Access | null>(null);
    const [days, setDays] = useState('365');

    return (
        <AppShell title="Zugänge für Module">
            <PageBand
                title="Zugänge für Module"
                actions={
                    <Button
                        icon={<Plus aria-hidden />}
                        onClick={() => setCreating(true)}
                    >
                        Zugang anlegen
                    </Button>
                }
            >
                Andere EduKSX-Module holen über einen eigenen Zugang
                Unterschriften ein. Jedes Modul sieht nur seine eigenen
                Prozesse.
            </PageBand>
            {plainToken ? (
                <Alert variant="success" title="Neues Token" announce>
                    <p className="mb-2">
                        Das Token erscheint nur einmal. Bitte direkt in den
                        Einstellungen des Moduls hinterlegen.
                    </p>
                    <CodeBlock code={plainToken} title="Token" />
                </Alert>
            ) : null}
            {errors.action ? (
                <Alert variant="destructive" announce>
                    {errors.action}
                </Alert>
            ) : null}
            {accounts.length === 0 ? (
                <p className="text-sm">Noch kein Modul angebunden.</p>
            ) : null}
            {accounts.map((a) => (
                <section
                    key={a.id}
                    aria-label={`Zugang ${a.name}`}
                    className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4"
                >
                    <div className="flex flex-wrap items-center gap-3">
                        <h2 className="text-lg font-semibold">{a.name}</h2>
                        <Badge variant={a.is_active ? 'success' : 'secondary'}>
                            {a.is_active ? 'aktiv' : 'gesperrt'}
                        </Badge>
                        <span className="ml-auto flex gap-2">
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    router.put(`/admin/module/${a.id}/status`, {
                                        active: !a.is_active,
                                    })
                                }
                            >
                                {a.is_active ? 'Sperren' : 'Entsperren'}
                            </Button>
                            <Button
                                size="sm"
                                disabled={!a.is_active}
                                onClick={() => setIssuing(a)}
                            >
                                Token ausstellen
                            </Button>
                        </span>
                    </div>
                    <p className="text-sm text-muted-foreground">{a.purpose}</p>
                    <ul className="list-disc pl-5 text-sm">
                        {a.scopes.map((s) => (
                            <li key={s}>{scopes[s] ?? s}</li>
                        ))}
                    </ul>
                    {a.tokens.length > 0 ? (
                        <ul className="divide-y divide-border border-t border-border text-sm">
                            {a.tokens.map((t) => (
                                <li
                                    key={t.id}
                                    className="flex flex-wrap items-center gap-x-4 gap-y-1 py-2"
                                >
                                    <span className="flex-1">
                                        {t.name} (
                                        <span className="font-mono">
                                            {t.prefix}…
                                        </span>
                                        ), gültig bis {date(t.expires_at)},
                                        zuletzt verwendet {date(t.last_used_at)}
                                    </span>
                                    <DeleteButton
                                        itemName={t.name}
                                        itemKind="Token"
                                        size="sm"
                                        consequence="Das Modul kann sich damit nicht mehr anmelden."
                                        onDelete={() =>
                                            router.delete(
                                                `/admin/module/${a.id}/tokens/${t.id}`,
                                            )
                                        }
                                    />
                                </li>
                            ))}
                        </ul>
                    ) : null}
                </section>
            ))}
            {creating ? (
                <CreateDialog
                    scopes={scopes}
                    sealsAllowed={sealsAllowed}
                    onClose={() => setCreating(false)}
                />
            ) : null}
            <Dialog
                open={issuing !== null}
                onOpenChange={() => setIssuing(null)}
                title={`Token für «${issuing?.name ?? ''}»`}
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setIssuing(null)}
                        >
                            Abbrechen
                        </Button>
                        <Button
                            onClick={() => {
                                router.post(
                                    `/admin/module/${issuing?.id}/tokens`,
                                    { days: Number(days) },
                                );
                                setIssuing(null);
                            }}
                        >
                            Ausstellen
                        </Button>
                    </>
                }
            >
                <Field label="Gültig für">
                    <NativeSelect
                        value={days}
                        onChange={(e) => setDays(e.target.value)}
                    >
                        <option value="30">30 Tage</option>
                        <option value="90">90 Tage</option>
                        <option value="180">180 Tage</option>
                        <option value="365">1 Jahr</option>
                    </NativeSelect>
                </Field>
            </Dialog>
        </AppShell>
    );
}

function CreateDialog({
    scopes,
    sealsAllowed,
    onClose,
}: {
    scopes: Record<string, string>;
    sealsAllowed: boolean;
    onClose: () => void;
}) {
    const form = useForm<{ name: string; purpose: string; scopes: string[] }>({
        name: '',
        purpose: '',
        scopes: Object.keys(scopes).filter((s) =>
            s.startsWith('sign:signature_processes.'),
        ),
    });

    return (
        <Dialog
            open
            onOpenChange={onClose}
            title="Zugang anlegen"
            footer={
                <>
                    <Button variant="outline" onClick={onClose}>
                        Abbrechen
                    </Button>
                    <Button
                        type="submit"
                        form="module-form"
                        loading={form.processing}
                    >
                        Anlegen
                    </Button>
                </>
            }
        >
            <form
                id="module-form"
                className="flex flex-col gap-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post('/admin/module', { onSuccess: onClose });
                }}
            >
                <Field
                    label="Modulschlüssel"
                    hint="zum Beispiel time, planner oder pacts"
                    error={form.errors.name}
                    required
                >
                    <Input
                        value={form.data.name}
                        maxLength={40}
                        onChange={(e) => form.setData('name', e.target.value)}
                    />
                </Field>
                <Field label="Zweck" error={form.errors.purpose} required>
                    <Input
                        value={form.data.purpose}
                        maxLength={300}
                        onChange={(e) =>
                            form.setData('purpose', e.target.value)
                        }
                    />
                </Field>
                <fieldset className="flex flex-col gap-2">
                    <legend className="mb-1 text-sm font-medium">
                        Berechtigungen
                    </legend>
                    {Object.entries(scopes).map(([key, label]) => (
                        <Checkbox
                            key={key}
                            label={label}
                            hint={
                                key === 'sign:seals.write' && !sealsAllowed
                                    ? 'Wirkt erst, wenn Siegel für Module in den Servereinstellungen erlaubt sind.'
                                    : undefined
                            }
                            checked={form.data.scopes.includes(key)}
                            onChange={(e) =>
                                form.setData(
                                    'scopes',
                                    e.target.checked
                                        ? [...form.data.scopes, key]
                                        : form.data.scopes.filter(
                                              (s) => s !== key,
                                          ),
                                )
                            }
                        />
                    ))}
                    {form.errors.scopes ? (
                        <p role="alert" className="text-sm text-destructive">
                            Bitte mindestens eine Berechtigung wählen.
                        </p>
                    ) : null}
                </fieldset>
            </form>
        </Dialog>
    );
}
