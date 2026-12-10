<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nguyen_lieus', function (Blueprint $table) {
            $table->decimal('so_luong_ton', 12, 3)->default(0)->change();
            $table->decimal('muc_canh_bao', 12, 3)->default(0)->change();
        });
    }

    public function down(): void
    {
        Schema::table('nguyen_lieus', function (Blueprint $table) {
            $table->integer('so_luong_ton')->default(0)->change();
            $table->integer('muc_canh_bao')->default(0)->change();
        });
    }
};
