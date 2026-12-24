import Prose from '@/components/prose';
import PlainLayout from '@/layouts/plain-layout';

export default function AiNotes({ title }: { title: string }) {
    return (
        <PlainLayout title={title}>
            <Prose>
                <p>
                    EduKSX-Sign wird mit Unterstützung von künstlicher
                    Intelligenz entwickelt. Entscheide trifft und verantwortet
                    ein Mensch; automatische Tests prüfen jede Änderung.
                </p>
                <p>
                    Im Betrieb setzt EduKSX-Sign keine künstliche Intelligenz
                    ein. Ihre Dokumente gehen an keinen KI-Dienst.
                </p>
            </Prose>
        </PlainLayout>
    );
}
