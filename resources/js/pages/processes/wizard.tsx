import { router } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    Checkbox,
    Field,
    IconButton,
    Input,
    NativeSelect,
    Textarea,
    useToast,
    Wizard,
} from '@eduksx/ui';
import { ArrowDown, ArrowUp, Trash2, Wand2 } from '@eduksx/ui/lucide';
import { useState } from 'react';
import PageBox, { PlaceLayer } from '@/components/page-box';
import { PageBand } from '@/components/page-layout';
import PdfView from '@/components/pdf-view';
import PersonSearch from '@/components/person-search';
import type { Person } from '@/components/person-search';
import { useAction } from '@/hooks/use-action';
import AppShell from '@/layouts/app-shell';
import { api, messageOf } from '@/lib/api';
import { date, today } from '@/lib/format';
import type { ProcessField, SignatureProcess } from '@/types/shared';

type Role = 'signer' | 'approver';
type Entry = Person & { participant_role: Role };
type Options = Record<string, string>;

const COLORS = [
    'border-sky-600 bg-sky-100/80',
    'border-emerald-600 bg-emerald-100/80',
    'border-violet-600 bg-violet-100/80',
    'border-rose-600 bg-rose-100/80',
    'border-amber-600 bg-amber-100/80',
    'border-teal-600 bg-teal-100/80',
];

/** Unterschriften einholen in vier Schritten. Jeder Schritt speichert den Entwurf. */
export default function ProcessWizard({
    process: initial,
    me,
    levels,
    signatureAvailable,
    options,
    canSeal,
}: {
    process: SignatureProcess;
    me: Person;
    levels: string[];
    signatureAvailable: boolean;
    options: {
        levels: Options;
        jurisdictions: Options;
        orders: Options;
        roles: Options;
    };
    canSeal: boolean;
}) {
    const [process, setProcess] = useState(initial);
    const [people, setPeople] = useState<Entry[]>(initial.participants);
    const [fields, setFields] = useState<ProcessField[]>(initial.fields ?? []);
    const [values, setValues] = useState({
        title: initial.title,
        message: initial.message ?? '',
        due_on: initial.due_on ?? '',
        reminder_days: initial.reminder_days
            ? String(initial.reminder_days)
            : '',
        signing_order: initial.signing_order,
        signature_level: initial.signature_level,
        jurisdiction: initial.jurisdiction,
        seal_after: initial.seal_after,
    });
    const [step, setStep] = useState(0);
    const [placing, setPlacing] = useState<number | null>(null);
    const [selected, setSelected] = useState<number | null>(null);
    const [deleting, setDeleting] = useState(false);
    const { toast } = useToast();
    const { busy, run } = useAction();
    const signers = people
        .map((p, index) => ({ ...p, position: index + 1 }))
        .filter((p) => p.participant_role === 'signer');
    const set = <K extends keyof typeof values>(
        key: K,
        value: (typeof values)[K],
    ): void => setValues((v) => ({ ...v, [key]: value }));

    const save = async (): Promise<SignatureProcess> => {
        const saved = await api<SignatureProcess>(
            'PATCH',
            `/org/signature-processes/${process.id}`,
            {
                ...values,
                message: values.message || null,
                due_on: values.due_on || null,
                reminder_days: values.reminder_days
                    ? Number(values.reminder_days)
                    : null,
                participants: people.map((p) => ({
                    user_id: p.user_id,
                    email: p.email,
                    display_name: p.display_name,
                    participant_role: p.participant_role,
                })),
                fields,
            },
            process,
        );
        setProcess(saved);

        return saved;
    };
    const goTo = (next: number): void => {
        setPlacing(null);
        void save()
            .then((saved) => {
                // Beim ersten Besuch die Platzhalter im Dokument übernehmen
                if (next === 2 && fields.length === 0) {
                    return api<SignatureProcess>(
                        'POST',
                        `/org/signature-processes/${process.id}/placeholders`,
                    );
                }

                return saved;
            })
            .then((saved) => {
                setProcess(saved);
                setFields(saved.fields ?? []);
                setStep(next);
            })
            .catch((error: unknown) =>
                toast({ title: messageOf(error), variant: 'destructive' }),
            );
    };
    const changePeople = (next: Entry[]): void => {
        // Felder folgen ihrer Person, auch wenn sich die Reihenfolge ändert
        setFields(
            fields.flatMap((field) => {
                const owner = people[field.participant - 1];
                const position = next.findIndex(
                    (p) => p.user_id === owner?.user_id,
                );

                return position >= 0 &&
                    next[position].participant_role === 'signer'
                    ? [{ ...field, participant: position + 1 }]
                    : [];
            }),
        );
        setPeople(next);
    };
    const move = (index: number, by: number): void => {
        const next = [...people];
        [next[index], next[index + by]] = [next[index + by], next[index]];
        changePeople(next);
    };
    const place = (page: number, x: number, y: number): void => {
        if (placing === null) {
            return;
        }
        setFields([
            ...fields,
            {
                participant: placing,
                page_index: page,
                x_percent: Math.max(0, Math.min(x - 15, 70)),
                y_percent: Math.max(0, Math.min(y - 3.25, 93.5)),
                width_percent: 30,
                height_percent: 6.5,
                placeholder: null,
            },
        ]);
        setSelected(fields.length);
        setPlacing(null);
    };
    const missing = signers.filter(
        (s) => !fields.some((f) => f.participant === s.position),
    );

    return (
        <AppShell title="Unterschriften einholen">
            <PageBand
                title="Unterschriften einholen"
                back={{ href: '/prozesse', label: 'Signaturprozesse' }}
                actions={
                    <Button variant="outline" onClick={() => setDeleting(true)}>
                        Entwurf löschen
                    </Button>
                }
            >
                {process.source_name}. Der Entwurf wird bei jedem Schritt
                gespeichert.
            </PageBand>
            {!signatureAvailable ? (
                <Alert variant="warning">
                    Der Signaturdienst ist noch nicht eingerichtet. Sie können
                    den Prozess vorbereiten, aber nicht senden.
                </Alert>
            ) : null}
            <Wizard
                label="Unterschriften einholen"
                step={step}
                onStepChange={goTo}
                finishLabel="Zur Unterschrift senden"
                onFinish={() =>
                    run(
                        async () => {
                            const saved = await save();
                            await api(
                                'POST',
                                `/org/signature-processes/${process.id}/sending`,
                                undefined,
                                saved,
                            );
                            router.visit(`/prozesse/${process.id}`);
                        },
                        'Gesendet. Die Beteiligten erhalten eine E-Mail.',
                        false,
                    )
                }
                steps={[
                    {
                        id: 'angaben',
                        title: 'Angaben',
                        validate: () =>
                            values.title.trim() === ''
                                ? 'Bitte einen Titel eingeben.'
                                : null,
                        content: (
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field
                                    label="Titel"
                                    required
                                    className="sm:col-span-2"
                                    hint="So erscheint die Anfrage bei den Beteiligten."
                                >
                                    <Input
                                        value={values.title}
                                        maxLength={200}
                                        onChange={(e) =>
                                            set('title', e.target.value)
                                        }
                                    />
                                </Field>
                                <Field
                                    label="Nachricht"
                                    className="sm:col-span-2"
                                >
                                    <Textarea
                                        rows={3}
                                        value={values.message}
                                        maxLength={2000}
                                        onChange={(e) =>
                                            set('message', e.target.value)
                                        }
                                    />
                                </Field>
                                <Field label="Frist">
                                    <Input
                                        type="date"
                                        min={today()}
                                        value={values.due_on}
                                        onChange={(e) =>
                                            set('due_on', e.target.value)
                                        }
                                    />
                                </Field>
                                <Field
                                    label="Erinnern"
                                    hint="an alle, die noch nicht unterschrieben haben"
                                >
                                    <NativeSelect
                                        value={values.reminder_days}
                                        onChange={(e) =>
                                            set('reminder_days', e.target.value)
                                        }
                                    >
                                        <option value="">
                                            nur am Tag vor der Frist
                                        </option>
                                        {[2, 3, 5, 7, 14].map((d) => (
                                            <option key={d} value={d}>
                                                alle {d} Tage
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </Field>
                                <Field
                                    label="Stufe der Unterschrift"
                                    hint="Welche Stufe ein Dokument braucht, legt die Schulleitung oder der Rechtsdienst fest."
                                >
                                    <NativeSelect
                                        value={values.signature_level}
                                        onChange={(e) =>
                                            set(
                                                'signature_level',
                                                e.target.value,
                                            )
                                        }
                                    >
                                        {Object.entries(options.levels).map(
                                            ([key, label]) => (
                                                <option
                                                    key={key}
                                                    value={key}
                                                    disabled={
                                                        levels.length > 0 &&
                                                        !levels.includes(key)
                                                    }
                                                >
                                                    {label}
                                                </option>
                                            ),
                                        )}
                                    </NativeSelect>
                                </Field>
                                <Field label="Rechtsraum">
                                    <NativeSelect
                                        value={values.jurisdiction}
                                        onChange={(e) =>
                                            set('jurisdiction', e.target.value)
                                        }
                                    >
                                        {Object.entries(
                                            options.jurisdictions,
                                        ).map(([key, label]) => (
                                            <option key={key} value={key}>
                                                {label}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </Field>
                                {canSeal ? (
                                    <Checkbox
                                        className="sm:col-span-2"
                                        label="Nach der letzten Unterschrift mit dem Siegel der Schule versehen"
                                        checked={values.seal_after}
                                        onChange={(e) =>
                                            set('seal_after', e.target.checked)
                                        }
                                    />
                                ) : null}
                            </div>
                        ),
                    },
                    {
                        id: 'personen',
                        title: 'Personen',
                        validate: () =>
                            signers.length === 0
                                ? 'Bitte mindestens eine Person zum Unterschreiben wählen.'
                                : null,
                        content: (
                            <div className="flex flex-col gap-5">
                                <Field label="Reihenfolge">
                                    <NativeSelect
                                        value={values.signing_order}
                                        onChange={(e) =>
                                            set('signing_order', e.target.value)
                                        }
                                    >
                                        {Object.entries(options.orders).map(
                                            ([key, label]) => (
                                                <option key={key} value={key}>
                                                    {label}
                                                </option>
                                            ),
                                        )}
                                    </NativeSelect>
                                </Field>
                                <ol className="flex flex-col gap-2">
                                    {people.map((p, index) => (
                                        <li
                                            key={p.user_id ?? p.email}
                                            className="flex flex-wrap items-center gap-3 rounded-md border border-border p-3"
                                        >
                                            <span className="text-sm text-muted-foreground tabular-nums">
                                                {index + 1}.
                                            </span>
                                            <span className="min-w-40 flex-1 text-sm">
                                                <span className="block font-medium wrap-anywhere">
                                                    {p.display_name}
                                                </span>
                                                <span className="block wrap-anywhere text-muted-foreground">
                                                    {p.email}
                                                </span>
                                            </span>
                                            <NativeSelect
                                                className="w-44"
                                                aria-label={`Aufgabe von ${p.display_name}`}
                                                value={p.participant_role}
                                                onChange={(e) =>
                                                    changePeople(
                                                        people.map((x, i) =>
                                                            i === index
                                                                ? {
                                                                      ...x,
                                                                      participant_role:
                                                                          e
                                                                              .target
                                                                              .value as Role,
                                                                  }
                                                                : x,
                                                        ),
                                                    )
                                                }
                                            >
                                                {Object.entries(
                                                    options.roles,
                                                ).map(([key, label]) => (
                                                    <option
                                                        key={key}
                                                        value={key}
                                                    >
                                                        {label}
                                                    </option>
                                                ))}
                                            </NativeSelect>
                                            <span className="flex">
                                                <IconButton
                                                    label={`${p.display_name} nach oben`}
                                                    icon={
                                                        <ArrowUp aria-hidden />
                                                    }
                                                    variant="ghost"
                                                    disabled={index === 0}
                                                    onClick={() =>
                                                        move(index, -1)
                                                    }
                                                />
                                                <IconButton
                                                    label={`${p.display_name} nach unten`}
                                                    icon={
                                                        <ArrowDown
                                                            aria-hidden
                                                        />
                                                    }
                                                    variant="ghost"
                                                    disabled={
                                                        index ===
                                                        people.length - 1
                                                    }
                                                    onClick={() =>
                                                        move(index, 1)
                                                    }
                                                />
                                                <IconButton
                                                    label={`${p.display_name} entfernen`}
                                                    icon={
                                                        <Trash2 aria-hidden />
                                                    }
                                                    variant="ghost"
                                                    onClick={() =>
                                                        changePeople(
                                                            people.filter(
                                                                (_, i) =>
                                                                    i !== index,
                                                            ),
                                                        )
                                                    }
                                                />
                                            </span>
                                        </li>
                                    ))}
                                </ol>
                                {!people.some(
                                    (p) => p.user_id === me.user_id,
                                ) ? (
                                    <Button
                                        variant="outline"
                                        className="w-fit"
                                        onClick={() =>
                                            changePeople([
                                                ...people,
                                                {
                                                    ...me,
                                                    participant_role: 'signer',
                                                },
                                            ])
                                        }
                                    >
                                        Mich selbst hinzufügen
                                    </Button>
                                ) : null}
                                <PersonSearch
                                    exclude={people.map((p) => p.user_id ?? '')}
                                    onAdd={(person) =>
                                        changePeople([
                                            ...people,
                                            {
                                                ...person,
                                                participant_role: 'signer',
                                            },
                                        ])
                                    }
                                />
                            </div>
                        ),
                    },
                    {
                        id: 'felder',
                        title: 'Felder',
                        validate: () =>
                            missing.length > 0
                                ? `Es fehlt noch ein Feld für ${missing.map((s) => s.display_name).join(', ')}.`
                                : null,
                        content: (
                            <div className="flex flex-col gap-4">
                                <p className="text-sm text-muted-foreground">
                                    Eine Person wählen und auf die Stelle
                                    klicken, wo unterschrieben wird. Felder
                                    lassen sich danach verschieben. Platzhalter
                                    wie #sign#1# im Dokument werden erkannt; die
                                    Nummer ist die Reihenfolge der
                                    Unterschreibenden.
                                </p>
                                <PdfView
                                    url={`/api/v1/org/signature-processes/${process.id}/work`}
                                    label="Unterschriftsfelder setzen"
                                    toolbar={
                                        <>
                                            {signers.map((s, index) => (
                                                <Button
                                                    key={s.position}
                                                    size="sm"
                                                    variant={
                                                        placing === s.position
                                                            ? 'default'
                                                            : 'outline'
                                                    }
                                                    aria-pressed={
                                                        placing === s.position
                                                    }
                                                    onClick={() =>
                                                        setPlacing(
                                                            placing ===
                                                                s.position
                                                                ? null
                                                                : s.position,
                                                        )
                                                    }
                                                >
                                                    <span
                                                        aria-hidden
                                                        className={`size-3 rounded-full border-2 ${COLORS[index % COLORS.length]}`}
                                                    />
                                                    Feld für {s.display_name}
                                                </Button>
                                            ))}
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                loading={busy}
                                                icon={<Wand2 aria-hidden />}
                                                onClick={() =>
                                                    void run(
                                                        async () => {
                                                            await save();
                                                            const found =
                                                                await api<
                                                                    SignatureProcess & {
                                                                        placed: number;
                                                                    }
                                                                >(
                                                                    'POST',
                                                                    `/org/signature-processes/${process.id}/placeholders`,
                                                                );
                                                            setProcess(found);
                                                            setFields(
                                                                found.fields ??
                                                                    [],
                                                            );
                                                            toast({
                                                                title:
                                                                    found.placed >
                                                                    0
                                                                        ? `${found.placed} Platzhalter gefunden.`
                                                                        : 'Keine Platzhalter im Dokument gefunden.',
                                                            });
                                                        },
                                                        undefined,
                                                        false,
                                                    )
                                                }
                                            >
                                                Platzhalter suchen
                                            </Button>
                                        </>
                                    }
                                    overlay={(page) => (
                                        <>
                                            {fields.map((f, index) => {
                                                if (f.page_index !== page) {
                                                    return null;
                                                }
                                                const owner =
                                                    people[f.participant - 1];
                                                const color = signers.findIndex(
                                                    (s) =>
                                                        s.position ===
                                                        f.participant,
                                                );

                                                return (
                                                    <PageBox
                                                        key={index}
                                                        box={f}
                                                        label={`Feld für ${owner?.display_name ?? ''}`}
                                                        selected={
                                                            selected === index
                                                        }
                                                        className={
                                                            COLORS[
                                                                Math.max(
                                                                    0,
                                                                    color,
                                                                ) %
                                                                    COLORS.length
                                                            ]
                                                        }
                                                        onSelect={() =>
                                                            setSelected(index)
                                                        }
                                                        onChange={(box) =>
                                                            setFields((all) =>
                                                                all.map(
                                                                    (x, i) =>
                                                                        i ===
                                                                        index
                                                                            ? {
                                                                                  ...x,
                                                                                  ...box,
                                                                              }
                                                                            : x,
                                                                ),
                                                            )
                                                        }
                                                        onRemove={() =>
                                                            setFields((all) =>
                                                                all.filter(
                                                                    (_, i) =>
                                                                        i !==
                                                                        index,
                                                                ),
                                                            )
                                                        }
                                                    >
                                                        <span className="w-full truncate px-1 text-center text-xs font-medium">
                                                            {
                                                                owner?.display_name
                                                            }
                                                        </span>
                                                    </PageBox>
                                                );
                                            })}
                                            {placing !== null ? (
                                                <PlaceLayer
                                                    label={`Feld auf Seite ${page + 1} einfügen`}
                                                    onPlace={(x, y) =>
                                                        place(page, x, y)
                                                    }
                                                />
                                            ) : null}
                                        </>
                                    )}
                                />
                            </div>
                        ),
                    },
                    {
                        id: 'senden',
                        title: 'Senden',
                        content: (
                            <div className="flex flex-col gap-4 text-sm">
                                <dl className="grid gap-x-6 gap-y-3 sm:grid-cols-[max-content_1fr]">
                                    <dt className="text-muted-foreground">
                                        Titel
                                    </dt>
                                    <dd className="wrap-anywhere">
                                        {values.title}
                                    </dd>
                                    <dt className="text-muted-foreground">
                                        Beteiligte
                                    </dt>
                                    <dd>
                                        <ol className="flex flex-col gap-1">
                                            {people.map((p, index) => (
                                                <li key={index}>
                                                    {index + 1}.{' '}
                                                    {p.display_name}{' '}
                                                    <Badge variant="outline">
                                                        {
                                                            options.roles[
                                                                p
                                                                    .participant_role
                                                            ]
                                                        }
                                                    </Badge>
                                                </li>
                                            ))}
                                        </ol>
                                    </dd>
                                    <dt className="text-muted-foreground">
                                        Reihenfolge
                                    </dt>
                                    <dd>
                                        {options.orders[values.signing_order]}
                                    </dd>
                                    <dt className="text-muted-foreground">
                                        Stufe
                                    </dt>
                                    <dd>
                                        {options.levels[values.signature_level]}
                                        ,{' '}
                                        {
                                            options.jurisdictions[
                                                values.jurisdiction
                                            ]
                                        }
                                    </dd>
                                    <dt className="text-muted-foreground">
                                        Frist
                                    </dt>
                                    <dd>{date(values.due_on || null)}</dd>
                                </dl>
                                <Alert variant="info">
                                    Mit dem Senden wird das Dokument gesperrt.
                                    Nach der letzten Unterschrift liegt das
                                    Ergebnis im gleichen Ordner.
                                </Alert>
                            </div>
                        ),
                    },
                ]}
            />
            <AlertDialog
                open={deleting}
                onOpenChange={setDeleting}
                title="Entwurf löschen?"
                description="Das Dokument in Ihrer Ablage bleibt erhalten."
                confirmLabel="Entwurf löschen"
                onConfirm={async () => {
                    await run(
                        async () => {
                            await api(
                                'DELETE',
                                `/org/signature-processes/${process.id}`,
                                undefined,
                                process,
                            );
                            router.visit('/prozesse');
                        },
                        'Entwurf gelöscht.',
                        false,
                    );
                    setDeleting(false);
                }}
            />
        </AppShell>
    );
}
