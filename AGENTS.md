# AGENTS.md - STO Scan To Office

Baca dokumen ini sebelum mengubah repository. File ini berisi aturan engineering dan business invariant yang berlaku lintas fitur. Detail visual berada di `DESIGN.md`, struktur data di `DATABASE.md`, kontrak HTTP di `API_SPECIFICATION.md`, dan hak akses di `AUTHORIZATION_MATRIX.md`.

## 1. Ringkasan Sistem

STO adalah aplikasi Laravel 12 + MySQL untuk stock opname material melalui QR/barcode. Runtime UI menggunakan Blade, DataTables server-side, SweetAlert2, Chart.js, `html5-qrcode`, dan asset self-hosted.

Role hanya:

- `admin`
- `scanner`
- `scanner_fg` (label UI: `Operator FG`, khusus operasional STO Finished Good)

Validator bukan role baru. Validator adalah `scanner` (Raw Material) dengan `is_validator=true`. Admin selalu memiliki capability validator, sedangkan `scanner_fg` selalu memaksa `is_validator=false`.

Kategori STO operasional: `raw_material` (default) dan `finished_good`.

## 2. Source of Truth

| File | Fungsi |
|---|---|
| `routes/web.php` | Route dan middleware aktif |
| `DATABASE.md` | Tabel, relasi, index, dan lifecycle data |
| `API_SPECIFICATION.md` | Kontrak endpoint aktif |
| `AUTHORIZATION_MATRIX.md` | Capability tiap role |
| `DESIGN.md` | Pedoman canonical UI/UX |
| `app/Support/StoCategory.php` | Discriminator & resolver kategori STO (`raw_material` \| `finished_good`) |
| `app/Http/Middleware/SetStoCategoryMiddleware.php` | Middleware kategori route (`sto-category`) |
| `resources/views/components/layouts/app.blade.php` | Application shell dan sidebar aktif |
| `app/Services/BarcodeParserService.php` | Parser QR final |
| `app/Services/BarcodeRequestService.php` | Request, generate, dan print barcode |
| `app/Services/RackConfirmationService.php` | State machine Rack Confirmation |
| `app/Services/ScanService.php` | Store/update/delete scan dan audit |
| `app/Services/MaterialDoubleQueryService.php` | Query group duplicate bersama |
| `app/Services/ShapeFormatter.php` | Nama shape canonical |

`resources/views/layouts/app.blade.php` adalah legacy dan bukan acuan application shell.

## 3. Business Invariants

### 3.1 Active STO

- Hanya satu `sto_codes` yang aktif.
- Scanner tidak memilih STO. Semua scan dan workflow operasional memakai STO aktif.
- Jika tidak ada STO aktif, scan baru ditolak dengan pesan canonical.
- Query `ScanResult` memakai global scope Active STO. Query audit/historical yang memang perlu melewati scope harus menyebut `withoutGlobalScope('active_sto')` secara eksplisit.

### 3.2 QR dan shape

Payload QR final:

```text
{barcode_material}|{lot_number}|{qty}
```

Format `barcode_material`:

```text
{ShapeCode}{MaterialCode}{Primary:3}-{Secondary:8}{CheckLetter}
```

| Shape | Kode RM | Kode FG | Primary | Secondary |
|---|---|---|---|---|
| `flat` | `RF` | `[A-Z]F` (contoh `AF`, `FF`, `RF`) | thickness | width 4 digit + length 4 digit |
| `round` | `RR` | `[A-Z]R` (contoh `BR`, `FR`, `RR`) | diameter | `0000` + length 4 digit |
| `hollow` | `RH` | `[A-Z]H` (contoh `ZH`, `FH`, `RH`) | `d_outer` (OD) | `d_inner` 4 digit (`< d_outer`) + length 4 digit |

- Raw Material (`raw_material`): huruf pertama `ShapeCode` wajib `R` (`RF`, `RR`, `RH`). Barcode non-`R` ditolak (`422`).
- Finished Good (`finished_good`): huruf pertama `ShapeCode` huruf bebas `A–Z` (termasuk `R`), diikuti `F`/`R`/`H` (`^([A-Z])(F|R|H)([A-Z0-9]{2})(\d{3})-(\d{8})([A-Z])$`).
- `MaterialCode` harus ditemukan dan aktif di `master_materials` (`density_profile`: `Alloy Steel` | `Carbon Steel` | `High Speed Tool Steel` | `Tool Steel` | `Honed Tube Steel` | `Other` | `steel` | `aluminium`).
- Perhitungan berat (`unit_kg`, `total_kg`) dijalankan melalui `MaterialWeightService` (`flat` memakai `0.00785` untuk steel dan `0.00273` untuk aluminium; `round` dan `hollow` memakai `0.006167`, dibulatkan 4 desimal `PHP_ROUND_HALF_UP`).
- `CheckLetter` hasil Generate tetap `B` sampai ada requirement resmi yang menggantinya. Parser menerima huruf `A-Z` (contoh label FG lapangan `SF1H059-00960099C`).
- Data baru menyimpan nama shape lowercase melalui `ShapeFormatter`.
- Data legacy dengan casing berbeda tetap ditampilkan lowercase melalui `ShapeFormatter` tanpa mass update.
- Barcode hasil Generate (Raw Material only) selalu memakai qty payload `1`. `print_count` adalah jumlah label dan tidak pernah masuk payload QR.
- `qty` payload harus angka (`ctype_digit`). Qty `0` (termasuk `00`) dibaca sebagai `1` untuk RM dan FG; `barcode_raw` tetap menyimpan payload asli. Qty non-angka atau negatif ditolak (`422`).
- Raw Material wajib tepat 3 bagian; lot atau qty yang hilang/kosong ditolak (`422`), kecuali lot kosong yang dibaca `-`.
- Finished Good toleran terhadap label lapangan yang tidak lengkap: payload boleh berisi 1-3 bagian (`SF1H059-00960099C`, `SF1H059-00960099C|LOT123`, `SF1H059-00960099C|LOT123|1`). Bagian kedua selalu dibaca sebagai `lot_number`. Lot kosong/hilang dibaca `-`, qty kosong/hilang dibaca `1`. Lebih dari 3 bagian atau `barcode_material` kosong tetap ditolak (`422`).

### 3.3 Duplicate scan

- Duplicate adalah barcode yang sama pada Kategori (`category`), Plant, dan Location yang sama di Active STO. Scan RM dan FG terisolasi penuh.
- Duplicate boleh disimpan sebagai row baru hanya setelah konfirmasi eksplisit `force_save=true`.
- Jangan menggabungkan row, menambah qty row lama, atau auto-submit duplicate karena barcode dipindai kembali.
- Scan baru pada group yang telah divalidasi mengembalikan group Active STO tersebut (pada kategori terkait) ke `Need Check`.

### 3.4 Barcode Request dan print

Modul Barcode Request & Generate Barcode hanya berlaku untuk **Raw Material** (`role:scanner` pada Request Barcode; admin dan scanner validator pada `generate-barcode-access`). `scanner_fg` ditolak (`403`) dan area Admin `Finished Good` tidak memiliki menu Generate Barcode.

State aktif:

```text
pending -> approved -> printed
```

- `rejected` legacy tetap dapat dibaca, tetapi aksi Reject baru tidak tersedia.
- Request Barcode dan Add Barcode menerima `print_count` dan mewajibkan `lot_number` (tidak diisi `'-'` otomatis); `qty` selalu `1`.
- Add Barcode hanya admin dan selalu membuat row `pending`.
- Generate Barcode dapat diakses admin dan scanner validator. Aksi Generate boleh memperbarui `print_count` (`>= 1`) tanpa mengubah `qty` payload QR (`1`).
- Print pertama mengubah `approved` menjadi `printed`; reprint mempertahankan `printed`.
- Single, bulk, dan reprint wajib dicatat di `activity_logs` dengan request IDs, tipe print, label per request, total label, dan batch UUID.
- PDF dirender penuh sebelum status print atau audit disimpan.
- QR image dibuat sekali per request dan direuse sebanyak `print_count`.

### 3.5 Rack Confirmation

Rack Confirmation hanya berlaku untuk lokasi **Raw Material** (`locations.category=raw_material`). Modul Konfirmasi Rak Finished Good sudah dihapus; endpoint RM menolak lokasi FG (`404`). Data FG lama di `rack_confirmations` dan `rack_confirmation_histories` dibiarkan apa adanya (append-only, tanpa migrasi).

State berlaku per `(sto_code_id, location_id)`:

```text
pending -> finished -> validated -> confirmed
```

- Scanner: `pending -> finished`.
- Scanner validator: dapat finish dan `finished -> validated`.
- Admin: `validated -> confirmed` serta cancel non-pending -> `pending` (alasan minimal 5 karakter wajib diisi).
- Seluruh transisi memakai transaction, row lock, `rack_confirmation_histories`, dan strict ActivityLog.
- Row yang belum ada diperlakukan sebagai `pending`.
- Sidebar admin menampilkan badge counter `unconfirmed_rak` (lokasi RM aktif yang belum `confirmed`).
- KPI `Lokasi Tervalidasi` (`status=validated`) dan `Lokasi Terkonfirmasi` (`status=confirmed`) pada Active STO selalu menghitung lokasi RM. Dashboard Admin menampilkannya pada filter `Semua Kategori` dan `raw_material`, lalu menyembunyikannya pada filter `finished_good`. Overview Scanner/Validator RM menampilkannya; Overview Operator FG tidak (API `scan_overview` FG tidak memuat key `locations_*`). KPI `Total Scan (Kg)` (`SUM(total_kg)`) tetap mengikuti filter kategori.
- KPI dan export modul Rack Confirmation menghitung `COUNT(*)` scan RM dengan `keterangan=OK` pada Active STO, bukan `SUM(qty)`.

### 3.6 Material Double

- Modul Material Double hanya berlaku untuk **Raw Material**. Modul Material Double Admin Finished Good sudah dihapus; endpoint RM menolak lokasi FG (`422`). Data FG lama di `material_double_validations` dibiarkan tanpa migrasi.
- `MaterialDoubleQueryService` tetap category-aware karena KPI `duplicate_scans` di Overview (termasuk Operator FG) memakainya.
- Group canonical mengikuti query `MaterialDoubleQueryService`, selalu diisolasi per `category`, dan selalu menggunakan `location_id` yang cocok dengan `plant_id` dan `category`.
- Tombol Valid membuat atau memperbarui `material_double_validations` per `(sto_code_id, category, barcode_material, plant_id, location_id)`.
- Tidak Valid membuka detail dan memungkinkan partial hard delete.
- Delete Selected harus menyisakan minimal satu `scan_results`.
- Delete Selected tidak membuat status Valid. Validasi lama pada group dibersihkan dan status kembali `Need Check` sampai tombol Valid ditekan.
- Seluruh delete satu request bersifat atomic.

### 3.7 Delete scan

Semua hard delete harus melalui `ScanService` dengan menyimpan `category`:

- Scanner History (RM & FG): source `scan_history`.
- All Scan Results (RM & FG): source `admin_scan_results`.
- Material Double (RM saja): source `material_double`.

Urutan wajib dalam satu transaction:

1. Simpan snapshot ke `barcode_delete_histories`.
2. Simpan `scan_result_logs` action `deleted`.
3. Simpan strict `activity_logs` action `scan.deleted`.
4. Hard delete `scan_results`.

Kegagalan salah satu audit harus me-rollback seluruh delete. `barcode_delete_histories` dan `rack_confirmation_histories` bersifat append-only. Pada area Admin Finished Good, History Delete Barcode berada di `/admin/finished-good/delete-history`.

### 3.8 Material Summary

- Admin (RM & FG) dan scanner memakai query service yang sama (`OverviewService`) terisolasi per `category`.
- `Qty Total = SUM(qty)`.
- `Total Scan Count = COUNT(*)`.
- `Total Kg = SUM(total_kg)`.
- Group mencakup barcode, material, `shape_code`, dimensi (`thickness`, `width`, `diameter`, `d_inner`, `d_outer`, `length`), Plant, dan Location agar variasi casing legacy tidak memecah data.
- Filter shape mendukung nama bentuk (`flat`/`round`/`hollow`) untuk mencakup seluruh awalan huruf FG.
- Scanner biasa melihat data RM miliknya; scanner validator melihat data RM global Active STO; `scanner_fg` melihat data FG miliknya (`/scan/material-summary`, filter shape memakai nama bentuk).

### 3.9 Unified Master Location & Dashboard Filter

- `locations` adalah tabel tunggal untuk RM dan FG dengan kolom `category` (`raw_material` | `finished_good`, default `raw_material`) dan unique key `(plant_id, category, name)`. Perubahan kategori ditolak (`422`) jika lokasi sudah memiliki scan, Barcode Request, atau riwayat Rack Confirmation.
- Admin Dashboard (`/admin/dashboard`) mendukung filter `category` (`Semua Kategori`, `raw_material`, `finished_good`) untuk KPI, grafik, `Validator Overview`, dan `Latest Scan`.

## 4. Authorization

- Gunakan `role` middleware (`role:admin`, `role:scanner`, `role:scanner,scanner_fg`) dan middleware `sto-category`:
  - Core operator (`scan.overview`, `scan.setup`, `scan.scanner`, `scan.history`, `scan.material-summary*`, `/api/locations*`, `/api/scan/*`): `role:scanner,scanner_fg` dengan scope `User::stoCategory()`.
  - RM-only scanner (`scan.barcode-request*`, `/api/barcode-request*`): `role:scanner` (`scanner_fg` ditolak `403`).
  - Admin Finished Good (`/admin/finished-good/*`, 3 modul: `All Scan Results`, `History Delete Barcode`, `Material Summary`; tanpa Generate Barcode, Material Double, dan Konfirmasi Rak): `role:admin` + `sto-category:finished_good` (`scanner_fg`, `scanner`, dan scanner RM validator ditolak `403`). URL lama `/admin/finished-good/material-double*` dan `/admin/finished-good/rack-confirmation*` tidak lagi terdaftar (`404`).
- Gunakan capability middleware untuk fitur lintas role RM (Material Double dan Rack Confirmation hanya RM):
  - `material-double-access`
  - `generate-barcode-access`
  - `rack-confirmation-access`
- UI visibility bukan authorization. Setiap write endpoint tetap memeriksa capability dan category scope backend.
- Add Barcode tetap memakai `role:admin` walaupun berada di group Generate Barcode bersama.
- Scanner hanya dapat menghapus scan miliknya dalam kategori yang sama, kecuali scanner validator memakai action Material Double RM yang diautorisasi policy.
- History Delete Barcode RM: admin melihat semua RM; scanner melihat history RM yang dilakukan olehnya atau scan RM miliknya (`scanner_fg` ditolak `403`). History Delete Barcode FG (`/admin/finished-good/delete-history`): admin-only untuk data `finished_good`.

## 5. Laravel Engineering Rules

1. Controller tipis; logic transaksi dan lifecycle berada di service.
2. Validasi input memakai Form Request jika payload non-trivial.
3. Authorization memakai middleware, policy, atau gate server-side.
4. Proses multi-write memakai `DB::transaction()` dan row lock bila ada race condition.
5. Create/update/delete/status transition penting wajib tercatat di `ActivityLogService`.
6. Audit yang menentukan integritas delete/status memakai `recordOrFail()`.
7. Jangan memakai `ScanResult::all()` atau memuat tabel besar ke browser.
8. DataTables harus server-side, clamp `start >= 0`, dan clamp `length` ke `config('sto.datatable_max_length')`.
9. Filter tanggal memakai timestamp range start/end-of-day agar index-friendly.
10. Pencarian `LIKE` harus escape `%` dan `_` bila input user dipakai sebagai literal.
11. Pertahankan route name dan URL existing kecuali requirement menyatakan perubahan kontrak.
12. Migration production harus additive/kompatibel dan tidak mengubah kolom nullable kembali menjadi `NOT NULL` pada rollback.

## 6. UI dan Asset

- Semua halaman memakai `<x-layouts.app>` dan aturan `DESIGN.md`.
- Tambahkan menu hanya di `resources/views/components/layouts/app.blade.php`.
- Halaman workspace harus bekerja sebagai full page dan `html.is-iframe`.
- Asset production harus self-hosted melalui `public/vendor`; jangan menambah CDN.
- Library baru wajib ditambahkan ke `package.json` dan `scripts/publish-vendor-assets.js`.
- Gunakan satu loading indicator per konteks.
- Action destructive memakai SweetAlert2 confirmation dan backend audit.

## 7. Export dan Runtime

- Export Scan Results, Material Double, Material Summary, History Delete Barcode, dan Rack Confirmation aktif berjalan synchronous dalam request HTTP.
- Project belum mengoperasikan queue worker.
- Route/UI aktif tidak boleh mengklaim status queued, polling worker, atau background completion.
- Class job dan `ExportRequest` yang masih tersedia adalah infrastructure nonaktif dan bukan kontrak runtime.
- Gunakan `QUEUE_CONNECTION=sync` sampai worker, retry, monitoring, dan deployment queue diterapkan secara terpisah.

## 8. Testing dan Verifikasi

Perubahan behavior wajib memiliki test MySQL dengan `RefreshDatabase`. Minimal verifikasi:

```bash
php artisan migrate --force
php artisan test
vendor/bin/pint --test
php artisan route:list --except-vendor
php artisan view:cache
php artisan optimize:clear
git diff --check
```

Untuk perubahan UI, verifikasi manual pada full page dan tab iframe, desktop/mobile, state kosong/loading/error, serta role admin/scanner/scanner-validator yang relevan.
