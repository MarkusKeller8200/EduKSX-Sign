import { Link } from '@inertiajs/react';
import { buttonClasses, CodeBlock } from '@eduksx/ui';
import PlainLayout from '@/layouts/plain-layout';

export default function RecoveryCodes({ codes }: { codes: string[] }) {
    return (
        <PlainLayout title="Ersatzcodes aufbewahren" narrow>
            <p className="text-sm text-muted-foreground">
                Mit einem Ersatzcode melden Sie sich an, wenn das Handy fehlt.
                Jeder Code gilt einmal. Diese Liste erscheint nur jetzt:
                ausdrucken oder im Passwort-Manager ablegen.
            </p>
            <CodeBlock code={codes.join('\n')} title="Ersatzcodes" />
            <Link href="/ablage" className={buttonClasses()}>
                Ich habe die Codes aufbewahrt
            </Link>
        </PlainLayout>
    );
}
