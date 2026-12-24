import { Link } from '@inertiajs/react';
import CodeForm from '@/components/code-form';
import PlainLayout from '@/layouts/plain-layout';

export default function Code({ account }: { account: string }) {
    return (
        <PlainLayout title="Code eingeben" narrow>
            <p className="text-sm text-muted-foreground">
                Angemeldet wird <strong>{account}</strong>. Öffnen Sie die
                Authenticator-App und geben Sie den sechsstelligen Code ein.
            </p>
            <CodeForm
                action="/anmelden/code"
                hint="Ohne Handy: einen Ihrer Ersatzcodes eingeben."
                submit="Anmelden"
            />
            <p>
                <Link
                    href="/anmelden"
                    className="text-sm underline underline-offset-4"
                >
                    Mit einem anderen Konto anmelden
                </Link>
            </p>
        </PlainLayout>
    );
}
