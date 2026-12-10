# Product Marketing Context

**Document version:** v1
**Last updated:** 2026-12-10

*Draft otomatis dari kode (landing.blade.php, tenant_landing.blade.php). Bagian bertanda **[ISI]** belum diketahui dari kode dan perlu diisi pemilik produk. Jangan dikarang oleh skill lain.*

## Product Overview
**One-liner:** Kasir dan pelacak cucian untuk laundry UMKM, dari nota sampai nomor rak.
**What it does:** Aplikasi web untuk mencatat nota (kiloan, satuan, karpet meteran, express 6 jam), melacak status cuci, setrika, dan posisi rak, mengirim nota digital via WhatsApp dengan tautan pelacakan, serta mengelola antar-jemput, shift, absen GPS, rekap gaji, dan biaya operasional per cabang. Tiap laundry juga mendapat halaman publik sendiri (`/l/{slug}`).
**Product category:** Aplikasi kasir laundry / software manajemen laundry.
**Product type:** SaaS multi-tenant berbasis web (HP dan desktop kasir, tanpa install).
**Business model:** Langganan Rp 100.000/bulan (termasuk 3 cabang pertama) atau Rp 1.000.000/tahun. Bulan pertama gratis, tanpa kartu kredit, tanpa biaya aktivasi, tanpa potongan per nota, tanpa biaya per akun staf. Paket 4 sampai 15 cabang: harga menyesuaikan jumlah cabang **[ISI: tarif]**.

## Target Audience
**Target companies:** Laundry UMKM, 1 sampai 15 cabang.
**Decision-makers:** Pemilik laundry (juga pengguna utama). **[ISI: apakah ada manajer area untuk 4+ cabang]**
**Primary use case:** Cucian tidak tertukar dan tidak hilang jejak.
**Jobs to be done:**
- Terima cucian dan buat nota dengan benar sekali jalan (jumlah potong, parfum, alergi).
- Tahu di tahap dan rak mana tiap cucian berada.
- Membuat pelanggan bisa cek sendiri tanpa menelepon.
**Use cases:**
- Kasir baru langsung paham alurnya.
- Pelanggan memantau cucian lewat tautan nota WhatsApp.
- Pemilik memantau banyak cabang, kas, absen, dan gaji dalam satu akun.

## Personas
| Persona | Cares about | Challenge | Value we promise |
|---------|-------------|-----------|------------------|
| Pemilik | Omzet, kebocoran, kontrol cabang | Tidak bisa mengawasi semua cabang dan staf | Laporan konsolidasi, absen GPS, rekap gaji |
| Kasir | Cepat dan tidak salah input | Cucian tertukar, pelanggan bertanya terus | Alur nota jelas, nomor rak tercatat |
| Produksi / kurir | Tahu tugas dan status | Status tidak seragam | Semua melihat status yang sama |
| Pelanggan akhir | Kepastian cucian | Tidak tahu posisi cucian | Tautan pelacakan tanpa install |

## Problems & Pain Points
**Core problem:** Cucian tertukar atau hilang jejak, dan pelanggan harus bertanya lewat chat atau telepon.
**Why alternatives fall short:** **[ISI: bukti dari wawancara pelanggan]** Hipotesis: buku nota dan chat WhatsApp manual tidak mencatat status dan rak; kasir umum tidak mengenal karpet meteran, alergi parfum, dan tahap cuci.
**What it costs them:** Komplain dan ganti rugi, waktu staf menjawab status, kebocoran kas. **[ISI: angka]**
**Emotional tension:** Takut cucian pelanggan hilang, tidak bisa mengawasi cabang.

## Competitive Landscape
**Direct:** **[ISI: nama aplikasi kasir laundry lain]**
**Secondary:** Aplikasi kasir umum (UMKM) yang tidak paham alur laundry.
**Indirect:** Buku nota kertas, Excel, catatan WhatsApp.

## Differentiation
**Key differentiators:**
- Alur dan nomor rak khusus laundry; karpet meteran dan express 6 jam dihitung otomatis.
- Nota digital WhatsApp dengan tautan pelacakan, pelanggan tanpa install.
- Absen GPS 300m, shift, rekap gaji, dan biaya operasional ikut terpadu.
- Harga flat: tanpa potongan per nota dan tanpa biaya per akun staf.
- Pembayaran non-tunai langsung ke toko: QRIS statis dan rekening per cabang.
**How we do it differently:** Satu alur dari terima, cuci, rak, sampai pengambilan, dilihat semua peran.
**Why that's better:** Cucian tidak tertukar, staf baru cepat belajar, pelanggan mandiri.
**Why customers choose us:** **[ISI: alasan nyata dari pelanggan]**

## Objections
| Objection | Response |
|-----------|----------|
| Perlu kartu kredit? | Tidak. Bulan pertama gratis penuh, tanpa biaya aktivasi. |
| Rumit untuk kasir? | Kasir baru langsung paham alurnya; ada simulasi demo tanpa login (`/demo`). |
| Bisa untuk jenis layanan saya? | Kiloan, satuan, karpet meteran, express 6 jam. |

**Anti-persona:** Laundry besar atau industri (hotel, rumah sakit) dengan kebutuhan integrasi khusus, dan laundry yang tidak pernah memakai HP atau komputer di kasir. **[ISI: konfirmasi]**

## Switching Dynamics
**Push:** Cucian tertukar, pelanggan bolak-balik bertanya, sulit mengawasi cabang.
**Pull:** Pelacakan nota, nomor rak, laporan lintas cabang, harga flat.
**Habit:** Buku nota dan chat WhatsApp yang sudah jalan bertahun-tahun.
**Anxiety:** Data lama hilang, staf sulit beradaptasi, biaya tersembunyi. **[ISI: ada impor data?]**

## Customer Language
**How they describe the problem:** **[ISI: kutipan verbatim pelanggan]**
**How they describe us:** **[ISI]**
**Words to use:** cucian, nota, rak, kiloan, satuan, karpet meteran, cabang, pelanggan, kasir, ambil.
**Words to avoid:** istilah teknis berbahasa Inggris (workflow, dashboard, multi-tenant) di copy untuk pemilik laundry.
**Glossary:**
| Term | Meaning |
|------|---------|
| Nota | Bukti terima cucian (digital, dikirim via WhatsApp) |
| Rak | Posisi fisik cucian selesai, dicatat di nota |
| Kiloan / Satuan / Karpet meteran | Jenis layanan dengan perhitungan harga berbeda |
| Express 6 jam | Layanan kilat |
| Nota digital / tracking | Tautan publik `/nota/{token}` untuk cek status |

## Brand Voice
| Attribute | Means | Doesn't mean | Example line |
|-----------|-------|--------------|--------------|
| Lugas | Kalimat pendek, langsung ke manfaat | Kaku atau birokratis | "Cucian terlacak dari nota sampai rak." |
| Praktis | Bicara alur kerja nyata di toko | Jargon software | "Kasir baru pun langsung paham alurnya." |
| Jujur soal harga | Angka disebut terang | Janji berlebihan | "Biaya jelas, tanpa potongan per nota." |

**Tone by context:** Support: ramah dan sabar. Launch: tenang, fokus manfaat. Errors: jelaskan apa yang terjadi dan langkah berikutnya. Sales: konkret, tawarkan simulasi. Social: santai.
**Terms we own:** "Cucian terlacak", "dari nota sampai rak".
**Never use (and why):** Klaim tanpa bukti ("terbaik", "nomor 1"), karena belum ada data pembanding.

## Proof Points
**Metrics:** **[ISI]** (jumlah laundry aktif, jumlah nota)
**Customers:** **[ISI]**
**Testimonials:** **[ISI]**
**Value themes:**
| Theme | Proof |
|-------|-------|
| Cucian tidak tertukar | Nomor rak dan status tercatat di nota |
| Harga jelas | Flat Rp 100.000/bulan, tanpa potongan per nota |
| Pelanggan mandiri | Tautan pelacakan tanpa install |

## Goals
**Business goal:** **[ISI]**
**Conversion action:** Daftar akun lewat "Coba Gratis 30 Hari" (`/register`); aksi sekunder "Lihat Simulasi" (`/demo`).
**Current metrics:** **[ISI]**

## Learnings
*Decisions and tested lessons. Newest first. Keep it to about 20 active entries.*
| Date | Learning | Evidence | Applies to | Status |
|------|----------|----------|------------|--------|
| | | | | |

## Changelog
*Newest first. One line per revision: what changed and why.*
- v1 (2026-12-10) — Initial context, auto-drafted from landing pages; unknowns marked [ISI].
