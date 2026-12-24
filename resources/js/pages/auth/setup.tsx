import CodeForm from '@/components/code-form';
import PlainLayout from '@/layouts/plain-layout';

export default function Setup({
    account,
    secret,
    uri,
    qr,
}: {
    account: string;
    secret: string;
    uri: string;
    qr: string;
}) {
    return (
        <PlainLayout title="Zweiten Faktor einrichten" narrow>
            <p className="text-sm text-muted-foreground">
                Ihre Ablage enthält vertrauliche Dokumente. Darum gehört zu
                jeder Anmeldung ein Code aus einer Authenticator-App. Das
                Einrichten für <strong>{account}</strong> ist einmal nötig.
            </p>
            <ol className="flex list-decimal flex-col gap-5 pl-5 text-sm">
                <li>
                    Authenticator-App auf dem Handy öffnen und den QR-Code
                    einlesen.
                    <img
                        src={qr}
                        alt="QR-Code für die Authenticator-App"
                        width={192}
                        height={192}
                        className="mt-3 rounded-md border border-border bg-white p-3"
                    />
                    <details className="mt-3">
                        <summary className="cursor-pointer">
                            Ohne Kamera: Schlüssel von Hand eingeben
                        </summary>
                        <p className="mt-2 font-mono break-all select-all">
                            {secret}
                        </p>
                        <p className="mt-2">
                            <a
                                href={uri}
                                className="underline underline-offset-4"
                            >
                                In der App auf diesem Gerät öffnen
                            </a>
                        </p>
                    </details>
                </li>
                <li>Den Code aus der App hier eingeben.</li>
            </ol>
            <CodeForm action="/anmelden/einrichten" submit="Einrichten" />
        </PlainLayout>
    );
}
