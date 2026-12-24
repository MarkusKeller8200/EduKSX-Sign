import Prose from '@/components/prose';
import PlainLayout from '@/layouts/plain-layout';

export default function Help({ title }: { title: string }) {
    return (
        <PlainLayout title={title}>
            <Prose>
                <h2>Ein Dokument ablegen</h2>
                <ol>
                    <li>«Meine Ablage» öffnen und einen Ordner wählen.</li>
                    <li>
                        «Hochladen» drücken und die Datei hineinziehen. Möglich
                        sind PDF, Word, Excel, Bilder und Text.
                    </li>
                    <li>
                        Das Dokument anklicken, um es anzusehen, Formulare
                        auszufüllen oder Text, Haken und Datum einzufügen.
                    </li>
                </ol>
                <h2>Unterschriften einholen</h2>
                <ol>
                    <li>
                        Beim Dokument «Unterschriften einholen» wählen. Es
                        entsteht ein Entwurf.
                    </li>
                    <li>
                        Titel, Frist und Stufe der Unterschrift festlegen, dann
                        die Personen wählen.
                    </li>
                    <li>
                        Für jede Person ein Feld auf das Dokument setzen.
                        Platzhalter wie <code>#sign#1#</code> im Dokument werden
                        erkannt: Die Nummer steht für die erste, zweite oder
                        dritte Person, die unterschreibt. Lassen Sie über dem
                        Platzhalter etwa drei Zeilen frei, dort steht danach die
                        Unterschrift.
                    </li>
                    <li>
                        Senden. Die Beteiligten erhalten eine E-Mail, Ihr
                        Dokument ist bis zum Abschluss gesperrt.
                    </li>
                </ol>
                <p>
                    Nach der letzten Unterschrift liegt das Ergebnis mit der
                    Endung «_sign» im gleichen Ordner. Lehnt jemand ab, sehen
                    Sie den Grund und können das Dokument wieder bearbeiten.
                </p>
                <h2>Selbst unterschreiben</h2>
                <p>
                    Unter «Zu unterschreiben» stehen alle Anfragen an Sie.
                    Dokument lesen, «Unterschreiben» drücken und den Code aus
                    der E-Mail eingeben. Ihre Kopie liegt danach im Ordner
                    «Unterzeichnet erhalten».
                </p>
                <h2>Welche Stufe ist die richtige?</h2>
                <p>
                    Es gibt einfache, fortgeschrittene und qualifizierte
                    Unterschriften. Nur die qualifizierte ist der Unterschrift
                    von Hand gleichgestellt. Welche Stufe ein Dokument braucht,
                    legt die Schulleitung oder der Rechtsdienst fest.
                </p>
                <h2>Handy verloren oder Passwort vergessen</h2>
                <p>
                    Mit einem Ersatzcode melden Sie sich trotzdem an. Fehlt auch
                    dieser, setzt die Administration Ihrer Schule den Zugang
                    zurück. Ihre Dokumente bleiben erhalten.
                </p>
            </Prose>
        </PlainLayout>
    );
}
