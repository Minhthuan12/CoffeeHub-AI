<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('giao_diches') && Schema::hasColumn('giao_diches', 'id_hoa_don')) {
            Schema::table('giao_diches', function (Blueprint $table) {
                $table->index('id_hoa_don', 'idx_giao_diches_id_hoa_don');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('giao_diches')) {
            Schema::table('giao_diches', function (Blueprint $table) {
                $table->dropIndex('idx_giao_diches_id_hoa_don');
            });
        }
    }
};
