/** Passkeys über die JSON-Hilfen des Browsers (WebAuthn Level 3). */
export const passkeysSupported = (): boolean =>
    typeof PublicKeyCredential !== 'undefined' &&
    'parseCreationOptionsFromJSON' in PublicKeyCredential &&
    'parseRequestOptionsFromJSON' in PublicKeyCredential;

const post = async (url: string, body?: object): Promise<Response> =>
    fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-XSRF-TOKEN': decodeURIComponent(
                /(?:^|; )XSRF-TOKEN=([^;]+)/.exec(document.cookie)?.[1] ?? '',
            ),
        },
        body: JSON.stringify(body ?? {}),
    });

const options = async <T>(url: string): Promise<T> => {
    const response = await post(url);
    if (!response.ok) {
        throw new Error('options');
    }
    const json = (await response.json()) as T & { publicKey?: T };

    return json.publicKey ?? json;
};

const serialize = (credential: Credential | null): string => {
    if (!(credential instanceof PublicKeyCredential)) {
        throw new Error('credential');
    }

    return JSON.stringify(credential.toJSON());
};

/** Passkey anlegen; liefert die Antwort für den Server. */
export async function createPasskey(): Promise<string> {
    const publicKey = PublicKeyCredential.parseCreationOptionsFromJSON(
        await options<PublicKeyCredentialCreationOptionsJSON>(
            '/konto/passkeys/optionen',
        ),
    );

    return serialize(await navigator.credentials.create({ publicKey }));
}

/** Mit Passkey anmelden; liefert die Adresse der nächsten Seite. */
export async function signInWithPasskey(): Promise<string> {
    const publicKey = PublicKeyCredential.parseRequestOptionsFromJSON(
        await options<PublicKeyCredentialRequestOptionsJSON>(
            '/anmelden/passkey/optionen',
        ),
    );
    const credential = serialize(
        await navigator.credentials.get({ publicKey }),
    );
    const response = await post('/anmelden/passkey', { credential });
    if (!response.ok) {
        throw new Error('login');
    }

    return ((await response.json()) as { next: string }).next;
}
