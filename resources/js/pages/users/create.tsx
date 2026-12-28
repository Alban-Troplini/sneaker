import { Head, useForm } from '@inertiajs/react';
import { PageHeader } from '@/components/page-header';
import type { UserFormData } from '@/components/user-form';
import { UserForm } from '@/components/user-form';
import { create, index, store } from '@/routes/users';
import type { RoleOption } from '@/types';

type Props = {
    roles: RoleOption[];
    passwordRules: string;
};

export default function CreateUser({ roles, passwordRules }: Props) {
    const seller = roles.find((role) => role.name === 'venditore');

    const form = useForm<UserFormData>({
        name: '',
        role_id: seller ? String(seller.id) : '',
        email: '',
        password: '',
        pin: '',
        active: true,
    });

    return (
        <>
            <Head title="Nuovo utente" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader title="Nuovo utente" />
                <UserForm
                    form={form}
                    roles={roles}
                    passwordRules={passwordRules}
                    submitLabel="Crea utente"
                    onSubmit={() => form.submit(store())}
                />
            </div>
        </>
    );
}

CreateUser.layout = {
    breadcrumbs: [
        { title: 'Utenti', href: index() },
        { title: 'Nuovo utente', href: create() },
    ],
};
