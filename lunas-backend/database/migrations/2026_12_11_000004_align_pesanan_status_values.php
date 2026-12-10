<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LEGACY_TO_CURRENT = [
        'Diterima' => 'Menunggu',
        'Diproses' => 'Diproses',
        'Siap Diambil' => 'Selesai',
        'Selesai Diambil' => 'Diambil',
    ];

    public function up(): void
    {
        Schema::table('pesanan', function (Blueprint $table) {
            $table->string('status', 30)->default('Menunggu')->change();
        });

        foreach (self::LEGACY_TO_CURRENT as $legacy => $current) {
            DB::table('pesanan')->where('status', $legacy)->update(['status' => $current]);
            DB::table('riwayat_status')->where('status', $legacy)->update(['status' => $current]);
        }
    }

    public function down(): void
    {
        $currentToLegacy = [
            'Menunggu' => 'Diterima',
            'Diproses' => 'Diproses',
            'Selesai' => 'Siap Diambil',
            'Diambil' => 'Selesai Diambil',
        ];

        $statusTidakDikenal = DB::table('pesanan')
            ->whereNotNull('status')
            ->whereNotIn('status', array_keys($currentToLegacy))
            ->exists();

        if ($statusTidakDikenal) {
            throw new \RuntimeException('Ada status pesanan yang tidak dapat dipetakan ke enum lama.');
        }

        foreach ($currentToLegacy as $current => $legacy) {
            DB::table('pesanan')->where('status', $current)->update(['status' => $legacy]);
            DB::table('riwayat_status')->where('status', $current)->update(['status' => $legacy]);
        }

        Schema::table('pesanan', function (Blueprint $table) {
            $table->enum('status', ['Diterima', 'Diproses', 'Siap Diambil', 'Selesai Diambil'])
                ->default('Diterima')
                ->change();
        });
    }
};
