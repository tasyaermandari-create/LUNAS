# Vue 3 + Vite

This template should help get you started developing with Vue 3 in Vite. The template uses Vue 3 `<script setup>` SFCs, check out the [script setup docs](https://v3.vuejs.org/api/sfc-script-setup.html#sfc-script-setup) to learn more.

Learn more about IDE Support for Vue in the [Vue Docs Scaling up Guide](https://vuejs.org/guide/scaling-up/tooling.html#ide-support).

## Menjalankan LUNAS

Jalankan Laravel API dari `lunas-backend` (`php artisan serve`) dan pastikan konfigurasi database serta `FONNTE_TOKEN` tersedia pada `.env` backend. Lalu dari folder ini jalankan `npm install` dan `npm run dev`. Saat development, API default adalah `http://127.0.0.1:8000/api`. Untuk build produksi, isi `VITE_API_URL` berdasarkan `.env.example` dengan URL API Laravel publik yang diakhiri `/api`, lalu jalankan ulang `npm run build`.

Form Tambah Pesanan mengambil layanan dari API. Satu pesanan dapat memiliki banyak baris layanan, DP dikirim sebagai `pembayaran_awal`, dan hasil pengiriman struk (terkirim/gagal) ditampilkan bersama kode pesanan. Detail pesanan menyediakan rincian layanan dan tombol kirim ulang struk.

Halaman publik tracking menerima kode melalui `?kode=` dan mencari melalui endpoint publik `GET /api/tracking/{kode}`. Isi `VITE_APP_URL` pada `.env` backend dengan URL frontend yang benar-benar publik agar tautan tracking di struk WhatsApp dapat dibuka pelanggan.
