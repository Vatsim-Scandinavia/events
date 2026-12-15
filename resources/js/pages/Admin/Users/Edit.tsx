import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Plus, Trash2 } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { RoleBadges } from '@/components/admin-header';
import { useConfirm } from '@/components/confirm-dialog';
import { DetailList } from '@/components/detail-list';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { FieldError } from '@/components/ui/field';
import { NativeSelect } from '@/components/ui/native-select';
import AppLayout from '@/layouts/AppLayout';
import type { AdminUser } from '@/types/admin';
import type { Fir } from '@/types/inertia';

// Mirrors the props of App\Http\Controllers\Admin\UsersController@edit.
type Assignment = {
    id: number;
    role: string;
    // Null when the role applies Hub-wide.
    fir: Fir | null;
    canRemove: boolean;
};

type ControllerAccess = {
    id: number;
    // Null when it applies Hub-wide.
    fir: Fir | null;
    // Automatic: given by an Integration, which also takes it away.
    automatic: boolean;
    canRemove: boolean;
};

// The user's Controller Access, with which they may staff events.
type ControllerStatus = {
    administrator: boolean;
    // Their Controller Rating gives it to them Hub-wide.
    byRule: boolean;
    ruleInCharge: boolean;
    // The Integration deciding Controller Access, if one is.
    source: string | null;
    access: ControllerAccess[];
    // Where the signed-in user may give it manually: null for Hub-wide, otherwise a FIR's id.
    grantableIn: (number | null)[];
};

type AssignableRole = {
    id: number;
    name: string;
    permissions: string[];
    // Where the signed-in user may give it: null for Hub-wide, otherwise a FIR's id.
    grantableIn: (number | null)[];
    // Only ever given Hub-wide (see Roles::isHubWideOnly).
    hubWideOnly: boolean;
};

type EditUserProps = {
    user: AdminUser;
    assignments: Assignment[];
    roles: AssignableRole[];
    // The FIRs the signed-in user may give roles in.
    firs: (Fir & { id: number })[];
    controller: ControllerStatus;
};

const describe = (assignment: Assignment) =>
    assignment.fir ? `${assignment.role} in ${assignment.fir.icao}` : assignment.role;

export default function EditUser({ user, assignments, roles, firs, controller }: EditUserProps) {
    const confirm = useConfirm();
    const { auth, errors } = usePage().props;
    const isMe = auth.user?.id === user.id;
    const form = useForm({ role_id: '' as number | '', fir_id: '' as number | '' });
    const picked = roles.find((role) => role.id === form.data.role_id);
    const places = picked?.grantableIn ?? [];

    function add(event: FormEvent) {
        event.preventDefault();
        form.post(`/admin/users/${user.id}/roles`, { preserveScroll: true, onSuccess: () => form.reset() });
    }

    async function remove(assignment: Assignment) {
        const confirmed = await confirm(
            isMe
                ? {
                      title: `Remove ${describe(assignment)} from yourself?`,
                      description:
                          'You may lose access to pages you can open now, and someone else would have to give it back.',
                      confirmLabel: 'Remove',
                      destructive: true,
                  }
                : {
                      title: `Remove ${describe(assignment)}?`,
                      description: `${user.name} will no longer be able to do what it allows.`,
                      confirmLabel: 'Remove',
                      destructive: true,
                  },
        );

        if (confirmed) {
            router.delete(`/admin/users/${user.id}/roles/${assignment.id}`, { preserveScroll: true });
        }
    }

    const details: [string, ReactNode][] = [
        ['VATSIM CID', user.cid ?? '—'],
        ['Rating', user.rating ?? '—'],
        // Email addresses are only sent to those who may see them.
        ...(user.email !== undefined ? [['Email', user.email] as [string, ReactNode]] : []),
        ['Joined', user.joinedAt ?? '—'],
    ];

    return (
        <>
            <Head title={`${user.name} · Users`} />

            <div className="mx-auto flex max-w-3xl flex-col gap-8 px-4 py-8 sm:px-6">
                <div className="flex flex-col items-start gap-4">
                    <Button variant="ghost" size="sm" className="-ml-3" asChild>
                        <Link href="/admin/users">
                            <ArrowLeft />
                            All users
                        </Link>
                    </Button>
                    <div className="flex flex-col gap-2">
                        <h1 className="text-2xl font-semibold tracking-tight">{user.name}</h1>
                        <RoleBadges roles={user.roles} />
                    </div>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Details</CardTitle>
                        <CardDescription>These come from VATSIM and can’t be changed here.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <DetailList details={details} />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Roles</CardTitle>
                        <CardDescription>
                            A role applies Hub-wide, or only to one FIR’s events. A person can do everything any of
                            their roles allows.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-6">
                        {assignments.length === 0 ? (
                            <p className="text-sm text-muted-foreground">No roles. They’re a Pilot.</p>
                        ) : (
                            <ul className="flex flex-col divide-y">
                                {assignments.map((assignment) => (
                                    <li
                                        key={assignment.id}
                                        className="flex items-center gap-3 py-3 first:pt-0 last:pb-0"
                                    >
                                        <span className="flex flex-1 flex-wrap items-center gap-2">
                                            <span className="font-medium">{assignment.role}</span>
                                            {assignment.fir ? (
                                                <span className="flex items-center gap-2 text-sm text-muted-foreground">
                                                    in
                                                    <Badge variant="outline" className="font-mono">
                                                        {assignment.fir.icao}
                                                    </Badge>
                                                    {assignment.fir.name !== assignment.fir.icao && assignment.fir.name}
                                                </span>
                                            ) : (
                                                <span className="text-sm text-muted-foreground">Hub-wide</span>
                                            )}
                                        </span>
                                        {assignment.canRemove && (
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                onClick={() => remove(assignment)}
                                                aria-label={`Remove ${describe(assignment)}`}
                                            >
                                                <Trash2 />
                                            </Button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}

                        <form onSubmit={add} className="flex flex-col gap-2 border-t pt-6">
                            <span className="text-sm font-medium">Add a role</span>
                            <div className="flex flex-col gap-2 sm:flex-row">
                                <div className="sm:flex-1">
                                    <NativeSelect
                                        aria-label="Role"
                                        value={form.data.role_id}
                                        onChange={(event) => {
                                            const role = roles.find((item) => item.id === Number(event.target.value));
                                            // Keep the place if the new role can be given there, otherwise take the first place it can.
                                            form.setData((data) => {
                                                const allowed = role?.grantableIn ?? [];
                                                const current = data.fir_id === '' ? null : data.fir_id;
                                                const place = allowed.includes(current)
                                                    ? current
                                                    : (allowed[0] ?? null);

                                                return { role_id: role?.id ?? '', fir_id: place ?? '' };
                                            });
                                        }}
                                        required
                                    >
                                        <option value="" disabled>
                                            Pick a role
                                        </option>
                                        {roles.map((role) => (
                                            <option
                                                key={role.id}
                                                value={role.id}
                                                disabled={role.grantableIn.length === 0}
                                            >
                                                {role.name}
                                                {role.grantableIn.length > 0 ? '' : ' (needs more than you have)'}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </div>
                                <div className="sm:w-56">
                                    <NativeSelect
                                        aria-label="Where it applies"
                                        value={form.data.fir_id}
                                        onChange={(e) =>
                                            form.setData('fir_id', e.target.value === '' ? '' : Number(e.target.value))
                                        }
                                        disabled={!picked || picked.hubWideOnly}
                                    >
                                        {(!picked || places.includes(null)) && <option value="">Hub-wide</option>}
                                        {firs
                                            .filter((fir) => !picked || places.includes(fir.id))
                                            .map((fir) => (
                                                <option key={fir.id} value={fir.id}>
                                                    {fir.icao} {fir.name !== fir.icao ? fir.name : ''}
                                                </option>
                                            ))}
                                    </NativeSelect>
                                </div>
                                <Button type="submit" disabled={form.processing || form.data.role_id === ''}>
                                    <Plus />
                                    Add
                                </Button>
                            </div>
                            {picked && picked.permissions.length > 0 && (
                                <span className="text-xs text-muted-foreground">
                                    Allows: {picked.permissions.join(', ')}
                                </span>
                            )}
                            <FieldError message={form.errors.role_id ?? form.errors.fir_id ?? errors.roles} />
                        </form>
                    </CardContent>
                </Card>

                <ControllerCard user={user} controller={controller} firs={firs} />
            </div>
        </>
    );
}

const describeAccess = (access: ControllerAccess) =>
    access.fir ? `Controller Access in ${access.fir.icao}` : 'Hub-wide Controller Access';

function ControllerCard({
    user,
    controller,
    firs,
}: {
    user: AdminUser;
    controller: ControllerStatus;
    firs: EditUserProps['firs'];
}) {
    const confirm = useConfirm();
    const { errors } = usePage().props;
    const taken = controller.access.map((access) => access.fir?.icao ?? null);
    const places = controller.grantableIn.filter((place) => {
        const icao = place === null ? null : (firs.find((fir) => fir.id === place)?.icao ?? null);

        return !taken.includes(icao);
    });
    const form = useForm({ fir_id: (places[0] ?? '') as number | '' });

    function add(event: FormEvent) {
        event.preventDefault();
        form.post(`/admin/users/${user.id}/controller-access`, { preserveScroll: true });
    }

    async function remove(access: ControllerAccess) {
        const confirmed = await confirm({
            title: `Remove ${describeAccess(access)}?`,
            description: `${user.name} will no longer be able to staff those events, unless they have Controller Access there some other way.`,
            confirmLabel: 'Remove',
            destructive: true,
        });

        if (confirmed) {
            router.delete(`/admin/users/${user.id}/controller-access/${access.id}`, { preserveScroll: true });
        }
    }

    return (
        <Card>
            <CardHeader>
                <CardTitle>Controller Access</CardTitle>
                <CardDescription>
                    Lets someone staff events, Hub-wide or in one FIR: book shifts, show interest and be rostered.
                </CardDescription>
            </CardHeader>
            <CardContent className="flex flex-col gap-6">
                <ul className="flex flex-col divide-y">
                    {controller.administrator && (
                        <li className="py-3 text-sm first:pt-0 last:pb-0">
                            <span className="font-medium">Everywhere</span>{' '}
                            <span className="text-muted-foreground">as an Administrator</span>
                        </li>
                    )}
                    {controller.byRule && (
                        <li className="py-3 text-sm first:pt-0 last:pb-0">
                            <span className="font-medium">Hub-wide</span>{' '}
                            <span className="text-muted-foreground">
                                automatic: rated S1 or above in the vACC’s subdivision
                            </span>
                        </li>
                    )}
                    {controller.access.map((access) => (
                        <li key={access.id} className="flex items-center gap-3 py-3 first:pt-0 last:pb-0">
                            <span className="flex flex-1 flex-wrap items-center gap-2">
                                {access.fir ? (
                                    <span className="flex items-center gap-2 text-sm">
                                        In
                                        <Badge variant="outline" className="font-mono">
                                            {access.fir.icao}
                                        </Badge>
                                        <span className="text-muted-foreground">
                                            {access.fir.name !== access.fir.icao && access.fir.name}
                                        </span>
                                    </span>
                                ) : (
                                    <span className="text-sm font-medium">Hub-wide</span>
                                )}
                                {access.automatic ? (
                                    <Badge
                                        variant="secondary"
                                        title="Given and taken away by the Integration deciding Controller Access."
                                    >
                                        Automatic, from {controller.source ?? 'an Integration'}
                                    </Badge>
                                ) : (
                                    <Badge variant="outline">Manual</Badge>
                                )}
                            </span>
                            {access.canRemove && (
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => remove(access)}
                                    aria-label={`Remove ${describeAccess(access)}`}
                                >
                                    <Trash2 />
                                </Button>
                            )}
                        </li>
                    ))}
                    {!controller.administrator && !controller.byRule && controller.access.length === 0 && (
                        <li className="text-sm text-muted-foreground">
                            No Controller Access, so they can’t staff events.
                        </li>
                    )}
                </ul>

                {places.length > 0 && (
                    <form onSubmit={add} className="flex flex-col gap-2 border-t pt-6">
                        <span className="text-sm font-medium">Give Controller Access</span>
                        <div className="flex flex-col gap-2 sm:flex-row">
                            <div className="sm:flex-1">
                                <NativeSelect
                                    aria-label="Where the Controller Access applies"
                                    value={form.data.fir_id}
                                    onChange={(e) =>
                                        form.setData('fir_id', e.target.value === '' ? '' : Number(e.target.value))
                                    }
                                >
                                    {places.includes(null) && <option value="">Hub-wide</option>}
                                    {firs
                                        .filter((fir) => places.includes(fir.id))
                                        .map((fir) => (
                                            <option key={fir.id} value={fir.id}>
                                                {fir.icao} {fir.name !== fir.icao ? fir.name : ''}
                                            </option>
                                        ))}
                                </NativeSelect>
                            </div>
                            <Button type="submit" disabled={form.processing}>
                                <Plus />
                                Add
                            </Button>
                        </div>
                        <FieldError message={form.errors.fir_id ?? errors.controller} />
                    </form>
                )}
            </CardContent>
        </Card>
    );
}

EditUser.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
