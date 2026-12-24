import { createInertiaApp } from '@inertiajs/react';
import {
    COLOR_SCHEMES,
    COLOR_SCHEME_STORAGE_KEY,
    resolveDark,
    ToastProvider,
} from '@eduksx/ui';
import type { ColorScheme } from '@eduksx/ui';

const appName = import.meta.env.VITE_APP_NAME || 'EduKSX-Sign';
const pages = import.meta.glob('./pages/**/*.tsx');

void createInertiaApp({
    resolve: async (name: string) => {
        const loader = pages[`./pages/${name}.tsx`];
        if (!loader) {
            throw new Error(`Seite nicht gefunden: ${name}`);
        }
        const module = (await loader()) as { default?: unknown };

        return (module.default ?? module) as never;
    },
    title: (title) => (title ? `${title} – ${appName}` : appName),
    withApp: (app) => <ToastProvider>{app}</ToastProvider>,
    strictMode: true,
});

/** «Wie System» folgt dem Betriebssystem auch auf Seiten ohne Umschalter (Anmeldung, Start). */
window
    .matchMedia('(prefers-color-scheme: dark)')
    .addEventListener('change', () => {
        let scheme: ColorScheme = 'system';
        try {
            const stored = window.localStorage.getItem(
                COLOR_SCHEME_STORAGE_KEY,
            );
            if (COLOR_SCHEMES.includes(stored as ColorScheme)) {
                scheme = stored as ColorScheme;
            }
        } catch {
            // gesperrter Speicher: «Wie System»
        }
        const dark = resolveDark(scheme);
        document.documentElement.classList.toggle('dark', dark);
        document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
    });
