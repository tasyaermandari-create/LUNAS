
<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\Models\Pembayaran;
use App\Models\Pesanan;

class PembayaranController extends Controller
{
    // Menampilkan semua pembayaran
    public function index()
    {
        $pembayaran = Pembayaran::with([
            'pesanan.pelanggan',
            'pesanan.detailPesanan.layanan'
        ])->latest()->get();

        return response()->json([
            'success' => true,
            'message' => 'Data pembayaran berhasil diambil',
            'data' => $pembayaran
        ]);
    }

    // Menambahkan pembayaran
    public function store(Request $request)
    {
        $validated = $request->validate([
            'pesanan_id' => 'required|exists:pesanan,id',
            'nominal' => 'required|numeric|min:1',
            'metode' => 'nullable|in:Tunai,Transfer,QRIS',
            'tanggal_bayar' => 'required|date',
            'keterangan' => 'nullable|string'
        ]);

        $pembayaran = DB::transaction(function () use ($validated) {

            // Mengunci pesanan selama proses pembayaran
            $pesanan = Pesanan::whereKey($validated['pesanan_id'])
                ->lockForUpdate()
                ->firstOrFail();

            // Menghitung seluruh pembayaran sebelumnya
            $sudahDibayar = (float) Pembayaran::where(
                'pesanan_id',
                $pesanan->id
            )->sum('nominal');

            $sisaTagihan = (float) $pesanan->total_harga - $sudahDibayar;

            $nominal = (float) $validated['nominal'];

            // Mencegah pembayaran melebihi tagihan
            if ($nominal > $sisaTagihan || $sisaTagihan <= 0) {
                throw ValidationException::withMessages([
                    'nominal' => [
                        'Nominal pembayaran melebihi sisa tagihan. Sisa tagihan: Rp'
                        . number_format(max(0, $sisaTagihan), 0, ',', '.')
                    ]
                ]);
            }

            return Pembayaran::create([
                'pesanan_id' => $pesanan->id,
                'nominal' => $nominal,
                'metode' => $validated['metode'] ?? null,
                'tanggal_bayar' => $validated['tanggal_bayar'],
                'keterangan' => $validated['keterangan'] ?? null
            ]);
        });

        $pesanan = Pesanan::with([
            'pelanggan',
            'detailPesanan.layanan',
            'pembayaran'
        ])->findOrFail($validated['pesanan_id']);

        $totalDibayar = (float) $pesanan->pembayaran->sum('nominal');

        $sisaTagihan = max(
            0,
            (float) $pesanan->total_harga - $totalDibayar
        );

        return response()->json([
            'success' => true,
            'message' => 'Pembayaran berhasil ditambahkan',
            'data' => [
                'pembayaran' => $pembayaran,
                'pesanan' => $pesanan,
                'total_tagihan' => (float) $pesanan->total_harga,
                'total_dibayar' => $totalDibayar,
                'sisa_tagihan' => $sisaTagihan,
                'status_pembayaran' => $sisaTagihan <= 0
                    ? 'Lunas'
                    : 'Belum Lunas'
            ]
        ], 201);
    }

    // Melihat detail pembayaran
    public function show($id)
    {
        $pembayaran = Pembayaran::with([
            'pesanan.pelanggan',
            'pesanan.detailPesanan.layanan'
        ])->find($id);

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
