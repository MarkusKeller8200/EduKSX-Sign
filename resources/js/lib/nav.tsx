import type { NavGroup, NavLink } from '@eduksx/ui';
import {
    Cloud,
    FileCheck,
    Files,
    FolderOpen,
    Inbox,
    KeyRound,
    LayoutDashboard,
    LogIn,
    Plug,
    School,
    Send,
    Settings,
    Users,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import type { SharedProps } from '@/types/shared';

type Entry = {
    href: string;
    label: string;
    icon: LucideIcon;
    /** Recht, das auch die Route verlangt (routes/web.php) */
    ability?: string;
};

const MAIN: Entry[] = [
    {
        href: '/ablage',
        label: 'Meine Ablage',
        icon: FolderOpen,
        ability: 'documents.read',
    },
    {
        href: '/eingang',
        label: 'Zu unterschreiben',
        icon: Inbox,
        ability: 'requests.write',
    },
    {
        href: '/prozesse',
        label: 'Signaturprozesse',
        icon: Send,
        ability: 'processes.read',
    },
    {
        href: '/pruefen',
        label: 'PDF prüfen',
        icon: FileCheck,
        ability: 'seals.verify',
    },
    {
        href: '/abgleich',
        label: 'Abgleich mit OneDrive',
        icon: Cloud,
        ability: 'sync.write',
    },
];

const ADMIN: Entry[] = [
    {
        href: '/admin',
        label: 'Übersicht',
        icon: LayoutDashboard,
        ability: 'administration.access',
    },
    {
        href: '/admin/konten',
        label: 'Konten',
        icon: Users,
        ability: 'users.manage',
    },
    {
        href: '/admin/anmeldung',
        label: 'Anmeldung',
        icon: LogIn,
        ability: 'users.manage',
    },
    {
        href: '/admin/module',
        label: 'Zugänge für Module',
        icon: Plug,
        ability: 'service_accounts.manage',
    },
    {
        href: '/admin/angaben',
        label: 'Angaben der Schule',
        icon: School,
        ability: 'settings.manage',
    },
    {
        href: '/admin/ablage-zugriff',
        label: 'Zugriff auf eine Ablage',
        icon: KeyRound,
        ability: 'storage.inspect',
    },
];

export function navigation(
    auth: SharedProps['auth'],
    openRequests: number,
): NavGroup[] {
    const links = (entries: Entry[]): NavLink[] =>
        entries
            .filter((e) => !e.ability || auth?.can[e.ability])
            .map((e) => ({
                id: e.href,
                href: e.href,
                icon: <e.icon aria-hidden />,
                label: e.label,
                ...(e.href === '/eingang'
                    ? { count: openRequests, countLabel: 'offen' }
                    : {}),
            }));
    const admin = links(ADMIN);

    return [
        {
            id: 'sign',
            label: 'Dokumente',
            short: 'Dokumente',
            icon: <Files aria-hidden />,
            items: links(MAIN),
        },
        ...(admin.length > 0
            ? [
                  {
                      id: 'admin',
                      label: 'Administration',
                      short: 'Admin',
                      icon: <Settings aria-hidden />,
                      items: admin,
                  },
              ]
            : []),
    ];
}

/** Eintrag zur Adresse: der längste passende Pfad gewinnt. */
export function currentLink(
    groups: NavGroup[],
    path: string,
): { group: NavGroup; link: NavLink } | null {
    let best: { group: NavGroup; link: NavLink } | null = null;
    for (const group of groups) {
        for (const link of group.items ?? []) {
            const href = link.href ?? '';
            if (
                (path === href || path.startsWith(`${href}/`)) &&
                href.length > (best?.link.href?.length ?? 0)
            ) {
                best = { group, link };
            }
        }
    }

    return best;
}
