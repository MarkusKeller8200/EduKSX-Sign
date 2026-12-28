import { Link } from '@inertiajs/react';
import { Prose } from '@eduksx/ui';
import PlainLayout from '@/layouts/plain-layout';

/** Bildschirmfoto mit erfundenen Daten (public/images/hilfe). */
function Picture({ file, alt }: { file: string; alt: string }) {
    return (
        <img
            src={`/images/hilfe/${file}.webp`}
            alt={alt}
            width={1200}
            height={750}
            loading="lazy"
            className="h-auto w-full rounded-lg border border-border"
        />
    );
}

export default function Help({ title }: { title: string }) {
    return (
        <PlainLayout title={title}>
            <Prose>
                <p>
                    Die Bilder zeigen erfundene Personen und Dokumente. Für die
                    Links müssen Sie angemeldet sein.
                </p>
                <nav aria-label="Inhalt der Hilfe">
                    <ul>
                        <li>
                            <a href="#alle">Für alle</a>
                        </li>
                        <li>
                            <a href="#siegel">Für Siegelberechtigte</a>
                        </li>
                        <li>
                            <a href="#administration">Für die Administration</a>
                        </li>
                    </ul>
                </nav>

                <h2 id="alle">Für alle</h2>
                <h3>Ein Dokument ablegen</h3>
                <ol>
                    <li>
                        Öffnen Sie <Link href="/ablage">Meine Ablage</Link>.
                        Wählen Sie einen Ordner.
                    </li>
                    <li>
                        Drücken Sie «Hochladen» und ziehen Sie die Datei hinein.
                        Möglich sind PDF, Word, Excel, Bilder und Text.
                    </li>
                    <li>Klicken Sie auf das Dokument, um es anzusehen.</li>
                </ol>
                <Picture
                    file="ablage"
                    alt="Meine Ablage: links die Ordner, rechts die Dokumente mit Namen, Stand und Datum"
                />
                <h3>Ein PDF ergänzen</h3>
                <ol>
                    <li>
                        Öffnen Sie das PDF. Hat es Formularfelder, füllen Sie
                        diese direkt aus.
                    </li>
                    <li>
                        Fehlt etwas, wählen Sie oben Text, Kästchen, Haken,
                        Datum oder Unterschrift. Klicken Sie dann auf die Stelle
                        im Dokument. Ein Klick auf ein Kästchen kreuzt es an.
                    </li>
                    <li>
                        Die Unterschrift schreiben Sie mit Finger, Stift oder
                        Maus. Oder Sie geben Ihren Namen als Text ein. Wenn Sie
                        wollen, speichern Sie die Unterschrift in Ihrem Konto.
                        Unter «Mein Konto» löschen Sie sie wieder.
                    </li>
                    <li>
                        Drücken Sie «Speichern». «Herunterladen» liefert das PDF
                        mit Ihren Einträgen. Das Original bleibt erhalten.
                    </li>
                </ol>
                <Picture
                    file="ergaenzen"
                    alt="Ein PDF mit eingefügtem Text, Kästchen, Datum und Unterschrift, darüber die Werkzeuge"
                />
                <p>
                    Diese Unterschrift ist nur ein sichtbares Zeichen. Wer
                    unterschrieben hat, wird nicht geprüft. Für eine geprüfte
                    Unterschrift wählen Sie «Unterschriften einholen».
                </p>
                <h3>Unterschriften einholen</h3>
                <ol>
                    <li>
                        Wählen Sie beim Dokument «Unterschriften einholen». Es
                        entsteht ein Entwurf.
                    </li>
                    <li>
                        Geben Sie Titel, Frist und Stufe der Unterschrift an.
                        Wählen Sie dann die Personen.
                    </li>
                    <li>
                        Setzen Sie für jede Person ein Feld auf das Dokument.
                    </li>
                    <li>
                        Senden Sie die Anfrage. Alle Beteiligten erhalten eine
                        E-Mail. Ihr Dokument ist bis zum Abschluss gesperrt.
                    </li>
                </ol>
                <Picture
                    file="felder"
                    alt="Dritter Schritt beim Einholen von Unterschriften: Das Feld einer Person liegt auf dem Dokument"
                />
                <p>
                    Steht im Dokument ein Platzhalter wie <code>#sign#1#</code>,
                    setzt EduKSX-Sign das Feld selbst. Die Nummer steht für die
                    erste, zweite oder dritte Person, die unterschreibt. Lassen
                    Sie über dem Platzhalter etwa drei Zeilen frei. Dort steht
                    danach die Unterschrift.
                </p>
                <p>
                    Den Stand sehen Sie unter{' '}
                    <Link href="/prozesse">Signaturprozesse</Link>. Nach der
                    letzten Unterschrift liegt das Ergebnis im gleichen Ordner.
                    Sein Name endet mit «_sign». Lehnt jemand ab, sehen Sie den
                    Grund. Sie können das Dokument dann wieder bearbeiten.
                </p>
                <h3>Selbst unterschreiben</h3>
                <ol>
                    <li>
                        Öffnen Sie{' '}
                        <Link href="/eingang">Zu unterschreiben</Link>. Dort
                        stehen alle Anfragen an Sie.
                    </li>
                    <li>Lesen Sie das Dokument.</li>
                    <li>
                        Drücken Sie «Unterschreiben» und geben Sie den Code aus
                        der E-Mail ein.
                    </li>
                </ol>
                <Picture
                    file="unterschreiben"
                    alt="Anfrage im Eingang: das Dokument mit dem markierten Feld und den Knöpfen zum Unterschreiben und Ablehnen"
                />
                <p>
                    Ihre Kopie liegt danach im Ordner «Unterzeichnet erhalten».
                </p>
                <h3>Welche Stufe ist die richtige?</h3>
                <p>
                    Es gibt einfache, fortgeschrittene und qualifizierte
                    Unterschriften. Nur die qualifizierte ist der Unterschrift
                    von Hand gleichgestellt.
                </p>
                <p>
                    <strong>
                        Diese Liste ist ein Vorschlag und rechtlich nicht
                        bestätigt.
                    </strong>{' '}
                    Im Zweifel entscheidet die Schulleitung oder der
                    Rechtsdienst.
                </p>
                <ul>
                    <li>
                        <strong>Qualifiziert:</strong> Lehrvertrag, Vertrag mit
                        Konkurrenzverbot, Verzicht auf Entschädigung von
                        Überstunden oder anderer Probezeit, Abtretung einer
                        Forderung, Verfügung.
                    </li>
                    <li>
                        <strong>Fortgeschritten:</strong> andere Arbeitsverträge
                        nach Obligationenrecht, Pensenvereinbarung,
                        Funktionsbeschrieb, Zusammenarbeitsvertrag, Auftrag,
                        Offerte, Protokoll eines Mitarbeitergesprächs.
                    </li>
                    <li>
                        <strong>Einfach:</strong> Monatsvisum der Arbeitszeit,
                        Spesen, interne Genehmigung, Quittung für Schlüssel oder
                        Geräte.
                    </li>
                </ul>
                <p>
                    Verlangt ein Reglement oder ein Vertrag die Schriftform,
                    braucht es immer die qualifizierte Unterschrift.
                </p>
                <h3>Anmelden mit dem Schulkonto</h3>
                <p>
                    Hat Ihre Schule das Schulkonto eingerichtet, verknüpfen Sie
                    es zuerst unter «Mein Konto». Danach melden Sie sich mit dem
                    Knopf auf der Anmeldeseite an.
                </p>
                <h3>Handy verloren oder Passwort vergessen</h3>
                <p>
                    Mit einem Ersatzcode melden Sie sich trotzdem an. Fehlt auch
                    dieser, setzt die Administration Ihrer Schule den Zugang
                    zurück. Ihre Dokumente bleiben erhalten.
                </p>

                <h2 id="siegel">Für Siegelberechtigte</h2>
                <p>
                    Ein Siegel zeigt, dass ein Dokument von der Schule stammt.
                    Wählen Sie in der Ablage beim Dokument «Mit dem Siegel der
                    Schule versehen». Ob ein Siegel gültig ist, zeigt{' '}
                    <Link href="/pruefen">PDF prüfen</Link>.
                </p>

                <h2 id="administration">Für die Administration</h2>
                <ul>
                    <li>
                        <Link href="/admin/konten">Konten</Link>: Personen
                        aufnehmen, Rollen vergeben, Zugang zurücksetzen und
                        Konten sperren. Das Startpasswort erscheint nur einmal.
                        Gesperrte Konten werden mit ihrer Ablage nach 90 Tagen
                        gelöscht. Sie erhalten 14 Tage vorher eine E-Mail.
                    </li>
                    <li>
                        <Link href="/admin/anmeldung">Anmeldung</Link>:
                        festlegen, ob sich Personen mit Passwort oder mit dem
                        Schulkonto anmelden.
                    </li>
                    <li>
                        <Link href="/admin/angaben">Angaben der Schule</Link>:
                        Name und Kontakte für Impressum und Datenschutz.
                    </li>
                    <li>
                        <Link href="/admin/module">Zugänge für Module</Link>:
                        andere Module anbinden und Tokens ausstellen.
                    </li>
                    <li>
                        <Link href="/admin/ablage-zugriff">
                            Zugriff auf eine Ablage
                        </Link>
                        : nur mit Begründung, nur lesend und befristet. Die
                        Person sieht den Zugriff.
                    </li>
                </ul>
                <Picture
                    file="konten"
                    alt="Konten in der Administration: Liste der Personen mit Rolle und Stand"
                />
            </Prose>
        </PlainLayout>
    );
}
