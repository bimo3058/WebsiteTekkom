<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('eo_prak_pengajuan_modul_item', 'file_snapshot')) return;
        Schema::table('eo_prak_pengajuan_modul_item', function (Blueprint $table) {
            $table->json('file_snapshot')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('eo_prak_pengajuan_modul_item', fn (Blueprint $table) => $table->dropColumn('file_snapshot'));
    }
};
