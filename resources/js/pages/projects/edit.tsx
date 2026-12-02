import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import { ConfirmDelete } from '@/components/confirm-delete';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { Input } from '@/components/ui/input';
import { useCan } from '@/hooks/use-can';
import { workspace } from '@/routes';
import { index, updateIdentity } from '@/routes/projects';
import {
    destroy as removeMember,
    store as addMember,
} from '@/routes/projects/members';
import type { Ship } from '@/types/monitoring';

const identityFields = [
    { name: 'code', label: 'Kode pembangunan', type: 'text', maxLength: 100 },
    { name: 'name', label: 'Nama kapal', type: 'text', maxLength: 255 },
    { name: 'owner', label: 'Nama owner', type: 'text', maxLength: 255 },
    { name: 'yard', label: 'Galangan', type: 'text', maxLength: 255 },
    { name: 'start', label: 'Mulai pembangunan', type: 'date' },
    { name: 'end', label: 'Selesai pembangunan', type: 'date' },
] as const;

type Person = { id: number; name: string; email: string };

function Members({
    project,
    members,
    candidates,
}: {
    project: number;
    members: Person[];
    candidates: Person[];
}) {
    const [user, setUser] = useState('');

    return (
        <section className="grid gap-3">
            <h2>Anggota proyek</h2>
            <p>
                Anggota bisa melihat proyek ini, mengajukan realisasi, dan
                menyetujui realisasi sesuai peran mereka. Perubahan struktur,
                rencana, dan data proyek tetap hanya untuk pemilik.
            </p>
            {members.length > 0 ? (
                <ul className="grid gap-2">
                    {members.map((member) => (
                        <li
                            key={member.id}
                            className="flex flex-wrap items-center justify-between gap-2 rounded-md border p-2"
                        >
                            <span className="min-w-0 break-words">
                                {member.name}
                                <small className="block text-muted-foreground">
                                    {member.email}
                                </small>
                            </span>
                            <ConfirmDelete
                                url={removeMember.url([project, member.id])}
                                title={`Hapus ${member.name} dari proyek?`}
                                description="Pengajuan realisasi yang sudah dibuat tetap tersimpan."
                            />
                        </li>
                    ))}
                </ul>
            ) : (
                <p>Belum ada anggota selain pemilik.</p>
            )}
            <Form
                {...addMember.form(project)}
                options={{ preserveScroll: true }}
                onSuccess={() => setUser('')}
                className="grid items-end gap-3 sm:grid-cols-[minmax(0,1fr)_auto]"
            >
                {({ errors, processing }) => (
                    <>
                        <div className="grid min-w-0 gap-1">
                            <label htmlFor="member-user">Tambah anggota</label>
                            <Combobox
                                id="member-user"
                                label="Tambah anggota"
                                name="user_id"
                                value={user}
                                onValueChange={setUser}
                                options={candidates.map((candidate) => ({
                                    value: String(candidate.id),
                                    label: `${candidate.name} (${candidate.email})`,
                                }))}
                                placeholder="Pilih pengguna"
                            />
                            <InputError message={errors.user_id} />
                        </div>
                        <Button disabled={processing || user === ''}>
                            Tambah
                        </Button>
                    </>
                )}
            </Form>
        </section>
    );
}

export default function EditProject({
    project,
    members,
    candidates,
}: {
    project: Omit<Ship, 'is_demo'>;
    members: Person[];
    candidates: Person[];
}) {
    const can = useCan();
    const back = can('ringkasan.view')
        ? workspace('ringkasan', { query: { project: project.id } })
        : index();

    return (
        <main className="monitoring min-h-full bg-background px-4 py-8 text-foreground md:px-8">
            <Head title="Edit proyek" />
            <div className="mx-auto grid max-w-6xl gap-4">
                <h1 className="text-3xl font-bold tracking-tight">
                    Edit proyek
                </h1>
                <section>
                    <Form
                        key={project.id}
                        {...updateIdentity.form(project.id)}
                        className="grid items-start gap-4 sm:grid-cols-2"
                    >
                        {({ errors, processing }) => (
                            <>
                                {identityFields.map((field) => {
                                    const { name, label, type } = field;
                                    const error = errors[name];
                                    const errorId = name + '-error';

                                    return (
                                        <div key={name} className="grid gap-1">
                                            <label htmlFor={name}>
                                                {label}
                                            </label>
                                            <Input
                                                id={name}
                                                name={name}
                                                type={type}
                                                defaultValue={
                                                    project[name] ?? ''
                                                }
                                                maxLength={
                                                    'maxLength' in field
                                                        ? field.maxLength
                                                        : undefined
                                                }
                                                required
                                                aria-invalid={!!error}
                                                aria-describedby={
                                                    error ? errorId : undefined
                                                }
                                            />
                                            <InputError
                                                id={errorId}
                                                message={error}
                                            />
                                        </div>
                                    );
                                })}
                                <div className="flex flex-wrap gap-3 sm:col-span-2">
                                    <Button disabled={processing}>
                                        Simpan perubahan
                                    </Button>
                                    <Button asChild variant="outline">
                                        <Link href={back}>Batal</Link>
                                    </Button>
                                </div>
                            </>
                        )}
                    </Form>
                </section>
                <Members
                    project={project.id}
                    members={members}
                    candidates={candidates}
                />
            </div>
        </main>
    );
}
