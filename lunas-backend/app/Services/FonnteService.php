<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class FonnteService
{
    public function kirimPesan(string $nomor, string $pesan): array
    {
        $token = config('services.fonnte.token');

        if (!$token) {
            throw new RuntimeException('Token Fonnte belum dikonfigurasi.');
        }

        $nomor = preg_replace('/\D/', '', $nomor) ?? '';
        if (!str_starts_with($nomor, '62')) {
            throw new RuntimeException('Nomor WhatsApp harus menggunakan kode negara 62.');
        }

        $response = Http::timeout(15)->withHeaders([
            'Authorization' => $token,
        ])->asForm()->post('https://api.fonnte.com/send', [
            'target' => $nomor,
            'message' => $pesan,
        ]);

        $hasil = $response->json();
        Log::info('Respons Fonnte diterima.', [
            'http_status' => $response->status(),
            'response' => $hasil ?? $response->body(),
        ]);

        if ($response->failed() || !is_array($hasil) || filter_var($hasil['status'] ?? false, FILTER_VALIDATE_BOOLEAN) !== true) {
            Log::warning('Fonnte melaporkan pengiriman pesan gagal.', [
                'http_status' => $response->status(),
                'response' => $hasil ?? $response->body(),
            ]);
            throw new RuntimeException('Fonnte tidak mengonfirmasi pengiriman pesan.');
        }

        return $hasil;
    }
}
