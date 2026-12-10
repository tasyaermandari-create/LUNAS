
<script setup>
import { ref, computed, onMounted } from "vue";
import { useLaundry } from "../composables/useLaundry";
import { rupiah } from "../utils/format";
import PageHeader from "../components/PageHeader.vue";

const { layanan, kesalahanLayanan, memuatLayanan, muatLayanan, tambah } = useLaundry();

const kosong = () => ({
  nama: "",
  hp: "",
  items: [{ layananId: "", jumlah: 1 }],
  estimasi: "",
  dp: 0,
  kondisi: "",
  catatan: "",
});

const form = ref(kosong());
const error = ref("");
const hasil = ref("");
const hasilWhatsapp = ref("");
const loading = ref(false);

onMounted(async () => {
  try {
    await muatLayanan();
    form.value.items[0].layananId = layanan.value[0]?.id ?? "";
  } catch {
    // Error API sudah ditampilkan melalui kesalahanLayanan.
  }
});

function dipilih(item) {
  return layanan.value.find((service) => service.id === Number(item.layananId));
}

function satuanKilogram(item) {
  return dipilih(item)?.satuan?.trim().toLowerCase() === "kg";
}

function subtotal(item) {
  const service = dipilih(item);
  const hargaSen = Math.round(Number(service?.harga || 0) * 100);
  const jumlahPerseratus = Math.round(Number(item.jumlah || 0) * 100);
  return Math.round(hargaSen * jumlahPerseratus / 100) / 100;
}

const total = computed(() =>
  form.value.items.reduce((sum, item) => sum + Math.round(subtotal(item) * 100), 0) / 100
);

const sisa = computed(() =>
  Math.max(0, total.value - Number(form.value.dp || 0))
);

function tambahLayanan() {
  form.value.items.push({
    layananId: layanan.value.find((service) =>
      !form.value.items.some((item) => Number(item.layananId) === service.id)
    )?.id ?? "",
    jumlah: 1,
  });
}

function hapusLayanan(index) {
  form.value.items.splice(index, 1);
}

async function salinKode() {
  try {
    await navigator.clipboard.writeText(hasil.value);
    error.value = "";
  } catch {
    error.value = "Kode tidak dapat disalin. Silakan salin manual.";
  }
}

async function simpan() {
  error.value = "";
  hasil.value = "";
  hasilWhatsapp.value = "";

  if (loading.value) return;

  const f = form.value;
  const dp = Number(f.dp);

  if (!f.nama.trim() || !f.estimasi || !f.kondisi) {
    error.value = "Lengkapi seluruh data wajib.";
    return;
  }

  if (!f.hp.trim()) {
    error.value = "Nomor WhatsApp pelanggan wajib diisi.";
    return;
  }

  if (!f.items.length || f.items.some((item) => !dipilih(item))) {
    error.value = "Pilih layanan untuk setiap rincian pesanan.";
    return;
  }

  const jumlahTidakValid = f.items.some((item) => {
    const jumlah = Number(item.jumlah);
    const mendukungDesimal = satuanKilogram(item);
    return !Number.isFinite(jumlah)
      || jumlah < (mendukungDesimal ? 0.01 : 1)
      || (!mendukungDesimal && !Number.isInteger(jumlah));
  });
  if (jumlahTidakValid) {
    error.value = "Masukkan jumlah atau berat yang valid untuk setiap layanan.";
    return;
  }

  if (!Number.isFinite(dp) || dp < 0 || dp > total.value) {
    error.value = "Pembayaran awal tidak valid.";
    return;
  }

  loading.value = true;

  try {
    const pesanan = await tambah({
      nama: f.nama,
      hp: f.hp,
      items: f.items,
      estimasi: f.estimasi,
      dp,
      kondisi: f.kondisi,
      catatan: f.catatan,
    });

    hasil.value = pesanan.kode;
    hasilWhatsapp.value = pesanan.whatsappMessage;
    form.value = kosong();
    form.value.items[0].layananId = layanan.value[0]?.id ?? "";
  } catch (err) {
    error.value = err.message || "Terjadi kesalahan saat menyimpan pesanan.";
  } finally {
    loading.value = false;
  }
}
</script>


<template>
  <PageHeader title="Tambah Pesanan Baru" subtitle="Catat cucian, kondisi pakaian, dan pembayaran dalam satu formulir." icon="clipboard2-plus" />

  <div v-if="error" class="alert alert-danger mt-4">
    {{ error }}
  </div>

  <div v-if="hasil" class="alert mt-4 d-flex justify-content-between align-items-center flex-wrap gap-2" :class="hasilWhatsapp.toLowerCase().includes('gagal') ? 'alert-warning' : 'alert-success'">
    <span>
      <strong>{{ hasilWhatsapp }}</strong> Kode Pesanan: <strong>{{ hasil }}</strong>
    </span>

    <button class="btn btn-sm btn-success" @click="salinKode"><i class="bi bi-copy me-1"></i> Salin Kode</button>
  </div>

  <form @submit.prevent="simpan" class="row g-4 mt-1">
    <div class="col-xl-8">
      <!-- INFORMASI PELANGGAN -->
      <div class="content-card form-panel">
        <div class="panel-title">
          <span class="panel-icon">
            <i class="bi bi-person-vcard"></i>
          </span>
          <div>
            <h5>Informasi Pelanggan</h5>
            <small>Isi identitas dan detail penerimaan laundry</small>
          </div>
        </div>

        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">Nama Pelanggan *</label>
            <input v-model="form.nama" class="form-control" placeholder="Contoh: Pelanggan Demo" required />
          </div>

          <div class="col-md-6">
            <label class="form-label">Nomor WhatsApp *</label>
            <input v-model="form.hp" type="tel" class="form-control" placeholder="08xxxxxxxxxx" required />
          </div>

          <div class="col-md-6">
            <label class="form-label">Estimasi Selesai *</label>
            <input v-model="form.estimasi" type="date" :min="new Date().toLocaleDateString('en-CA')" class="form-control" required />
          </div>

          <div class="col-md-6">
            <label class="form-label">Nama Petugas</label>
            <input value="Laundry" class="form-control" disabled />
          </div>
        </div>
      </div>

      <!-- PILIH LAYANAN -->
      <div class="content-card form-panel mt-4">
        <div class="panel-title">
          <span class="panel-icon">
            <i class="bi bi-basket2"></i>
          </span>
          <div>
            <h5>Pilih Layanan Laundry</h5>
            <small>Pilih jenis layanan sesuai kebutuhan pelanggan</small>
          </div>
        </div>

        <div v-if="kesalahanLayanan" class="alert alert-danger">{{ kesalahanLayanan }}</div>
        <div v-if="memuatLayanan" class="text-muted">Memuat layanan...</div>
        <div v-for="(item, index) in form.items" :key="index" class="mb-4">
          <div class="service-grid">
          <label v-for="l in layanan" :key="l.id" class="service-option" :class="{ selected: Number(item.layananId) === Number(l.id) }">
            <input v-model.number="item.layananId" :name="`layanan-${index}`" type="radio" :value="l.id" class="visually-hidden" />

            <span class="service-icon">
              <!-- CUCI LIPAT -->
              <svg v-if="l.nama.toLowerCase().includes('lipat')" viewBox="0 0 100 100" class="service-illustration">
                <circle cx="50" cy="50" r="47" fill="#dff5f1" />
                <path d="M28 32 L39 20 L61 20 L72 32 L83 70 Q50 82 17 70 Z" fill="#8bc9ed" stroke="#176080" stroke-width="3" />
                <path d="M39 20 Q50 35 61 20" fill="none" stroke="#176080" stroke-width="3" />
                <path d="M24 53 Q50 45 76 53 L80 77 Q50 88 20 77 Z" fill="#fff" stroke="#176080" stroke-width="3" />
                <path d="M20 66 Q50 76 80 66 L77 85 Q50 96 23 85 Z" fill="#16a6a9" stroke="#087c88" stroke-width="3" />
                <path d="M30 75 L32 85 M43 77 L44 88 M57 77 L57 88 M69 74 L68 85" stroke="#087c88" stroke-width="2" />
              </svg>

              <!-- CUCI GOSOK -->
              <svg v-else-if="l.nama.toLowerCase().includes('gosok')" viewBox="0 0 100 100" class="service-illustration">
                <circle cx="50" cy="50" r="47" fill="#dff5f1" />
                <path d="M20 67 L37 40 Q43 28 59 29 L70 32 L78 24 Q84 21 87 28 L84 39 L75 45 L66 69 Z" fill="#16a6b0" stroke="#155b78" stroke-width="3" stroke-linejoin="round" />
                <path d="M37 40 Q45 34 59 37 L69 42 L63 61 L26 66 Z" fill="#fff" stroke="#155b78" stroke-width="3" />
                <path d="M48 30 Q48 15 66 16 Q78 16 78 27" fill="none" stroke="#155b78" stroke-width="5" stroke-linecap="round" />
                <path d="M27 67 L76 67" stroke="#155b78" stroke-width="4" stroke-linecap="round" />
                <circle cx="48" cy="48" r="3" fill="#16a6b0" />
              </svg>

              <!-- SEPATU -->
              <svg v-else-if="l.nama.toLowerCase().includes('sepatu')" viewBox="0 0 100 100" class="service-illustration">
                <circle cx="50" cy="50" r="47" fill="#dff5f1" />
                <path d="M15 62 Q28 60 35 44 L43 29 Q49 27 53 40 Q60 51 73 54 L84 61 Q91 67 85 76 Q80 82 65 82 L23 82 Q12 80 15 62 Z" fill="#249acb" stroke="#164e70" stroke-width="3" stroke-linejoin="round" />
                <path d="M35 45 Q49 54 61 57 L79 62" fill="none" stroke="#fff" stroke-width="5" stroke-linecap="round" />
                <path d="M42 37 L53 44 M38 43 L50 50 M34 49 L47 55" stroke="#fff" stroke-width="3" stroke-linecap="round" />
                <path d="M15 69 Q47 76 87 68 L86 77 Q80 85 63 85 L24 85 Q14 83 15 69 Z" fill="#fff" stroke="#164e70" stroke-width="3" />
                <path d="M24 77 L77 77" stroke="#249acb" stroke-width="2" />
              </svg>

              <!-- SELIMUT -->
              <svg v-else-if="l.nama.toLowerCase().includes('selimut')" viewBox="0 0 100 100" class="service-illustration">
                <circle cx="50" cy="50" r="47" fill="#dff5f1" />
                <path d="M18 48 Q18 39 29 35 L69 22 Q80 20 84 29 L84 45 L37 61 Z" fill="#7fc5e8" stroke="#155b78" stroke-width="3" />
                <path d="M18 48 L68 62 L83 53 L37 39 Z" fill="#acd9ee" stroke="#155b78" stroke-width="3" />
                <path d="M18 48 L18 65 Q18 73 29 77 L68 89 Q80 92 84 82 L84 53 L68 62 Z" fill="#3199c9" stroke="#155b78" stroke-width="3" />
                <path d="M30 59 L68 71 M30 68 L68 80" stroke="#bce8f4" stroke-width="3" stroke-linecap="round" />
              </svg>

              <i v-else class="bi bi-basket2"></i>
            </span>

            <strong>{{ l.nama }}</strong>
            <small>{{ rupiah(l.harga) }} / {{ l.satuan }}</small>
            <i class="bi bi-check-circle-fill service-check"></i>
          </label>
          </div>

          <div class="row g-3 mt-2 align-items-end">
            <div class="col-md-5">
              <label class="form-label">Jumlah ({{ dipilih(item)?.satuan || "satuan" }}) *</label>
              <div class="input-group">
                <input v-model.number="item.jumlah" type="number" :min="satuanKilogram(item) ? 0.01 : 1" :step="satuanKilogram(item) ? 0.01 : 1" class="form-control" required />
                <span class="input-group-text">{{ dipilih(item)?.satuan || "-" }}</span>
              </div>
            </div>

            <div class="col-md-5">
              <label class="form-label">Harga &amp; Subtotal</label>
              <div class="readout">{{ rupiah(dipilih(item)?.harga) }} / {{ dipilih(item)?.satuan }} · {{ rupiah(subtotal(item)) }}</div>
            </div>

            <div class="col-md-2">
              <button type="button" class="btn btn-outline-danger w-100" aria-label="Hapus layanan" @click="hapusLayanan(index)">
                <i class="bi bi-trash"></i>
              </button>
            </div>
          </div>
        </div>

        <button type="button" class="btn btn-outline-primary mt-2" :disabled="!layanan.length || memuatLayanan" @click="tambahLayanan">
          <i class="bi bi-plus-circle me-1"></i>Tambah Layanan
        </button>
      </div>

      <!-- KONDISI PAKAIAN -->
      <div class="content-card form-panel mt-4">
        <div class="panel-title">
          <span class="panel-icon">
            <i class="bi bi-shield-check"></i>
          </span>
          <div>
            <h5>Konfirmasi Kondisi Pakaian</h5>
            <small>Catat kondisi pakaian pelanggan</small>
          </div>
        </div>

        <label class="form-label"> Apakah ada pakaian berpotensi luntur? * </label>

        <select v-model="form.kondisi" class="form-select" required>
          <option value="" disabled>Pilih kondisi pakaian</option>
          <option value="Ada">Ada</option>
          <option value="Tidak Ada">Tidak Ada</option>
        </select>

        <label class="form-label mt-3">Catatan Tambahan</label>
        <textarea v-model="form.catatan" class="form-control" rows="3" placeholder="Tuliskan catatan pakaian bila diperlukan..."></textarea>
      </div>
    </div>

    <!-- RINGKASAN PEMBAYARAN -->
    <div class="col-xl-4">
      <div class="content-card payment-card">
        <div class="panel-title">
          <span class="panel-icon">
            <i class="bi bi-receipt"></i>
          </span>
          <div>
            <h5>Ringkasan Pesanan</h5>
            <small>Perhitungan otomatis</small>
          </div>
        </div>

        <div v-for="(item, index) in form.items" :key="index" class="payment-line">
          <span>{{ dipilih(item)?.nama || "Pilih layanan" }}<small class="d-block">{{ item.jumlah }} {{ dipilih(item)?.satuan }} × {{ rupiah(dipilih(item)?.harga) }}</small></span>
          <strong>{{ rupiah(subtotal(item)) }}</strong>
        </div>

        <div class="total-box">
          <small>TOTAL BIAYA</small>
          <h3>{{ rupiah(total) }}</h3>
        </div>

        <label class="form-label mt-4">Pembayaran Awal / DP</label>
        <div class="input-group">
          <span class="input-group-text">Rp</span>
          <input v-model.number="form.dp" type="number" min="0" :max="total" class="form-control" />
        </div>

        <div class="payment-line mt-4">
          <span>Sisa Tagihan</span>
          <strong class="text-danger">{{ rupiah(sisa) }}</strong>
        </div>

        <div class="payment-note">
          <i class="bi bi-info-circle me-2"></i>
          Pembayaran dapat dilunasi ketika pengambilan.
        </div>

        <button class="btn btn-primary w-100 mt-4 py-3 fw-bold" type="submit" :disabled="loading || !layanan.length">
          <i class="bi bi-check2-circle me-2"></i>
          {{ loading ? "Menyimpan..." : "Simpan Pesanan" }}
        </button>
      </div>
    </div>
  </form>
</template>

<style scoped>
.form-panel,
.payment-card {
  border-radius: 16px;
}

/* JUDUL PANEL */
.panel-title {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-bottom: 16px;
}

.panel-title h5 {
  margin-bottom: 3px;
  color: #173b57;
  font-size: 16px;
  font-weight: 700;
}

.panel-title small {
  color: #8199a9;
  font-size: 12px;
}

.panel-icon {
  width: 42px;
  height: 42px;
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: 13px;
  background: #e4f5f2;
  color: #008e98;
  font-size: 21px;
  flex-shrink: 0;
}

/* KARTU LAYANAN */
.service-grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 10px;
}

.service-option {
  position: relative;
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  padding: 12px;
  min-height: 165px;
  border: 1.5px solid #dce9ef;
  border-radius: 12px;
  background: #fff;
  cursor: pointer;
  transition: all 0.2s ease;
}

.service-option:hover {
  border-color: #65c5c2;
  background: #f5fcfb;
}

.service-option.selected {
  border-color: #009ca4;
  background: #effaf8;
  box-shadow: 0 3px 10px rgba(0, 142, 152, 0.08);
}

/* ILUSTRASI */
.service-icon {
  width: 72px;
  height: 72px;
  display: flex;
  align-items: center;
  justify-content: center;
  margin-bottom: 8px;
  border-radius: 50%;
  background: #e4f5f2;
  color: #008e98;
  overflow: hidden;
  flex-shrink: 0;
}

.service-illustration {
  width: 100%;
  height: 100%;
  display: block;
}

.service-option strong {
  color: #183c58;
  font-size: 13px;
  margin-bottom: 3px;
}

.service-option small {
  color: #7893a5;
  font-size: 11px;
}

/* TANDA TERPILIH */
.service-check {
  position: absolute;
  top: 8px;
  right: 8px;
  color: #078d99;
  font-size: 18px;
  opacity: 0;
}

.service-option.selected .service-check {
  opacity: 1;
}

/* HARGA */
.readout {
  padding: 11px 15px;
  border-radius: 11px;
  background: #f2f7f8;
  color: #173b57;
  font-weight: 700;
  min-height: 44px;
}

/* FORM */
.form-label {
  color: #29475f;
  font-size: 13px;
  font-weight: 600;
}

.form-control,
.form-select {
  border-radius: 10px;
  padding: 10px 12px;
}

/* PEMBAYARAN */
.payment-line {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 10px;
  padding: 12px 4px;
  border-bottom: 1px solid #e8eff1;
  color: #476174;
  font-size: 13px;
}

.payment-line strong {
  color: #183c58;
  text-align: right;
}

.total-box {
  padding: 15px;
  margin-top: 14px;
  border-radius: 12px;
  background: #eaf8f6;
}

.total-box small {
  color: #008e98;
  font-weight: 700;
  font-size: 11px;
}

.total-box h3 {
  color: #00858e;
  font-size: 22px;
  font-weight: 800;
  margin: 6px 0 0;
}

.payment-note {
  margin-top: 16px;
  padding: 12px;
  border-radius: 11px;
  background: #edf7ff;
  color: #2586c4;
  font-size: 12px;
}

/* TOMBOL */
.payment-card .btn-primary {
  background: #008e98;
  border-color: #008e98;
  border-radius: 10px;
}

.payment-card .btn-primary:hover {
  background: #007781;
  border-color: #007781;
}

/* RESPONSIVE */
@media (max-width: 768px) {
  .service-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 400px) {
  .service-option {
    padding: 10px;
    min-height: 150px;
  }

  .service-icon {
    width: 62px;
    height: 62px;
  }
}
</style>
