<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->string('middle_name', 100)->nullable()->after('first_name');
        });
        Schema::table('report_card_designs', function (Blueprint $table) {
            $table->string('comment_name_field')->default('first_name')->after('options');
        });
    }

    public function down(): void
    {
        Schema::table('report_card_designs', fn (Blueprint $table) => $table->dropColumn('comment_name_field'));
        Schema::table('students', fn (Blueprint $table) => $table->dropColumn('middle_name'));
    }
};
