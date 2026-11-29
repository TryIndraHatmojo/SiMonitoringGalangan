import { Form, Link } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { MasterPage } from '@/components/master-page';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { Input } from '@/components/ui/input';
import { index, store, update } from '@/routes/users';

type Account = {
    id: number;
    name: string;
    email: string;
    role: string | null;
};

export default function UserForm({
    account,
    roles,
}: {
    account: Account | null;
    roles: string[];
}) {
    const [role, setRole] = useState(account?.role ?? '');
    const fields = [
        {
            name: 'name',
            label: 'Nama',
            type: 'text',
            value: account?.name,
            required: true,
        },
        {
            name: 'email',
            label: 'Email',
            type: 'email',
            value: account?.email,
            required: true,
        },
        {
            name: 'password',
            label: account
                ? 'Kata sandi baru (kosongkan jika tetap)'
                : 'Kata sandi',
            type: 'password',
            value: undefined,
            required: !account,
        },
        {
            name: 'password_confirmation',
            label: 'Ulangi kata sandi',
            type: 'password',
            value: undefined,
            required: !account,
        },
    ];

    return (
        <MasterPage title={account ? 'Edit pengguna' : 'Tambah pengguna'}>
            <section>
                <Form
                    {...(account ? update.form(account.id) : store.form())}
                    className="grid items-start gap-4 sm:grid-cols-2"
                >
                    {({ errors, processing }) => (
                        <>
                            {fields.map((field) => (
                                <div key={field.name} className="grid gap-1">
                                    <label htmlFor={field.name}>
                                        {field.label}
                                    </label>
                                    <Input
                                        id={field.name}
                                        name={field.name}
                                        type={field.type}
                                        defaultValue={field.value}
                                        required={field.required}
                                        autoComplete={
                                            field.type === 'password'
                                                ? 'new-password'
                                                : 'off'
                                        }
                                        aria-invalid={!!errors[field.name]}
                                    />
                                    <InputError message={errors[field.name]} />
                                </div>
                            ))}
                            <div className="grid min-w-0 gap-1">
                                <label htmlFor="role">Peran</label>
                                <Combobox
                                    id="role"
                                    name="role"
                                    label="Peran"
                                    value={role}
                                    onValueChange={setRole}
                                    options={roles.map((name) => ({
                                        value: name,
                                        label: name,
                                    }))}
                                />
                                <InputError message={errors.role} />
                            </div>
                            <div className="flex flex-wrap gap-3 sm:col-span-2">
                                <Button disabled={processing}>Simpan</Button>
                                <Button asChild variant="outline">
                                    <Link href={index()}>Batal</Link>
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </section>
        </MasterPage>
    );
}
