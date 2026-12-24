import { Link } from '@inertiajs/react';
import { buttonClasses } from '@eduksx/ui';
import PlainLayout from '@/layouts/plain-layout';

const STEPS = [
    [
        'Ablegen',
        'Verträge, Formulare und Vereinbarungen liegen verschlüsselt in Ihrer persönlichen Ablage.',
    ],
    [
        'Unterschreiben lassen',
        'Personen und Felder wählen, senden, fertig. Erinnerungen laufen von selbst.',
    ],
    [
        'Wiederfinden',
        'Das unterschriebene Dokument liegt im gleichen Ordner wie das Original, unverändert und prüfbar.',
    ],
];

export default function Start() {
    return (
        <PlainLayout title="Dokumente elektronisch unterschreiben">
            <p className="max-w-2xl text-lg text-muted-foreground">
                EduKSX-Sign ist die Unterschriftenmappe der Schule: Dokumente
                ablegen, zur Unterschrift senden und selbst unterschreiben, ohne
                Papier.
            </p>
            <p>
                <Link
                    href="/anmelden"
                    className={buttonClasses({ size: 'lg' })}
                >
                    Anmelden
                </Link>
            </p>
            <dl className="grid gap-6 border-t border-border pt-6 sm:grid-cols-3">
                {STEPS.map(([title, text]) => (
                    <div key={title}>
                        <dt className="font-semibold">{title}</dt>
                        <dd className="mt-1 text-sm text-muted-foreground">
                            {text}
                        </dd>
                    </div>
                ))}
            </dl>
        </PlainLayout>
    );
}
