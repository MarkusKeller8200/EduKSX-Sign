import { router, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    CodeBlock,
    Dialog,
    Field,
    Input,
    MoreMenu,
    NativeSelect,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { UserPlus } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { PageBand, TablePanel } from '@/components/page-layout';
import AppShell from '@/layouts/app-shell';
import { date } from '@/lib/format';
import type { SharedProps } from '@/types/shared';

type Account = {
    id: string;
    name: string;
    email: string;
    role: string;
    role_label: string;
    is_active: boolean;
    is_emergency: boolean;
    has_second_factor: boolean;
    deletion_at: string | null;
};
type Confirm = {
    title: string;
    text: string;
    label: string;
    action: () => void;
};

export default function Users({
    users,
    roles,
    startAccess,
}: {
    users: Account[];
    roles: Record<string, string>;
    startAccess: { email: string; password: string } | null;
}) {
    const { auth, errors } = usePage<SharedProps>().props;
    const [editing, setEditing] = useState<Account | 'new' | null>(null);
    const [confirm, setConfirm] = useState<Confirm | null>(null);

    return (
        <AppShell title="Konten">
            <PageBand
                title="Konten"
                actions={
                    <Button
                        icon={<UserPlus aria-hidden />}
                        onClick={() => setEditing('new')}
                    >
                        Konto anlegen
                    </Button>
                }
            >
                {users.length} Konten. Änderungen verlangen eine frische
                Bestätigung mit Code und stehen im Sicherheitsprotokoll.
            </PageBand>
            {startAccess ? (
                <Alert variant="success" title="Startzugang" announce>
                    <p className="mb-2">
                        Diese Angaben erscheinen nur einmal. Bitte der Person
                        auf sicherem Weg übergeben; sie wählt bei der ersten
                        Anmeldung ein eigenes Passwort.
                    </p>
                    <CodeBlock
                        code={`${startAccess.email}\n${startAccess.password}`}
                        title="E-Mail und Startpasswort"
                    />
                </Alert>
            ) : null}
            {errors.action ? (
                <Alert variant="destructive" announce>
                    {errors.action}
                </Alert>
            ) : null}
            <TablePanel>
                <Table scrollLabel="Konten">
                    <TableHeader>
                        <TableRow>
                            <TableHead>Name</TableHead>
                            <TableHead>Rolle</TableHead>
                            <TableHead>Stand</TableHead>
                            <TableHead>
                                <span className="sr-only">Aktionen</span>
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {users.map((u) => (
                            <TableRow key={u.id}>
                                <TableCell>
                                    <span className="block font-medium">
                                        {u.name}
                                    </span>
                                    <span className="block text-sm text-muted-foreground">
                                        {u.email}
                                    </span>
                                </TableCell>
                                <TableCell>
                                    {u.is_emergency
                                        ? 'Notfallkonto'
                                        : u.role_label}
                                </TableCell>
                                <TableCell>
                                    <Badge
                                        variant={
                                            !u.is_active
                                                ? 'secondary'
                                                : u.has_second_factor
                                                  ? 'success'
                                                  : 'outline'
                                        }
                                    >
                                        {!u.is_active
                                            ? 'gesperrt'
                                            : u.has_second_factor
                                              ? 'aktiv'
                                              : 'noch nicht angemeldet'}
                                    </Badge>
                                    {u.deletion_at ? (
                                        <span className="mt-1 block text-sm text-muted-foreground">
                                            Löschung ab {date(u.deletion_at)}
                                        </span>
                                    ) : null}
                                </TableCell>
                                <TableCell className="text-right">
                                    {u.is_emergency ? null : (
                                        <MoreMenu
                                            label={`Aktionen für ${u.name}`}
                                            items={[
                                                {
                                                    id: 'edit',
                                                    label: 'Name und Rolle ändern',
                                                    onSelect: () =>
                                                        setEditing(u),
                                                },
                                                {
                                                    id: 'reset',
                                                    label: 'Zugang zurücksetzen',
                                                    onSelect: () =>
                                                        setConfirm({
                                                            title: `Zugang von ${u.name} zurücksetzen?`,
                                                            text: 'Passwort, Authenticator und Passkeys werden ungültig. Es entsteht ein neues Startpasswort. Die Dokumente bleiben.',
                                                            label: 'Zurücksetzen',
                                                            action: () =>
                                                                router.post(
                                                                    `/admin/konten/${u.id}/zuruecksetzen`,
                                                                ),
                                                        }),
                                                },
                                                ...(u.id !== auth?.user.id
                                                    ? [
                                                          u.is_active
                                                              ? {
                                                                    id: 'lock',
                                                                    label: 'Sperren',
                                                                    separatorBefore: true,
                                                                    onSelect:
                                                                        () =>
                                                                            setConfirm(
                                                                                {
                                                                                    title: `${u.name} sperren?`,
                                                                                    text: 'Die Person wird abgemeldet und kann sich nicht mehr anmelden. Bleibt das Konto gesperrt, wird es nach der eingestellten Frist mit allen Dokumenten gelöscht. Sie erhalten vorher eine E-Mail.',
                                                                                    label: 'Sperren',
                                                                                    action: () =>
                                                                                        router.put(
                                                                                            `/admin/konten/${u.id}/status`,
                                                                                            {
                                                                                                active: false,
                                                                                            },
                                                                                        ),
                                                                                },
                                                                            ),
                                                                }
                                                              : {
                                                                    id: 'unlock',
                                                                    label: 'Entsperren',
                                                                    separatorBefore: true,
                                                                    onSelect:
                                                                        () =>
                                                                            router.put(
                                                                                `/admin/konten/${u.id}/status`,
                                                                                {
                                                                                    active: true,
                                                                                },
                                                                            ),
                                                                },
                                                          ...(u.is_active
                                                              ? []
                                                              : [
                                                                    {
                                                                        id: 'delete',
                                                                        label: 'Löschen',
                                                                        destructive: true,
                                                                        onSelect:
                                                                            () =>
                                                                                setConfirm(
                                                                                    {
                                                                                        title: `${u.name} löschen?`,
                                                                                        text: 'Konto und ganze Ablage verschwinden endgültig, auch unterschriebene Dokumente. Bitte vorher klären, was aufbewahrt werden muss.',
                                                                                        label: 'Endgültig löschen',
                                                                                        action: () =>
                                                                                            router.delete(
                                                                                                `/admin/konten/${u.id}`,
                                                                                            ),
                                                                                    },
                                                                                ),
                                                                    },
                                                                ]),
                                                      ]
                                                    : []),
                                            ]}
                                        />
                                    )}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </TablePanel>
            {editing ? (
                <AccountDialog
                    account={editing === 'new' ? null : editing}
                    roles={roles}
                    onClose={() => setEditing(null)}
                />
            ) : null}
            <AlertDialog
                open={confirm !== null}
                onOpenChange={() => setConfirm(null)}
                title={confirm?.title ?? ''}
                description={confirm?.text}
                confirmLabel={confirm?.label ?? ''}
                onConfirm={() => {
                    confirm?.action();
                    setConfirm(null);
                }}
            />
        </AppShell>
    );
}

function AccountDialog({
    account,
    roles,
    onClose,
}: {
    account: Account | null;
    roles: Record<string, string>;
    onClose: () => void;
}) {
    const form = useForm({
        name: account?.name ?? '',
        email: account?.email ?? '',
        role: account?.role ?? 'staff',
    });

    return (
        <Dialog
            open
            onOpenChange={onClose}
            title={account ? 'Name und Rolle ändern' : 'Konto anlegen'}
            footer={
                <>
                    <Button variant="outline" onClick={onClose}>
                        Abbrechen
                    </Button>
                    <Button
                        type="submit"
                        form="account-form"
                        loading={form.processing}
                    >
                        {account ? 'Speichern' : 'Anlegen'}
                    </Button>
                </>
            }
        >
            <form
                id="account-form"
                className="flex flex-col gap-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    const options = { onSuccess: onClose };
                    if (account) {
                        form.put(`/admin/konten/${account.id}`, options);
                    } else {
                        form.post('/admin/konten', options);
                    }
                }}
            >
                <Field label="Name" error={form.errors.name} required>
                    <Input
                        value={form.data.name}
                        maxLength={120}
                        onChange={(e) => form.setData('name', e.target.value)}
                    />
                </Field>
                {account ? null : (
                    <Field
                        label="E-Mail-Adresse"
                        error={form.errors.email}
                        required
                    >
                        <Input
                            type="email"
                            value={form.data.email}
                            onChange={(e) =>
                                form.setData('email', e.target.value)
                            }
                        />
                    </Field>
                )}
                <Field label="Rolle" error={form.errors.role} required>
                    <NativeSelect
                        value={form.data.role}
                        onChange={(e) => form.setData('role', e.target.value)}
                    >
                        {Object.entries(roles).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
            </form>
        </Dialog>
    );
}
