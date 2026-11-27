<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Models\Pesanan;
use App\Models\Pelanggan;
use App\Models\Layanan;
use App\Models\RiwayatStatus;

class PesananController extends Controller
{
    // Menampilkan semua pesanan
    public function index()
    {
        $pesanan = Pesanan::with(['pelanggan', 'layanan'])
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Data pesanan berhasil diambil',
            'data' => $pesanan
        ]);
    }

    // Menambahkan pesanan
    public function store(Request $request)
    {
        $request->validate([
            'pelanggan_id' => 'required|exists:pelanggan,id',
            'layanan_id' => 'required|exists:layanan,id',
            'jumlah' => 'required|numeric|min:0.01',
            'tanggal_masuk' => 'required|date',
            'estimasi_selesai' => 'nullable|date|after_or_equal:tanggal_masuk',
            'catatan' => 'nullable|string'
        ]);

        $pesanan = DB::transaction(function () use ($request) {

            $layanan = Layanan::findOrFail($request->layanan_id);

            $totalHarga = $layanan->harga * $request->jumlah;

            $data = Pesanan::create([
                'kode_pesanan' => 'LNS-' . strtoupper(Str::random(8)),
                'pelanggan_id' => $request->pelanggan_id,
                'layanan_id' => $request->layanan_id,
                'jumlah' => $request->jumlah,
                'total_harga' => $totalHarga,
                'tanggal_masuk' => $request->tanggal_masuk,
                'estimasi_selesai' => $request->estimasi_selesai,
                'status' => 'Menunggu',
                'catatan' => $request->catatan
            ]);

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
            'data' => $pesanan->load(['pelanggan', 'layanan'])
        ], 201);
    }

    // Detail pesanan
    public function show($kode)
    {
        $pesanan = Pesanan::with([
            'pelanggan',
            'layanan',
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
