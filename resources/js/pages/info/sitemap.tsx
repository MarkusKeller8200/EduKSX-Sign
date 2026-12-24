import { Link } from '@inertiajs/react';
import Prose from '@/components/prose';
import PlainLayout from '@/layouts/plain-layout';

type Entry = { href: string; title: string };

function List({ title, entries }: { title: string; entries: Entry[] }) {
    return (
        <section>
            <h2>{title}</h2>
            <ul>
                {entries.map((e) => (
                    <li key={e.href}>
                        <Link href={e.href}>{e.title}</Link>
                    </li>
                ))}
            </ul>
        </section>
    );
}

export default function Sitemap({
    public: open,
    app,
}: {
    public: Entry[];
    app: Entry[];
}) {
    return (
        <PlainLayout title="Sitemap">
            <Prose>
                {app.length > 0 ? (
                    <List title="Ihre Seiten" entries={app} />
                ) : null}
                <List title="Öffentliche Seiten" entries={open} />
            </Prose>
        </PlainLayout>
    );
}
