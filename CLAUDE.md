# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) and AI coding agents when working with code in this repository.

@AGENTS.md

## Maintenance rule

[AGENTS.md](AGENTS.md), imported above, is the primary source of project rules and business invariants and wins on any conflict. The quick reference below is a pointer summary for fast orientation: no duplicate specs, links instead of copies. When a project rule changes, edit `AGENTS.md` first, then align any matching line here. Code, migrations, and tests beat documentation; report discrepancies rather than copying them forward.

## Quick reference

### Stack & commands
- PHP 8.2+, Laravel 12, MySQL (Laragon). Blade + Tailwind CSS 4 + Vite 8, server-side DataTables (`yajra/laravel-datatables-oracle`, `datatables.net`), SweetAlert2, Chart.js, `html5-qrcode`, DomPDF (`barryvdh/laravel-dompdf`), QR code (`endroid/qr-code`), Excel (`maatwebsite/excel`).
- Install: `composer install` and `npm.cmd install`. Do not run `composer setup` on an existing DB (it executes `migrate --force`).
- Build frontend & vendor assets: `npm.cmd run build` (runs `node scripts/publish-vendor-assets.js` to copy self-hosted libraries into `public/vendor/`, then `vite build`). Never add runtime CDN links.
- Test: `php artisan test` or `composer test` (MySQL `adasi_sto_testing` in `phpunit.xml`, `RefreshDatabase`), `php artisan test --filter=Name`.
- Lint & verify (per `AGENTS.md`): `vendor/bin/pint --test`, `php artisan route:list --except-vendor`, `php artisan view:cache`, `php artisan optimize:clear`, `git diff --check`.

### Architecture map
- `routes/web.php`: active HTTP routes and middleware (`role:admin`, `role:scanner`, `role:scanner,scanner_fg`, `sto-category`, `material-double-access`, `generate-barcode-access`, `rack-confirmation-access`).
- `app/Http/Controllers/`: thin controllers (`Admin/`, `Auth/`, and operational controllers); transaction & lifecycle logic lives in `app/Services/`.
- `app/Http/Middleware/`: `RoleMiddleware`, `SetStoCategoryMiddleware`, `GenerateBarcodeAccessMiddleware`, `MaterialDoubleAccessMiddleware`, `RackConfirmationAccessMiddleware`.
- `app/Support/`: `StoCategory` (`raw_material` | `finished_good`).
- `app/Services/`: `ActiveStoService`, `ActivityLogService`, `BarcodeDeleteHistoryService`, `BarcodeGeneratorService`, `BarcodeParserService`, `BarcodeRequestService`, `ExportService`, `LocationService`, `MaterialDoubleQueryService`, `OverviewService`, `QrGeneratorService`, `RackConfirmationService`, `ScanService`, `ShapeFormatter`.
- `app/Policies/`: `ScanResultPolicy`.
- `resources/views/components/layouts/app.blade.php`: active application shell and sidebar (`resources/views/layouts/app.blade.php` is legacy).

### Critical invariants (see `AGENTS.md`)
- Roles are `admin`, `scanner` (RM), and `scanner_fg` (`Operator FG`); validator is `scanner` with `is_validator=true` (admin always has validator capability; `scanner_fg` always locks `is_validator=false`).
- Operational category discriminator: `StoCategory::RAW_MATERIAL` (`raw_material`) and `StoCategory::FINISHED_GOOD` (`finished_good`) isolate locations, scans, duplicates, summaries, delete histories, and rack confirmations.
- Active STO: only one `sto_codes` record is active; `ScanResult` uses an `active_sto` global scope.
- QR payload format: `{barcode_material}|{lot_number}|{qty}`; RM requires leading `R` (`RF`/`RR`/`RH`) and exactly 3 parts, while FG allows any leading `A-Z` followed by `F`/`R`/`H` (`[A-Z][FRH]`) and 1-3 parts (missing lot reads `-`, missing qty reads `1`; the second part is always the lot); generated barcodes (RM only) always use payload qty `1` (`print_count` is label count); scanned qty `0` is read as `1` (RM & FG).
- Operator FG (`scanner_fg`) has 5 menus including its own `Material Summary` (own FG scans only); Barcode Request stays RM-only.
- Admin `Finished Good` provides 3 modules (`All Scan Results`, `History Delete Barcode` at `/admin/finished-good/delete-history`, `Material Summary`); `Generate Barcode`, `Material Double`, and `Konfirmasi Rak` are Raw Material-only. Rack KPIs count RM locations only and are hidden for FG; legacy FG rack/Material Double rows stay in the DB untouched.
- Duplicate scans require explicit `force_save=true`; never merge rows or auto-increment qty.
- All hard deletes must go through `ScanService` inside a single DB transaction writing `barcode_delete_histories`, `scan_result_logs`, and strict `activity_logs` (`recordOrFail()`).
- Exports (Scan Results, Material Summary, Material Double, Rack Confirmation, History Delete Barcode) run synchronously in HTTP requests (`QUEUE_CONNECTION=sync`); do not claim queued/worker completion in UI or routes.

### Where docs live
- [AGENTS.md](AGENTS.md): engineering rules & business invariants.
- [DATABASE.md](DATABASE.md): schema, relations, indexes, and data lifecycle.
- [API_SPECIFICATION.md](API_SPECIFICATION.md): active HTTP endpoint contracts.
- [AUTHORIZATION_MATRIX.md](AUTHORIZATION_MATRIX.md): role and capability matrix.
- [DESIGN.md](DESIGN.md): canonical UI/UX rules (full page and `html.is-iframe`, self-hosted assets, SweetAlert2 destructive actions).

### Gotchas
- Tests run against MySQL `adasi_sto_testing` (`phpunit.xml`).
- Keep `QUEUE_CONNECTION=sync` unless queue worker infrastructure is explicitly deployed (`AGENTS.md` §7).
- `/.agents/`, `/.claude/`, and `/graphify-out/` are gitignored.

## graphify

If `graphify-out/graph.json` exists in the repository:

- Run `graphify query "<question>"` before raw grep/file reads for codebase questions, and use `graphify path "<A>" "<B>"` or `graphify explain "<concept>"` for scoped context.
- After modifying code, run `graphify update .` to keep the graph current.
