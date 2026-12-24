import {
    Badge,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import type { BadgeVariant } from '@eduksx/ui';
import { PageBand, PageSection, TablePanel } from '@/components/page-layout';
import AppShell from '@/layouts/app-shell';

const STATES: Record<string, [string, BadgeVariant]> = {
    off: ['nicht eingerichtet', 'outline'],
    fake: ['Testbetrieb, ohne Rechtswirkung', 'warning'],
    connectors: ['eingerichtet über EduKSX-Connectors', 'success'],
    on: ['eingeschaltet', 'success'],
    ok: ['in Ordnung', 'success'],
    degraded: ['eingeschränkt', 'warning'],
    fail: ['Störung', 'destructive'],
};
const CHECKS: Record<string, string> = {
    database: 'Datenbank',
    migrations: 'Stand der Datenbank',
    queue: 'Warteschlange',
    storage: 'Dateispeicher',
};

function State({ value }: { value: string }) {
    const [label, variant] = STATES[value] ?? [value, 'outline'];

    return <Badge variant={variant}>{label}</Badge>;
}

export default function Overview({
    services,
    health,
    numbers,
    version,
    environment,
}: {
    services: { name: string; state: string }[];
    health: {
        status: string;
        checks: Record<string, { status: string; message?: string | null }>;
    };
    numbers: { label: string; value: number }[];
    version: string;
    environment: string;
}) {
    const rows = [
        ...services.map((s) => ({ ...s, note: '' })),
        ...Object.entries(health.checks).map(([key, check]) => ({
            name: CHECKS[key] ?? key,
            state: check.status,
            note: check.message ?? '',
        })),
    ];

    return (
        <AppShell title="Administration">
            <PageBand
                title="Übersicht"
                badges={<State value={health.status} />}
            >
                Version {version}, Umgebung {environment}
            </PageBand>
            <PageSection title="Dienste" panel={false}>
                <TablePanel>
                    <Table scrollLabel="Dienste">
                        <TableHeader>
                            <TableRow>
                                <TableHead>Dienst</TableHead>
                                <TableHead>Stand</TableHead>
                                <TableHead>Hinweis</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {rows.map((r) => (
                                <TableRow key={r.name}>
                                    <TableCell>{r.name}</TableCell>
                                    <TableCell>
                                        <State value={r.state} />
                                    </TableCell>
                                    <TableCell>{r.note}</TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </TablePanel>
            </PageSection>
            <PageSection title="Zahlen" panel={false}>
                <dl className="grid gap-x-6 gap-y-3 rounded-lg border border-border bg-card p-4 text-sm sm:grid-cols-[max-content_1fr]">
                    {numbers.map((n) => (
                        <div key={n.label} className="contents">
                            <dt className="text-muted-foreground">{n.label}</dt>
                            <dd className="font-medium tabular-nums">
                                {n.value}
                            </dd>
                        </div>
                    ))}
                </dl>
            </PageSection>
        </AppShell>
    );
}
