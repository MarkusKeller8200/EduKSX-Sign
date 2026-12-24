import {
    Badge,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { PageSection, TablePanel } from '@/components/page-layout';
import PlainLayout from '@/layouts/plain-layout';

const TAGS: Record<string, string> = {
    folders: 'Ordner',
    documents: 'Dokumente',
    annotations: 'Anmerkungen, Formulare und Word',
    'signature-processes': 'Signaturprozesse',
    'signature-requests': 'Zu unterschreiben',
    seals: 'Siegel und Prüfung',
    sync: 'Abgleich',
    preferences: 'Voreinstellungen',
    modules: 'Andere Module (Dienst-Token)',
};

export default function ApiDocs({
    title,
    operations,
}: {
    title: string;
    operations: {
        method: string;
        path: string;
        summary: string;
        tag: string;
    }[];
}) {
    const tags = [...new Set(operations.map((o) => o.tag))];

    return (
        <PlainLayout title={title}>
            <p className="max-w-3xl">
                Alle Endpunkte im Überblick. Eingaben, Antworten und Fehler
                beschreibt die{' '}
                <a
                    href="/openapi/sign-v1.json"
                    className="underline underline-offset-4"
                >
                    OpenAPI-Datei
                </a>
                .
            </p>
            {tags.map((tag) => (
                <PageSection key={tag} title={TAGS[tag] ?? tag} panel={false}>
                    <TablePanel>
                        <Table scrollLabel={TAGS[tag] ?? tag}>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Aufruf</TableHead>
                                    <TableHead>Zweck</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {operations
                                    .filter((o) => o.tag === tag)
                                    .map((o) => (
                                        <TableRow key={o.method + o.path}>
                                            <TableCell className="font-mono text-xs break-all">
                                                <Badge
                                                    variant="outline"
                                                    className="mr-2"
                                                >
                                                    {o.method}
                                                </Badge>
                                                {o.path}
                                            </TableCell>
                                            <TableCell>{o.summary}</TableCell>
                                        </TableRow>
                                    ))}
                            </TableBody>
                        </Table>
                    </TablePanel>
                </PageSection>
            ))}
        </PlainLayout>
    );
}
