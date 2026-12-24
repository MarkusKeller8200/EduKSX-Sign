import { FullscreenButton, ViewWidthToggle } from '@eduksx/ui';
import type { ViewWidth } from '@eduksx/ui';

/** Umschalter der Ansicht und Vollbild aus `@eduksx/ui`; den Zustand hält das Layout. Auf dem Handy ausgeblendet. */
export default function ViewWidthTabs({
    value,
    onChange,
    className = '',
}: {
    value: ViewWidth;
    onChange: (view: ViewWidth) => void;
    className?: string;
}) {
    return (
        <div className={`items-center gap-2 ${className}`}>
            <ViewWidthToggle value={value} onChange={onChange} />
            <FullscreenButton />
        </div>
    );
}
