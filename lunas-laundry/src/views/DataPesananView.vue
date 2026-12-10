<script setup>
import { ref, computed, onMounted } from "vue";
import { useLaundry } from "../composables/useLaundry";
import { rupiah, tanggal, waktu } from "../utils/format";
import PageHeader from "../components/PageHeader.vue";

const emit = defineEmits(["navigate"]);
const { pesanan, ubahStatus, bayar, usaha, muatPesanan, ambilDetailPesanan, kirimUlangStruk } = useLaundry();

const cari = ref("");
const pesan = ref("");
const jenisPesan = ref("info");
const memuat = ref(false);
const detail = ref(null);
const memuatDetail = ref(false);

const filtered = computed(() => pesanan.value.filter((p) => (p.nama + " " + p.kode).toLowerCase().includes(cari.value.toLowerCase())));

onMounted(async () => {
  memuat.value = true;
  try {
    await muatPesanan();
  } catch (error) {
    tampilPesan(error.message || "Gagal memuat pesanan dari server.", "danger");
  } finally {
    memuat.value = false;
  }
});

// FORMAT SISA TAGIHAN
function sisaTagihan(p) {
  return Math.max(0, Number(p.total || 0) - Number(p.dibayar || 0));
}

// STATUS PESANAN
async function lanjut(p) {
  const hasil = await ubahStatus(p);

  if (hasil) {
    tampilPesan(hasil, "warning");
  } else {
    tampilPesan("Status pesanan berhasil diperbarui.", "success");
  }
}

// PEMBAYARAN
async function lunasi(p) {
  const sisa = sisaTagihan(p);

  if (sisa <= 0) {
    tampilPesan("Pesanan ini sudah lunas.", "info");
    return;
  }

  const input = prompt(`Pelanggan: ${p.nama}\nSisa tagihan: ${rupiah(sisa)}\n\nMasukkan nominal pembayaran:`);

  if (input === null) return;

  const nominal = Number(input.replace(/[^\d]/g, ""));

  if (!input.trim() || !Number.isFinite(nominal) || nominal <= 0) {
    tampilPesan("Masukkan nominal pembayaran yang benar.", "danger");
    return;
  }

  const hasil = await bayar(p, nominal);

  if (hasil) {
    tampilPesan(hasil, "danger");
    return;
  }

  tampilPesan(`Pembayaran ${rupiah(nominal)} berhasil! Sisa tagihan: ${rupiah(sisaTagihan(p))}`, "success");
}

// NOTA PESANAN
function nota(p) {
  const daftarLayanan = (p.layananList || []).map((item, index) =>
    `${index + 1}. ${item.nama}\n   ${item.jumlah} ${item.satuan} × ${rupiah(item.harga)} = ${rupiah(item.subtotal)}`
  ).join("\n");
  const isi = `
${usaha.value.toUpperCase()}
================================
             NOTA LAUNDRY
================================

Kode Pesanan : ${p.kode}
Tanggal      : ${tanggal(p.dibuat)}
Pelanggan    : ${p.nama}
Nomor HP     : ${p.hp || "-"}
Tanggal Masuk: ${tanggal(p.tanggalMasuk)}
Estimasi     : ${tanggal(p.estimasi)}

--------------------------------
DETAIL LAYANAN
--------------------------------

${daftarLayanan || p.layanan}

Kondisi Pakaian:
${p.kondisi || "-"}

Catatan:
${p.catatan || "-"}

--------------------------------
RINCIAN PEMBAYARAN
--------------------------------

Total Biaya  : ${rupiah(p.total)}
Sudah Dibayar: ${rupiah(p.dibayar)}
Sisa Tagihan : ${rupiah(sisaTagihan(p))}

--------------------------------
Status       : ${p.status}
Petugas      : ${p.petugas || "Laundry"}

================================
Pesanan Tercatat, Cucian Terpantau.
          TERIMA KASIH
================================
`;

  const blob = new Blob([isi], {
    type: "text/plain;charset=utf-8",
  });

  const url = URL.createObjectURL(blob);
  const a = document.createElement("a");

  a.href = url;
  a.download = "Nota-" + p.kode + ".txt";
  a.click();

  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

async function lihatDetail(p) {
  memuatDetail.value = true;
  try {
    detail.value = await ambilDetailPesanan(p.kode);
    Object.assign(p, detail.value);
  } catch (error) {
    tampilPesan(error.message || "Gagal memuat detail pesanan.", "danger");
  } finally {
    memuatDetail.value = false;
  }
}

async function kirimUlang(p) {
  try {
    const hasil = await kirimUlangStruk(p);
    if (detail.value?.id === p.id) Object.assign(detail.value, p);
    tampilPesan(hasil, p.whatsappStatus === "terkirim" ? "success" : "warning");
  } catch (error) {
    tampilPesan(error.message || "Gagal mengirim ulang struk.", "danger");
  }
}

function tutupDetail() {
  detail.value = null;
}

// PESAN NOTIFIKASI
function tampilPesan(teks, tipe = "info") {
  pesan.value = teks;
  jenisPesan.value = tipe;
}
</script>

<template>
  <PageHeader title="Manajemen Pesanan" subtitle="Pantau progres cucian, pembayaran, dan nota pelanggan." icon="basket2">
    <button class="btn btn-light fw-bold mt-2" @click="emit('navigate', 'Tambah Pesanan')">
      <i class="bi bi-plus-circle me-1"></i>
      Tambah Pesanan
    </button>
  </PageHeader>

  <!-- NOTIFIKASI -->
  <div v-if="pesan" class="alert mt-4" :class="'alert-' + jenisPesan">
    {{ pesan }}

    <button class="btn-close float-end" @click="pesan = ''"></button>
  </div>

  <!-- DAFTAR PESANAN -->
  <div class="content-card mt-4">
    <div class="section-heading mb-3">
      <h5>Daftar Pesanan ({{ filtered.length }})</h5>

      <input v-model="cari" class="form-control search-field" placeholder="Cari kode atau pelanggan..." />
    </div>

    <div class="table-responsive">
      <table class="table align-middle">
        <thead>
          <tr>
            <th>Kode</th>
            <th>Pelanggan</th>
            <th>Layanan</th>
            <th>Total</th>
            <th>Sisa</th>
            <th>Status</th>
            <th>Aksi</th>
          </tr>
        </thead>

        <tbody>
          <tr v-for="p in filtered" :key="p.id">
            <!-- KODE -->
            <td class="fw-bold">
              {{ p.kode }}
            </td>

            <!-- PELANGGAN -->
            <td>
              <strong>{{ p.nama }}</strong>

              <small class="d-block text-muted">
                {{ p.hp || "Nomor HP tidak tersedia" }}
              </small>
            </td>

            <!-- LAYANAN -->
            <td>
              <span v-for="(item, index) in p.layananList" :key="index" class="d-block">
                {{ item.nama }} <small class="text-muted">{{ item.jumlah }} {{ item.satuan }}</small>
              </span>
              <span v-if="!p.layananList?.length">{{ p.layanan }}</span>
            </td>

            <!-- TOTAL -->
            <td>
              {{ rupiah(p.total) }}
            </td>

            <!-- SISA TAGIHAN -->
            <td>
              <strong :class="sisaTagihan(p) > 0 ? 'text-danger' : 'text-success'">
                {{ rupiah(sisaTagihan(p)) }}
              </strong>

              <small class="d-block" :class="sisaTagihan(p) > 0 ? 'text-danger' : 'text-success'">
                {{ sisaTagihan(p) > 0 ? "Belum Lunas" : "Lunas" }}
              </small>
            </td>

            <!-- STATUS -->
            <td>
              <span class="status-pill">
                {{ p.status }}
              </span>
            </td>

            <!-- AKSI -->
            <td>
              <div class="d-flex gap-1">
                <button class="btn btn-sm btn-outline-primary" title="Status Berikutnya" @click="lanjut(p)" :disabled="p.status === 'Diambil'">
                  <i class="bi bi-arrow-right-circle"></i>
                </button>

                <button class="btn btn-sm btn-outline-success" title="Catat Pembayaran" @click="lunasi(p)" :disabled="sisaTagihan(p) <= 0">
                  <i class="bi bi-cash"></i>
                </button>

                <button class="btn btn-sm btn-outline-secondary" title="Unduh Nota" @click="nota(p)">
                  <i class="bi bi-receipt"></i>
                </button>
                <button class="btn btn-sm btn-outline-info" title="Lihat Detail" @click="lihatDetail(p)">
                  <i class="bi bi-eye"></i>
                </button>
              </div>
            </td>
          </tr>

          <!-- KOSONG -->
          <tr v-if="!filtered.length">
            <td colspan="7" class="text-center text-muted py-4">
              <span v-if="memuat">Memuat data pesanan...</span>
              <template v-else>
              <i class="bi bi-inbox fs-3 d-block mb-2"></i>
              Belum ada pesanan yang cocok.
              </template>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>

  <div v-if="detail || memuatDetail" class="detail-backdrop" @click.self="tutupDetail">
    <section class="content-card detail-panel" role="dialog" aria-modal="true" aria-label="Detail pesanan">
      <div class="d-flex justify-content-between align-items-start mb-3">
        <div>
          <h5 class="mb-1">Detail Pesanan</h5>
          <strong>{{ detail?.kode }}</strong>
        </div>
        <button class="btn-close" aria-label="Tutup" @click="tutupDetail"></button>
      </div>

      <div v-if="memuatDetail" class="text-muted">Memuat detail...</div>
      <template v-else-if="detail">
        <div class="row g-2 mb-3">
          <div class="col-md-6"><strong>Pelanggan:</strong> {{ detail.nama }}</div>
          <div class="col-md-6"><strong>WhatsApp:</strong> {{ detail.hp || "-" }}</div>
          <div class="col-md-6"><strong>Tanggal masuk:</strong> {{ tanggal(detail.tanggalMasuk) }}</div>
          <div class="col-md-6"><strong>Estimasi selesai:</strong> {{ tanggal(detail.estimasi) }}</div>
          <div class="col-md-6"><strong>Status:</strong> {{ detail.status }}</div>
          <div class="col-md-6"><strong>Status struk:</strong> {{ detail.whatsappStatus }}</div>
        </div>

        <h6 class="fw-bold">Rincian layanan</h6>
        <div v-for="(item, index) in detail.layananList" :key="index" class="payment-line">
          <span>{{ index + 1 }}. {{ item.nama }}<small class="d-block">{{ item.jumlah }} {{ item.satuan }} × {{ rupiah(item.harga) }}</small></span>
          <strong>{{ rupiah(item.subtotal) }}</strong>
        </div>

        <div class="payment-line"><span>Total</span><strong>{{ rupiah(detail.total) }}</strong></div>
        <div class="payment-line"><span>DP / sudah dibayar</span><strong>{{ rupiah(detail.dibayar) }}</strong></div>
        <div class="payment-line"><span>Sisa pembayaran</span><strong>{{ rupiah(sisaTagihan(detail)) }}</strong></div>

        <h6 class="fw-bold mt-4">Riwayat status</h6>
        <div v-for="(item, index) in detail.riwayat" :key="index" class="small mb-2">
          {{ item.status }} <span class="text-muted">· {{ waktu(item.waktu) }}</span>
        </div>

        <div class="d-flex justify-content-end gap-2 mt-4">
          <button class="btn btn-outline-success" @click="kirimUlang(detail)">
            <i class="bi bi-whatsapp me-1"></i>Kirim Ulang Struk WhatsApp
          </button>
          <button class="btn btn-secondary" @click="nota(detail)">Unduh Nota</button>
        </div>
      </template>
    </section>
  </div>
</template>

<style scoped>
.detail-backdrop {
  position: fixed;
  inset: 0;
  z-index: 1050;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1rem;
  background: rgba(15, 35, 50, 0.45);
}

.detail-panel {
  width: min(760px, 100%);
  max-height: 90vh;
  overflow: auto;
  background: #fff;
}
</style>
