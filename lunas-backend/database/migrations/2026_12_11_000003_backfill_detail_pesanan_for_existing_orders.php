<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $lastId = 0;
        do {
            $pesananList = DB::table('pesanan as p')
                ->where('p.id', '>', $lastId)
                ->whereNotExists(function ($query) {
                    $query->select(DB::raw(1))
                        ->from('detail_pesanan as d')
                        ->whereColumn('d.pesanan_id', 'p.id');
                })
                ->select([
                    'p.id',
                    'p.layanan_id',
                    'p.jumlah',
                    'p.total_harga',
                    'p.created_at',
                    'p.updated_at',
                ])
                ->orderBy('p.id')
                ->limit(500)
                ->get();

            foreach ($pesananList as $pesanan) {
                $jumlah = (float) $pesanan->jumlah;
                DB::table('detail_pesanan')->insert([
                    'pesanan_id' => $pesanan->id,
                    'layanan_id' => $pesanan->layanan_id,
                    'jumlah' => $pesanan->jumlah,
                    'harga_satuan' => $jumlah > 0
                        ? round((float) $pesanan->total_harga / $jumlah, 2)
                        : 0,
                    'subtotal' => $pesanan->total_harga,
                    'created_at' => $pesanan->created_at,
                    'updated_at' => $pesanan->updated_at,
                ]);
            }

            if ($pesananList->isNotEmpty()) {
                $lastId = $pesananList->last()->id;
            }
        } while ($pesananList->count() === 500);
    }

    public function down(): void
    {
        // Backfilled detail rows are retained to avoid deleting transaction history.
    }
};
