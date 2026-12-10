
<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Models\Pesanan;
use App\Models\Layanan;
use App\Models\DetailPesanan;
use App\Models\RiwayatStatus;

class PesananController extends Controller
{
    // Menampilkan semua pesanan
    public function index()
    {
        $pesanan = Pesanan::with([
            'pelanggan',
            'layanan',
            'detailPesanan.layanan'
        ])->latest()->get();

        return response()->json([
            'success' => true,
            'message' => 'Data pesanan berhasil diambil',
            'data' => $pesanan
        ]);
    }

    // Menambahkan pesanan dengan beberapa layanan
    public function store(Request $request)
    {
        $request->validate([
            'pelanggan_id' => 'required|exists:pelanggan,id',
            'items' => 'required|array|min:1',
            'items.*.layanan_id' => 'required|exists:layanan,id',
            'items.*.jumlah' => 'required|numeric|min:0.01',
            'tanggal_masuk' => 'required|date',
            'estimasi_selesai' => 'nullable|date|after_or_equal:tanggal_masuk',
            'catatan' => 'nullable|string'
        ]);

        $pesanan = DB::transaction(function () use ($request) {

            $items = $request->input('items');

            $layananPertama = Layanan::findOrFail(
                $items[0]['layanan_id']
            );

            $totalHarga = 0;

            foreach ($items as $item) {
                $layanan = Layanan::findOrFail($item['layanan_id']);

                $totalHarga += $layanan->harga * $item['jumlah'];
            }

            // Membuat satu data pesanan utama
            $data = Pesanan::create([
                'kode_pesanan' => 'LNS-' . strtoupper(Str::random(8)),
                'pelanggan_id' => $request->pelanggan_id,

                // Kolom lama dipertahankan untuk kompatibilitas
                'layanan_id' => $layananPertama->id,
                'jumlah' => $items[0]['jumlah'],

                'total_harga' => $totalHarga,
                'tanggal_masuk' => $request->tanggal_masuk,
                'estimasi_selesai' => $request->estimasi_selesai,
                'status' => 'Menunggu',
                'catatan' => $request->catatan
            ]);

            // Menyimpan semua layanan ke detail_pesanan
            foreach ($items as $item) {
                $layanan = Layanan::findOrFail($item['layanan_id']);

                DetailPesanan::create([
                    'pesanan_id' => $data->id,
                    'layanan_id' => $layanan->id,
                    'jumlah' => $item['jumlah'],
                    'harga_satuan' => $layanan->harga,
                    'subtotal' => $layanan->harga * $item['jumlah']
                ]);
            }

            // Riwayat status awal
            RiwayatStatus::create([
                'pesanan_id' => $data->id,
                'status' => 'Menunggu',
                'keterangan' => 'Pesanan baru diterima',
                'waktu_status' => now(),
                'user_id' => null
            ]);

            return $data;
        });

        return response()->json([
            'success' => true,
            'message' => 'Pesanan berhasil ditambahkan',
            'data' => $pesanan->load([
                'pelanggan',
                'layanan',
                'detailPesanan.layanan'
            ])
        ], 201);
    }

    // Detail pesanan berdasarkan kode
    public function show($kode)
    {
        $pesanan = Pesanan::with([
            'pelanggan',
            'layanan',
            'detailPesanan.layanan',
            'pembayaran',
            'riwayatStatus'
        ])->where('kode_pesanan', $kode)->first();

        if (!$pesanan) {
            return response()->json([
                'success' => false,
                'message' => 'Pesanan tidak ditemukan'
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $pesanan
        ]);
    }

    // Mengubah status pesanan
    public function updateStatus(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|in:Menunggu,Diproses,Selesai,Diambil'
        ]);

        $pesanan = DB::transaction(function () use ($request, $id) {

            $data = Pesanan::findOrFail($id);

            $data->update([
                'status' => $request->status
            ]);

            RiwayatStatus::create([
                'pesanan_id' => $data->id,
                'status' => $request->status,
                'keterangan' => 'Status pesanan diperbarui',
                'waktu_status' => now(),
                'user_id' => null
            ]);

            return $data;
        });

        return response()->json([
            'success' => true,
            'message' => 'Status pesanan berhasil diperbarui',
            'data' => $pesanan
        ]);
    }
}
