<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $designs = DB::table('report_card_designs')
            ->whereNull('deleted_at')
            ->orderBy('school_id')
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get(['id', 'school_id', 'comment_name_field']);

        foreach ($designs->groupBy('school_id') as $schoolDesigns) {
            $field = $schoolDesigns->first()->comment_name_field ?? 'first_name';
            DB::table('report_card_designs')
                ->where('school_id', $schoolDesigns->first()->school_id)
                ->whereNull('deleted_at')
                ->update(['comment_name_field' => $field]);
        }
    }

    public function down(): void
    {
        // The old per-design values are not retained, so the school-wide backfill is irreversible.
    }
};
