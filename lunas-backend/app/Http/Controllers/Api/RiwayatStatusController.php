<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RiwayatStatus;

class RiwayatStatusController extends Controller
{
    public function index()
    {
        $riwayat = RiwayatStatus::with([
            'pesanan',
            'user'
        ])->latest('waktu_status')->get();

        return response()->json([
            'success' => true,
            'message' => 'Data riwayat status berhasil diambil',
            'data' => $riwayat
        ]);
    }

    public function show($id)
    {
        $riwayat = RiwayatStatus::with([
            'pesanan',
            'user'
        ])->find($id);

        if (!$riwayat) {
            return response()->json([
                'success' => false,
                'message' => 'Riwayat status tidak ditemukan'
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $riwayat
        ]);
    }
}
