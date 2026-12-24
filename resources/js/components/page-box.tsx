import { cn } from '@eduksx/ui';
import { Move, X } from '@eduksx/ui/lucide';
import type { KeyboardEvent, PointerEvent, ReactNode } from 'react';
import type { Box } from '@/types/shared';

const clamp = (value: number, min: number, max: number): number =>
    Math.min(max, Math.max(min, value));
const round = (value: number): number => Math.round(value * 100) / 100;

/**
 * Verschiebbarer Rahmen auf einer PDF-Seite. Mit der Maus oder dem Finger ziehen, unten rechts Grösse ändern; mit der
 * Tastatur: Pfeiltasten verschieben, mit Umschalt Grösse ändern, Entfernen löscht.
 *
 * `quiet` lässt den Rahmen weg und zeigt die Griffe nur am gewählten Element, `grip` gibt einen Griff zum Verschieben, wenn der Inhalt die
 * Fläche füllt, `onTap` reagiert auf Klick ohne Ziehen, Leertaste und Eingabe.
 */
export default function PageBox({
    box,
    label,
    minWidth = 3,
    minHeight = 1.5,
    disabled = false,
    selected = false,
    quiet = false,
    grip = false,
    className,
    onTap,
    onChange,
    onSelect,
    onRemove,
    children,
}: {
    box: Box;
    label: string;
    minWidth?: number;
    minHeight?: number;
    disabled?: boolean;
    selected?: boolean;
    quiet?: boolean;
    grip?: boolean;
    onTap?: () => void;
    className?: string;
    onChange?: (box: Box) => void;
    onSelect?: () => void;
    onRemove?: () => void;
    children?: ReactNode;
}) {
    const place = (dx: number, dy: number): void =>
        onChange?.({
            ...box,
            x_percent: round(
                clamp(box.x_percent + dx, 0, 100 - box.width_percent),
            ),
            y_percent: round(
                clamp(box.y_percent + dy, 0, 100 - box.height_percent),
            ),
        });
    const resize = (dw: number, dh: number): void =>
        onChange?.({
            ...box,
            width_percent: round(
                clamp(box.width_percent + dw, minWidth, 100 - box.x_percent),
            ),
            height_percent: round(
                clamp(box.height_percent + dh, minHeight, 100 - box.y_percent),
            ),
        });

    const drag = (
        event: PointerEvent<HTMLElement>,
        apply: (dx: number, dy: number) => void,
        tap?: () => void,
    ): void => {
        if (disabled || event.button !== 0) {
            return;
        }
        const page = event.currentTarget.closest<HTMLElement>('[data-page]');
        if (!page) {
            return;
        }
        event.preventDefault();
        event.stopPropagation();
        onSelect?.();
        const target = event.currentTarget;
        target.focus();
        target.setPointerCapture(event.pointerId);
        const area = page.getBoundingClientRect();
        const [startX, startY] = [event.clientX, event.clientY];
        let moved = tap === undefined;
        const move = (e: globalThis.PointerEvent): void => {
            const [dx, dy] = [e.clientX - startX, e.clientY - startY];
            // ein Finger wackelt: erst ab 4 Pixeln ist es Ziehen
            moved ||= Math.hypot(dx, dy) >= 4;
            if (moved) {
                apply((dx / area.width) * 100, (dy / area.height) * 100);
            }
        };
        const end = (e: globalThis.PointerEvent): void => {
            if (!moved && e.type === 'pointerup') {
                tap?.();
            }
            target.removeEventListener('pointermove', move);
            target.removeEventListener('pointerup', end);
            target.removeEventListener('pointercancel', end);
        };
        target.addEventListener('pointermove', move);
        target.addEventListener('pointerup', end);
        target.addEventListener('pointercancel', end);
    };

    const keys = (event: KeyboardEvent<HTMLElement>): void => {
        if (disabled || event.target !== event.currentTarget) {
            return;
        }
        if (onTap && (event.key === ' ' || event.key === 'Enter')) {
            event.preventDefault();
            onTap();
            return;
        }
        const step = event.altKey ? 0.2 : 1;
        const moves: Record<string, [number, number]> = {
            ArrowLeft: [-step, 0],
            ArrowRight: [step, 0],
            ArrowUp: [0, -step],
            ArrowDown: [0, step],
        };
        const delta = moves[event.key];
        if (delta) {
            event.preventDefault();
            (event.shiftKey ? resize : place)(...delta);
        } else if (event.key === 'Delete' || event.key === 'Backspace') {
            event.preventDefault();
            onRemove?.();
        }
    };

    return (
        <div
            role="group"
            aria-label={
                disabled
                    ? label
                    : `${label}. ${onTap ? 'Leertaste kreuzt an, ' : ''}Pfeiltasten verschieben, mit Umschalt Grösse ändern, Entfernen löscht.`
            }
            tabIndex={disabled ? undefined : 0}
            onPointerDown={(e) => drag(e, place, onTap)}
            onKeyDown={keys}
            onFocus={onSelect}
            className={cn(
                'absolute flex items-center overflow-visible text-black',
                quiet ? '' : 'rounded-sm border-2',
                disabled ? '' : 'cursor-move touch-none',
                'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring',
                selected && 'ring-2 ring-ring',
                className,
            )}
            style={{
                left: `${box.x_percent}%`,
                top: `${box.y_percent}%`,
                width: `${box.width_percent}%`,
                height: `${box.height_percent}%`,
            }}
        >
            {children}
            {disabled || (quiet && !selected) ? null : (
                <>
                    {grip ? (
                        <span
                            aria-hidden
                            onPointerDown={(e) => drag(e, place)}
                            className="absolute -top-3 -left-3 flex size-6 cursor-move touch-none items-center justify-center rounded-full bg-primary text-primary-foreground"
                        >
                            <Move className="size-3.5" />
                        </span>
                    ) : null}
                    <span
                        aria-hidden
                        onPointerDown={(e) => drag(e, resize)}
                        className="absolute -right-2 -bottom-2 size-4 cursor-nwse-resize touch-none rounded-full border-2 border-white bg-primary"
                    />
                    {onRemove ? (
                        <button
                            type="button"
                            aria-label={`${label} entfernen`}
                            onPointerDown={(e) => e.stopPropagation()}
                            onClick={onRemove}
                            className="absolute -top-3 -right-3 flex size-6 cursor-pointer items-center justify-center rounded-full bg-foreground text-background focus-visible:outline-2 focus-visible:outline-ring"
                        >
                            <X className="size-3.5" aria-hidden />
                        </button>
                    ) : null}
                </>
            )}
        </div>
    );
}

/** Klickfläche über der ganzen Seite, um etwas an einer Stelle einzufügen. */
export function PlaceLayer({
    label,
    onPlace,
}: {
    label: string;
    onPlace: (x: number, y: number) => void;
}) {
    return (
        <button
            type="button"
            aria-label={label}
            className="absolute inset-0 cursor-crosshair bg-primary/5 focus-visible:outline-2 focus-visible:outline-ring"
            onClick={(event) => {
                const area = event.currentTarget.getBoundingClientRect();
                // Tastatur (kein Zeiger): Mitte der Seite
                if (event.detail === 0) {
                    onPlace(50, 50);
                } else {
                    onPlace(
                        ((event.clientX - area.left) / area.width) * 100,
                        ((event.clientY - area.top) / area.height) * 100,
                    );
                }
            }}
        />
    );
}
