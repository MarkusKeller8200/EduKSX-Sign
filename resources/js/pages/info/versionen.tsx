import { Markdown, Prose } from '@eduksx/ui';
import PlainLayout from '@/layouts/plain-layout';

/** «Das ist neu» in Einfacher Sprache; bei jeder Version oben ergänzen. Alles Weitere steht im CHANGELOG. */
const NEWS = [
    {
        version: '0.1.0',
        points: [
            'Sie legen Dokumente in Ihrer eigenen Ablage ab. Nur Sie sehen diese Ablage.',
            'Fehlt in einem PDF etwas, ergänzen Sie es: Text, Kästchen, Haken, Datum oder Ihre Unterschrift.',
            'Ihre Unterschrift können Sie im Konto speichern. Sie können sie jederzeit löschen.',
            'Sie senden ein Dokument an andere Personen. Diese unterschreiben am Bildschirm.',
            'Sie sehen jederzeit, wer schon unterschrieben hat.',
            'Das fertige Dokument liegt neben dem Original.',
            'Sie prüfen, ob eine Unterschrift in einem PDF gültig ist.',
            'Im Testbetrieb gelten die Unterschriften noch nicht.',
        ],
    },
];

export default function Versions({
    title,
    changelog,
    version,
}: {
    title: string;
    changelog: string;
    version: string;
}) {
    return (
        <PlainLayout title={title}>
            <Prose>
                <p>Bei Ihnen läuft die Version {version}.</p>
                {NEWS.map((entry) => (
                    <section key={entry.version}>
                        <h2>Version {entry.version}</h2>
                        <ul>
                            {entry.points.map((point) => (
                                <li key={point}>{point}</li>
                            ))}
                        </ul>
                    </section>
                ))}
            </Prose>
            <section className="flex flex-col gap-3 border-t border-border pt-6">
                <h2 className="text-lg font-semibold">
                    Alle Änderungen im Einzelnen
                </h2>
                <Markdown
                    source={changelog.slice(
                        Math.max(0, changelog.indexOf('\n## ')),
                    )}
                />
            </section>
        </PlainLayout>
    );
}
