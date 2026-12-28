import { Head, useForm, usePage } from '@inertiajs/react';
import { PageHeader } from '@/components/page-header';
import type { UserFormData } from '@/components/user-form';
import { UserForm } from '@/components/user-form';
import { index, update } from '@/routes/users';
import type { ManagedUser, RoleOption } from '@/types';

type Props = {
    user: ManagedUser;
    roles: RoleOption[];
    passwordRules: string;
};

export default function EditUser({ user, roles, passwordRules }: Props) {
    const { auth } = usePage().props;

    const form = useForm<UserFormData>({
        name: user.name,
        role_id: String(user.role_id),
        email: user.email ?? '',
        password: '',
        pin: '',
        active: user.active,
    });

    return (
        <>
            <Head title={`Modifica ${user.name}`} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={user.name}
                    description="Gli utenti non si eliminano: si disattivano, così le loro vendite restano attribuite."
                />
                <UserForm
                    form={form}
                    roles={roles}
                    passwordRules={passwordRules}
                    submitLabel="Salva"
                    onSubmit={() => form.submit(update(user.id))}
                    hasPassword={user.has_password}
                    hasPin={user.has_pin}
                    isSelf={user.id === auth.user.id}
                />
            </div>
        </>
    );
}

EditUser.layout = {
    breadcrumbs: [{ title: 'Utenti', href: index() }],
};
