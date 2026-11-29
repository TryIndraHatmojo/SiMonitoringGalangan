import { Link } from '@inertiajs/react';
import { ConfirmDelete } from '@/components/confirm-delete';
import { MasterPage } from '@/components/master-page';
import { Button } from '@/components/ui/button';
import { create, destroy, edit } from '@/routes/users';

type Row = {
    id: number;
    name: string;
    email: string;
    role: string | null;
    is_self: boolean;
};

export default function Users({ rows }: { rows: Row[] }) {
    return (
        <MasterPage
            title="Pengguna"
            action={
                <Button asChild>
                    <Link href={create()}>Tambah pengguna</Link>
                </Button>
            }
        >
            <section className="overflow-x-auto">
                <table>
                    <thead>
                        <tr>
                            <th>Nama</th>
                            <th>Email</th>
                            <th>Peran</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((user) => (
                            <tr key={user.id}>
                                <td>{user.name}</td>
                                <td>{user.email}</td>
                                <td>{user.role ?? '-'}</td>
                                <td>
                                    <div className="flex flex-wrap justify-end gap-2">
                                        <Button
                                            asChild
                                            size="sm"
                                            variant="outline"
                                        >
                                            <Link href={edit(user.id)}>
                                                Edit
                                            </Link>
                                        </Button>
                                        {!user.is_self && (
                                            <ConfirmDelete
                                                url={destroy.url(user.id)}
                                                title={`Hapus pengguna ${user.name}?`}
                                                description="Akun ini tidak bisa masuk lagi. Pengguna yang masih memiliki proyek tidak bisa dihapus."
                                            />
                                        )}
                                    </div>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </section>
        </MasterPage>
    );
}
