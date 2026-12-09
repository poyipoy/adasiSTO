# AUTHORIZATION_MATRIX.md - STO Scan To Office

Validator adalah capability, bukan role. Identitasnya tetap `role=scanner` (Raw Material) dan `is_validator=true`. Admin selalu dianggap validator oleh `User::isValidator()`, sedangkan `scanner_fg` (`Operator FG`) selalu memiliki `is_validator=false`.

## 1. Matriks Halaman dan Data

| Modul | Admin | Scanner (RM) | Scanner Validator (RM) | Operator FG (`scanner_fg`) |
|---|---:|---:|---:|---:|
| Admin Dashboard (filter `Semua` / `RM` / `FG`) | Ya | Tidak | Tidak | Tidak |
| Operator Overview | Tidak | Ya, data RM sendiri | Ya, data RM sendiri + validator overview global RM | Ya, data FG sendiri |
| Setup STO / Scanner / Scan History | Tidak | Ya (lokasi & QR RM) | Ya (lokasi & QR RM) | Ya (lokasi & QR FG) |
| All Scan Results (RM) | Ya, Active STO RM | Tidak | Tidak | Tidak |
| Material Summary admin (RM) | Ya, global RM | Tidak | Tidak | Tidak |
| Material Summary operator (`/scan/material-summary`) | Tidak | Ya, data RM sendiri | Ya, global Active STO RM | Ya, data FG sendiri |
| Material Double (RM) | Ya (RM) | Tidak | Ya (RM) | Tidak |
| Request QR/Barcode (RM) | Tidak | Ya | Ya | Tidak |
| Generate Barcode (RM) | Ya | Tidak | Ya | Tidak |
| Rack Confirmation (RM) | Ya | Ya | Ya | Tidak |
| History Delete Barcode (RM) | Seluruh data RM | Data RM yang dilakukan olehnya atau scan asli miliknya | Data RM yang dilakukan olehnya atau scan asli miliknya | Tidak |
| Admin Finished Good (`All Scan Results`, `History Delete Barcode`, `Material Summary`) | Ya, Active STO FG (tanpa Generate Barcode, Material Double, dan Konfirmasi Rak) | Tidak | Tidak | Tidak |
| Master STO/Plant/Material/Keterangan/Location/User | Ya | Tidak | Tidak | Tidak |

## 2. Matriks Action

| Action | Admin | Scanner (RM) | Scanner Validator (RM) | Operator FG (`scanner_fg`) |
|---|---:|---:|---:|---:|
| Store scan operator | Tidak melalui UI scanner | Ya (QR `R...` & lokasi RM) | Ya (QR `R...` & lokasi RM) | Ya (QR `[A-Z][FRH]...` & lokasi FG) |
| Delete scan sendiri | Ya | Ya (RM) | Ya (RM) | Ya (FG) |
| Delete scan user lain dari All Scan Results | Ya (RM & FG terpisah) | Tidak | Tidak | Tidak |
| Edit seluruh kolom scan | Ya (RM & FG) | Tidak | Tidak | Tidak |
| Edit keterangan scan | Ya (RM & FG) | Tidak | Tidak | Tidak |
| Buat Location dari Setup | Tidak melalui Setup | Ya (`raw_material`) | Ya (`raw_material`) | Ya (`finished_good`) |
| Hapus Location Setup | Tidak | Hanya buatan sendiri, RM, belum dipakai | Hanya buatan sendiri, RM, belum dipakai | Hanya buatan sendiri, FG, belum dipakai |
| CRUD Master Location (terpadu RM & FG) | Ya | Tidak | Tidak | Tidak |
| Buat Barcode Request (RM) | Tidak melalui Request page | Ya | Ya | Tidak |
| Cancel Barcode Request (RM) | Tidak | Pending milik sendiri | Pending milik sendiri | Tidak |
| Add Barcode dari Generate (RM) | Ya | Tidak | Tidak | Tidak |
| Generate / Print / Reprint pending barcode (RM) | Ya | Tidak | Ya | Tidak |
| Reject barcode baru | Tidak tersedia | Tidak tersedia | Tidak tersedia | Tidak tersedia |
| Validasi / Scan replacement / Partial delete Material Double (RM) | Ya | Tidak | Ya | Tidak |
| Finish Rack (RM) | Tidak | Ya | Ya | Tidak |
| Validate Rack (RM) | Tidak | Tidak | Ya | Tidak |
| Confirm / Cancel Rack (RM) | Ya | Tidak | Tidak | Tidak |
| Export Scan Results (RM / FG) | Ya | Tidak | Tidak | Tidak |
| Export Material Summary | Ya (RM & FG terpisah) | Ya (RM data sendiri) | Ya (RM global Active STO) | Ya (FG data sendiri) |
| Export Material Double (RM) | Ya | Tidak | Ya | Tidak |
| Export Rack Confirmation (RM) | Ya | Tidak | Tidak | Tidak |
| Export History Delete Barcode | Ya (RM & FG terpisah) | Ya (RM scope sendiri) | Ya (RM scope sendiri) | Tidak |
| Mutasi History Delete Barcode | Tidak tersedia | Tidak tersedia | Tidak tersedia | Tidak tersedia |

## 3. Enforcement Backend

| Capability | Enforcement |
|---|---|
| Area admin & seluruh `/admin/finished-good/*` | `auth`, `role:admin` (+ `sto-category:finished_good` pada grup FG) |
| Area operasional bersama (`Overview`, `Setup`, `Scanner`, `Scan History`, `Material Summary`, Location API, Scan API) | `auth`, `role:scanner,scanner_fg` dengan scoping `User::stoCategory()`; Material Summary global hanya untuk `isValidator()` |
| Fitur khusus scanner RM (`Request QR/Barcode`) | `auth`, `role:scanner` (`scanner_fg` ditolak `403`) |
| Material Double (RM only) | `material-double-access` + `sto-category:raw_material` + Form Request (lokasi wajib RM) + `ScanResultPolicy::deleteFromMaterialDouble` (scan wajib RM) |
| Generate Barcode (RM) | `generate-barcode-access`; Add Barcode ditambah `role:admin` |
| Rack Confirmation (RM only) | `rack-confirmation-access` + `sto-category:raw_material` + `RackConfirmationService` (lokasi FG `404`, lalu state/role check) |
| Delete scan biasa | `ScanResultPolicy::delete` + category matching di `ScanService` |
| History delete | `sto-category` + scoped query pada `deleted_by_user_id` atau `original_user_id` (`scanner_fg` ditolak `403` oleh `role:admin,scanner`) |

Sidebar dan tombol hanya membantu UX. Menyembunyikan menu tidak pernah menggantikan middleware, policy, Form Request, atau state validation backend.

## 4. Invariant User Management

- Saat role disimpan sebagai `admin`, `is_validator` dipaksa `true` dan switch tidak dapat diedit.
- Saat role `scanner`, admin dapat mengaktifkan/menonaktifkan `is_validator`.
- Saat role disimpan sebagai `scanner_fg`, `is_validator` dipaksa `false` dan switch terkunci `Off`.
- Mengubah scanner menjadi non-validator harus langsung menghilangkan akses Material Double dan Generate Barcode pada request berikutnya.
- User `is_active=false` tidak dapat login meskipun password benar.
