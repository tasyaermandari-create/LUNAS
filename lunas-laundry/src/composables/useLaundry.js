import { ref, computed, watch } from "vue";
import { tahapan } from "../utils/format";

const API = "https://tagged-labs-fleece-appropriations.trycloudflare.com/api";
const KEY = "lunas-pesanan";

function baca() {
  try {
    const data = JSON.parse(localStorage.getItem(KEY) || "[]");
    return Array.isArray(data) ? data : [];
  } catch {
    return [];
  }
}

function normalisasiNomor(nomor) {
  let angka = String(nomor || "").replace(/\D/g, "");
  if (angka.startsWith("0")) angka = "62" + angka.slice(1);
  else if (angka.startsWith("8")) angka = "62" + angka;
  return angka;
}

function mapPesanan(server) {
  const detail = server.detail_pesanan || server.detailPesanan || [];
  const layananList = detail.map((item) => ({
    id: item.layanan?.id || item.layanan_id,
    nama: item.layanan?.nama_layanan || item.layanan?.nama || "Layanan",
    jumlah: Number(item.jumlah || 0),
    satuan: item.layanan?.satuan || "",
    harga: Number(item.harga_satuan || item.layanan?.harga || 0),
    subtotal: Number(item.subtotal || 0),
  }));
  if (!layananList.length && server.layanan) {
    const jumlah = Number(server.jumlah || 0);
    layananList.push({
      id: server.layanan.id || server.layanan_id,
      nama: server.layanan.nama_layanan || server.layanan.nama || "Layanan",
      jumlah,
      satuan: server.layanan.satuan || "",
      harga: jumlah > 0 ? Number(server.total_harga || 0) / jumlah : Number(server.layanan.harga || 0),
      subtotal: Number(server.total_harga || 0),
    });
  }
  const pembayaran = server.pembayaran || [];
  const dibayar = Number(server.total_dibayar ?? pembayaran.reduce(
    (total, item) => total + Number(item.nominal || 0),
    0
  ));
  const pelanggan = server.pelanggan || {};
  const riwayat = (server.riwayat_status || server.riwayatStatus || []).map((item) => ({
    status: item.status,
    waktu: item.waktu_status || item.created_at,
    petugas: "Laundry",
  }));

  return {
    id: server.id,
    kode: server.kode_pesanan,
    nama: pelanggan.nama || server.nama || "",
    hp: pelanggan.no_hp || server.no_hp || "",
    layanan: layananList.map((item) => item.nama).join(", "),
    layananList,
    jumlah: layananList[0]?.jumlah || Number(server.jumlah || 0),
    satuan: layananList[0]?.satuan || server.layanan?.satuan || "",
    total: Number(server.total_harga || 0),
    status: server.status || "Menunggu",
    dibuat: server.created_at || server.tanggal_masuk,
    tanggalMasuk: server.tanggal_masuk,
    estimasi: server.estimasi_selesai,
    petugas: "Laundry",
    kondisi: "",
    catatan: server.catatan || "",
    riwayat,
    dibayar,
    pembayaran,
    whatsappStatus: server.whatsapp_status || "belum_dikirim",
    whatsappError: server.whatsapp_error || "",
  };
}

const pesanan = ref(baca());
const usaha = ref(localStorage.getItem("lunas-usaha") || "Murah Laundry");
const layanan = ref([]);
const kesalahanLayanan = ref("");
const memuatLayanan = ref(false);

watch(pesanan, (data) => {
  localStorage.setItem(KEY, JSON.stringify(data));
}, { deep: true });

watch(usaha, (nama) => {
  localStorage.setItem("lunas-usaha", nama);
});

const totalPesanan = computed(() => pesanan.value.length);
const diproses = computed(() => pesanan.value.filter((p) => p.status === "Diproses").length);
const siap = computed(() => pesanan.value.filter((p) => p.status === "Selesai").length);
const omzet = computed(() => pesanan.value.reduce((a, p) => a + Number(p.total || 0), 0));
const uangMasuk = computed(() => pesanan.value.reduce((a, p) => a + Number(p.dibayar || 0), 0));
const piutang = computed(() => omzet.value - uangMasuk.value);

async function requestAPI(endpoint, options = {}) {
  if (!API) {
    throw new Error("URL API publik belum dikonfigurasi. Isi VITE_API_URL pada frontend.");
  }

  const response = await fetch(`${API}${endpoint}`, {
    ...options,
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
      ...options.headers,
    },
  });

  let hasil;
  try {
    hasil = await response.json();
  } catch {
    throw new Error("Server mengembalikan respons yang tidak dapat dibaca.");
  }

  if (!response.ok || hasil.success === false) {
    const detail = hasil.errors
      ? Object.values(hasil.errors).flat().join("\n")
      : hasil.message || "Terjadi kesalahan pada server.";
    throw new Error(detail);
  }

  return hasil;
}

async function muatLayanan() {
  memuatLayanan.value = true;
  kesalahanLayanan.value = "";
  try {
    const hasil = await requestAPI("/layanan");
    layanan.value = (hasil.data || []).map((item) => ({
      id: Number(item.id),
      nama: item.nama_layanan || item.nama,
      harga: Number(item.harga),
      satuan: item.satuan,
    }));
  } catch (error) {
    kesalahanLayanan.value = error.message || "Gagal memuat layanan dari server.";
    throw error;
  } finally {
    memuatLayanan.value = false;
  }
}

async function muatPesanan() {
  const hasil = await requestAPI("/pesanan");
  pesanan.value = (hasil.data || []).map(mapPesanan);
  return pesanan.value;
}

async function tambah(data) {
  const nomor = normalisasiNomor(data.hp);
  if (!data.nama?.trim() || !nomor) {
    throw new Error("Nama dan nomor WhatsApp pelanggan wajib diisi.");
  }

  const pelangganResponse = await requestAPI("/pelanggan");
  const pelanggan = (pelangganResponse.data || []).find(
    (item) => normalisasiNomor(item.no_hp) === nomor
  );
  const sekarang = new Date();
  const tanggalMasuk = [
    sekarang.getFullYear(),
    String(sekarang.getMonth() + 1).padStart(2, "0"),
    String(sekarang.getDate()).padStart(2, "0"),
  ].join("-");

  const hasilPesanan = await requestAPI("/pesanan", {
    method: "POST",
    body: JSON.stringify({
      pelanggan_id: pelanggan?.id || null,
      nama: data.nama.trim(),
      no_hp: nomor,
      items: data.items.map((item) => ({
        layanan_id: Number(item.layananId),
        jumlah: Number(item.jumlah),
      })),
      tanggal_masuk: tanggalMasuk,
      estimasi_selesai: data.estimasi,
      pembayaran_awal: Number(data.dp || 0),
      catatan: [
        data.kondisi ? `Kondisi luntur: ${data.kondisi}` : "",
        data.catatan?.trim() || "",
      ].filter(Boolean).join(" | "),
    }),
  });

  const p = mapPesanan(hasilPesanan.data);
  pesanan.value.unshift(p);
  return {
    ...p,
    whatsappMessage: hasilPesanan.message,
    whatsappStatus: hasilPesanan.whatsapp?.status || p.whatsappStatus,
  };
}

async function ambilDetailPesanan(kode) {
  const hasil = await requestAPI(`/pesanan/${encodeURIComponent(kode)}`);
  return mapPesanan(hasil.data);
}

async function ambilTrackingPesanan(kode) {
  const hasil = await requestAPI(`/tracking/${encodeURIComponent(kode)}`);
  return mapPesanan(hasil.data);
}

async function kirimUlangStruk(p) {
  const hasil = await requestAPI(`/pesanan/${encodeURIComponent(p.kode)}/kirim-ulang`, {
    method: "POST",
    body: JSON.stringify({}),
  });
  const terbaru = mapPesanan(hasil.data);
  Object.assign(p, terbaru);
  return hasil.message;
}

async function ubahStatus(p) {
  const indeks = tahapan.indexOf(p.status);
  if (indeks < 0 || indeks === tahapan.length - 1) return "Pesanan sudah selesai.";
  if (p.status === "Selesai" && Number(p.dibayar) < Number(p.total)) {
    return "Lunasi tagihan sebelum pesanan diselesaikan.";
  }

  try {
    const hasil = await requestAPI(`/pesanan/${p.id}/status`, {
      method: "PATCH",
      body: JSON.stringify({ status: tahapan[indeks + 1] }),
    });
    p.status = hasil.data.status;
    p.riwayat ||= [];
    p.riwayat.push({ status: p.status, waktu: new Date().toISOString(), petugas: "Laundry" });
    return "";
  } catch (error) {
    return error.message || "Gagal memperbarui status pesanan.";
  }
}

async function bayar(p, nominal) {
  nominal = Number(nominal);
  const sisa = Number(p.total) - Number(p.dibayar);
  if (!Number.isFinite(nominal) || nominal <= 0 || nominal > sisa) {
    return "Nominal pembayaran tidak valid.";
  }

  try {
    const hasil = await requestAPI("/pembayaran", {
      method: "POST",
      body: JSON.stringify({
        pesanan_id: p.id,
        nominal,
        metode: "Tunai",
        tanggal_bayar: new Date().toISOString(),
      }),
    });
    Object.assign(p, mapPesanan(hasil.data.pesanan));
    return "";
  } catch (error) {
    return error.message || "Gagal menyimpan pembayaran.";
  }
}

export function useLaundry() {
  return {
    pesanan,
    usaha,
    layanan,
    kesalahanLayanan,
    memuatLayanan,
    totalPesanan,
    diproses,
    siap,
    omzet,
    uangMasuk,
    piutang,
    muatLayanan,
    muatPesanan,
    tambah,
    ambilDetailPesanan,
    ambilTrackingPesanan,
    kirimUlangStruk,
    ubahStatus,
    bayar,
  };
}
