<?php

namespace Tests\Feature;

use App\Models\Layanan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PesananMultipleLayananTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if (!Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table) {
                $table->id();
            });
        }
        config([
            'services.fonnte.token' => 'test-token',
            'services.frontend.url' => 'https://lunas-test.example',
        ]);
    }

    public function test_it_saves_multiple_service_lines_and_initial_payment_in_one_order(): void
    {
        Http::fake(['https://api.fonnte.com/send' => Http::response(['status' => true], 200)]);
        $lipat = $this->buatLayanan('Cuci Lipat', 7000, 'kg');
        $sepatu = $this->buatLayanan('Cuci Sepatu', 25000, 'pasang');
        $selimut = $this->buatLayanan('Cuci Selimut', 10000, 'item');

        $response = $this->postJson('/api/pesanan', [
            'nama' => 'Andi',
            'no_hp' => '081234567890',
            'items' => [
                ['layanan_id' => $lipat->id, 'jumlah' => 5],
                ['layanan_id' => $sepatu->id, 'jumlah' => 1],
                ['layanan_id' => $selimut->id, 'jumlah' => 2],
            ],
            'tanggal_masuk' => '2026-12-11',
            'estimasi_selesai' => '2026-12-13',
            'pembayaran_awal' => 20000,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.total_harga', 80000)
            ->assertJsonPath('data.status', 'Menunggu')
            ->assertJsonPath('data.total_dibayar', 20000)
            ->assertJsonPath('data.sisa_tagihan', 60000)
            ->assertJsonPath('data.whatsapp_status', 'terkirim')
            ->assertJsonCount(3, 'data.detail_pesanan');

        $this->assertDatabaseCount('pesanan', 1);
        $this->assertDatabaseCount('detail_pesanan', 3);
        $this->assertDatabaseCount('riwayat_status', 1);
        $this->assertDatabaseHas('riwayat_status', [
            'pesanan_id' => $response->json('data.id'),
            'status' => 'Menunggu',
            'keterangan' => 'Pesanan baru diterima',
        ]);
        $this->assertDatabaseHas('pembayaran', [
            'pesanan_id' => $response->json('data.id'),
            'nominal' => '20000.00',
            'keterangan' => 'Pembayaran awal / DP',
        ]);
        $this->assertSame(
            '6281234567890',
            $response->json('data.pelanggan.no_hp')
        );
        Http::assertSent(function (Request $request) use ($response) {
            $trackingUrl = 'https://lunas-test.example/?kode='
                . $response->json('data.kode_pesanan')
                . '#tracking';

            return $request->url() === 'https://api.fonnte.com/send'
                && $request['target'] === '6281234567890'
                && str_contains($request['message'], $response->json('data.kode_pesanan'))
                && str_contains($request['message'], $trackingUrl)
                && str_contains($request['message'], 'Halo, Andi!')
                && str_contains($request['message'], 'Tanggal Masuk: 11 Desember 2026')
                && str_contains($request['message'], 'Estimasi Selesai: 13 Desember 2026')
                && str_contains($request['message'], '5 kg × Rp7.000')
                && str_contains($request['message'], 'Subtotal: Rp35.000')
                && str_contains($request['message'], 'Cuci Sepatu')
                && str_contains($request['message'], '1 pasang × Rp25.000')
                && str_contains($request['message'], 'Subtotal: Rp25.000')
                && str_contains($request['message'], 'Total: Rp80.000')
                && str_contains($request['message'], 'DP: Rp20.000')
                && str_contains($request['message'], 'Sisa Pembayaran: Rp60.000');
        });

        $this->getJson('/api/tracking/' . $response->json('data.kode_pesanan'))
            ->assertOk()
            ->assertJsonPath('data.kode_pesanan', $response->json('data.kode_pesanan'))
            ->assertJsonPath('data.status', 'Menunggu')
            ->assertJsonPath('data.tanggal_masuk', '2026-12-11')
            ->assertJsonPath('data.estimasi_selesai', '2026-12-13')
            ->assertJsonPath('data.total_dibayar', 20000)
            ->assertJsonPath('data.sisa_tagihan', 60000)
            ->assertJsonPath('data.detail_pesanan.0.layanan.nama_layanan', 'Cuci Lipat')
            ->assertJsonPath('data.detail_pesanan.1.layanan.nama_layanan', 'Cuci Sepatu')
            ->assertJsonMissingPath('data.pelanggan')
            ->assertJsonMissingPath('data.whatsapp_error');
    }

    public function test_two_services_are_saved_under_the_same_order_code(): void
    {
        Http::fake(['https://api.fonnte.com/send' => Http::response(['status' => true], 200)]);
        $lipat = $this->buatLayanan('Cuci Lipat', 7000, 'kg');
        $sepatu = $this->buatLayanan('Cuci Sepatu', 25000, 'pasang');

        $response = $this->postJson('/api/pesanan', [
            'nama' => 'Andi',
            'no_hp' => '081234567890',
            'items' => [
                ['layanan_id' => $lipat->id, 'jumlah' => 5],
                ['layanan_id' => $sepatu->id, 'jumlah' => 1],
            ],
            'tanggal_masuk' => '2026-12-11',
            'estimasi_selesai' => '2026-12-13',
            'pembayaran_awal' => 20000,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.total_harga', 60000)
            ->assertJsonPath('data.sisa_tagihan', 40000)
            ->assertJsonCount(2, 'data.detail_pesanan');
        $this->assertDatabaseCount('pesanan', 1);
        $this->assertDatabaseCount('detail_pesanan', 2);
    }

    public function test_fonnte_failure_keeps_the_order_and_can_be_retried(): void
    {
        Http::fake([
            'https://api.fonnte.com/send' => Http::sequence()
                ->push(['status' => false, 'reason' => 'invalid token'], 200)
                ->push(['status' => true], 200),
        ]);
        $layanan = $this->buatLayanan('Cuci Lipat', 7000, 'kg');

        $response = $this->postJson('/api/pesanan', [
            'nama' => 'Andi',
            'no_hp' => '081234567890',
            'items' => [['layanan_id' => $layanan->id, 'jumlah' => 1]],
            'tanggal_masuk' => '2026-12-11',
            'estimasi_selesai' => '2026-12-13',
        ]);
        $response->assertCreated()
            ->assertJsonPath('whatsapp.status', 'gagal')
            ->assertJsonPath('data.whatsapp_status', 'gagal');

        $kode = $response->json('data.kode_pesanan');
        $this->assertDatabaseCount('pesanan', 1);

        $this->postJson("/api/pesanan/{$kode}/kirim-ulang")
            ->assertOk()
            ->assertJsonPath('whatsapp.status', 'terkirim')
            ->assertJsonPath('data.whatsapp_status', 'terkirim');

        $this->assertDatabaseCount('pesanan', 1);
        $this->assertDatabaseHas('pesanan', [
            'kode_pesanan' => $kode,
            'whatsapp_status' => 'terkirim',
        ]);
    }

    public function test_initial_payment_cannot_exceed_the_total(): void
    {
        Http::fake();
        $layanan = $this->buatLayanan('Cuci Lipat', 7000, 'kg');

        $this->postJson('/api/pesanan', [
            'nama' => 'Andi',
            'no_hp' => '081234567890',
            'items' => [['layanan_id' => $layanan->id, 'jumlah' => 1]],
            'tanggal_masuk' => '2026-12-11',
            'estimasi_selesai' => '2026-12-13',
            'pembayaran_awal' => 7001,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('pembayaran_awal');

        $this->assertDatabaseCount('pesanan', 0);
        $this->assertDatabaseCount('pembayaran', 0);
    }

    public function test_it_accepts_decimal_kg_quantities(): void
    {
        Http::fake(['https://api.fonnte.com/send' => Http::response(['status' => true], 200)]);
        $layanan = $this->buatLayanan('Cuci Lipat', 7000, 'kg');

        $this->postJson('/api/pesanan', [
            'nama' => 'Andi',
            'no_hp' => '081234567890',
            'items' => [['layanan_id' => $layanan->id, 'jumlah' => 2.69]],
            'tanggal_masuk' => '2026-12-11',
            'estimasi_selesai' => '2026-12-13',
        ])->assertCreated()
            ->assertJsonPath('data.detail_pesanan.0.jumlah', 2.69);
    }

    public function test_it_rejects_decimal_quantities_for_item_and_pasang_services(): void
    {
        Http::fake();
        $item = $this->buatLayanan('Cuci Item', 7000, 'item');
        $pasang = $this->buatLayanan('Cuci Sepatu', 25000, 'pasang');

        foreach ([$item, $pasang] as $layanan) {
            $this->postJson('/api/pesanan', [
                'nama' => 'Andi',
                'no_hp' => '081234567890',
                'items' => [['layanan_id' => $layanan->id, 'jumlah' => 2.69]],
                'tanggal_masuk' => '2026-12-11',
                'estimasi_selesai' => '2026-12-13',
            ])->assertUnprocessable()
                ->assertJsonValidationErrors('items.0.jumlah');
        }

        $this->assertDatabaseCount('pesanan', 0);
    }

    public function test_missing_public_url_keeps_order_and_reports_whatsapp_failure(): void
    {
        config(['services.frontend.url' => 'http://localhost:5173']);
        Http::fake();
        $layanan = $this->buatLayanan('Cuci Lipat', 7000, 'kg');

        $response = $this->postJson('/api/pesanan', [
            'nama' => 'Andi',
            'no_hp' => '081234567890',
            'items' => [['layanan_id' => $layanan->id, 'jumlah' => 1]],
            'tanggal_masuk' => '2026-12-11',
            'estimasi_selesai' => '2026-12-13',
        ]);

        $response->assertCreated()
            ->assertJsonPath('whatsapp.status', 'gagal')
            ->assertJsonPath('data.whatsapp_status', 'gagal');
        $this->assertDatabaseCount('pesanan', 1);
        $this->assertDatabaseCount('detail_pesanan', 1);
        $this->assertDatabaseCount('riwayat_status', 1);
        Http::assertNothingSent();
    }

    public function test_tracking_returns_not_found_for_unknown_order_code(): void
    {
        $this->getJson('/api/tracking/LNS-NOT-FOUND')
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Pesanan tidak ditemukan');
    }

    private function buatLayanan(string $nama, int $harga, string $satuan): Layanan
    {
        return Layanan::create([
            'nama_layanan' => $nama,
            'harga' => $harga,
            'satuan' => $satuan,
        ]);
    }
}
