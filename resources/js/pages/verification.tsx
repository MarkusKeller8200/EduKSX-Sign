import { Alert, Badge, Button, FileDrop } from '@eduksx/ui';
import { useState } from 'react';
import { PageBand, PageSection } from '@/components/page-layout';
import { useAction } from '@/hooks/use-action';
import AppShell from '@/layouts/app-shell';
import { api } from '@/lib/api';
import { dateTime } from '@/lib/format';

type Report = {
    sha256: string;
    verdict: 'none' | 'changed' | 'extended' | 'intact';
    signatures: {
        index: number;
        intact: boolean;
        covers_whole_document: boolean;
        signer: string | null;
        issuer: string | null;
        claimed_at: string | null;
    }[];
    known_result: {
        kind: 'signed' | 'sealed' | 'own_document';
        number: string | null;
        at: string | null;
        is_test: boolean;
    } | null;
};

const VERDICTS = {
    none: {
        variant: 'info',
        text: 'Das PDF enthält keine digitale Unterschrift und kein Siegel.',
    },
    changed: {
        variant: 'destructive',
        text: 'Das PDF wurde nach der Unterschrift verändert oder die Unterschrift ist beschädigt.',
    },
    extended: {
        variant: 'warning',
        text: 'Der unterschriebene Teil ist unverändert, danach kam aber noch etwas dazu.',
    },
    intact: {
        variant: 'success',
        text: 'Seit der letzten Unterschrift wurde nichts verändert.',
    },
} as const;

export default function Verification() {
    const [files, setFiles] = useState<File[]>([]);
    const [report, setReport] = useState<Report | null>(null);
    const { busy, run } = useAction();

    return (
        <AppShell title="PDF prüfen">
            <PageBand title="PDF prüfen">
                Zeigt, ob ein PDF seit der Unterschrift unverändert ist und ob
                es aus EduKSX-Sign stammt. Die Datei wird nicht gespeichert.
            </PageBand>
            <div className="flex flex-col gap-4">
                <FileDrop
                    files={files}
                    accept=".pdf,application/pdf"
                    typeLabel="PDF"
                    onFilesChange={(next) => {
                        setFiles(next.slice(-1));
                        setReport(null);
                    }}
                />
                <Button
                    className="w-fit"
                    disabled={files.length === 0}
                    loading={busy}
                    onClick={() =>
                        void run(
                            async () => {
                                const form = new FormData();
                                form.append('file', files[0]);
                                setReport(
                                    await api<Report>(
                                        'POST',
                                        '/org/seals/verification',
                                        form,
                                    ),
                                );
                            },
                            undefined,
                            false,
                        )
                    }
                >
                    Prüfen
                </Button>
            </div>
            {report ? (
                <PageSection title="Ergebnis" panel={false}>
                    <Alert variant={VERDICTS[report.verdict].variant} announce>
                        {VERDICTS[report.verdict].text}
                    </Alert>
                    {report.known_result ? (
                        <Alert
                            variant={
                                report.known_result.is_test
                                    ? 'warning'
                                    : 'success'
                            }
                        >
                            {report.known_result.kind === 'own_document'
                                ? 'Genau diese Datei liegt in Ihrer Ablage.'
                                : `Genau diese Datei wurde mit EduKSX-Sign ${report.known_result.kind === 'signed' ? 'unterschrieben' : 'versiegelt'}${report.known_result.number ? ` (${report.known_result.number})` : ''}${report.known_result.at ? `, am ${dateTime(report.known_result.at)}` : ''}.`}
                            {report.known_result.is_test
                                ? ' Das war im Testbetrieb, ohne Rechtswirkung.'
                                : ''}
                        </Alert>
                    ) : null}
                    {report.signatures.length > 0 ? (
                        <ul className="divide-y divide-border rounded-lg border border-border bg-card">
                            {report.signatures.map((s) => (
                                <li
                                    key={s.index}
                                    className="flex flex-wrap items-center justify-between gap-2 p-4 text-sm"
                                >
                                    <span>
                                        <span className="block font-medium">
                                            {s.signer ?? 'Name unbekannt'}
                                        </span>
                                        <span className="block text-muted-foreground">
                                            Zertifikat von{' '}
                                            {s.issuer ?? 'unbekannt'},{' '}
                                            {dateTime(s.claimed_at)}
                                        </span>
                                    </span>
                                    <Badge
                                        variant={
                                            s.intact ? 'success' : 'destructive'
                                        }
                                    >
                                        {s.intact ? 'unverändert' : 'verändert'}
                                    </Badge>
                                </li>
                            ))}
                        </ul>
                    ) : null}
                    <p className="text-sm text-muted-foreground">
                        Ob ein Zertifikat gültig ist und von einem anerkannten
                        Anbieter stammt, prüft EduKSX-Sign nicht. Das macht der{' '}
                        <a
                            href="https://www.validator.ch/"
                            rel="noreferrer"
                            className="underline underline-offset-4"
                        >
                            Validator des Bundes
                        </a>
                        . Prüfsumme (SHA-256):{' '}
                        <span className="font-mono text-xs break-all">
                            {report.sha256}
                        </span>
                    </p>
                </PageSection>
            ) : null}
        </AppShell>
    );
}
