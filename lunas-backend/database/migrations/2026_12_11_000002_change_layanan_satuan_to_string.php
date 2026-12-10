<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('layanan', function (Blueprint $table) {
            $table->string('satuan', 30)->change();
        });
    }

    public function down(): void
    {
        $satuanTambahan = DB::table('layanan')
            ->whereNotIn('satuan', ['kg', 'item'])
            ->exists();

        if ($satuanTambahan) {
            throw new \RuntimeException('Satuan layanan baru harus diubah sebelum membatalkan migrasi.');
        }

        Schema::table('layanan', function (Blueprint $table) {
            $table->enum('satuan', ['kg', 'item'])->change();
        });
    }
};
