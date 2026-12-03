<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A submission now covers one stage instead of every stage of an item. An existing entry is split into
 * one row per stage; the extra rows share the attachment files of the original.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('measurement_submissions', function (Blueprint $table) {
            $table->uuid('stage')->nullable()->after('item');
            $table->decimal('value', 7, 4)->nullable()->after('stage');
        });

        DB::transaction(function (): void {
            foreach (DB::table('measurement_submissions')->orderBy('id')->get() as $row) {
                $this->split($row);
            }
        });

        // The new index is added first because MySQL needs one on period_id for the foreign key.
        Schema::table('measurement_submissions', function (Blueprint $table) {
            $table->uuid('stage')->nullable(false)->change();
            $table->index(['period_id', 'item', 'stage', 'status'], 'submissions_stage_status_index');
        });
        Schema::table('measurement_submissions', function (Blueprint $table) {
            $table->dropIndex(['period_id', 'item', 'status']);
            $table->dropColumn('values');
        });
    }

    public function down(): void
    {
        Schema::table('measurement_submissions', function (Blueprint $table) {
            $table->json('values')->nullable()->after('item');
        });

        foreach (DB::table('measurement_submissions')->get(['id', 'stage', 'value']) as $row) {
            DB::table('measurement_submissions')->where('id', $row->id)->update([
                'values' => json_encode([$row->stage => $row->value === null ? null : (float) $row->value], JSON_THROW_ON_ERROR),
            ]);
        }

        Schema::table('measurement_submissions', function (Blueprint $table) {
            $table->index(['period_id', 'item', 'status']);
        });
        Schema::table('measurement_submissions', function (Blueprint $table) {
            $table->dropIndex('submissions_stage_status_index');
            $table->dropColumn(['stage', 'value']);
        });
    }

    private function split(stdClass $row): void
    {
        $values = json_decode($row->values, true, flags: JSON_THROW_ON_ERROR);
        if ($values === []) {
            DB::table('measurement_submissions')->where('id', $row->id)->delete();

            return;
        }

        $attachments = DB::table('submission_attachments')->where('submission_id', $row->id)->get();
        $first = array_key_first($values);
        foreach ($values as $stage => $value) {
            if ($stage === $first) {
                DB::table('measurement_submissions')->where('id', $row->id)->update(['stage' => $stage, 'value' => $value]);

                continue;
            }

            $copy = (array) $row;
            unset($copy['id']);
            $id = DB::table('measurement_submissions')->insertGetId(['stage' => $stage, 'value' => $value] + $copy);
            foreach ($attachments as $attachment) {
                $file = (array) $attachment;
                unset($file['id']);
                DB::table('submission_attachments')->insert(['submission_id' => $id] + $file);
            }
        }
    }
};
