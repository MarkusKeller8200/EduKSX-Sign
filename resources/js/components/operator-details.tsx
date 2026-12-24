import { usePage } from '@inertiajs/react';

export type OperatorData = {
    name: string;
    address: string;
    contact: string;
    privacy_contact: string;
};

const LABELS: Record<keyof OperatorData, string> = {
    name: 'Schule',
    address: 'Anschrift',
    contact: 'Kontakt',
    privacy_contact: 'Kontakt für den Datenschutz',
};

/** Angaben zur Betreiberin aus «Administration › Angaben der Schule»; fehlende Angaben sind als solche erkennbar. */
export default function OperatorDetails({
    fields,
}: {
    fields: (keyof OperatorData)[];
}) {
    const { operator } = usePage<{ operator: OperatorData }>().props;
    const missing = fields.filter((f) => !operator[f]);

    return (
        <>
            {missing.length < fields.length ? (
                <dl className="grid gap-x-6 gap-y-2 sm:grid-cols-[max-content_1fr]">
                    {fields
                        .filter((f) => operator[f])
                        .map((f) => (
                            <div key={f} className="contents">
                                <dt className="text-muted-foreground">
                                    {LABELS[f]}
                                </dt>
                                <dd className="wrap-anywhere">{operator[f]}</dd>
                            </div>
                        ))}
                </dl>
            ) : null}
            {missing.length > 0 ? (
                <p className="text-muted-foreground">
                    Noch nicht erfasst:{' '}
                    {missing.map((f) => LABELS[f]).join(', ')}. Die
                    Administration trägt das unter «Angaben der Schule» ein.
                </p>
            ) : null}
        </>
    );
}
