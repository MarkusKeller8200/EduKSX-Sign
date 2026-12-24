import { Prose } from '@eduksx/ui';
import PlainLayout from '@/layouts/plain-layout';

export default function Legal({ title }: { title: string }) {
    return (
        <PlainLayout title={title}>
            <Prose>
                <h2>Elektronische Unterschrift</h2>
                <p>
                    In der Schweiz regelt das Bundesgesetz über die
                    elektronische Signatur (ZertES) die Unterschrift, in der EU
                    die Verordnung eIDAS. Nur die qualifizierte elektronische
                    Signatur mit qualifiziertem Zeitstempel ist der Unterschrift
                    von Hand gleichgestellt (Art. 14 Abs. 2<sup>bis</sup> OR).
                    Verlangt das Gesetz Schriftlichkeit, genügen einfache und
                    fortgeschrittene Unterschriften nicht.
                </p>
                <p>
                    EduKSX-Sign entscheidet nicht, welche Stufe ein Dokument
                    braucht, und ersetzt keine Rechtsberatung.
                </p>
                <h2>Testbetrieb</h2>
                <p>
                    Unterschriften, Siegel und Prüfungen im Testbetrieb haben
                    keine Rechtswirkung. Sie sind auf dem Dokument, im Protokoll
                    und in der Oberfläche gekennzeichnet.
                </p>
                <h2>Lizenz</h2>
                <p>
                    EduKSX-Sign ist freie Software unter der GNU Affero General
                    Public License, Version 3 oder später. Der Quellcode der
                    laufenden Version ist in der Fusszeile verlinkt. Die
                    Lizenzen der verwendeten Bausteine stehen im Quellcode unter{' '}
                    <code>docs/LIZENZEN.md</code>.
                </p>
                <h2 id="daten">Daten</h2>
                <p>
                    EduKSX-Sign gibt keine Daten zur Weiternutzung frei.
                    Dokumente, Unterschriften und Protokolle gehören den
                    Beteiligten und der Schule. Auch über die API erhält sie
                    nur, wer dazu berechtigt ist.
                </p>
                <h2>Nutzung</h2>
                <p>
                    EduKSX-Sign ist für dienstliche Dokumente der Schule
                    bestimmt. Konten sind persönlich; Passwort, Codes und
                    Passkeys gibt niemand weiter.
                </p>
                <h2>Haftung</h2>
                <p>
                    Die Software wird ohne Gewähr bereitgestellt, soweit das
                    Gesetz dies zulässt. Für den Betrieb ist die Schule
                    verantwortlich.
                </p>
            </Prose>
        </PlainLayout>
    );
}
