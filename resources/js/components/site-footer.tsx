import { usePage } from '@inertiajs/react';
import { AppFooter } from '@eduksx/ui';
import { stageLabel } from '@/lib/app-stage';
import type { SharedProps } from '@/types/shared';

/** Fusszeile aller Seiten mit Version, Hilfe, Rechtlichem und Quellcode (AGPL-3.0 §13). */
export default function SiteFooter({
    widthClassName,
    alignClassName,
}: {
    widthClassName?: string;
    alignClassName?: string;
}) {
    const { footer } = usePage<SharedProps>().props;

    return (
        <AppFooter
            {...footer}
            stage={stageLabel(footer.stage) ?? 'stabil'}
            widthClassName={widthClassName}
            alignClassName={alignClassName}
        />
    );
}
