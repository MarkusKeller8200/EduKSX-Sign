import { Head, router, usePage } from '@inertiajs/react';
import {
    Alert,
    BrandWordmark,
    Breadcrumbs,
    cn,
    SidebarLayout,
    SideNav,
    SideNavHeader,
    SideNavUser,
    SideNavVersion,
    useSidebar,
    useViewAlign,
    useViewWidth,
    viewAlignClass,
    viewWidthClass,
} from '@eduksx/ui';
import type { ReactNode } from 'react';
import HeaderTools from '@/components/header-tools';
import InertiaLinks from '@/components/inertia-links';
import SiteFooter from '@/components/site-footer';
import { stageLabel } from '@/lib/app-stage';
import { FOCUS_RING } from '@/lib/focus';
import { currentLink, navigation } from '@/lib/nav';
import type { SharedProps } from '@/types/shared';

const TEST_SERVICES = {
    signature: 'Signaturdienst',
    seal: 'Siegel',
    sync: 'Abgleich',
};

/** Rahmen aller Seiten nach der Anmeldung: Seitenleiste, Pfad, Werkzeuge und Fusszeile aus `@eduksx/ui`. */
export default function AppShell({
    title,
    full = false,
    children,
}: {
    title: string;
    /** Arbeitsfläche ohne Höchstbreite, z. B. PDF-Ansicht */
    full?: boolean;
    children: ReactNode;
}) {
    const page = usePage<SharedProps>();
    const { auth, flash, footer, openRequests, testServices } = page.props;
    const [view, setView] = useViewWidth();
    const [align] = useViewAlign();
    const path = page.url.split('?')[0];
    const groups = navigation(auth, openRequests);
    const current = currentLink(groups, path);
    const pages = [
        ...groups.flatMap((g) => g.items ?? []),
        { label: 'Mein Konto', href: '/konto' },
        { label: 'Hilfe', href: '/hilfe' },
        { label: 'Sitemap', href: '/sitemap' },
    ].map((p) => ({ label: p.label, href: p.href ?? '/' }));
    const trail = current
        ? [
              { label: current.group.label },
              { label: current.link.label, href: current.link.href },
          ]
        : [];
    if (!current || current.link.href !== path) {
        trail.push({ label: title });
    }
    const width = full ? 'max-w-none' : viewWidthClass(view);

    return (
        <>
            <Head title={title} />
            <a
                href="#inhalt"
                className={cn(
                    'sr-only bg-background text-sm focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-(--layer-dialog) focus:px-3 focus:py-2 focus:shadow-md',
                    FOCUS_RING,
                )}
            >
                Zum Inhalt springen
            </a>
            <SidebarLayout
                sheetTitle="Menü"
                header={
                    <InertiaLinks>
                        <SideNavHeader
                            brand={
                                <BrandWordmark
                                    brand="education"
                                    suffix="Sign"
                                />
                            }
                            module="sign"
                            homeHref="/ablage"
                        />
                    </InertiaLinks>
                }
                nav={
                    <InertiaLinks>
                        <SideNav
                            groups={groups}
                            current={current?.link.id}
                            variant="flaeche"
                            storageKey="sign"
                        />
                    </InertiaLinks>
                }
                footer={
                    <>
                        <SideNavVersion
                            version={footer.version ?? ''}
                            build={footer.build}
                            stage={stageLabel(footer.stage)}
                            href="/versionen"
                        />
                        {auth ? (
                            <SideNavUser
                                name={auth.user.name}
                                detail={auth.user.role}
                                email=""
                                role={auth.user.role}
                                items={[
                                    {
                                        id: 'konto',
                                        label: 'Mein Konto',
                                        onSelect: () => router.visit('/konto'),
                                    },
                                    {
                                        id: 'hilfe',
                                        label: 'Hilfe',
                                        onSelect: () => router.visit('/hilfe'),
                                    },
                                    {
                                        id: 'sitemap',
                                        label: 'Sitemap',
                                        onSelect: () =>
                                            router.visit('/sitemap'),
                                    },
                                    {
                                        id: 'abmelden',
                                        label: 'Abmelden',
                                        separatorBefore: true,
                                        onSelect: () =>
                                            router.post('/abmelden'),
                                    },
                                ]}
                            />
                        ) : null}
                    </>
                }
                topbar={
                    <div className="flex min-h-9 items-center justify-between gap-2">
                        <InertiaLinks className="min-w-0">
                            <Trail items={trail} />
                        </InertiaLinks>
                        <div className="flex shrink-0 items-center gap-2">
                            <HeaderTools
                                pages={pages}
                                view={full ? undefined : view}
                                onViewChange={setView}
                            />
                        </div>
                    </div>
                }
            >
                <div className="flex min-h-[calc(100dvh-3.25rem)] flex-col">
                    <main
                        id="inhalt"
                        className={cn(
                            'flex w-full min-w-0 flex-1 flex-col gap-6 p-4 sm:p-6',
                            full ? '' : viewAlignClass(align, true),
                            width,
                        )}
                    >
                        {testServices.length > 0 ? (
                            <Alert variant="warning" className="mb-4 sm:mb-6">
                                Testbetrieb:{' '}
                                {testServices
                                    .map((s) => TEST_SERVICES[s])
                                    .join(', ')}
                                . Unterschriften und Siegel gelten rechtlich
                                nicht.
                            </Alert>
                        ) : null}
                        {flash.status ? (
                            <Alert variant="success" announce>
                                {flash.status}
                            </Alert>
                        ) : null}
                        {children}
                    </main>
                    <SiteFooter
                        widthClassName={width}
                        alignClassName={viewAlignClass(align, true)}
                    />
                </div>
            </SidebarLayout>
        </>
    );
}

function Trail({ items }: { items: { label: string; href?: string }[] }) {
    const sidebar = useSidebar();
    const shown = sidebar?.mobile && items.length > 1 ? items.slice(-1) : items;

    return (
        <Breadcrumbs
            items={shown}
            onMenu={() => {
                if (sidebar?.sheet) {
                    sidebar.setOpenSheet(true);
                } else {
                    sidebar?.setCollapsed(false);
                }
            }}
        />
    );
}
