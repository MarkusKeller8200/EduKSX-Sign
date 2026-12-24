import type { BadgeVariant } from '@eduksx/ui';

/** Farbe zum Stand; der Text steht immer daneben. */
export const STATUS_VARIANT: Record<string, BadgeVariant> = {
    editable: 'outline',
    in_signing: 'info',
    signed: 'success',
    sealed: 'success',
    draft: 'outline',
    running: 'info',
    completed: 'success',
    declined: 'destructive',
    withdrawn: 'secondary',
    expired: 'warning',
    failed: 'destructive',
    open: 'info',
    notified: 'info',
    approved: 'success',
};
