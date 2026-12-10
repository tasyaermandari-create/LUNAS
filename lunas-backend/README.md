<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## LUNAS: pesanan multi-layanan

Satu request pesanan menerima `items` sebagai daftar `{ layanan_id, jumlah }`. Detailnya disimpan ke `detail_pesanan`; DP awal dicatat ke `pembayaran`. Fonnte mengirim struk setelah transaksi database berhasil.

API yang dipakai frontend:

- `GET /api/layanan` — mengambil daftar layanan.
- `GET /api/pelanggan` — mencari pelanggan berdasarkan nomor WhatsApp yang dinormalisasi.
- `GET /api/pesanan` dan `GET /api/pesanan/{kode}` — daftar dan detail transaksi.
- `GET /api/tracking/{kode}` — informasi tracking publik terbatas, tanpa data pelanggan atau catatan internal.
- `POST /api/pesanan` — menyimpan pesanan, dengan `nama`, `no_hp`, `items`, `tanggal_masuk`, `estimasi_selesai`, dan `pembayaran_awal`.
- `POST /api/pesanan/{kode}/kirim-ulang` — kirim ulang struk dari data transaksi tersimpan.

Isi `FONNTE_TOKEN` pada `.env` lokal untuk pengiriman WhatsApp. Jangan masukkan token ke `.env.example` atau commit. Isi `VITE_APP_URL` pada `.env` **backend** dengan URL frontend yang benar-benar publik, misalnya `https://<domain-frontend-publik-anda>` (tanpa menambahkan path tracking). Struk akan membentuk `/?kode=<kode-pesanan>#tracking` dari URL tersebut. URL kosong, localhost, dan alamat loopback ditolak; pesanan tetap tersimpan dan status WhatsApp dilaporkan gagal sampai URL dikonfigurasi.

Untuk produksi, isi `VITE_API_URL` pada `.env` frontend dengan URL API Laravel publik yang diakhiri `/api`, misalnya `https://<domain-api-publik-anda>/api`, lalu build ulang frontend. Nilai ini wajib dapat diakses dari ponsel pelanggan dan origin frontend harus diizinkan oleh CORS backend. Saat development, frontend tetap menggunakan `http://127.0.0.1:8000/api` jika variabel tersebut kosong.

Setelah mengubah `.env` backend yang memakai config cache, jalankan `php artisan config:clear`. Jalankan migrasi dengan `php artisan migrate`; migrasi menambah status WhatsApp, mendukung satuan layanan bebas, dan membentuk detail bagi pesanan lama.

Pengujian terarah: `php artisan test --filter=PesananMultipleLayananTest`.

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
