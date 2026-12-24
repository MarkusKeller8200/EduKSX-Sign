import { router } from '@inertiajs/react';
import {
    APPEARANCE_COMMAND,
    AppearanceButton,
    ColorSchemeToggle,
    CommandPaletteButton,
    ContrastToggle,
    useColorScheme,
    useContrast,
    ViewAlignToggle,
} from '@eduksx/ui';
import type { CommandItem, ViewWidth } from '@eduksx/ui';
import { useMemo } from 'react';
import ViewWidthTabs from '@/components/view-width-tabs';

export type SearchPage = { label: string; href: string };

/**
 * Werkzeuge rechts in der Kopfzeile, gleich wie in den anderen Modulen: Suche, Ansicht, Farbschema, Kontrast und
 * Erscheinungsbild. Alle Wahlen liegen nur im Browser. Die Suche findet Seiten, nie Dokumente oder Personen.
 */
export default function HeaderTools({
    pages,
    view,
    onViewChange,
}: {
    pages: SearchPage[];
    view?: ViewWidth;
    onViewChange?: (view: ViewWidth) => void;
}) {
    const [scheme, setScheme] = useColorScheme();
    const [contrast, setContrast] = useContrast();
    const items = useMemo<CommandItem[]>(
        () => [
            ...pages.map((page, index) => ({
                id: `seite:${page.href}`,
                group: 'Seiten',
                label: page.label,
                suggested: index < 5,
                onSelect: () => router.visit(page.href),
            })),
            {
                id: 'farbschema:light',
                group: 'Einstellungen',
                label: 'Farbschema: Hell',
                onSelect: () => setScheme('light'),
            },
            {
                id: 'farbschema:dark',
                group: 'Einstellungen',
                label: 'Farbschema: Dunkel',
                onSelect: () => setScheme('dark'),
            },
            {
                id: 'kontrast',
                group: 'Einstellungen',
                label: contrast
                    ? 'Kontrastmodus ausschalten'
                    : 'Kontrastmodus einschalten',
                onSelect: () => setContrast(!contrast),
            },
            APPEARANCE_COMMAND,
        ],
        [pages, contrast, setScheme, setContrast],
    );

    return (
        <>
            <CommandPaletteButton items={items} />
            {view && onViewChange ? (
                <>
                    <ViewWidthTabs
                        value={view}
                        onChange={onViewChange}
                        className="hidden lg:inline-flex"
                    />
                    <ViewAlignToggle
                        sideNav
                        className="hidden lg:inline-flex"
                    />
                </>
            ) : null}
            <ColorSchemeToggle value={scheme} onChange={setScheme} />
            <ContrastToggle value={contrast} onChange={setContrast} />
            <AppearanceButton />
        </>
    );
}
