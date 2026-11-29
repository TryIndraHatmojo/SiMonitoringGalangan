import { Link } from '@inertiajs/react';
import { ConfirmDelete } from '@/components/confirm-delete';
import { MasterPage } from '@/components/master-page';
import { Button } from '@/components/ui/button';
import { create, destroy, edit } from '@/routes/roles';

type Row = {
    id: number;
    name: string;
    permissions_count: number;
    users_count: number;
    editable: boolean;
    deletable: boolean;
};

export default function Roles({ rows }: { rows: Row[] }) {
    return (
        <MasterPage
            title="Peran"
            action={
                <Button asChild>
                    <Link href={create()}>Tambah peran</Link>
                </Button>
            }
        >
            <section className="overflow-x-auto">
                <table>
                    <thead>
                        <tr>
                            <th>Nama peran</th>
                            <th>Hak akses</th>
                            <th>Pengguna</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((role) => (
                            <tr key={role.id}>
                                <td>{role.name}</td>
                                <td>{role.permissions_count}</td>
                                <td>{role.users_count}</td>
                                <td>
                                    <div className="flex flex-wrap justify-end gap-2">
                                        {role.editable && (
                                            <Button
                                                asChild
                                                size="sm"
                                                variant="outline"
                                            >
                                                <Link href={edit(role.id)}>
                                                    Edit
                                                </Link>
                                            </Button>
                                        )}
                                        {role.deletable && (
                                            <ConfirmDelete
                                                url={destroy.url(role.id)}
                                                title={`Hapus peran ${role.name}?`}
                                                description="Peran yang masih dipakai pengguna tidak bisa dihapus."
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
