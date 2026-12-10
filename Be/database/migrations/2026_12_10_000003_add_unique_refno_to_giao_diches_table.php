<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('giao_diches') && Schema::hasColumn('giao_diches', 'refNo')) {
            Schema::table('giao_diches', function (Blueprint $table) {
                $table->unique('refNo', 'uq_giao_diches_refno');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('giao_diches')) {
            Schema::table('giao_diches', function (Blueprint $table) {
                $table->dropUnique('uq_giao_diches_refno');
            });
        }
    }
};
