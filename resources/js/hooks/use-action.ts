import { router } from '@inertiajs/react';
import { useToast } from '@eduksx/ui';
import { useState } from 'react';
import { messageOf } from '@/lib/api';

/**
 * Aktion über die API ausführen: sperrt während der Ausführung, zeigt Fehler als Meldung und lädt danach die Angaben
 * der Seite neu.
 */
export function useAction(): {
    busy: boolean;
    run: (
        action: () => Promise<unknown>,
        done?: string,
        reload?: boolean,
    ) => Promise<boolean>;
} {
    const { toast } = useToast();
    const [busy, setBusy] = useState(false);
    const run = async (
        action: () => Promise<unknown>,
        done?: string,
        reload = true,
    ): Promise<boolean> => {
        setBusy(true);
        let ok = true;
        try {
            await action();
            if (done) {
                toast({ title: done, variant: 'success' });
            }
        } catch (error) {
            ok = false;
            toast({
                title: messageOf(error),
                variant: 'destructive',
                duration: 10000,
            });
        }
        setBusy(false);
        if (reload) {
            router.reload();
        }

        return ok;
    };

    return { busy, run };
}
