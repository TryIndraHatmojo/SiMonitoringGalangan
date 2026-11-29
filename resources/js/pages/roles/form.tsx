import { Form, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { MasterPage } from '@/components/master-page';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { index, store, update } from '@/routes/roles';

type Role = {
    id: number;
    name: string;
    permissions: string[];
    renamable: boolean;
};

export default function RoleForm({
    role,
    options,
}: {
    role: Role | null;
    options: { value: string; label: string }[];
}) {
    return (
        <MasterPage title={role ? 'Edit peran' : 'Tambah peran'}>
            <section>
                <Form
                    {...(role ? update.form(role.id) : store.form())}
                    className="grid gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-1">
                                <label htmlFor="name">Nama peran</label>
                                <Input
                                    id="name"
                                    name="name"
                                    defaultValue={role?.name}
                                    readOnly={role?.renamable === false}
                                    maxLength={100}
                                    required
                                    aria-invalid={!!errors.name}
                                />
                                <InputError message={errors.name} />
                            </div>
                            <fieldset className="grid gap-2 sm:grid-cols-2">
                                <legend className="mb-2 text-sm font-medium">
                                    Hak akses menu
                                </legend>
                                {options.map((option) => (
                                    <div
                                        key={option.value}
                                        className="flex items-center gap-2 text-sm"
                                    >
                                        <Checkbox
                                            id={option.value}
                                            name="permissions[]"
                                            value={option.value}
                                            defaultChecked={role?.permissions.includes(
                                                option.value,
                                            )}
                                        />
                                        <label htmlFor={option.value}>
                                            {option.label}
                                        </label>
                                    </div>
                                ))}
                            </fieldset>
                            <div className="flex flex-wrap gap-3">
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
