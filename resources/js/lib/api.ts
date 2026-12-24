/** Aufrufe der JSON-API (/api/v1) mit der Sitzung der Person. Fehler kommen als `ApiError` mit deutscher Meldung. */
export class ApiError extends Error {
    constructor(
        message: string,
        readonly status: number,
        readonly code: string,
        readonly fields: Record<string, string[]>,
    ) {
        super(message);
    }
}

export type Versioned = { id: string; lock_version: number };

const xsrf = (): string =>
    decodeURIComponent(
        /(?:^|; )XSRF-TOKEN=([^;]+)/.exec(document.cookie)?.[1] ?? '',
    );

type Problem = {
    title?: string;
    detail?: string;
    code?: string;
    errors?: Record<string, string[]>;
};

async function failure(response: Response): Promise<ApiError> {
    let problem: Problem = {};
    try {
        problem = (await response.json()) as Problem;
    } catch {
        // keine lesbare Antwort: allgemeine Meldung unten
    }
    if (response.status === 401 || response.status === 419) {
        return new ApiError(
            'Sie sind nicht mehr angemeldet. Bitte die Seite neu laden.',
            response.status,
            'unauthenticated',
            {},
        );
    }
    if (response.status === 412) {
        return new ApiError(
            'Inzwischen wurde etwas geändert. Bitte die Seite neu laden und nochmals versuchen.',
            412,
            'changed',
            {},
        );
    }
    const first = Object.values(problem.errors ?? {})[0]?.[0];
    return new ApiError(
        first ??
            problem.detail ??
            problem.title ??
            'Das hat nicht geklappt. Bitte nochmals versuchen.',
        response.status,
        problem.code ?? 'error',
        problem.errors ?? {},
    );
}

export async function api<T>(
    method: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE',
    path: string,
    body?: object,
    version?: Versioned,
): Promise<T> {
    const headers: Record<string, string> = { Accept: 'application/json' };
    if (method !== 'GET') {
        headers['X-XSRF-TOKEN'] = xsrf();
    }
    if (version) {
        headers['If-Match'] = `"${version.id}.${version.lock_version}"`;
    }
    let payload: BodyInit | undefined;
    if (body instanceof FormData) {
        payload = body;
    } else if (body) {
        headers['Content-Type'] = 'application/json';
        payload = JSON.stringify(body);
    }
    let response: Response;
    try {
        response = await fetch(`/api/v1${path}`, {
            method,
            headers,
            ...(payload === undefined ? {} : { body: payload }),
            credentials: 'same-origin',
        });
    } catch {
        throw new ApiError(
            'Keine Verbindung zum Server. Bitte nochmals versuchen.',
            0,
            'offline',
            {},
        );
    }
    if (!response.ok) {
        throw await failure(response);
    }
    if (response.status === 204) {
        return undefined as T;
    }

    return ((await response.json()) as { data: T }).data;
}

/** Datei holen und im Browser speichern; Fehler kommen als `ApiError` statt als leere Seite. */
export async function download(path: string, name: string): Promise<void> {
    let response: Response;
    try {
        response = await fetch(`/api/v1${path}`, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json, application/pdf' },
        });
    } catch {
        throw new ApiError(
            'Keine Verbindung zum Server. Bitte nochmals versuchen.',
            0,
            'offline',
            {},
        );
    }
    if (!response.ok) {
        throw await failure(response);
    }
    const url = URL.createObjectURL(await response.blob());
    const link = document.createElement('a');
    link.href = url;
    link.download = name;
    link.click();
    // Safari liest die Adresse erst nach dem Klick
    setTimeout(() => URL.revokeObjectURL(url), 60_000);
}

/** Hochladen mit Fortschritt (0 bis 100). */
export function upload<T>(
    path: string,
    form: FormData,
    onProgress: (percent: number) => void,
): Promise<T> {
    return new Promise((resolve, reject) => {
        const request = new XMLHttpRequest();
        request.open('POST', `/api/v1${path}`);
        request.setRequestHeader('Accept', 'application/json');
        request.setRequestHeader('X-XSRF-TOKEN', xsrf());
        request.upload.addEventListener('progress', (event) => {
            if (event.lengthComputable) {
                onProgress(Math.round((event.loaded / event.total) * 100));
            }
        });
        request.addEventListener('error', () =>
            reject(
                new ApiError(
                    'Die Verbindung wurde unterbrochen.',
                    0,
                    'offline',
                    {},
                ),
            ),
        );
        request.addEventListener('load', () => {
            if (request.status === 413) {
                reject(
                    new ApiError('Die Datei ist zu gross.', 413, 'large', {}),
                );
                return;
            }
            const response = new Response(request.responseText, {
                status: request.status,
            });
            if (response.ok) {
                void response
                    .json()
                    .then(
                        (json) => resolve((json as { data: T }).data),
                        reject,
                    );
            } else {
                void failure(response).then(reject);
            }
        });
        request.send(form);
    });
}

export const messageOf = (error: unknown): string =>
    error instanceof ApiError
        ? error.message
        : 'Das hat nicht geklappt. Bitte nochmals versuchen.';
