# API_SPECIFICATION.md - STO Scan To Office

Dokumen ini mendeskripsikan endpoint aktif. Semua endpoint selain login/health membutuhkan session auth Laravel dan CSRF token untuk method tulis.

## 1. Konvensi Response

### 1.1 JSON sukses

```json
{
  "success": true,
  "message": "Operasi berhasil.",
  "data": {}
}
```

### 1.2 Validation error

HTTP `422` dengan `message` dan `errors` Laravel.

### 1.3 Authorization dan throttle

- Tidak terautentikasi: `401` untuk JSON atau redirect login untuk browser.
- Tidak memiliki capability: `403`.
- Terlalu banyak request: `429`.
- Data tidak ditemukan: `404`.

### 1.4 DataTables server-side

Endpoint tabel menerima `draw`, `start`, `length`, `search[value]`, `order`, dan filter halaman. Response:

```json
{
  "draw": 1,
  "recordsTotal": 100,
  "recordsFiltered": 10,
  "data": []
}
```

`start` di-clamp minimum `0`; `length` di-clamp ke `config('sto.datatable_max_length')`.

## 2. Authentication dan Health

| Method | Path | Akses | Fungsi |
|---|---|---|---|
| GET | `/health` | Public | Health check aman |
| GET | `/login` | Guest | Form login |
| POST | `/login` | Guest | Login username/password; throttle login |
| POST | `/logout` | Auth | Logout dan invalidasi session |

`GET /health` hanya memeriksa application bootstrap, koneksi database, dan akses storage. Queue tidak menjadi dependency health karena runtime aktif tidak mengoperasikan queue worker.

## 3. Scanner & Operator FG

Rute inti operasional (`/scan/overview`, `/api/scan/overview`, `/scan/setup`, `/scan/scanner`, `/scan/history`, `/scan/material-summary*`, `/api/locations*`, `/api/scan/*`) diakses oleh `scanner` (RM) maupun `scanner_fg` (FG) melalui `role:scanner,scanner_fg` dan otomatis terisolasi ke `User::stoCategory()`.

Parser QR (`preview`, `store`, dan Material Double scan RM) menerima `qty` angka saja. Qty `0` dibaca sebagai `1` untuk RM dan FG (`barcode_raw` menyimpan payload asli); qty non-angka atau negatif menghasilkan `422`.

Untuk `scanner_fg`, parser menerima QR Finished Good dengan huruf awal bebas `A-Z` diikuti `F`/`R`/`H` (`^([A-Z])(F|R|H)([A-Z0-9]{2})(\d{3})-(\d{8})([A-Z])$`); sedangkan `scanner` RM tetap mewajibkan awalan `R` (`RF`/`RR`/`RH`).

Jumlah bagian payload:

| Kategori | Payload diterima | Hasil |
|---|---|---|
| RM | tepat 3 bagian `barcode\|lot\|qty` | lot kosong dibaca `-`; qty kosong atau bagian kurang/lebih menghasilkan `422` |
| FG | 1-3 bagian: `SF1H059-00960099C`, `SF1H059-00960099C\|LOT123`, `SF1H059-00960099C\|LOT123\|1` | bagian kedua selalu `lot_number`; lot kosong/hilang dibaca `-`; qty kosong/hilang dibaca `1`; lebih dari 3 bagian atau barcode kosong menghasilkan `422` |

| Method | Path | Fungsi |
|---|---|---|
| GET | `/scan/overview` | Overview operator (RM / FG) |
| GET | `/api/scan/overview` | Data overview realtime (`total_kg`, plus `locations_validated`, `locations_confirmed`, `locations_total` lokasi RM untuk operator RM; key `locations_*` tidak dikirim untuk Operator FG) per kategori operator |
| GET | `/scan/setup` | Setup Active STO, Plant, Location sesuai kategori operator |
| POST | `/scan/setup` | Simpan context scan (`category`, `plant_id`, `location_id`) ke session |
| GET | `/scan/scanner` | Halaman scanner |
| GET | `/scan/history` | Scan History (`size`, `total_kg`) terisolasi kategori operator |
| GET | `/scan/material-summary` | Material Summary kategori operator (RM: data sendiri atau global untuk validator; FG: data sendiri) |
| GET | `/scan/material-summary/export/excel` | Export Excel Material Summary synchronous, scope sama dengan halaman |
| GET | `/api/scan/recent` | Recent scan Today kategori operator, maksimum 50/page |
| GET | `/api/scan/history` | History server-side milik operator pada kategorinya |
| GET | `/api/scan/material-summary` | Summary kategori operator (`total_scan_count` dan `total_kg`); global untuk validator RM, data sendiri untuk scanner dan `scanner_fg`. `shape_code` menerima kode (`RF`) atau nama bentuk (`flat`/`round`/`hollow`) |
| POST | `/api/scan/preview` | Parse QR tanpa menyimpan (RM vs FG parser sesuai role) |
| POST | `/api/scan/check-duplicate` | Cek duplicate Active STO/Category/Plant/Location |
| POST | `/api/scan/store` | Simpan scan pada kategori operator |
| DELETE | `/api/scan/{id}` | Hard delete scan milik operator dalam kategori yang sama + audit |

Payload store scan:

```json
{
  "qr": "RF1H059-00960099B|LOT001|1",
  "plant_id": 1,
  "location_id": 2,
  "scan_source": "scanner_gun",
  "force_save": false
}
```

Duplicate tanpa `force_save=true` mengembalikan HTTP `409`:

```json
{
  "success": false,
  "duplicate": true,
  "message": "Barcode ... sudah pernah discan ... Tetap simpan?"
}
```

## 4. Location Scanner

| Method | Path | Fungsi |
|---|---|---|
| GET | `/api/locations?plant_id={id}` | List Location aktif pada Plant |
| POST | `/api/locations` | Buat Location; actor disimpan |
| DELETE | `/api/locations/{id}` | Hapus Location buatan sendiri yang belum digunakan |

Delete Location mengembalikan HTTP `422` dengan `{ success: false, message }` jika Location sudah digunakan oleh scan pada STO mana pun, Request Barcode, atau workflow Rack Confirmation yang memiliki status/history operasional. Data tersebut harus dinonaktifkan, bukan di-hard delete. Placeholder Rack Confirmation `pending` yang belum pernah diproses dibersihkan otomatis saat Location yang benar-benar belum digunakan dihapus.

Create payload:

```json
{
  "plant_id": 1,
  "name": "CT01"
}
```

Unique rule: `(plant_id, category, name)`. Operator otomatis membuat dan membaca Location pada `User::stoCategory()`.

## 5. Barcode Request

Area ini hanya role scanner.

| Method | Path | Fungsi |
|---|---|---|
| GET | `/scan/barcode-request` | Halaman Request QR/Barcode |
| GET | `/api/barcode-request` | DataTable request |
| GET | `/api/barcode-request/suggestions` | Saran dimensi material |
| POST | `/api/barcode-request` | Buat request `pending` |
| DELETE | `/api/barcode-request/{id}` | Batalkan request pending milik sendiri |

Payload create:

```json
{
  "material_code": "1H",
  "shape_code": "RF",
  "thickness": 59,
  "width": 96,
  "diameter": null,
  "length": 99,
  "lot_number": "LOT001",
  "plant_id": 1,
  "location_id": 2,
  "print_count": 50
}
```

Backend mewajibkan `lot_number` (HTTP `422` jika kosong) dan selalu menyimpan `qty=1`.

## 6. Generate Barcode

Akses: admin dan scanner validator melalui `generate-barcode-access`. Add Barcode tetap admin-only.

| Method | Path | Fungsi |
|---|---|---|
| GET | `/admin/generate-barcode` | Halaman Generate Barcode |
| GET | `/admin/api/generate-barcode` | DataTable request |
| GET | `/admin/api/generate-barcode/locations?plant_id={id}` | Seluruh Location aktif untuk Plant pada form Add Barcode |
| POST | `/admin/api/generate-barcode` | Add Barcode `pending`, admin-only |
| POST | `/admin/api/generate-barcode/{barcodeRequest}/validate` | Preview validasi & `preview_qr_data_uri` |
| POST | `/admin/api/generate-barcode/{barcodeRequest}/generate` | `pending -> approved` (opsional `print_count >= 1`, QR payload qty tetap `1`) |
| POST | `/admin/api/generate-barcode/{barcodeRequest}/reject` | Selalu `422`; action legacy dinonaktifkan |
| POST | `/admin/api/generate-barcode/batch-generate` | Generate beberapa request secara atomic |
| GET | `/admin/generate-barcode/{barcodeRequest}/label` | Single print/reprint PDF |
| POST | `/admin/generate-barcode/label-bulk` | Bulk PDF |

Semua PDF synchronous. Status `printed` dan ActivityLog disimpan setelah render PDF berhasil. QR payload selalu `{generated_barcode_material}|{lot_number}|1`.

## 7. Material Double

Akses: admin dan scanner validator melalui `material-double-access`. Modul hanya untuk Raw Material (`sto-category:raw_material`); `location_id` FG ditolak `422`.

| Method | Path | Fungsi |
|---|---|---|
| GET | `/admin/material-double` | Halaman duplicate group |
| GET | `/admin/api/material-double` | DataTable group duplicate |
| GET | `/admin/api/material-double/detail` | Detail row satu group |
| GET | `/admin/api/material-double/locations?plant_id={id}` | Semua Location aktif (`plant_id` opsional; jika kosong mengembalikan seluruh Location aktif beserta `plant_name`) |
| POST | `/admin/api/material-double/validate` | Tandai group Valid |
| POST | `/admin/api/material-double/scan` | Replacement scan pada Plant/Location group |
| DELETE | `/admin/api/material-double/delete-selected` | Partial hard delete atomic |
| GET | `/admin/api/material-double/export/excel` | Export XLSX synchronous |

Group payload canonical:

```json
{
  "barcode_material": "RF1H059-00960099B",
  "plant_id": 1,
  "location_id": 2,
  "ids": [10, 11]
}
```

`ids` hanya untuk delete. Delete harus menyisakan minimal satu row, membuat audit untuk setiap row, menghapus validasi lama, dan tidak membuat status Valid baru.

Replacement scan menambah `qr` dan `force_save`; response duplicate mengikuti HTTP `409` scanner.

## 8. Rack Confirmation

Akses halaman/data: admin dan seluruh scanner RM melalui `rack-confirmation-access`. Modul hanya untuk lokasi Raw Material; transisi pada `{location}` FG mengembalikan `404`.

| Method | Path | Akses action | Transition |
|---|---|---|---|
| GET | `/admin/rack-confirmation` | Semua | Halaman |
| GET | `/admin/api/rack-confirmation` | Semua | DataTable Active STO |
| POST | `/admin/api/rack-confirmation/{location}/finish` | Scanner/validator | `pending -> finished` |
| POST | `/admin/api/rack-confirmation/{location}/validate` | Validator | `finished -> validated` |
| POST | `/admin/api/rack-confirmation/{location}/confirm` | Admin | `validated -> confirmed` |
| POST | `/admin/api/rack-confirmation/{location}/cancel` | Admin | Non-pending -> `pending` |
| GET | `/admin/rack-confirmation/export` | Admin | CSV synchronous |

`cancel` membutuhkan `note` minimal 5 karakter. Seluruh transition menambah history dan ActivityLog.

## 9. History Delete Barcode

| Method | Path | Fungsi |
|---|---|---|
| GET | `/history/delete-barcode` | Halaman read-only |
| GET | `/api/history/delete-barcode` | DataTable server-side |
| GET | `/api/history/delete-barcode/{history}` | Detail snapshot |
| GET | `/history/delete-barcode/export/excel` | Export XLSX synchronous sesuai scope role/ownership |

Admin melihat seluruh history. Scanner/validator melihat row yang dihapus olehnya atau scan asli miliknya. Tidak ada endpoint create, edit, delete, restore, atau bulk mutation untuk history.

## 10. Admin

Endpoint admin-only utama (dashboard gabungan/berfilter + STO Result Raw Material + Master Data):

```text
GET    /admin/dashboard                        (?category=raw_material|finished_good, ?plant_id, ?date_from, ?date_to)
GET    /admin/api/dashboard/latest-scan        (?category=raw_material|finished_good, ?plant_id, ?date_from, ?date_to)
GET    /admin/scan-results
GET    /admin/api/scan-results
POST   /admin/api/scan-results
PUT    /admin/api/scan-results/{id}
DELETE /admin/api/scan-results/{id}
GET    /admin/material-summary
GET    /admin/api/material-summary
GET    /admin/material-summary/export/excel
GET    /admin/master-sto
GET    /admin/master-plant
GET    /admin/master-material
GET    /admin/master-keterangan
GET    /admin/master-location                 (terpadu; mendukung field & filter `category`: raw_material|finished_good)
GET    /admin/users                            (mendukung role `admin`, `scanner`, `scanner_fg`)
```

CRUD master mengikuti pola `GET page`, `GET /api/...` DataTable, lalu `POST`, `PUT`, dan `DELETE` untuk resource terkait. Pada `POST / PUT /admin/api/master-location`, field `category` bersifat opsional saat backward-compatible (`raw_material` default pada create; mempertahankan kategori lama pada update) dan ditolak (`422`) jika mengubah kategori lokasi yang sudah memiliki scan, request barcode, atau riwayat konfirmasi rak.

### 10.1 Admin Finished Good (`/admin/finished-good/*`)

Seluruh endpoint di bawah prefix `/admin/finished-good` memakai `role:admin` dan `sto-category:finished_good` (RM validator dan `scanner_fg` ditolak `403`). Kategori Finished Good tidak memiliki modul Generate Barcode, Material Double, maupun Konfirmasi Rak; URL lama `/admin/finished-good/material-double*` dan `/admin/finished-good/rack-confirmation*` mengembalikan `404`. Endpoint Material Double RM menolak lokasi FG (`422`) dan endpoint Konfirmasi Rak RM menolak lokasi FG (`404`).

| Method | Path | Fungsi |
|---|---|---|
| GET | `/admin/finished-good/scan-results` | Halaman All Scan Results (FG) |
| GET / POST / PUT / DELETE | `/admin/finished-good/api/scan-results[/{id}]` | DataTable & CRUD inline scan FG (`shape_code` `^[A-Z][FRH]$`, `user_id` role `scanner_fg`) |
| GET | `/admin/finished-good/delete-history` | Halaman History Delete Barcode (FG) — path `delete-history` unik untuk Tab ID |
| GET | `/admin/finished-good/api/delete-history[/{history}]` | DataTable & detail snapshot delete FG (`403` untuk ID RM) |
| GET | `/admin/finished-good/material-summary` | Halaman Material Summary (FG) |
| GET | `/admin/finished-good/api/material-summary` | DataTable Material Summary FG (`shape_code` menerima `flat`/`round`/`hollow`) |

## 11. Export Runtime

Endpoint export aktif tidak membuat queue job:

```text
GET /admin/export/scan-results/excel
GET /admin/export/scan-results/pdf
GET /admin/material-summary/export/excel
GET /scan/material-summary/export/excel
GET /admin/api/material-double/export/excel
GET /admin/rack-confirmation/export
GET /history/delete-barcode/export/excel
GET /admin/finished-good/export/scan-results/excel
GET /admin/finished-good/export/scan-results/pdf
GET /admin/finished-good/delete-history/export/excel
GET /admin/finished-good/material-summary/export/excel
```

Response file dibuat synchronous dan request browser menunggu sampai selesai. Project belum menjalankan queue worker atau polling status export.
