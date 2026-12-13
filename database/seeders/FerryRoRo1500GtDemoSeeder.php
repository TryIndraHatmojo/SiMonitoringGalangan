<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\WorkBreakdown;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Proyek contoh dari "9. Laporan Progres Ferry 1500 GT_28-10-26.xlsx".
 *
 * Struktur: 5 kelompok material (A.Material, tahap bayar 80/10/10), kelompok Konstruksi per blok
 * dengan tahap bertingkat Fabrication/Assembly/Erection, satu kelompok per item jasa pembangunan,
 * Desain, dan Jasa Pihak Lain. Bobot proyek berasal dari kolom "% Bobot Project" dan diatur ulang
 * dalam satuan bobot bulat supaya total tepat 100%.
 *
 * Progres bulanan memakai Kurva-S (All): rencana dan realisasi kumulatif, tanpa data per tahap.
 * Tahap kelompok yang diberi catatan "Asumsi" di fixture belum dirinci di workbook.
 */
class FerryRoRo1500GtDemoSeeder extends Seeder
{
    public function run(?string $ownerEmail = null): void
    {
        $ownerEmail ??= config('monitoring.demo_owner_email');
        if (! $ownerEmail) {
            throw new RuntimeException('Isi DOKPANTAU_DEMO_OWNER_EMAIL di file .env dengan email akun SigmaPro yang sudah terdaftar.');
        }

        $fixture = json_decode(File::get(__DIR__.'/ferry-1500gt.json'), true, flags: JSON_THROW_ON_ERROR);
        $project = $fixture['project'];
        $groups = array_map($this->workGroup(...), $fixture['groups']);

        WorkBreakdown::validateBaseline($groups, useManualWeights: true);
        $structure = json_encode(
            WorkBreakdown::clearCancelledWeights(WorkBreakdown::weightConstructionBlocks($groups, useManualWeights: true)),
            JSON_THROW_ON_ERROR,
        );

        DB::transaction(function () use ($ownerEmail, $fixture, $project, $structure): void {
            $owner = User::query()->where('email', $ownerEmail)->lockForUpdate()->first();
            if (! $owner) {
                throw new RuntimeException('Akun pemilik demo belum terdaftar di SigmaPro.');
            }

            $existing = DB::table('projects')->where('user_id', $owner->id)->where('code', $project['code'])->lockForUpdate()->first();
            if ($existing) {
                if (! $existing->is_demo) {
                    throw new RuntimeException('Kode '.$project['code'].' sudah dipakai oleh proyek pengguna.');
                }

                return;
            }

            $projectId = DB::table('projects')->insertGetId([...$project, 'user_id' => $owner->id, 'draft' => $structure, 'is_demo' => true]);
            $baselineId = DB::table('baselines')->insertGetId(['project_id' => $projectId, 'revision' => 1, 'structure' => $structure]);

            $importedAt = now();
            foreach ($fixture['months'] as $month) {
                DB::table('report_periods')->insert([
                    'baseline_id' => $baselineId,
                    'label' => $month['label'],
                    'start' => $month['start'],
                    'end' => $month['end'],
                    'target' => $month['plan_percent'],
                    'reported_actual' => $month['actual_percent'],
                    'closed_at' => $month['actual_percent'] === null ? null : $importedAt,
                ]);
            }
        }, attempts: 3);
    }

    /**
     * @param  array<string, mixed>  $group
     * @return array<string, mixed>
     */
    private function workGroup(array $group): array
    {
        $construction = $group['type'] === 'construction';

        return [
            'id' => $group['id'],
            'name' => $group['name'],
            'type' => $group['type'],
            ...($construction ? ['manual_project_weight' => $group['manual_project_weight']] : []),
            'items' => array_map(fn (array $item): array => [
                'id' => $item['id'],
                'name' => $item['name'],
                ...($construction ? ['weight_tons' => $item['weight_tons']] : ['weight' => $item['weight']]),
            ], $group['items']),
            'stages' => $group['stages'],
        ];
    }
}
