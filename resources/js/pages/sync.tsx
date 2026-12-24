import {
    Alert,
    Badge,
    Button,
    Checkbox,
    Field,
    Input,
    NativeSelect,
} from '@eduksx/ui';
import { RefreshCw } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { PageBand, PageSection } from '@/components/page-layout';
import { useAction } from '@/hooks/use-action';
import AppShell from '@/layouts/app-shell';
import { api } from '@/lib/api';
import { dateTime } from '@/lib/format';
import type { SignDocument } from '@/types/shared';

type Settings = {
    is_active: boolean;
    target_path: string;
    direction: string;
    interval_minutes: number;
    conflict_rule: string;
    last_synced_at: string | null;
    is_available: boolean;
    events: { occurred_at: string; text: string }[];
};

export default function Sync({
    sync,
    conflicts,
    options,
}: {
    sync: Settings;
    conflicts: SignDocument[];
    options: {
        directions: Record<string, string>;
        rules: Record<string, string>;
    };
}) {
    const [values, setValues] = useState({
        is_active: sync.is_active,
        target_path: sync.target_path,
        direction: sync.direction,
        interval_minutes: sync.interval_minutes,
        conflict_rule: sync.conflict_rule,
    });
    const { busy, run } = useAction();

    return (
        <AppShell title="Abgleich mit OneDrive">
            <PageBand
                title="Abgleich mit OneDrive"
                badges={
                    <Badge variant={sync.is_active ? 'success' : 'outline'}>
                        {sync.is_active ? 'eingeschaltet' : 'ausgeschaltet'}
                    </Badge>
                }
                actions={
                    sync.is_active && sync.is_available ? (
                        <Button
                            icon={<RefreshCw aria-hidden />}
                            loading={busy}
                            onClick={() =>
                                void run(
                                    () => api('POST', '/me/sync/run'),
                                    'Abgeglichen.',
                                )
                            }
                        >
                            Jetzt abgleichen
                        </Button>
                    ) : null
                }
            >
                Hält Ihre Ablage und einen Ordner in OneDrive auf dem gleichen
                Stand. Zuletzt abgeglichen: {dateTime(sync.last_synced_at)}.
            </PageBand>
            {!sync.is_available ? (
                <Alert variant="info">
                    Der Abgleich ist noch nicht verfügbar: Die Verbindung zu
                    OneDrive über EduKSX-Connectors ist noch nicht eingerichtet.
                </Alert>
            ) : null}
            {conflicts.length > 0 ? (
                <PageSection
                    title="Konflikte"
                    description="Diese Dokumente wurden an beiden Orten geändert. Welche Fassung soll gelten?"
                    panel={false}
                >
                    <ul className="divide-y divide-border rounded-lg border border-border bg-card">
                        {conflicts.map((d) => (
                            <li
                                key={d.id}
                                className="flex flex-wrap items-center gap-3 p-4"
                            >
                                <span className="min-w-40 flex-1 font-medium wrap-anywhere">
                                    {d.name}
                                </span>
                                {(
                                    [
                                        ['local', 'Fassung aus Sign'],
                                        ['cloud', 'Fassung aus OneDrive'],
                                        ['both', 'Beide behalten'],
                                    ] as const
                                ).map(([keep, label]) => (
                                    <Button
                                        key={keep}
                                        size="sm"
                                        variant="outline"
                                        disabled={busy}
                                        aria-label={`${d.name}: ${label}`}
                                        onClick={() =>
                                            void run(
                                                () =>
                                                    api(
                                                        'POST',
                                                        `/me/sync/conflicts/${d.id}/resolution`,
                                                        { keep },
                                                    ),
                                                'Konflikt gelöst.',
                                            )
                                        }
                                    >
                                        {label}
                                    </Button>
                                ))}
                            </li>
                        ))}
                    </ul>
                </PageSection>
            ) : null}
            <PageSection title="Einstellungen">
                <Checkbox
                    className="sm:col-span-2"
                    label="Ablage mit OneDrive abgleichen"
                    disabled={!sync.is_available}
                    checked={values.is_active}
                    onChange={(e) =>
                        setValues({ ...values, is_active: e.target.checked })
                    }
                />
                <Field label="Ordner in OneDrive" required>
                    <Input
                        value={values.target_path}
                        maxLength={400}
                        onChange={(e) =>
                            setValues({
                                ...values,
                                target_path: e.target.value,
                            })
                        }
                    />
                </Field>
                <Field label="Richtung">
                    <NativeSelect
                        value={values.direction}
                        onChange={(e) =>
                            setValues({ ...values, direction: e.target.value })
                        }
                    >
                        {Object.entries(options.directions).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field label="Wie oft">
                    <NativeSelect
                        value={values.interval_minutes}
                        onChange={(e) =>
                            setValues({
                                ...values,
                                interval_minutes: Number(e.target.value),
                            })
                        }
                    >
                        {[15, 30, 60, 240, 1440].map((m) => (
                            <option key={m} value={m}>
                                {m < 60
                                    ? `alle ${m} Minuten`
                                    : m === 60
                                      ? 'jede Stunde'
                                      : m === 1440
                                        ? 'einmal am Tag'
                                        : `alle ${m / 60} Stunden`}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field label="Bei Änderungen an beiden Orten">
                    <NativeSelect
                        value={values.conflict_rule}
                        onChange={(e) =>
                            setValues({
                                ...values,
                                conflict_rule: e.target.value,
                            })
                        }
                    >
                        {Object.entries(options.rules).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <div className="sm:col-span-2">
                    <Button
                        loading={busy}
                        disabled={!sync.is_available}
                        onClick={() =>
                            void run(
                                () => api('PUT', '/me/sync', values),
                                'Gespeichert.',
                            )
                        }
                    >
                        Speichern
                    </Button>
                </div>
            </PageSection>
            {sync.events.length > 0 ? (
                <PageSection title="Verlauf">
                    <ul className="flex flex-col gap-2 text-sm sm:col-span-2">
                        {sync.events.map((e, index) => (
                            <li key={index} className="flex flex-wrap gap-x-4">
                                <span className="w-40 text-muted-foreground">
                                    {dateTime(e.occurred_at)}
                                </span>
                                <span className="wrap-anywhere">{e.text}</span>
                            </li>
                        ))}
                    </ul>
                </PageSection>
            ) : null}
        </AppShell>
    );
}
