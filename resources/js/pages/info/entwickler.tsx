import { Link } from '@inertiajs/react';
import { CodeBlock } from '@eduksx/ui';
import Prose from '@/components/prose';
import PlainLayout from '@/layouts/plain-layout';

const EXAMPLE = `curl -X POST https://sign.schule.example/api/v1/org/signature-processes/module-requests \\
  -H "Authorization: Bearer $SIGN_TOKEN" \\
  -H "Idempotency-Key: vereinbarung-2027-0815" \\
  -H "Content-Type: application/json" \\
  -d '{
    "title": "Vereinbarung 2027",
    "file_name": "Vereinbarung.pdf",
    "file_base64": "JVBERi0…",
    "signature_level": "advanced",
    "participants": [
      { "email": "kim.muster@schule.example", "participant_role": "signer" }
    ]
  }'`;

export default function Developers({ title }: { title: string }) {
    return (
        <PlainLayout title={title}>
            <Prose>
                <p>
                    Andere EduKSX-Module holen Unterschriften mit einem einzigen
                    Aufruf ein. Die Endpunkte stehen unter{' '}
                    <Link href="/api/docs">API</Link>, die vollständige
                    Beschreibung als{' '}
                    <a href="/openapi/sign-v1.json">OpenAPI 3.1</a>.
                </p>
                <h2>In vier Schritten</h2>
                <ol>
                    <li>
                        Die Administration legt unter «Zugänge für Module» einen
                        Zugang an und stellt ein Token aus.
                    </li>
                    <li>
                        Das Modul sendet Dokument und Personen. Ohne Felder
                        gelten die Platzhalter <code>#sign#1#</code>,{' '}
                        <code>#sign#2#</code> im Dokument.
                    </li>
                    <li>
                        Nach dem Abschluss meldet sich EduKSX-Sign bei der
                        freigegebenen Adresse mit einer signierten Rückmeldung.
                    </li>
                    <li>
                        Das Modul holt das Ergebnis ab und vergleicht die
                        Prüfsumme aus dem Kopf <code>X-Sha256</code>.
                    </li>
                </ol>
            </Prose>
            <CodeBlock code={EXAMPLE} title="Anfrage" language="bash" />
            <Prose>
                <h2>Quellcode</h2>
                <p>
                    <a
                        href="https://github.com/MarkusKeller8200/EduKSX-Sign"
                        rel="noreferrer"
                    >
                        github.com/MarkusKeller8200/EduKSX-Sign
                    </a>
                    , Lizenz AGPL-3.0-or-later.
                </p>
            </Prose>
        </PlainLayout>
    );
}
