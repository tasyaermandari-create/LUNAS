<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DetailPesanan;
use App\Models\Layanan;
use App\Models\Pelanggan;
use App\Models\Pembayaran;
use App\Models\Pesanan;
use App\Models\RiwayatStatus;
use App\Services\FonnteService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class PesananController extends Controller
{
    public function index()
    {
        $pesanan = Pesanan::with([
            'pelanggan',
            'layanan',
            'detailPesanan.layanan',
            'pembayaran',
            'riwayatStatus',
        ])->latest()->get();
        $pesanan->each(function (Pesanan $item) {
            $this->tambahkanRingkasanPembayaran($item);
        });

        return response()->json([
            'success' => true,
            'message' => 'Data pesanan berhasil diambil',
            'data' => $pesanan,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'pelanggan_id' => 'nullable|exists:pelanggan,id',
            'nama' => 'required|string|max:100',
            'no_hp' => ['required', 'string', 'max:20', 'regex:/^[0-9+\s().-]+$/'],
            'items' => 'required|array|min:1',
            'items.*.layanan_id' => 'required|integer|exists:layanan,id',
            'items.*.jumlah' => 'required|numeric|min:0.01|max:999999.99',
            'tanggal_masuk' => 'required|date',
            'estimasi_selesai' => 'required|date|after_or_equal:tanggal_masuk',
            'pembayaran_awal' => 'nullable|numeric|min:0',
            'catatan' => 'nullable|string',
        ]);

        $nomorWhatsapp = $this->normalisasiNomor($validated['no_hp']);
        if (strlen($nomorWhatsapp) < 10 || strlen($nomorWhatsapp) > 15 || !str_starts_with($nomorWhatsapp, '62')) {
            throw ValidationException::withMessages([
                'no_hp' => ['Masukkan nomor WhatsApp Indonesia yang valid.'],
            ]);
        }

        $pesanan = DB::transaction(function () use ($validated, $nomorWhatsapp) {
            if (!empty($validated['pelanggan_id'])) {
                $pelanggan = Pelanggan::findOrFail($validated['pelanggan_id']);
                $pelanggan->update([
                    'nama' => trim($validated['nama']),
                    'no_hp' => $nomorWhatsapp,
                ]);
            } else {
                $pelanggan = Pelanggan::firstOrCreate(
                    ['no_hp' => $nomorWhatsapp],
                    ['nama' => trim($validated['nama'])]
                );
                if ($pelanggan->nama !== trim($validated['nama'])) {
                    $pelanggan->update(['nama' => trim($validated['nama'])]);
                }
            }

            $layananById = Layanan::whereIn(
                'id',
                collect($validated['items'])->pluck('layanan_id')->unique()
            )->get()->keyBy('id');

            $rincian = [];
            $totalHargaSen = 0;
            foreach ($validated['items'] as $index => $item) {
                $layanan = $layananById->get($item['layanan_id']);
                $jumlah = (float) $item['jumlah'];
                $satuanKilogram = strtolower(trim($layanan->satuan)) === 'kg';
                if ($jumlah < ($satuanKilogram ? 0.01 : 1)
                    || (!$satuanKilogram && floor($jumlah) !== $jumlah)) {
                    throw ValidationException::withMessages([
                        "items.{$index}.jumlah" => [
                            $satuanKilogram
                                ? 'Jumlah layanan kg minimal 0,01.'
                                : 'Jumlah layanan ini harus berupa bilangan bulat minimal 1.',
                        ],
                    ]);
                }

                $hargaSen = (int) round((float) $layanan->harga * 100);
                $jumlahPerseratus = (int) round($jumlah * 100);
                $subtotalSen = (int) round($hargaSen * $jumlahPerseratus / 100);
                $subtotal = $subtotalSen / 100;
                $totalHargaSen += $subtotalSen;
                $rincian[] = [
                    'layanan' => $layanan,
                    'jumlah' => $jumlah,
                    'subtotal' => $subtotal,
                ];
            }
            $totalHarga = $totalHargaSen / 100;
            $pembayaranAwal = round((float) ($validated['pembayaran_awal'] ?? 0), 2);

            if ($pembayaranAwal > $totalHarga) {
                throw ValidationException::withMessages([
                    'pembayaran_awal' => ['Pembayaran awal tidak boleh melebihi total pesanan.'],
                ]);
            }

            $pertama = $rincian[0];
            $dataPesanan = Pesanan::create([
                'kode_pesanan' => 'LNS-' . strtoupper(Str::random(8)),
                'pelanggan_id' => $pelanggan->id,
                'layanan_id' => $pertama['layanan']->id,
                'jumlah' => $pertama['jumlah'],
                'total_harga' => $totalHarga,
                'tanggal_masuk' => $validated['tanggal_masuk'],
                'estimasi_selesai' => $validated['estimasi_selesai'],
                'status' => Pesanan::STATUS_MENUNGGU,
                'catatan' => $validated['catatan'] ?? null,
            ]);

            foreach ($rincian as $item) {
                DetailPesanan::create([
                    'pesanan_id' => $dataPesanan->id,
                    'layanan_id' => $item['layanan']->id,
                    'jumlah' => $item['jumlah'],
                    'harga_satuan' => $item['layanan']->harga,
                    'subtotal' => $item['subtotal'],
                ]);
            }

            if ($pembayaranAwal > 0) {
                Pembayaran::create([
                    'pesanan_id' => $dataPesanan->id,
                    'nominal' => $pembayaranAwal,
                    'metode' => null,
                    'tanggal_bayar' => now(),
                    'keterangan' => 'Pembayaran awal / DP',
                ]);
            }

            RiwayatStatus::create([
                'pesanan_id' => $dataPesanan->id,
                'status' => Pesanan::STATUS_MENUNGGU,
                'keterangan' => 'Pesanan baru diterima',
                'waktu_status' => now(),
                'user_id' => null,
            ]);

            return $dataPesanan;
        });

        $pesanan->load(['pelanggan', 'layanan', 'detailPesanan.layanan', 'pembayaran', 'riwayatStatus']);
        $whatsapp = $this->kirimStruk($pesanan);

        return response()->json([
            'success' => true,
            'message' => $whatsapp['status'] === 'terkirim'
                ? 'Pesanan berhasil disimpan dan struk berhasil dikirim ke WhatsApp pelanggan.'
                : 'Pesanan berhasil disimpan, tetapi struk gagal dikirim ke WhatsApp. Silakan coba kirim ulang.',
            'whatsapp' => $whatsapp,
            'data' => $this->tambahkanRingkasanPembayaran($pesanan->fresh()->load([
                'pelanggan',
                'layanan',
                'detailPesanan.layanan',
                'pembayaran',
                'riwayatStatus',
            ])),
        ], 201);
    }

    public function show($kode)
    {
        $pesanan = Pesanan::with([
            'pelanggan',
            'layanan',
            'detailPesanan.layanan',
            'pembayaran',
            'riwayatStatus',
        ])->where('kode_pesanan', $kode)->first();

        if (!$pesanan) {
            return response()->json([
                'success' => false,
                'message' => 'Pesanan tidak ditemukan',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $this->tambahkanRingkasanPembayaran($pesanan),
        ]);
    }

    public function kirimUlangStruk($kode)
    {
        $pesanan = Pesanan::with([
            'pelanggan',
            'layanan',
            'detailPesanan.layanan',
            'pembayaran',
            'riwayatStatus',
        ])->where('kode_pesanan', $kode)->first();

        if (!$pesanan) {
            return response()->json([
                'success' => false,
                'message' => 'Pesanan tidak ditemukan',
            ], 404);
        }

        $whatsapp = $this->kirimStruk($pesanan);

        return response()->json([
            'success' => true,
            'message' => $whatsapp['status'] === 'terkirim'
                ? 'Struk berhasil dikirim ke WhatsApp pelanggan.'
                : 'Struk gagal dikirim ke WhatsApp. Silakan periksa konfigurasi dan coba lagi.',
            'whatsapp' => $whatsapp,
            'data' => $this->tambahkanRingkasanPembayaran($pesanan->fresh()->load([
                'pelanggan',
                'layanan',
                'detailPesanan.layanan',
                'pembayaran',
                'riwayatStatus',
            ])),
        ]);
    }

    public function tracking($kode)
    {
        $pesanan = Pesanan::query()
            ->select([
                'id',
                'kode_pesanan',
                'status',
                'tanggal_masuk',
                'estimasi_selesai',
                'total_harga',
            ])
            ->with([
                'detailPesanan:id,pesanan_id,layanan_id,jumlah,harga_satuan,subtotal',
                'detailPesanan.layanan:id,nama_layanan,satuan',
                'pembayaran:id,pesanan_id,nominal',
                'riwayatStatus:id,pesanan_id,status,waktu_status',
            ])
            ->where('kode_pesanan', $kode)
            ->first();

        if (!$pesanan) {
            return response()->json([
                'success' => false,
                'message' => 'Pesanan tidak ditemukan',
            ], 404);
        }

        $totalDibayar = (float) $pesanan->pembayaran->sum('nominal');

        return response()->json([
            'success' => true,
            'data' => [
                'kode_pesanan' => $pesanan->kode_pesanan,
                'status' => $pesanan->status,
                'tanggal_masuk' => $pesanan->tanggal_masuk,
                'estimasi_selesai' => $pesanan->estimasi_selesai,
                'total_harga' => (float) $pesanan->total_harga,
                'total_dibayar' => $totalDibayar,
                'sisa_tagihan' => max(0, (float) $pesanan->total_harga - $totalDibayar),
                'detail_pesanan' => $pesanan->detailPesanan->map(fn (DetailPesanan $detail) => [
                    'jumlah' => (float) $detail->jumlah,
                    'harga_satuan' => (float) $detail->harga_satuan,
                    'subtotal' => (float) $detail->subtotal,
                    'layanan' => [
                        'nama_layanan' => $detail->layanan->nama_layanan,
                        'satuan' => $detail->layanan->satuan,
                    ],
                ])->values(),
                'riwayat_status' => $pesanan->riwayatStatus->map(fn (RiwayatStatus $riwayat) => [
                    'status' => $riwayat->status,
                    'waktu_status' => $riwayat->waktu_status,
                ])->values(),
            ],
        ]);
    }

    public function updateStatus(Request $request, $id)
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(Pesanan::STATUSES)],
        ]);

        $hasil = DB::transaction(function () use ($validated, $id) {
            $data = Pesanan::with('pelanggan')->lockForUpdate()->findOrFail($id);
            if ($data->status === $validated['status']) {
                return ['pesanan' => $data, 'berubah' => false];
            }

            $data->update(['status' => $validated['status']]);
            RiwayatStatus::create([
                'pesanan_id' => $data->id,
                'status' => $validated['status'],
                'keterangan' => 'Status pesanan diperbarui',
                'waktu_status' => now(),
                'user_id' => null,
            ]);

            return ['pesanan' => $data, 'berubah' => true];
        });

        $pesanan = $hasil['pesanan'];
        if ($hasil['berubah'] && $pesanan->pelanggan->no_hp) {
            try {
                app(FonnteService::class)->kirimPesan(
                    $this->normalisasiNomor($pesanan->pelanggan->no_hp),
                    "Halo {$pesanan->pelanggan->nama}, status pesanan {$pesanan->kode_pesanan} sekarang {$pesanan->status}."
                );
            } catch (Throwable $e) {
                Log::error('Gagal mengirim notifikasi perubahan status Fonnte.', [
                    'pesanan_id' => $pesanan->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return response()->json([
            'success' => true,
            'message' => $hasil['berubah']
                ? 'Status pesanan berhasil diperbarui'
                : 'Status pesanan tidak berubah',
            'data' => $pesanan,
        ]);
    }

    private function kirimStruk(Pesanan $pesanan): array
    {
        $nomor = $this->normalisasiNomor($pesanan->pelanggan->no_hp ?? '');
        if (strlen($nomor) < 10 || strlen($nomor) > 15 || !str_starts_with($nomor, '62')) {
            return $this->setStatusWhatsapp($pesanan, 'gagal', 'Nomor WhatsApp pelanggan tidak valid.');
        }

        try {
            $response = app(FonnteService::class)->kirimPesan(
                $nomor,
                $this->formatStruk($pesanan)
            );
            Log::info('Struk pesanan diterima oleh Fonnte.', [
                'pesanan_id' => $pesanan->id,
                'response' => $response,
            ]);

            return $this->setStatusWhatsapp($pesanan, 'terkirim', null);
        } catch (Throwable $e) {
            Log::error('Gagal mengirim struk pesanan melalui Fonnte.', [
                'pesanan_id' => $pesanan->id,
                'error' => $e->getMessage(),
            ]);

            return $this->setStatusWhatsapp($pesanan, 'gagal', 'Pengiriman WhatsApp gagal.');
        }
    }

    private function setStatusWhatsapp(Pesanan $pesanan, string $status, ?string $error): array
    {
        $pesanan->update([
            'whatsapp_status' => $status,
            'whatsapp_error' => $error,
        ]);

        return ['status' => $status, 'error' => $error];
    }

    private function tambahkanRingkasanPembayaran(Pesanan $pesanan): Pesanan
    {
        $totalDibayar = (float) $pesanan->pembayaran->sum('nominal');
        $pesanan->setAttribute('total_dibayar', $totalDibayar);
        $pesanan->setAttribute(
            'sisa_tagihan',
            max(0, (float) $pesanan->total_harga - $totalDibayar)
        );

        return $pesanan;
    }

    private function formatStruk(Pesanan $pesanan): string
    {
        $bulan = [
            1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
        ];
        $formatTanggal = static function ($tanggal) use ($bulan): string {
            if (!$tanggal) {
                return '-';
            }
            $tanggal = \Illuminate\Support\Carbon::parse($tanggal);

            return $tanggal->format('j') . ' ' . $bulan[(int) $tanggal->format('n')] . ' ' . $tanggal->format('Y');
        };
        $totalDibayar = (float) $pesanan->pembayaran->sum('nominal');

        $baris = [
            '🧺 *LUNAS LAUNDRY*',
            '*STRUK PESANAN*',
            '',
            "Halo, {$pesanan->pelanggan->nama}! Terima kasih sudah menggunakan layanan LUNAS Laundry.",
            '',
            '━━━━━━━━━━━━━━',
            '*INFORMASI PESANAN*',
            "Kode: {$pesanan->kode_pesanan}",
            "Nama: {$pesanan->pelanggan->nama}",
            'Tanggal Masuk: ' . $formatTanggal($pesanan->tanggal_masuk),
            'Estimasi Selesai: ' . $formatTanggal($pesanan->estimasi_selesai),
            '━━━━━━━━━━━━━━',
            '',
            '*DETAIL LAYANAN*',
            '',
        ];

        $details = $pesanan->detailPesanan;
        if ($details->isEmpty() && $pesanan->layanan) {
            $jumlahLegacy = (float) $pesanan->jumlah;
            $details = collect([(object) [
                'layanan' => $pesanan->layanan,
                'jumlah' => $jumlahLegacy,
                'harga_satuan' => $jumlahLegacy > 0 ? (float) $pesanan->total_harga / $jumlahLegacy : 0,
                'subtotal' => $pesanan->total_harga,
            ]]);
        }

        foreach ($details as $index => $detail) {
            $namaLayanan = $detail->layanan->nama_layanan;
            $satuan = $detail->layanan->satuan;
            $baris[] = ($index + 1) . ". {$namaLayanan}";
            $baris[] = $this->formatJumlah($detail->jumlah) . " {$satuan} × Rp" . $this->formatRupiah((float) $detail->harga_satuan);
            $baris[] = 'Subtotal: Rp' . $this->formatRupiah((float) $detail->subtotal);
            $baris[] = '';
        }

        $baris[] = '━━━━━━━━━━━━━━';
        $baris[] = 'Total: Rp' . $this->formatRupiah((float) $pesanan->total_harga);
        $baris[] = 'DP: Rp' . $this->formatRupiah($totalDibayar);
        $baris[] = 'Sisa Pembayaran: Rp' . $this->formatRupiah(max(0, (float) $pesanan->total_harga - $totalDibayar));
        $baris[] = '';
        $baris[] = "Status: {$pesanan->status}";
        $baris[] = '';
        $baris[] = 'Terima kasih telah mempercayakan laundry Anda kepada kami.';
        $baris[] = '';
        $baris[] = '*LUNAS Laundry*';
        $baris[] = 'Menemani kebutuhan laundry Anda.';
        $baris[] = '';
        $baris[] = '*CEK STATUS PESANAN*';
        $baris[] = 'Untuk melihat perkembangan cucian Anda, klik link berikut:';
        $baris[] = $this->urlTracking($pesanan);

        return implode("\n", $baris);
    }

    private function urlTracking(Pesanan $pesanan): string
    {
        $baseUrl = trim((string) config('services.frontend.url'));
        $parts = parse_url($baseUrl);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower(trim($parts['host'] ?? '', '[]'));
        $isLoopback = $host === 'localhost'
            || str_ends_with($host, '.localhost')
            || $host === '::1'
            || (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && str_starts_with($host, '127.'));

        if (!filter_var($baseUrl, FILTER_VALIDATE_URL)
            || !in_array($scheme, ['http', 'https'], true)
            || $host === ''
            || $isLoopback) {
            throw new \RuntimeException('VITE_APP_URL harus diisi dengan URL frontend publik, bukan localhost.');
        }

        return rtrim($baseUrl, '/') . '/?kode=' . rawurlencode($pesanan->kode_pesanan) . '#tracking';
    }

    private function normalisasiNomor(string $nomor): string
    {
        $angka = preg_replace('/\D/', '', $nomor) ?? '';
        if (str_starts_with($angka, '0')) {
            return '62' . substr($angka, 1);
        }
        if (str_starts_with($angka, '8')) {
            return '62' . $angka;
        }

        return $angka;
    }

    private function formatJumlah($jumlah): string
    {
        return rtrim(rtrim(number_format((float) $jumlah, 2, ',', '.'), '0'), ',');
    }

    private function formatRupiah(float $nominal): string
    {
        return rtrim(rtrim(number_format($nominal, 2, ',', '.'), '0'), ',');
    }
}
