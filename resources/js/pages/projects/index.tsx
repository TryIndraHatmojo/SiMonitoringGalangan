import { Link } from '@inertiajs/react';
import { ConfirmDelete } from '@/components/confirm-delete';
import { MasterPage } from '@/components/master-page';
import { Button } from '@/components/ui/button';
import { useCan } from '@/hooks/use-can';
import { workspace } from '@/routes';
import { destroy, edit } from '@/routes/projects';
import type { Ship } from '@/types/monitoring';

export default function Projects({ rows }: { rows: Omit<Ship, 'is_demo'>[] }) {
    const can = useCan();

    return (
        <MasterPage
            title="Proyek"
            action={
                <Button asChild>
                    <Link href={workspace('baru')}>Tambah proyek</Link>
                </Button>
            }
        >
            <section className="overflow-x-auto">
                {rows.length === 0 ? (
                    <p>Belum ada proyek.</p>
                ) : (
                    <table>
                        <thead>
                            <tr>
                                <th>Nama kapal</th>
                                <th>Owner</th>
                                <th>Kode</th>
                                <th>Galangan</th>
                                <th>Mulai</th>
                                <th>Selesai</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((project) => (
                                <tr key={project.id}>
                                    <td>{project.name}</td>
                                    <td>{project.owner ?? '-'}</td>
                                    <td>{project.code}</td>
                                    <td>{project.yard}</td>
                                    <td>{project.start}</td>
                                    <td>{project.end}</td>
                                    <td>
                                        <div className="flex flex-wrap justify-end gap-2">
                                            {can('ringkasan.view') && (
                                                <Button asChild size="sm">
                                                    <Link
                                                        href={workspace(
                                                            'ringkasan',
                                                            {
                                                                query: {
                                                                    project:
                                                                        project.id,
                                                                },
                                                            },
                                                        )}
                                                    >
                                                        Buka
                                                    </Link>
                                                </Button>
                                            )}
                                            <Button
                                                asChild
                                                size="sm"
                                                variant="outline"
                                            >
                                                <Link href={edit(project.id)}>
                                                    Edit
                                                </Link>
                                            </Button>
                                            <ConfirmDelete
                                                url={destroy.url(project.id)}
                                                title={`Hapus proyek ${project.name}?`}
                                                description="Struktur pekerjaan, Engineering Estimate, periode laporan, realisasi, dan gambar side view proyek ini ikut terhapus permanen."
                                            />
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </section>
        </MasterPage>
    );
}
