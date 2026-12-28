import { Head, Link, usePage } from '@inertiajs/react';
import {
    Alert,
    AppHeader,
    AuthLayout,
    cn,
    useViewAlign,
    useViewWidth,
    viewAlignClass,
    viewWidthClass,
} from '@eduksx/ui';
import type { ReactNode } from 'react';
import HeaderTools from '@/components/header-tools';
import InertiaLinks from '@/components/inertia-links';
import SiteFooter from '@/components/site-footer';
import { FOCUS_RING } from '@/lib/focus';
import { PUBLIC_PAGES } from '@/lib/sitemap-pages';
import type { SharedProps } from '@/types/shared';

/** Rahmen ohne Menü: Anmeldung (`narrow`, Baustein `AuthLayout` ohne Kopfzeile) sowie Start, Hilfe und Rechtliches. */
export default function PlainLayout({
    title,
    narrow = false,
    children,
}: {
    title: string;
    narrow?: boolean;
    children: ReactNode;
}) {
    const { auth, flash } = usePage<SharedProps>().props;
    const [view, setView] = useViewWidth();
    const [align] = useViewAlign();
    const width = viewWidthClass(view, 'info');
    const status = flash.status ? (
        <Alert variant="info" announce>
            {flash.status}
        </Alert>
    ) : null;

    if (narrow) {
        return (
            <div className="flex min-h-screen flex-col">
                <Head title={title} />
                <main id="inhalt" className="flex flex-1 flex-col">
                    <AuthLayout
                        title={title}
                        brand="education"
                        suffix="Sign"
                        className="flex-1"
                    >
                        <div className="flex flex-col gap-4">
                            {status}
                            {children}
                        </div>
                    </AuthLayout>
                </main>
                <SiteFooter />
            </div>
        );
    }

    return (
        <div className="flex min-h-screen flex-col">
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
            <InertiaLinks>
                <AppHeader
                    product="Sign"
                    brand="education"
                    currentModule="sign"
                    homeUrl="/"
                >
                    <Link
                        href={auth ? '/ablage' : '/anmelden'}
                        className={cn(
                            'text-sm font-medium whitespace-nowrap hover:underline',
                            FOCUS_RING,
                        )}
                    >
                        {auth ? 'Meine Ablage' : 'Anmelden'}
                    </Link>
                    <HeaderTools
                        pages={PUBLIC_PAGES.map((p) => ({
                            label: p.label,
                            href: p.path,
                        }))}
                        view={view}
                        onViewChange={setView}
                    />
                </AppHeader>
            </InertiaLinks>
            <main
                id="inhalt"
                className={cn(
                    'flex w-full min-w-0 flex-1 flex-col gap-6 p-4 sm:p-6',
                    viewAlignClass(align, false),
                    width,
                )}
            >
                <h1 className="text-2xl font-semibold tracking-tight">
                    {title}
                </h1>
                {status}
                {children}
            </main>
            <SiteFooter
                widthClassName={width}
                alignClassName={viewAlignClass(align, false)}
            />
        </div>
    );
}
