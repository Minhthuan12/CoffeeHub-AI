<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nguyen_lieus') && !Schema::hasColumn('nguyen_lieus', 'gia_nhap')) {
            Schema::table('nguyen_lieus', function (Blueprint $table) {
                $table->decimal('gia_nhap', 15, 2)->default(0)->after('muc_canh_bao')->comment('Giá nhập gần nhất');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('nguyen_lieus') && Schema::hasColumn('nguyen_lieus', 'gia_nhap')) {
            Schema::table('nguyen_lieus', function (Blueprint $table) {
                $table->dropColumn('gia_nhap');
            });
        }
    }
};
