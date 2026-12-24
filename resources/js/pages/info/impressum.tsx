import Prose from '@/components/prose';
import PlainLayout from '@/layouts/plain-layout';

export default function Imprint({ title }: { title: string }) {
    return (
        <PlainLayout title={title}>
            <Prose>
                <p>
                    EduKSX-Sign ist ein Modul von EduKSX, einer freien Software
                    für Schulen.
                </p>
                <h2>Betrieb</h2>
                <p>
                    Verantwortlich für diese Installation und ihre Inhalte ist
                    die Schule, die sie betreibt. Fragen zu Konto und Dokumenten
                    beantwortet deren Administration.
                </p>
                <h2>Software</h2>
                <p>
                    Fehler und Wünsche zur Software nimmt das Projekt auf{' '}
                    <a
                        href="https://github.com/MarkusKeller8200/EduKSX-Sign/issues"
                        rel="noreferrer"
                    >
                        GitHub
                    </a>{' '}
                    entgegen. Bitte dort keine Personendaten und keine Dokumente
                    veröffentlichen.
                </p>
            </Prose>
        </PlainLayout>
    );
}
