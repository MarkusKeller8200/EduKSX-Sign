import { Prose } from '@eduksx/ui';
import PlainLayout from '@/layouts/plain-layout';

export default function AiNotes({ title }: { title: string }) {
    return (
        <PlainLayout title={title}>
            <Prose>
                <h2>In dieser Anwendung</h2>
                <p>
                    EduKSX-Sign setzt im Betrieb keine künstliche Intelligenz
                    ein. Ihre Dokumente gehen an keinen KI-Dienst.
                </p>
                <h2>Wenn Sie selbst einen KI-Dienst nutzen</h2>
                <ul>
                    <li>
                        Laden Sie keine Dokumente aus EduKSX-Sign in einen
                        KI-Dienst. Verträge und Formulare enthalten
                        Personendaten, oft auch besonders schützenswerte.
                    </li>
                    <li>
                        Das gilt auch für Bildschirmfotos, Signaturprotokolle
                        und Prüfberichte: Sie nennen Personen.
                    </li>
                    <li>
                        Möglich ist es mit leeren Vorlagen, zum Beispiel um den
                        Text eines Formulars verständlicher zu machen. Prüfen
                        Sie das Ergebnis, bevor Sie es zur Unterschrift senden.
                    </li>
                    <li>
                        Wer EduKSX-Sign anbindet, kann einem KI-Werkzeug die{' '}
                        <a href="/openapi/sign-v1.json">Beschreibung der API</a>{' '}
                        geben. Sie enthält keine Personendaten. Tokens gehören
                        nie hinein.
                    </li>
                </ul>
                <h2>In der Entwicklung</h2>
                <p>
                    EduKSX-Sign wird mit Unterstützung von künstlicher
                    Intelligenz entwickelt. Entscheide trifft und verantwortet
                    ein Mensch; automatische Tests prüfen jede Änderung.
                </p>
            </Prose>
        </PlainLayout>
    );
}
