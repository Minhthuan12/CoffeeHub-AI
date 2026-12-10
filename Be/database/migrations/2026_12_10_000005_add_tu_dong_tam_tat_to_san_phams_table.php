<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('san_phams', function (Blueprint $table) {
            $table->tinyInteger('tu_dong_tam_tat')->default(0)->after('tinh_trang');
        });
    }

    public function down(): void
    {
        Schema::table('san_phams', function (Blueprint $table) {
            $table->dropColumn('tu_dong_tam_tat');
        });
    }
};
