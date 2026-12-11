# Rumus perhitungan SiMonitoringGalangan

Dokumen ini mencatat rumus yang dipakai aplikasi dan asal setiap angkanya. Cakupannya: bobot pekerjaan, Engineering Estimate (EE), progres, deviasi, rencana Kurva S, grafik, peta blok, impor Excel, dan data demo.

## Cara membaca asal angka

| Asal           | Arti                                                                                               |
| -------------- | -------------------------------------------------------------------------------------------------- |
| Input          | Diketik pengguna di formulir atau diisi lewat file Excel.                                          |
| Hasil hitung   | Keluaran rumus lain di dokumen ini.                                                                |
| Konstanta kode | Ditulis tetap di kode sumber. Kalau kode tidak menyebut alasannya, dokumen ini juga tidak menebak. |
| Batas database | Mengikuti presisi kolom tabel.                                                                     |
| Matematika     | Konstanta baku dari metode numerik.                                                                |
| Fixture demo   | Tersimpan di `database/seeders/*.json`, disalin dari workbook Excel sumber.                        |

Satuan `%` berarti persen pada skala 0 sampai 100. Satuan `pp` (poin persentase) dipakai untuk selisih persen dan untuk porsi yang disumbang ke total proyek. Di layar, `pp` ditulis `poin %`.

## 1. Biaya pada Engineering Estimate

Kode: [EngineeringEstimate.php](app/Support/EngineeringEstimate.php), fungsi `lineAmounts`, `subtotal`, `preview`, `costWeights`.

### Biaya per baris

```text
volume berlaku    = volume, hanya jika volume > 0 dan satuan terisi
lokal (Rp)        = harga lokal × volume berlaku
lokal (Rp)        = harga lokal × 1                 (jika jenisnya lump sum)
impor (USD)       = harga satuan impor × volume berlaku
ekuivalen (Rp)    = lokal + impor × kurs
```

| Angka                                    | Asal                                                                                                               |
| ---------------------------------------- | ------------------------------------------------------------------------------------------------------------------ |
| Volume, satuan, harga lokal, harga impor | Input per baris EE.                                                                                                |
| Kurs (Rp per 1 USD)                      | Input di bagian pengaturan EE, bisa ditandai sebagai asumsi.                                                       |
| `× 1` untuk lump sum                     | Konstanta kode. Harga lump sum sudah berupa total, jadi volume diabaikan. Harga impor USD selalu dikalikan volume. |

Perlakuan nilai kosong:

- Harga yang kosong dihitung 0.
- Harga yang terisi tanpa volume berlaku membuat subtotalnya kosong.
- Biaya ekuivalen kosong jika ada impor lebih dari 0 tetapi kurs belum diisi atau 0.
- Total EE menjadi kosong jika ada satu saja baris yang subtotalnya kosong.

Perhitungan uang memakai desimal presisi penuh (`BigDecimal`). Angka yang ditampilkan dibulatkan ke 2 desimal, setengah ke atas.

### BAC (Budget at Completion)

```text
BAC = Σ biaya ekuivalen semua baris yang nilainya > 0, dibulatkan ke 2 desimal
```

BAC harus lebih besar dari 0 dan paling besar `9.999.999.999.999.999.999.999,99`. Batas atas itu adalah nilai terbesar kolom `bac_idr`, bertipe `decimal(24,2)` (batas database). BAC baru disimpan saat baseline diterbitkan.

### Bobot dari biaya

```text
biaya target  = Σ biaya ekuivalen baris yang dipetakan ke target itu
bobot target  = 100% × biaya target ÷ total biaya   (dibulatkan dengan sisa terbesar, bagian 2)
```

Target adalah item pada kelompok Standar, atau kelompok Konstruksi secara utuh. Setiap kelompok Konstruksi wajib punya biaya lebih dari 0. Item tanpa biaya mendapat bobot 0. Pembagi bobot memakai total biaya sebelum dibulatkan menjadi BAC.

## 2. Bobot WBS

Kode: [WorkBreakdown.php](app/Support/WorkBreakdown.php).

### Satuan bobot

```text
FULL_WEIGHT   = 100 × 1.000.000 = 100.000.000 satuan
satuan bobot  = bulatkan(bobot % × 1.000.000)
bobot %       = satuan bobot ÷ 1.000.000
```

| Angka                     | Asal                                                                                             |
| ------------------------- | ------------------------------------------------------------------------------------------------ |
| `1.000.000` satuan per 1% | Konstanta kode `UNITS_PER_PERCENT`. Memberi ketelitian 6 desimal, sama dengan batas input bobot. |
| `100.000.000`             | `100` (persen penuh) × `1.000.000`.                                                              |

Jumlah bobot diperiksa dalam bilangan bulat, sehingga pecahan desimal komputer tidak menggagalkan total 100%.

### Pembagian sisa terbesar

Dipakai setiap kali satu total harus dibagi habis menurut perbandingan (biaya atau tonase).

```text
satuan_i = bulatkan ke bawah( nilai_i × satuan tersedia ÷ total nilai )
sisa     = satuan tersedia − Σ satuan_i
satu satuan tambahan diberikan ke `sisa` baris dengan pecahan terbuang terbesar
```

Contoh dari fungsi `costWeights`: tiga item berbiaya sama, Rp1.000.000 masing-masing. Hasilnya `33,333334%`, `33,333333%`, `33,333333%`. Jumlahnya tepat 100%. Saat pecahannya seri, item yang urutannya lebih dulu mendapat satuan tambahan.

### Syarat saat menerbitkan baseline

| Syarat                                                       | Berlaku                                 |
| ------------------------------------------------------------ | --------------------------------------- |
| Total bobot tahap di setiap kelompok = 100%                  | Selalu.                                 |
| Bobot item Standar + bobot manual kelompok Konstruksi = 100% | Hanya jika proyek tidak punya baris EE. |
| Bobot manual kelompok Konstruksi > 0%                        | Hanya jika proyek tidak punya baris EE. |
| Berat setiap blok Konstruksi > 0 ton                         | Selalu.                                 |

Jika ada baris EE, bobot item dan bobot kelompok Konstruksi dihitung dari biaya (bagian 1), dan bobot manual tidak dipakai.

Bobot per item dan per tahap adalah input 0 sampai 100 dengan paling banyak 6 desimal. Angka 100% adalah definisi pekerjaan selesai.

### Tahap bertingkat

Sebuah tahap bisa dipecah menjadi sub-tahap, paling banyak dua tingkat. Bobot sub-tahap dihitung terhadap induknya. Realisasi hanya diisi pada tahap daun, yaitu sub-tahap atau tahap tanpa anak. Baseline lama yang hanya punya tahap datar tetap berlaku tanpa perubahan.

```text
bobot efektif sub-tahap = bobot induk × bobot sub-tahap ÷ 100
```

Contoh dari Ferry 1500 GT: Assembly berbobot 45% berisi Fit-up 40%, Welding 55%, dan Inspection 5%. Fit-up bernilai 45 × 40 ÷ 100 = 18% dari kelompok pekerjaan.

Syarat tambahan saat menerbitkan: total bobot sub-tahap setiap induk = 100%, sub-tahap tidak boleh punya sub-tahap lagi, dan id tahap unik dalam kelompok. Bobot efektif dibagi dalam satuan bobot (1.000.000 per 1%) dengan sisa terbesar (`WorkBreakdown::leafStages`), jadi jumlah bobot semua tahap daun selalu tepat 100%.

### Blok Konstruksi (bobot dari tonase)

```text
bobot dalam kelompok = 100% × berat blok ÷ total berat blok kelompok
bobot dalam proyek   = bobot proyek kelompok × berat blok ÷ total berat blok kelompok
```

| Angka                 | Asal                                                   |
| --------------------- | ------------------------------------------------------ |
| Berat blok (ton)      | Input, paling banyak 10 digit bulat dan 6 desimal.     |
| Bobot proyek kelompok | Hasil hitung dari EE, atau input manual jika tanpa EE. |

Keduanya dibulatkan dengan pembagian sisa terbesar. Contoh: kelompok berbobot 40% punya blok A 30 ton dan blok B 70 ton. Bobot A dalam kelompok `30%`, dalam proyek `12%`. Bobot B `70%` dan `28%`.

### Bobot item Standar dalam kelompoknya

```text
bobot dalam kelompok = bulatkan 6 desimal( 100 × bobot item ÷ bobot kelompok )
bobot kelompok       = Σ bobot item dalam kelompok
```

### Pratinjau di Form Builder

[wbs-editor.tsx](resources/js/components/wbs-editor.tsx) menghitung pratinjau di browser dengan perbandingan yang sama:

```text
blok dalam kelompok = 100 × berat blok ÷ total berat
blok dalam proyek   = blok dalam kelompok × bobot kelompok ÷ 100
item dalam kelompok = 100 × bobot item ÷ bobot kelompok
total bobot tahap   = Σ bobot tahap
```

Pratinjau tidak memakai pembagian sisa terbesar, jadi digit keenam bisa berbeda dari nilai yang tersimpan saat baseline terbit.

## 3. Progres realisasi

Kode: [ProgressReport.php](app/Support/ProgressReport.php).

Setiap periode memakai bobot dari revisi baseline yang ia rujuk. Baseline baru tidak mengubah periode lama. Nilai realisasi suatu periode adalah posisi kumulatif saat laporan dibuat, jadi tidak dijumlahkan antarperiode.

| Hasil                           | Rumus                                                | Tersedia jika                    |
| ------------------------------- | ---------------------------------------------------- | -------------------------------- |
| Progres item (%)                | `Σ (bobot tahap × realisasi tahap ÷ 100)`            | Minimal 1 tahap item terukur.    |
| Kontribusi item (pp)            | `bobot item × progres item ÷ 100`                    | Progres item tersedia.           |
| Kontribusi kelompok (pp)        | `Σ kontribusi item`                                  | Minimal 1 item punya kontribusi. |
| Progres kelompok Standar (%)    | `100 × kontribusi kelompok ÷ bobot kelompok`         | Bobot kelompok > 0.              |
| Progres kelompok Konstruksi (%) | `Σ (bobot blok dalam kelompok × progres blok ÷ 100)` | Minimal 1 blok terukur.          |
| Realisasi fisik proyek (%)      | `Σ kontribusi semua item`                            | Minimal 1 tahap terukur.         |

| Angka                   | Asal                                                                                      |
| ----------------------- | ----------------------------------------------------------------------------------------- |
| Realisasi tahap         | Input 0 sampai 100, paling banyak 4 desimal (kolom `measurements.value`, `decimal(8,4)`). |
| Bobot tahap, item, blok | Baseline yang dirujuk periode.                                                            |
| `100` sebagai pembagi   | Mengubah persen menjadi pecahan.                                                          |

Rumus progres memakai tahap daun dengan bobot efektif, jadi tahap bertingkat tidak mengubah rumus. Progres sebuah induk hanya untuk tampilan: `Σ (bobot sub-tahap × realisasi sub-tahap ÷ 100)`, kosong selama belum ada sub-tahap yang terukur. Pengukuran diharapkan (bagian 4) dihitung per tahap daun.

Tahap kosong tidak menyumbang apa pun, dan bobot tahap lain tetap. Nilai 0 adalah pengukuran yang sah. Pembagi progres kelompok tetap bobot seluruh kelompok, termasuk item yang belum diukur.

Halaman Realisasi Progres Kurva S menampilkan pratinjau progres item dengan rumus yang sama dari nilai yang sedang diketik ([dashboard.tsx](resources/js/pages/dashboard.tsx)).

## 4. Kelengkapan, target, dan deviasi

Kode: [ProgressEntry.php](app/Support/ProgressEntry.php), fungsi `summarize`.

```text
pengukuran diharapkan = Σ per kelompok (jumlah item × jumlah tahap)
pengukuran tercatat   = jumlah pasangan item dan tahap yang terisi
parsial               = reported_actual kosong DAN tercatat < diharapkan
realisasi             = hasil hitung bagian 3; jika kosong, pakai reported_actual
deviasi (pp)          = realisasi − target
```

| Angka             | Asal                                                                              |
| ----------------- | --------------------------------------------------------------------------------- |
| Target (%)        | Input per periode 0 sampai 100 dengan 4 desimal, atau dibuat otomatis (bagian 5). |
| `reported_actual` | Angka ringkasan tingkat proyek. Saat ini diisi oleh seeder demo.                  |

Deviasi positif berarti realisasi di atas target, negatif berarti di bawah target. Deviasi kosong jika target atau realisasi belum ada.

### Pembulatan dan format

| Tempat              | Aturan                                                          |
| ------------------- | --------------------------------------------------------------- |
| API mobile          | 4 desimal, sama dengan presisi input.                           |
| Tampilan web        | 2 desimal format Indonesia. Bobot ditampilkan sampai 6 desimal. |
| Status blok di peta | Progres dibulatkan 4 desimal.                                   |
| Nilai kosong        | Ditulis `Belum ada data`.                                       |

### Contoh hitung

Kelompok Lambung punya tahap Persiapan (60%) dan Pengecatan (40%). Kelompok Mesin punya tahap Pengujian (100%). Ini contoh karangan untuk memperlihatkan rumus.

| Item                | Bobot item | Realisasi tahap                | Progres item                   | Kontribusi          |
| ------------------- | ---------: | ------------------------------ | ------------------------------ | ------------------- |
| Pelat (Lambung)     |        30% | Persiapan 50, Pengecatan 100   | `(60×50 + 40×100) ÷ 100 = 70%` | `30×70÷100 = 21 pp` |
| Dek (Lambung)       |        20% | Persiapan 0, Pengecatan kosong | `60×0÷100 = 0%`                | `0 pp`              |
| Mesin utama (Mesin) |        50% | Pengujian 40                   | `100×40÷100 = 40%`             | `50×40÷100 = 20 pp` |

```text
progres Lambung = 100 × 21 ÷ 50 = 42%
progres Mesin   = 100 × 20 ÷ 50 = 40%
realisasi       = 21 + 0 + 20   = 41%
deviasi         = 41 − 45       = −4 pp     (target contoh 45%)
kelengkapan     = 4 dari 5 pengukuran, jadi parsial
```

### Status blok

Kode: `blockStatusOf` di [monitoring.ts](resources/js/types/monitoring.ts).

| Progres blok          | Status           |
| --------------------- | ---------------- |
| Kosong                | Belum diukur     |
| 0% atau kurang        | Belum mulai      |
| Di antara 0% dan 100% | Dalam pengerjaan |
| 100% atau lebih       | Selesai          |

Peta memakai pengukuran terakhir tiap blok sampai periode yang dipilih.

## 5. Rencana Kurva S otomatis

Kode: [ProgressPlan.php](app/Support/ProgressPlan.php).

Target kumulatif mengikuti fungsi distribusi kumulatif Beta, yaitu fungsi beta tak lengkap teregularisasi `I_x(α, β)`.

### Jadwal periode

```text
batas_i      = tanggal mulai + i minggu        (interval W)
batas_i      = tanggal mulai + i bulan         (interval M, tanpa meluber ke bulan berikutnya)
total hari   = hari antara tanggal mulai dan batas_N
x_i          = hari antara tanggal mulai dan batas_i ÷ total hari
target_i     = bulatkan 2 desimal( I_x_i(α, β) × 100 )
target_N     = 100
porsi_i      = target_i − target_(i−1),  dengan target_0 = 0
awal_i       = batas_(i−1)
akhir_i      = batas_i − 1 hari
```

| Angka                                     | Asal                                                                                                                   |
| ----------------------------------------- | ---------------------------------------------------------------------------------------------------------------------- |
| Tanggal mulai, interval, jumlah periode N | Input. Tanggal mulai terisi awal dari tanggal mulai proyek.                                                            |
| N antara 1 dan 200                        | Konstanta kode (`ProgressPlan::RULES`).                                                                                |
| α dan β bawaan `2`                        | Konstanta kode `DEFAULT_SHAPE`. Dengan α = β, kurva simetris.                                                          |
| α dan β di server 0,1 sampai 50           | Konstanta kode.                                                                                                        |
| Slider 0,5 sampai 10, langkah 0,1         | Konstanta di [report-period-list.tsx](resources/js/components/report-period-list.tsx), lebih sempit dari batas server. |
| `× 100`                                   | Mengubah nilai 0 sampai 1 menjadi persen.                                                                              |
| `target_N = 100`                          | Dipaksa agar periode terakhir tepat selesai.                                                                           |

Jika β lebih besar dari α, progres lebih banyak di awal. Jika α lebih besar, progres lebih banyak di akhir. Bulan dihitung dari tanggal mulai, bukan dari batas sebelumnya: mulai 31 Januari menghasilkan batas 28 Februari lalu 31 Maret.

Rencana otomatis hanya bisa dibuat jika proyek belum punya periode.

### Contoh: 5 minggu, α = 2, β = 2

Untuk α = β = 2, rumusnya menyederhana menjadi `I_x = 3x² − 2x³`. Angka `3` dan `2` berasal dari integral `6t(1−t)`.

| Minggu |   x | Target kumulatif | Porsi periode |
| -----: | --: | ---------------: | ------------: |
|      1 | 0,2 |            10,4% |       10,4 pp |
|      2 | 0,4 |            35,2% |       24,8 pp |
|      3 | 0,6 |            64,8% |       29,6 pp |
|      4 | 0,8 |            89,6% |       24,8 pp |
|      5 | 1,0 |             100% |       10,4 pp |

Hitungan minggu 1: `3×0,2² − 2×0,2³ = 0,12 − 0,016 = 0,104`.

### Cara fungsi Beta dihitung

```text
depan = exp( lnΓ(α+β) − lnΓ(α) − lnΓ(β) + α·ln x + β·ln(1−x) )

jika x < (α+1) ÷ (α+β+2) :  I = depan × CF(x, α, β) ÷ α
selain itu              :  I = 1 − depan × CF(1−x, β, α) ÷ β

x ≤ 0 menghasilkan 0, x ≥ 1 menghasilkan 1
```

`CF` adalah pecahan berlanjut yang dievaluasi dengan metode Lentz termodifikasi. Dua suku tiap iterasi `m`:

```text
d_genap  =  m (b−m) x ÷ ((a+2m−1)(a+2m))
d_ganjil = −(a+m)(a+b+m) x ÷ ((a+2m)(a+2m+1))
```

| Angka                  | Asal                                                                                                |
| ---------------------- | --------------------------------------------------------------------------------------------------- |
| `(α+1) ÷ (α+β+2)`      | Matematika. Di bawah titik ini pecahan berlanjut cepat konvergen, di atasnya dipakai sifat simetri. |
| `300` iterasi maksimum | Konstanta kode.                                                                                     |
| `1e-12` batas berhenti | Konstanta kode: iterasi selesai saat faktor koreksi berjarak kurang dari ini dari 1.                |
| `1e-30`                | Konstanta kode: pengganti nilai mendekati nol agar tidak terjadi pembagian dengan nol.              |

`lnΓ` dihitung dengan pendekatan Lanczos:

```text
jika x < 0,5 :  lnΓ(x) = ln( π ÷ sin(πx) ) − lnΓ(1−x)
selain itu   :  x = x − 1
                S = 0,99999999999980993 + Σ c_i ÷ (x + i),   i = 1..8
                t = x + 7,5
                lnΓ = 0,5·ln(2π) + (x+0,5)·ln t − t + ln S
```

| Angka                                   | Asal                                                                           |
| --------------------------------------- | ------------------------------------------------------------------------------ |
| `0,99999999999980993` dan delapan `c_i` | Matematika: himpunan koefisien Lanczos untuk g = 7 yang banyak dipublikasikan. |
| `7,5`                                   | g + 0,5.                                                                       |
| `0,5` pada `x < 0,5`                    | Rumus refleksi Euler untuk argumen kecil.                                      |

Delapan koefisien `c_1` sampai `c_8`: `676.5203681218851`, `-1259.1392167224028`, `771.32342877765313`, `-176.61502916214059`, `12.507343278686905`, `-0.13857109526572012`, `9.9843695780195716e-6`, `1.5056327351493116e-7`.

Nilai acuan fungsi ini diuji di [ProgressPlanTest.php](tests/Unit/ProgressPlanTest.php), toleransi `1e-9`.

## 6. Koordinat grafik

Angka di bagian ini hanya mengatur posisi gambar SVG dan tidak mengubah hasil perhitungan. Semuanya konstanta kode, dalam satuan koordinat SVG.

### Kurva S pembangunan

Kode: [progress-history.tsx](resources/js/components/progress-history.tsx).

```text
rentang      = akhir periode terakhir − akhir periode pertama
jarak min    = selisih terkecil antara dua akhir periode berurutan
ruang label  = max(80, 9 × jumlah huruf label terpanjang)
lebar min    = max(460, 48 + ceil(24 × rentang ÷ jarak min) + ruang label)
lebar        = max(755, lebar min)
kanan        = lebar − ruang label
x            = 48 + (kanan − 48) × (akhir periode − akhir pertama) ÷ rentang
x            = (48 + kanan) ÷ 2                      (jika rentang = 0)
y            = 170 − 1,45 × persen
tinggi       = 184 + ruang label
```

| Angka        | Fungsi                                             |
| ------------ | -------------------------------------------------- |
| `48`         | Margin kiri untuk label sumbu Y.                   |
| `80`, `9`    | Ruang kanan minimum dan perkiraan lebar per huruf. |
| `24`         | Jarak minimum antar dua titik terdekat.            |
| `460`, `755` | Lebar minimum untuk gulir dan lebar dasar gambar.  |
| `170`        | Posisi garis 0%.                                   |
| `1,45`       | Tinggi per 1%, sehingga 100% berada di `y = 25`.   |
| `184`        | Tinggi area plot sebelum ruang label miring.       |

Garis sumbu digambar di 0, 25, 50, 75, dan 100%.

### Pratinjau rencana

Kode: [plan-curve.tsx](resources/js/components/plan-curve.tsx).

```text
lebar = 640, tinggi = 224, kiri = 44, kanan = 640 − 16 = 624, dasar = 180
langkah  = (624 − 44) ÷ N
x_i      = 44 + langkah × i          (i = 0 adalah titik 0% sebelum periode pertama)
y        = 180 − 1,6 × persen
label sumbu X tiap ceil(N ÷ 12) periode
titik digambar hanya jika N ≤ 40
```

`1,6` membuat 100% berada di `y = 20`. Angka `12` membatasi jumlah label, `40` membatasi jumlah titik agar tidak menumpuk.

## 7. Peta blok pada side view

Kode: [block-map-canvas.tsx](resources/js/components/block-map-canvas.tsx). Titik area disimpan sebagai pecahan 0 sampai 1 dari ukuran gambar, jadi tidak bergantung pada resolusi.

```text
titik tersimpan = bulatkan 6 desimal( min(1, max(0, nilai)) )
piksel gambar   = pecahan × lebar atau tinggi gambar
skala pas       = min(lebar kanvas ÷ lebar gambar, tinggi kanvas ÷ tinggi gambar)
batas skala     = [ 0,5 × skala pas ,  max(40 × skala pas, 8) ]
skala fokus     = padding × min(lebar kanvas ÷ lebar area, tinggi kanvas ÷ tinggi area)
geser kamera    = pusat kanvas − pusat area × skala
zoom di titik p = p − (p − posisi kamera) × (skala baru ÷ skala lama)
faktor roda     = exp(−delta × 0,0015)          (dengan Ctrl: 0,01)
posisi label    = rata-rata semua titik area
persen zoom     = bulatkan(skala ÷ skala pas × 100)
```

| Angka                       | Asal dan fungsi                                                                             |
| --------------------------- | ------------------------------------------------------------------------------------------- |
| `padding` `0,7` dan `0,97`  | Konstanta kode: ruang kosong saat fokus ke satu area, atau saat menampilkan seluruh gambar. |
| `0,5`, `40`, `8`            | Konstanta kode: batas perkecil dan perbesar.                                                |
| `16`                        | Konstanta kode: piksel per baris jika roda mouse melaporkan delta dalam baris.              |
| `1,25` dan `0,8`            | Konstanta kode: faktor perbesar dan perkecil. `0,8 = 1 ÷ 1,25`.                             |
| `1` atau `10`               | Konstanta kode: langkah tombol panah, `10` saat menahan Shift.                              |
| `20`                        | Konstanta kode: pengali langkah saat panah menggeser kamera.                                |
| `4` piksel                  | Konstanta kode `DRAG_THRESHOLD`: gerak minimum agar klik dianggap geser.                    |
| `350` ms                    | Konstanta kode `DOUBLE_CLICK_MS`.                                                           |
| 3 sampai 200 titik per area | Aturan validasi server. 3 adalah titik minimum sebuah poligon.                              |

Saat seluruh bentuk digeser, perpindahan dibatasi `−min(titik)` sampai `1 − max(titik)` agar tidak ada titik yang keluar gambar.

## 8. Batas dan konversi impor Excel

Kode: [FormBuilderImport.php](app/Support/FormBuilderImport.php) dan [FormBuilderWorkbook.php](app/Support/FormBuilderWorkbook.php). Biaya dan bobot hasil impor memakai rumus bagian 1 dan 2. Sel input yang berisi rumus ditolak.

### Kolom Total biaya (Rp) di template

Template [form-builder-template.xlsx](resources/form-builder-template.xlsx) menghitung total per baris di Excel, jika isian baris lolos pemeriksaan. Selain itu selnya kosong.

```text
bagian lokal = 0                         (harga lokal kosong)
             = harga lokal               (Total lump sum)
             = volume × harga lokal      (selain itu)
bagian impor = 0                         (harga impor kosong atau 0)
             = volume × harga impor × kurs di C6
total biaya  = bagian lokal + bagian impor
```

Kolom ini tidak ikut diimpor. Aplikasi menghitung ulang biaya dengan rumus bagian 1.

### Angka

```text
jika desimal > 6 dan digit signifikan > 15:
    bulatkan ke 15 digit signifikan (setengah ke atas)
lalu tolak jika negatif, desimal > 6, atau digit bulat melebihi batas kolom
```

Angka `15` mengikuti ketelitian angka Excel, `6` mengikuti presisi kolom database.

| Kolom                    | Maksimum digit bulat | Asal batas                                |
| ------------------------ | -------------------: | ----------------------------------------- |
| Kurs, volume             |                   10 | `decimal(16,6)`                           |
| Berat blok               |                   10 | Disamakan dengan volume (konstanta kode). |
| Harga lokal, harga impor |                   14 | `decimal(20,6)`                           |
| Bobot tahap              |                    3 | Nilai paling besar 100.                   |

### Tanggal kurs

Excel menyimpan tanggal sebagai nomor hari.

```text
sistem 1900:  hari = serial − 1 jika serial > 60, selain itu serial
              tanggal = 31 Des 1899 + hari
sistem 1904:  tanggal = 1 Jan 1904 + serial
```

| Angka           | Asal                                                                  |
| --------------- | --------------------------------------------------------------------- |
| `60` ditolak    | Excel menganggap ada 29 Februari 1900, padahal tanggal itu tidak ada. |
| `−1` setelah 60 | Mengoreksi hari fiktif tersebut.                                      |
| `2.958.465`     | Serial untuk 31 Desember 9999 pada sistem 1900.                       |
| `2.957.003`     | Tanggal yang sama pada sistem 1904. Selisihnya 1.462 hari.            |

### Batas file

Semua konstanta kode.

| Batas                                      | Nilai                            |
| ------------------------------------------ | -------------------------------- |
| Ukuran file `.xlsx`                        | 5 MB (`max:5120` KB)             |
| Baris data                                 | 5.000                            |
| Teks bersama (shared strings)              | 50.000                           |
| Ukuran XML metadata, lembar, teks          | 256 KB, 32 MB, 8 MB              |
| Pesan kesalahan sel yang dikirim           | 100                              |
| Masa berlaku token pratinjau               | 15 menit                         |
| Baris data pertama                         | Baris 9 (judul kolom di baris 8) |
| Sel kurs, tanggal kurs, status asumsi      | C6, E6, G6                       |
| Total bobot tahap per kelompok, jika diisi | Tepat 100                        |

Batas unggah gambar side view terpisah: 10 MB (`max:10240`).

## 9. Data demo ASD Harbour Tug

Sumber: [asd-harbour-tug.json](database/seeders/asd-harbour-tug.json), [asd-engineering-estimate.json](database/seeders/asd-engineering-estimate.json), [AsdHarbourTugDemoSeeder.php](database/seeders/AsdHarbourTugDemoSeeder.php).

Fixture mencatat workbook asalnya, `CostandProgressMonitoring_Chart_Asis5.xlsx`, beserta alamat sel. File Excel itu tidak ada di repositori. Alamat sel di bawah dikutip dari catatan fixture dan tidak diperiksa ulang ke workbook.

### Nilai EE

| Angka       |               Nilai | Asal                              |
| ----------- | ------------------: | --------------------------------- |
| Total lokal | Rp20.090.438.720,00 | Jumlah baris EE.                  |
| Total impor |     US$3.039.516,95 | Jumlah baris EE.                  |
| Kurs        |    Rp13.138 per US$ | `Summary EE!A4`, ditandai asumsi. |
| BAC         | Rp60.023.612.409,10 | `Summary EE!F18`.                 |
| Baris EE    |                 310 | Lembar EE.                        |

```text
BAC = 20.090.438.720,00 + 3.039.516,95 × 13.138 = 60.023.612.409,10
```

Seeder menghitung ulang BAC dari 310 baris dan berhenti jika hasilnya berbeda dari angka `Summary EE!F18`.

### Bobot

Struktur demo berisi 9 kelompok dan 306 item. Seeder menghitung bobot item dari baris EE (bagian 1). Contoh item Basic Design:

```text
bobot = 100 × 350.000.000 ÷ 60.023.612.409,10 = 0,583104%
```

Angka Rp350.000.000 adalah baris `EE!10`. Bobot tahap disalin dari fixture.

| Kelompok                        | Item | Tahap | Bobot proyek | Progres minggu 14 | Kontribusi |
| ------------------------------- | ---: | ----: | -----------: | ----------------: | ---------: |
| Design & Approval Drawing       |    4 |     4 |    1,774302% |          96,4500% |  1,7113 pp |
| Work Preparation & General      |   11 |     1 |    5,447895% |          47,2000% |  2,5714 pp |
| Hull Construction               |    3 |    10 |   13,786341% |          94,7637% | 13,0645 pp |
| Piping & Valve                  |    5 |    10 |    2,118341% |          92,3150% |  1,9555 pp |
| Painting & Corrosion Protection |   10 |     6 |    0,941745% |          92,0500% |  0,8669 pp |
| Spare Part & Inventory          |    1 |     5 |    0,039659% |          92,9917% |  0,0369 pp |
| Machinery Outfitting            |   28 |    11 |   54,280614% |          78,7659% | 42,7546 pp |
| Electric Outfitting             |   59 |    10 |   10,478210% |          70,6455% |  7,4024 pp |
| Hull Outfitting                 |  185 |     8 |   11,132893% |          84,9971% |  9,4626 pp |

```text
pengukuran diharapkan = 4×4 + 11×1 + 3×10 + 5×10 + 10×6 + 1×5 + 28×11 + 59×10 + 185×8 = 2.550
realisasi minggu 14   = Σ kontribusi = 79,8261%
deviasi minggu 14     = 79,8261 − 98,50 = −18,6739 pp   (tampil −18,67)
```

Dari 2.550 pengukuran itu, 395 bernilai 0. Catatan fixture menyebut realisasi tahap per item sebagai data dummy, jadi aplikasi menandai minggu 14 sebagai simulasi.

### Contoh satu item

Basic Design memakai tahap berbobot 30, 30, 30, 10 dan realisasi 100, 95, 95, 94,5.

```text
progres    = (30×100 + 30×95 + 30×95 + 10×94,5) ÷ 100 = 96,45%
kontribusi = 0,583104 × 96,45 ÷ 100 = 0,562404 pp
```

### Periode mingguan

Tanggal demo memakai interval 7 hari mulai 1 Juli 2020. Fixture menyebut ini asumsi karena workbook tidak mencantumkan tanggal mingguan. Target diambil dari `EVM!B6:B21`, bukan dari rumus Beta.

| Minggu | Target | Realisasi | Asal realisasi         |
| -----: | -----: | --------: | ---------------------- |
|      1 |     1% |     3,09% | `EVM!C6`               |
|      2 |     5% |    10,80% | `EVM!C7`               |
|      3 |    10% |    25,00% | `EVM!C8`               |
|      4 |    15% |    30,40% | `EVM!C9`               |
|      5 |    22% |    33,50% | `EVM!C10`              |
|      6 |    30% |    37,50% | `EVM!C11`              |
|      7 |    40% |    52,11% | `EVM!C12`              |
|      8 |    50% |    62,11% | `EVM!C13`              |
|      9 |    65% |    64,90% | `EVM!C14`              |
|     10 |    80% |    71,68% | `EVM!C15`              |
|     11 |    90% |    73,13% | `EVM!C16`              |
|     12 |    96% |    77,35% | `EVM!C17`              |
|     13 |  97,5% |    78,96% | `EVM!C18`              |
|     14 |  98,5% |    79,83% | Hasil hitung aplikasi. |
|     15 |  99,5% |    Kosong | Belum ada data.        |
|     16 |   100% |    Kosong | Belum ada data.        |

Minggu 1 sampai 13 disimpan sebagai `reported_actual`.

## 10. Rumus yang belum ada di aplikasi

Pencarian di `app/`, `resources/js/`, dan `database/migrations/` tidak menemukan perhitungan Earned Value, Planned Value, biaya aktual, CPI, atau SPI. Aplikasi menyimpan BAC dan menghitung deviasi jadwal dalam poin persentase.

Catatan fixture menyebut workbook sumber menghitung biaya simulasi sebagai `EV ÷ asumsi CPI` (`EVM!H6:H19`) dan menyatakan biaya riil belum tersedia. Angka tersebut tidak dimuat ke aplikasi.
