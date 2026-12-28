import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import type { Column } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { roleLabel } from '@/lib/roles';
import { create, edit, index } from '@/routes/users';
import type { ManagedUser } from '@/types';

const columns: Column<ManagedUser>[] = [
    {
        key: 'name',
        header: 'Nome',
        cell: (user) => (
            <Link
                href={edit(user.id)}
                className="flex min-h-11 flex-col justify-center"
                aria-label={`Modifica ${user.name}`}
            >
                <span className="font-medium text-primary underline underline-offset-4">
                    {user.name}
                </span>
                {user.email && (
                    <span className="text-xs wrap-anywhere text-muted-foreground">
                        {user.email}
                    </span>
                )}
            </Link>
        ),
    },
    { key: 'role', header: 'Ruolo', cell: (user) => roleLabel(user.role) },
    { key: 'access', header: 'Entra con', cell: accessLabel },
    {
        key: 'active',
        header: 'Stato',
        cell: (user) => (
            <Badge variant={user.active ? 'default' : 'secondary'}>
                {user.active ? 'Attivo' : 'Disattivato'}
            </Badge>
        ),
    },
];

function accessLabel(user: ManagedUser): string {
    const ways = [user.has_password && 'Password', user.has_pin && 'PIN'];

    return ways.filter(Boolean).join(' e ') || '-';
}

export default function UsersIndex({ users }: { users: ManagedUser[] }) {
    return (
        <>
            <Head title="Utenti" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Utenti"
                    description="Chi lavora in negozio e come entra nell'app"
                    actions={
                        <Button asChild>
                            <Link href={create()}>
                                <Plus />
                                Nuovo utente
                            </Link>
                        </Button>
                    }
                />
                <DataTable
                    columns={columns}
                    rows={users}
                    rowKey={(user) => user.id}
                    caption="Utenti"
                />
            </div>
        </>
    );
}

UsersIndex.layout = {
    breadcrumbs: [{ title: 'Utenti', href: index() }],
};
