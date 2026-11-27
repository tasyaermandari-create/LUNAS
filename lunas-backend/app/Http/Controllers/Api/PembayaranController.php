<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Pembayaran;
use App\Models\Pesanan;

class PembayaranController extends Controller
{
    // Menampilkan semua pembayaran
    public function index()
    {
        $pembayaran = Pembayaran::with('pesanan')
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Data pembayaran berhasil diambil',
            'data' => $pembayaran
        ]);
    }

    // Menambahkan pembayaran
    public function store(Request $request)
    {
        $request->validate([
            'pesanan_id' => 'required|exists:pesanan,id',
            'nominal' => 'required|numeric|min:1',
            'metode' => 'nullable|in:Tunai,Transfer,QRIS',
            'tanggal_bayar' => 'required|date',
            'keterangan' => 'nullable|string'
        ]);

        $pesanan = Pesanan::findOrFail($request->pesanan_id);

        $pembayaran = Pembayaran::create([
            'pesanan_id' => $request->pesanan_id,
            'nominal' => $request->nominal,
            'metode' => $request->metode,
            'tanggal_bayar' => $request->tanggal_bayar,
            'keterangan' => $request->keterangan
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Pembayaran berhasil ditambahkan',
            'data' => $pembayaran->load('pesanan')
        ], 201);
    }

    // Melihat detail pembayaran
    public function show($id)
    {
        $pembayaran = Pembayaran::with('pesanan')->find($id);

        if (!$pembayaran) {
            return response()->json([
                'success' => false,
                'message' => 'Pembayaran tidak ditemukan'
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $pembayaran
        ]);
    }
}
