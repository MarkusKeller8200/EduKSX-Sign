import { Prose } from '@eduksx/ui';
import OperatorDetails from '@/components/operator-details';
import PlainLayout from '@/layouts/plain-layout';

export default function Privacy({ title }: { title: string }) {
    return (
        <PlainLayout title={title}>
            <Prose>
                <p>
                    Verantwortlich ist die Schule, die EduKSX-Sign betreibt. Es
                    gilt das Gesetz über die Information und den Datenschutz
                    (IDG) des Kantons Zürich. Diese Seite beschreibt, was die
                    Software tut; die Angaben der Schule gehen vor.
                </p>
                <OperatorDetails fields={['name', 'privacy_contact']} />
                <h2>Welche Daten</h2>
                <ul>
                    <li>
                        Konto: Name, E-Mail-Adresse, Rolle, zweiter Faktor und
                        Passkeys. Mit dem Schulkonto kommt dessen Kennung dazu.
                    </li>
                    <li>Ihre Dokumente mit allen Versionen und Anmerkungen.</li>
                    <li>
                        Ihre sichtbare Unterschrift, wenn Sie sie im Konto
                        speichern. Das ist freiwillig.
                    </li>
                    <li>
                        Signaturprozesse: wer wann angefragt wurde,
                        unterschrieben, genehmigt oder abgelehnt hat.
                    </li>
                    <li>
                        Sicherheitsprotokoll: Anmeldungen und Änderungen an
                        Konten, ohne Inhalte von Dokumenten.
                    </li>
                </ul>
                <h2>Wer sie sieht</h2>
                <ul>
                    <li>Ihre Ablage sehen nur Sie.</li>
                    <li>
                        Wer in einem Prozess unterschreibt oder genehmigt, sieht
                        dieses eine Dokument und die Namen der Beteiligten.
                    </li>
                    <li>
                        Die Administration kommt nur mit Begründung, lesend und
                        befristet an eine Ablage. Den Zugriff sehen Sie unter
                        «Mein Konto».
                    </li>
                    <li>
                        Holt ein anderes Modul der Schule Unterschriften ein,
                        erhält es nur das Ergebnis seines eigenen Prozesses.
                    </li>
                </ul>
                <h2>Schutz</h2>
                <p>
                    Dateien liegen verschlüsselt auf dem Server. Jede Anmeldung
                    braucht einen zweiten Faktor. EduKSX-Sign lädt keine
                    Schriften, Skripte oder Statistikdienste von fremden
                    Adressen und setzt nur die Cookies für Anmeldung und Schutz
                    der Formulare.
                </p>
                <h2>Wie lange</h2>
                <ul>
                    <li>
                        Dokumente bleiben, bis Sie sie löschen oder das Konto
                        gelöscht wird.
                    </li>
                    <li>
                        Nach einem Austritt sperrt die Schule das Konto. 90 Tage
                        später werden Konto und Ablage gelöscht.
                    </li>
                    <li>
                        Nachweise abgeschlossener Unterschriften bleiben 10
                        Jahre. Die Schule kann andere Fristen festlegen.
                    </li>
                    <li>
                        Dateien aus anderen Modulen werden nach dem Abschluss
                        nur befristet zwischengespeichert.
                    </li>
                    <li>
                        Protokolle werden nach den eingestellten Fristen
                        gelöscht.
                    </li>
                </ul>
                <h2>Signaturdienst und OneDrive</h2>
                <p>
                    Ist ein Signaturdienst angeschlossen, gehen das Dokument
                    sowie Name und E-Mail-Adresse der Unterschreibenden an
                    diesen Dienst. Beim Abgleich gehen Ihre Dokumente in Ihr
                    OneDrive. Beides wirkt erst, wenn die Schule es einrichtet;
                    den Abgleich schalten Sie zudem selbst ein.
                </p>
                <h2>Ihre Rechte</h2>
                <p>
                    Unter «Mein Konto» laden Sie alle Ihre Daten herunter. Für
                    Auskunft, Berichtigung und Löschung wenden Sie sich an Ihre
                    Schule.
                </p>
            </Prose>
        </PlainLayout>
    );
}
