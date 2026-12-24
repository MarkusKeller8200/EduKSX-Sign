import type { SitemapPage, SitemapSection } from '@eduksx/ui';

/**
 * Seiten ohne eigenen Menüpunkt, nach dem Menüpunkt (Adresse aus `nav.tsx`), unter dem sie liegen. Eine neue Seite hier
 * oder in `nav.tsx` eintragen; `tests/Feature/SitemapTest.php` vergleicht beide Dateien mit den Routen.
 */
export const PAGES_WITHOUT_MENU: Record<
    string,
    (SitemapPage & { ability?: string })[]
> = {
    '/ablage': [
        {
            path: '/ablage/dokument/{id}',
            label: 'Dokument ansehen und bearbeiten',
            reach: 'link',
            via: 'Meine Ablage › Dokument',
        },
    ],
    '/eingang': [
        {
            path: '/eingang/{id}',
            label: 'Dokument unterschreiben oder ablehnen',
            reach: 'link',
            via: 'Zu unterschreiben › Anfrage, auch aus der E-Mail',
        },
    ],
    '/prozesse': [
        {
            path: '/prozesse/{id}',
            label: 'Stand eines Prozesses',
            reach: 'link',
            via: 'Signaturprozesse › Prozess',
        },
        {
            path: '/prozesse/{id}/bearbeiten',
            label: 'Unterschriften einholen',
            reach: 'flow',
            via: 'Meine Ablage › Dokument › Unterschriften einholen',
            ability: 'processes.write',
        },
    ],
    '/admin/ablage-zugriff': [
        {
            path: '/admin/ablage-zugriff/{id}',
            label: 'Geöffnete Ablage ansehen',
            reach: 'flow',
            via: 'Zugriff auf eine Ablage › Ablage öffnen',
        },
    ],
};

/** Seiten zum eigenen Konto (Menü der Person unten in der Seitenleiste). */
export const ACCOUNT_PAGES: SitemapPage[] = [
    { path: '/konto', label: 'Mein Konto', reach: 'menu' },
    {
        path: '/konto/passwort',
        label: 'Passwort ändern',
        reach: 'link',
        via: 'Mein Konto › Passwort ändern',
    },
    {
        path: '/anmelden/ersatzcodes',
        label: 'Ersatzcodes',
        reach: 'flow',
        via: 'nach dem Einrichten des zweiten Faktors',
    },
];

/** Seiten, die alle ohne Anmeldung lesen können. */
export const PUBLIC_PAGES: SitemapPage[] = [
    { path: '/', label: 'Startseite', reach: 'menu' },
    { path: '/hilfe', label: 'Hilfe', reach: 'menu' },
    { path: '/versionen', label: 'Das ist neu', reach: 'menu' },
    { path: '/datenschutz', label: 'Datenschutz', reach: 'menu' },
    { path: '/rechtliches', label: 'Rechtliches', reach: 'menu' },
    { path: '/impressum', label: 'Impressum', reach: 'menu' },
    { path: '/ki-hinweise', label: 'Hinweise zu KI', reach: 'menu' },
    { path: '/entwickler', label: 'Für die Entwicklung', reach: 'menu' },
    { path: '/api/docs', label: 'API', reach: 'menu' },
    { path: '/sitemap', label: 'Sitemap', reach: 'menu' },
];

/** Anmeldung: nur für Personen, die noch nicht angemeldet sind. */
export const SIGN_IN_PAGES: SitemapPage[] = [
    { path: '/anmelden', label: 'Anmelden', reach: 'menu' },
    {
        path: '/anmelden/code',
        label: 'Code eingeben',
        reach: 'flow',
        via: 'nach dem Passwort',
    },
    {
        path: '/anmelden/einrichten',
        label: 'Zweiten Faktor einrichten',
        reach: 'flow',
        via: 'bei der ersten Anmeldung',
    },
];

/** Abschnitt aus einer festen Liste. Seiten eines Ablaufs sind kein Link, weil sie allein nicht aufrufbar sind. */
export function section(
    id: string,
    label: string,
    pages: SitemapPage[],
): SitemapSection {
    return {
        id,
        label,
        nodes: pages.map((p) => ({
            id: p.path,
            label: p.label,
            href: p.reach === 'flow' ? undefined : p.path,
            path: p.path,
            reach: p.reach,
            via: p.via,
            children: [],
        })),
    };
}
