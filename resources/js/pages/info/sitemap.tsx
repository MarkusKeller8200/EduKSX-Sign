import { Link, usePage } from '@inertiajs/react';
import { buildSitemap, Sitemap } from '@eduksx/ui';
import PlainLayout from '@/layouts/plain-layout';
import { navigation } from '@/lib/nav';
import {
    ACCOUNT_PAGES,
    PAGES_WITHOUT_MENU,
    PUBLIC_PAGES,
    section,
    SIGN_IN_PAGES,
} from '@/lib/sitemap-pages';
import type { SharedProps } from '@/types/shared';

/** Alle Seiten, die diese Person öffnen darf: aus dem Menü und der Liste der Seiten ohne Menüpunkt. */
export default function SitemapPage() {
    const { auth } = usePage<SharedProps>().props;
    const pages = Object.fromEntries(
        Object.entries(PAGES_WITHOUT_MENU).map(([menu, list]) => [
            menu,
            list.map(({ ability, ...page }) => ({
                ...page,
                hidden: ability !== undefined && !auth?.can[ability],
            })),
        ]),
    );
    const sections = [
        ...(auth
            ? [
                  ...buildSitemap(navigation(auth, 0), pages),
                  section('konto', 'Mein Konto', ACCOUNT_PAGES),
              ]
            : [section('anmelden', 'Anmeldung', SIGN_IN_PAGES)]),
        section('oeffentlich', 'Öffentliche Seiten', PUBLIC_PAGES),
    ];

    return (
        <PlainLayout title="Sitemap">
            <Sitemap sections={sections} linkComponent={Link} />
        </PlainLayout>
    );
}
