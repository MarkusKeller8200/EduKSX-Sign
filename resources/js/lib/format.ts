const DATE = new Intl.DateTimeFormat('de-CH', {
    dateStyle: 'medium',
    timeZone: 'Europe/Zurich',
});
const DATE_TIME = new Intl.DateTimeFormat('de-CH', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'Europe/Zurich',
});

export const date = (iso: string | null | undefined): string =>
    iso ? DATE.format(new Date(iso)) : '–';

export const dateTime = (iso: string | null | undefined): string =>
    iso ? DATE_TIME.format(new Date(iso)) : '–';

/** Heutiges Datum in Zürich als «JJJJ-MM-TT». */
export const today = (): string =>
    new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Zurich' }).format(
        new Date(),
    );

export const isOverdue = (dueOn: string | null): boolean =>
    dueOn !== null && dueOn < today();
