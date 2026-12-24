import { Button, Field, Input } from '@eduksx/ui';
import { UserPlus } from '@eduksx/ui/lucide';
import { useEffect, useState } from 'react';
import { api } from '@/lib/api';

export type Person = {
    user_id: string | null;
    display_name: string;
    email: string;
};

/** Personen der Schule nach Namen oder E-Mail suchen und hinzufügen. */
export default function PersonSearch({
    exclude,
    onAdd,
}: {
    exclude: string[];
    onAdd: (person: Person) => void;
}) {
    const [query, setQuery] = useState('');
    const [found, setFound] = useState<{
        query: string;
        people: Person[];
    } | null>(null);
    const term = query.trim();

    useEffect(() => {
        if (term.length < 2) {
            return;
        }
        let gone = false;
        const timer = window.setTimeout(() => {
            api<Person[]>(
                'GET',
                `/org/people?q=${encodeURIComponent(term)}`,
            ).then(
                (people) => {
                    if (!gone) {
                        setFound({ query: term, people });
                    }
                },
                () => undefined,
            );
        }, 250);

        return () => {
            gone = true;
            window.clearTimeout(timer);
        };
    }, [term]);

    const people =
        term.length >= 2 && found?.query === term
            ? found.people.filter((p) => !exclude.includes(p.user_id ?? ''))
            : null;

    return (
        <div className="flex flex-col gap-2">
            <Field
                label="Person hinzufügen"
                hint="Name oder E-Mail-Adresse, mindestens zwei Zeichen"
            >
                <Input
                    type="search"
                    autoComplete="off"
                    value={query}
                    onChange={(e) => setQuery(e.target.value)}
                />
            </Field>
            <div aria-live="polite">
                {people?.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Niemand gefunden. Unterschreiben können Personen mit
                        einem Konto in EduKSX-Sign.
                    </p>
                ) : null}
                <ul className="flex flex-col gap-1">
                    {people?.map((person) => (
                        <li
                            key={person.user_id}
                            className="flex items-center gap-3 rounded-md border border-border p-2"
                        >
                            <span className="min-w-0 flex-1 text-sm">
                                <span className="block font-medium wrap-anywhere">
                                    {person.display_name}
                                </span>
                                <span className="block wrap-anywhere text-muted-foreground">
                                    {person.email}
                                </span>
                            </span>
                            <Button
                                size="sm"
                                variant="outline"
                                icon={<UserPlus aria-hidden />}
                                aria-label={`${person.display_name} hinzufügen`}
                                onClick={() => {
                                    onAdd(person);
                                    setQuery('');
                                }}
                            >
                                Hinzufügen
                            </Button>
                        </li>
                    ))}
                </ul>
            </div>
        </div>
    );
}
