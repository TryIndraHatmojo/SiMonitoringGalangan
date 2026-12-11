# Tindak lanjut audit teks 001

Disetujui: nomor 1 sampai 14, folder `lang/id/`, dan edit langsung pada komponen shadcn (nomor 7).
Tidak dikerjakan: nomor 15 (salah ketik data demo) dan 16 (komponen tidak dipakai).

## Yang diterapkan

- Nomor 1 sampai 14 sesuai kolom Usulan di `audit-001-2026-11-30.md`.
- Nomor 3: `APP_LOCALE=id` di `.env`, `.env.example`, dan default `config/app.php`. Terjemahan ada di `lang/id/` dan `lang/id.json`.
- Nomor 5: toast profil dan kata sandi ditulis langsung dalam bahasa Indonesia, sama seperti toast lain.
- Di luar tabel, dengan temuan yang sama: label pembaca layar "Recovery codes" menjadi "Kode pemulihan".

Server yang memakai `.env` sendiri perlu `APP_LOCALE=id`. Jika konfigurasi di-cache, jalankan `php artisan config:clear`.

## Verifikasi

| Pemeriksaan                           | Hasil                                                                          |
| ------------------------------------- | ------------------------------------------------------------------------------ |
| `php artisan test --compact`          | 171 lulus, 0 gagal                                                             |
| `npx tsc --noEmit`                    | tanpa error                                                                    |
| `npm run build`                       | selesai                                                                        |
| `vendor/bin/pint --dirty`             | lulus                                                                          |
| Pindai ulang string di `resources/js` | tidak ada sisa di komponen yang dipakai, kecuali nama tombol keyboard "Delete" |

## Delivery Gate (hanya butir yang menyangkut teks)

| Aturan                             | Status         | Bukti                                                                          |
| ---------------------------------- | -------------- | ------------------------------------------------------------------------------ |
| R-02 em dash                       | PASS           | Satu-satunya em dash di UI (`money()`) diganti                                 |
| R-17, R-18, R-36, R-38 klaim palsu | PASS           | Tidak ada angka, testimoni, atau klaim baru                                    |
| R-39 bahasa dokumen dan label      | PASS dari kode | `<html lang>` mengikuti locale `id`; label pembaca layar diterjemahkan         |
| R-35 klik di browser               | BELUM          | Tidak ada klik manual di browser; layout teks yang lebih panjang belum dilihat |

## Ditemukan saat mengerjakan, belum diubah

- `components/password-input.tsx`: tombol lihat kata sandi memakai `tabIndex={-1}`, jadi tidak bisa dicapai dengan keyboard (R-32).
- `components/two-factor-setup-modal.tsx`: tombol salin kunci hanya berisi ikon dan tidak punya `aria-label` (R-39).
