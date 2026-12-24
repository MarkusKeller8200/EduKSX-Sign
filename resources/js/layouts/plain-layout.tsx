import { Head, Link, usePage } from '@inertiajs/react';
import { Alert, BrandWordmark, cn } from '@eduksx/ui';
import type { ReactNode } from 'react';
import SiteFooter from '@/components/site-footer';
import { FOCUS_RING } from '@/lib/focus';
import type { SharedProps } from '@/types/shared';

/** Schlanker Rahmen ohne Menü: Anmeldung (schmal) sowie Start, Hilfe und Rechtliches. */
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
    const width = narrow ? 'max-w-md' : 'max-w-4xl';

    return (
        <div className="flex min-h-screen flex-col">
            <Head title={title} />
            <header className="border-b border-border">
                <div
                    className={cn(
                        'mx-auto flex items-center justify-between gap-4 px-6 py-3',
                        width,
                    )}
                >
                    <Link
                        href="/"
                        className={FOCUS_RING}
                        aria-label="EduKSX-Sign, Startseite"
                    >
                        <BrandWordmark brand="education" suffix="Sign" />
                    </Link>
                    {narrow ? null : (
                        <nav
                            aria-label="Hauptnavigation"
                            className="flex gap-4 text-sm"
                        >
                            <Link
                                href="/hilfe"
                                className={cn('hover:underline', FOCUS_RING)}
                            >
                                Hilfe
                            </Link>
                            <Link
                                href={auth ? '/ablage' : '/anmelden'}
                                className={cn(
                                    'font-medium hover:underline',
                                    FOCUS_RING,
                                )}
                            >
                                {auth ? 'Meine Ablage' : 'Anmelden'}
                            </Link>
                        </nav>
                    )}
                </div>
            </header>
            <main
                id="inhalt"
                className={cn(
                    'mx-auto flex w-full flex-1 flex-col gap-6 p-6',
                    width,
                )}
            >
                <h1 className="text-2xl font-semibold tracking-tight">
                    {title}
                </h1>
                {flash.status ? (
                    <Alert variant="info" announce>
                        {flash.status}
                    </Alert>
                ) : null}
                {children}
            </main>
            <SiteFooter alignClassName="mx-auto" widthClassName="max-w-4xl" />
        </div>
    );
}
