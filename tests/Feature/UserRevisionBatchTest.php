<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\BarcodeRequest;
use App\Models\Location;
use App\Models\MasterKeterangan;
use App\Models\MasterMaterial;
use App\Models\MaterialDoubleValidation;
use App\Models\Plant;
use App\Models\RackConfirmation;
use App\Models\ScanResult;
use App\Models\StoCode;
use App\Models\User;
use App\Services\ActiveStoService;
use App\Services\MaterialWeightService;
use Database\Seeders\MasterMaterialSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class UserRevisionBatchTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $scanner;

    private User $otherScanner;

    private User $validator;

    private Plant $plant;

    private Location $location;

    private MasterMaterial $material;

    private StoCode $stoCode;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create(['name' => 'Admin STO']);
        $this->scanner = User::factory()->scanner()->create(['name' => 'Scanner 1']);
        $this->otherScanner = User::factory()->scanner()->create(['name' => 'Scanner 2']);
        $this->validator = User::factory()->validator()->create(['name' => 'Validator 1']);
        $this->stoCode = StoCode::create(['code' => 'STO2610', 'is_active' => true]);
        $this->plant = Plant::create(['name' => 'Cikarang', 'is_active' => true]);
        $this->location = Location::create([
            'plant_id' => $this->plant->id,
            'name' => 'CT01',
            'is_active' => true,
            'created_by_user_id' => $this->scanner->id,
        ]);
        $this->material = MasterMaterial::create([
            'material_code' => '1H',
            'material_name' => 'SKD11',
            'is_active' => true,
        ]);
        MasterMaterial::create([
            'material_code' => '2P',
            'material_name' => 'SKD61',
            'is_active' => true,
        ]);
        MasterKeterangan::create(['name' => 'OK', 'is_active' => true]);
    }

    public function test_shape_name_is_lowercase_for_new_and_legacy_reads_and_exports(): void
    {
        $legacyFlat = $this->createScan($this->scanner, ['shape_name' => 'FLAT']);
        $this->createScan($this->scanner, ['shape_name' => 'Flat']);
        $legacyRound = $this->createScan($this->scanner, [
            'barcode_raw' => 'RR2P051-00000835B|LOT-R1|1',
            'barcode_material' => 'RR2P051-00000835B',
            'material_code' => '2P',
            'material_name' => 'SKD61',
            'shape_code' => 'RR',
            'shape_name' => 'ROUND',
            'thickness' => null,
            'width' => null,
            'diameter' => 51,
            'length' => 835,
        ]);

        $this->actingAs($this->admin)
            ->postJson('/admin/api/scan-results', [
                'user_id' => $this->scanner->id,
                'plant_id' => $this->plant->id,
                'location_name' => 'CT01',
                'barcode_raw' => 'RH1H020-00100030B|LOT-H1|1',
                'barcode_material' => 'RH1H020-00100030B',
                'lot_number' => 'LOT-H1',
                'qty' => 1,
                'material_code' => '1H',
                'material_name' => 'SKD11',
                'shape_code' => 'RH',
                'shape_name' => 'HOLLOW',
                'thickness' => null,
                'width' => null,
                'diameter' => null,
                'd_outer' => 20,
                'd_inner' => 10,
                'length' => 30,
                'keterangan' => 'OK',
                'scan_source' => 'admin',
                'created_at' => '2026-11-16T08:00:00',
            ])
            ->assertCreated()
            ->assertJsonPath('data.shape_name', 'Hollow');

        $this->assertDatabaseHas('scan_results', [
            'barcode_material' => 'RH1H020-00100030B',
            'shape_name' => 'Hollow',
            'd_outer' => 20,
            'd_inner' => 10,
        ]);

        $this->actingAs($this->admin)
            ->getJson('/admin/api/scan-results?draw=1&start=0&length=25')
            ->assertOk()
            ->assertJsonFragment(['id' => $legacyFlat->id, 'shape_name' => 'Flat'])
            ->assertJsonFragment(['id' => $legacyRound->id, 'shape_name' => 'Round']);

        $this->actingAs($this->admin)
            ->getJson('/admin/api/material-double?draw=1&start=0&length=25')
            ->assertOk()
            ->assertJsonPath('data.0.shape_name', 'Flat');

        $legacyReq = BarcodeRequest::create([
            'user_id' => $this->scanner->id,
            'sto_code_id' => $this->stoCode->id,
            'plant_id' => $this->plant->id,
            'location_id' => $this->location->id,
            'material_code' => '1H',
            'material_name' => 'SKD11',
            'shape_code' => 'RF',
            'shape_name' => 'FLAT',
            'thickness' => 10,
            'width' => 20,
            'length' => 30,
            'lot_number' => 'LOT-REQ-1',
            'qty' => 1,
            'print_count' => 1,
            'status' => BarcodeRequest::STATUS_PENDING,
        ]);

        $this->actingAs($this->admin)
            ->getJson('/admin/api/generate-barcode?draw=1&start=0&length=25')
            ->assertOk()
            ->assertJsonPath('data.0.shape_name', 'Flat');

        $this->actingAs($this->scanner)
            ->getJson('/api/barcode-request?draw=1&start=0&length=25')
            ->assertOk()
            ->assertJsonPath('data.0.shape_name', 'Flat');

        $this->actingAs($this->admin)
            ->postJson(route('admin.api.generate-barcode.validate', $legacyReq))
            ->assertOk()
            ->assertJsonPath('request_data.shape_name', 'Flat');
    }

    public function test_material_double_location_filter_is_clickable_when_plant_is_all_and_returns_over_500_locations(): void
    {
        config(['sto.admin_filter_options_limit' => 5]);

        $secondPlant = Plant::create(['name' => 'Karawang', 'is_active' => true]);
        for ($i = 1; $i <= 8; $i++) {
            Location::create([
                'plant_id' => $this->plant->id,
                'name' => sprintf('CKR-%03d', $i),
                'is_active' => true,
            ]);
        }
        Location::create([
            'plant_id' => $secondPlant->id,
            'name' => 'KRW-001',
            'is_active' => true,
        ]);
        Location::create([
            'plant_id' => $secondPlant->id,
            'name' => 'KRW-INACTIVE',
            'is_active' => false,
        ]);

        $page = $this->actingAs($this->admin)->get(route('admin.material-double'));
        $page->assertOk()
            ->assertSee('CKR-008')
            ->assertSee('KRW-001')
            ->assertDontSee('KRW-INACTIVE');

        // Trigger button must NOT be initially disabled
        $this->assertDoesNotMatchRegularExpression(
            '/<button[^>]*id="filterLocationTrigger"[^>]*\bdisabled\b/i',
            $page->getContent()
        );

        $allLocationsResponse = $this->actingAs($this->admin)
            ->getJson(route('admin.api.material-double.locations'));

        $allLocationsResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(10, 'data') // 1 CT01 + 8 CKR + 1 KRW
            ->assertJsonFragment(['name' => 'CT01', 'plant_name' => 'Cikarang'])
            ->assertJsonFragment(['name' => 'KRW-001', 'plant_name' => 'Karawang'])
            ->assertJsonMissing(['name' => 'KRW-INACTIVE']);

        $plantFilteredResponse = $this->actingAs($this->admin)
            ->getJson(route('admin.api.material-double.locations', ['plant_id' => $secondPlant->id]));

        $plantFilteredResponse->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonFragment(['name' => 'KRW-001']);
    }

    public function test_delete_history_modal_does_not_render_raw_json_snapshot_and_exports_excel_with_scope(): void
    {
        $ownScan = $this->createScan($this->scanner, ['barcode_material' => 'RF1H010-00200031B']);
        $otherScan = $this->createScan($this->otherScanner, [
            'barcode_raw' => 'RF1H010-00200032B|LOT-OTHER|1',
            'barcode_material' => 'RF1H010-00200032B',
            'shape_name' => 'FLAT',
        ]);

        $this->actingAs($this->scanner)->deleteJson('/api/scan/'.$ownScan->id)->assertOk();
        $this->actingAs($this->admin)->deleteJson('/admin/api/scan-results/'.$otherScan->id)->assertOk();

        $page = $this->actingAs($this->admin)->get(route('history.delete-barcode'));
        $page->assertOk()
            ->assertDontSee('id="deleteHistorySnapshot"', false)
            ->assertSee('Scan Source')
            ->assertSee('exportDeleteHistoryExcel', false);

        // Scanner only exports own/actor-matching delete history rows
        $scannerExport = $this->actingAs($this->scanner)->get(route('history.delete-barcode.export.excel'));
        $scannerExport->assertOk()->assertDownload();
        $scannerSheet = IOFactory::load($scannerExport->getFile()->getPathname())->getActiveSheet();
        $this->assertSame(2, $scannerSheet->getHighestRow());
        $this->assertSame($ownScan->barcode_material, $scannerSheet->getCell('B2')->getValue());

        // Admin exports all matching rows with lowercase shape
        $adminExport = $this->actingAs($this->admin)->get(route('history.delete-barcode.export.excel'));
        $adminExport->assertOk()->assertDownload();
        $adminSheet = IOFactory::load($adminExport->getFile()->getPathname())->getActiveSheet();
        $this->assertSame(3, $adminSheet->getHighestRow());
        $this->assertSame('Flat', $adminSheet->getCell('F2')->getValue());
        $this->assertSame('Flat', $adminSheet->getCell('F3')->getValue());
    }

    public function test_material_double_detail_for_valid_group_allows_partial_delete_in_ui_and_backend(): void
    {
        $first = $this->createScan($this->scanner, ['lot_number' => 'LOT-V1']);
        $second = $this->createScan($this->scanner, ['lot_number' => 'LOT-V2']);
        $third = $this->createScan($this->scanner, ['lot_number' => 'LOT-V3']);

        MaterialDoubleValidation::create([
            'sto_code_id' => $this->stoCode->id,
            'barcode_material' => $first->barcode_material,
            'plant_id' => $this->plant->id,
            'location_id' => $this->location->id,
            'validated_by' => $this->validator->id,
            'validated_at' => now(),
        ]);

        $page = $this->actingAs($this->validator)->get(route('admin.material-double'));
        $page->assertOk()
            ->assertDontSee('openDuplicateDetail(this, true)', false);

        $groupPayload = [
            'barcode_material' => $first->barcode_material,
            'plant_id' => $this->plant->id,
            'location_id' => $this->location->id,
            'ids' => [$first->id],
        ];

        $this->actingAs($this->validator)
            ->deleteJson('/admin/api/material-double/delete-selected', $groupPayload)
            ->assertOk()
            ->assertJsonPath('deleted_count', 1);

        $this->assertDatabaseMissing('scan_results', ['id' => $first->id]);
        $this->assertDatabaseHas('scan_results', ['id' => $second->id]);
        $this->assertDatabaseHas('scan_results', ['id' => $third->id]);
        $this->assertDatabaseMissing('material_double_validations', [
            'sto_code_id' => $this->stoCode->id,
            'barcode_material' => $first->barcode_material,
        ]);
    }

    public function test_admin_dashboard_rack_kpi_counts_active_sto_validated_and_confirmed_and_invalidates_cache(): void
    {
        $secondPlant = Plant::create(['name' => 'Deltamas', 'is_active' => true]);

        // Legacy is_confirmed=true location without active STO rack confirmation must NOT count
        $locLegacyConfirmed = Location::create([
            'plant_id' => $this->plant->id,
            'name' => 'CT02',
            'is_active' => true,
            'is_confirmed' => true,
        ]);
        // Location confirmed on inactive previous STO must NOT count
        $locOldSto = Location::create([
            'plant_id' => $secondPlant->id,
            'name' => 'DM01',
            'is_active' => true,
        ]);
        $locValidated = Location::create([
            'plant_id' => $secondPlant->id,
            'name' => 'DM02',
            'is_active' => true,
        ]);

        $oldSto = StoCode::create(['code' => 'STO2609', 'is_active' => false]);
        RackConfirmation::create([
            'sto_code_id' => $oldSto->id,
            'location_id' => $locOldSto->id,
            'status' => RackConfirmation::STATUS_CONFIRMED,
        ]);
        RackConfirmation::create([
            'sto_code_id' => $this->stoCode->id,
            'location_id' => $this->location->id, // Cikarang CT01 -> finished
            'status' => RackConfirmation::STATUS_FINISHED,
        ]);
        RackConfirmation::create([
            'sto_code_id' => $this->stoCode->id,
            'location_id' => $locValidated->id, // Deltamas DM02 -> validated
            'status' => RackConfirmation::STATUS_VALIDATED,
        ]);

        // Create two scans in Active STO to verify Total Scan (Kg) on both Admin & Scanner dashboards
        $this->createScan($this->scanner, ['qty' => 2]); // 0.0471 * 2 = 0.0942 kg
        $this->createScan($this->otherScanner, ['qty' => 1, 'lot_number' => 'LOT-002']); // 0.0471 kg

        // Initially: Total 4, Validated 1 (DM02), Confirmed 0
        $dashboard = $this->actingAs($this->admin)->get(route('admin.dashboard'));
        $dashboard->assertOk()
            ->assertViewHas('total_locations', 4)
            ->assertViewHas('validated_locations', 1)
            ->assertViewHas('confirmed_locations', 0)
            ->assertViewHas('totalScanKg', 0.1413)
            ->assertSee('Total Scan (Kg)')
            ->assertSee('Lokasi Tervalidasi')
            ->assertSee('Lokasi Terkonfirmasi');

        // Validator validates Cikarang CT01 -> dashboard cache invalidates: Validated=2, Confirmed=0
        $this->actingAs($this->validator)
            ->postJson(route('admin.api.rack-confirmation.validate', $this->location), ['note' => 'Rack valid'])
            ->assertOk();

        $dashboardAfterValidate = $this->actingAs($this->admin)->get(route('admin.dashboard'));
        $dashboardAfterValidate->assertOk()
            ->assertViewHas('validated_locations', 2)
            ->assertViewHas('confirmed_locations', 0);

        // Admin confirms Cikarang CT01 -> now 1 validated (DM02) and 1 confirmed (CT01)
        $this->actingAs($this->admin)
            ->postJson(route('admin.api.rack-confirmation.confirm', $this->location), ['note' => 'Rack confirmed'])
            ->assertOk();

        $dashboardAfterConfirm = $this->actingAs($this->admin)->get(route('admin.dashboard'));
        $dashboardAfterConfirm->assertOk()
            ->assertViewHas('validated_locations', 1)
            ->assertViewHas('confirmed_locations', 1);

        // Regular scanner and validator BOTH see global Active STO rack counts + scoped/global Total Scan Kg on /scan/overview
        $this->actingAs($this->scanner)
            ->get(route('scan.overview'))
            ->assertOk()
            ->assertSee('Total Scan (Kg)')
            ->assertSee('Lokasi Tervalidasi')
            ->assertSee('Lokasi Terkonfirmasi');

        $this->actingAs($this->scanner)
            ->getJson(route('api.scan.overview'))
            ->assertOk()
            ->assertJsonPath('data.scan_overview.total_kg', 0.0942)
            ->assertJsonPath('data.scan_overview.locations_total', 4)
            ->assertJsonPath('data.scan_overview.locations_validated', 1)
            ->assertJsonPath('data.scan_overview.locations_confirmed', 1);

        $this->actingAs($this->validator)
            ->getJson(route('api.scan.overview'))
            ->assertOk()
            ->assertJsonPath('data.scan_overview.total_kg', 0)
            ->assertJsonPath('data.scan_overview.locations_validated', 1)
            ->assertJsonPath('data.scan_overview.locations_confirmed', 1);

        // Switching active STO resets KPI to 0/4 even if old STO had confirmations
        $newSto = StoCode::create(['code' => 'STO2611', 'is_active' => false]);
        app(ActiveStoService::class)->activate($newSto, $this->admin);

        $dashboardNewSto = $this->actingAs($this->admin)->get(route('admin.dashboard'));
        $dashboardNewSto->assertOk()
            ->assertViewHas('validated_locations', 0)
            ->assertViewHas('confirmed_locations', 0)
            ->assertViewHas('totalScanKg', 0.0);
    }

    public function test_barcode_request_and_add_barcode_require_lot_number_without_dash_fallback(): void
    {
        $scannerPage = $this->actingAs($this->scanner)->get(route('scan.barcode-request'));
        $scannerPage->assertOk()
            ->assertSee('novalidate', false)
            ->assertSee('lot_number-error', false);

        $scannerSubmit = $this->actingAs($this->scanner)->postJson(route('api.barcode-request.store'), [
            'material_code' => $this->material->material_code,
            'shape_code' => 'RF',
            'thickness' => 10,
            'width' => 20,
            'length' => 100,
            'lot_number' => '   ',
            'plant_id' => $this->plant->id,
            'location_id' => $this->location->id,
            'print_count' => 1,
        ]);
        $scannerSubmit->assertStatus(422)
            ->assertJsonValidationErrors(['lot_number']);

        $adminSubmit = $this->actingAs($this->admin)->postJson('/admin/api/generate-barcode', [
            'material_code' => $this->material->material_code,
            'shape_code' => 'RF',
            'thickness' => 10,
            'width' => 20,
            'length' => 100,
            'lot_number' => '',
            'plant_id' => $this->plant->id,
            'location_id' => $this->location->id,
            'print_count' => 1,
        ]);
        $adminSubmit->assertStatus(422)
            ->assertJsonValidationErrors(['lot_number']);

        $this->assertDatabaseCount('barcode_requests', 0);
    }

    public function test_generate_barcode_supports_editable_print_count_and_qr_preview_with_qty_one(): void
    {
        $req = BarcodeRequest::create([
            'user_id' => $this->scanner->id,
            'sto_code_id' => $this->stoCode->id,
            'plant_id' => $this->plant->id,
            'location_id' => $this->location->id,
            'material_code' => '1H',
            'material_name' => 'SKD11',
            'shape_code' => 'RF',
            'shape_name' => 'FLAT',
            'thickness' => 10,
            'width' => 20,
            'length' => 30,
            'lot_number' => 'LOT-GEN-1',
            'qty' => 1,
            'print_count' => 1,
            'status' => BarcodeRequest::STATUS_PENDING,
        ]);

        $validateRes = $this->actingAs($this->validator)
            ->postJson(route('admin.api.generate-barcode.validate', $req));
        $validateRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('full_barcode', 'RF1H010-00200030B|LOT-GEN-1|1')
            ->assertJsonPath('request_data.shape_name', 'Flat');
        $this->assertStringStartsWith('data:image/', (string) $validateRes->json('preview_qr_data_uri'));

        $this->actingAs($this->validator)
            ->postJson(route('admin.api.generate-barcode.generate', $req), ['print_count' => 0])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['print_count']);

        $genRes = $this->actingAs($this->validator)
            ->postJson(route('admin.api.generate-barcode.generate', $req), [
                'print_count' => 7,
                'qty' => 99,
            ]);
        $genRes->assertCreated()
            ->assertJsonPath('print_count', 7)
            ->assertJsonPath('full_barcode', 'RF1H010-00200030B|LOT-GEN-1|1');
        $this->assertStringStartsWith('data:image/', (string) $genRes->json('preview_qr_data_uri'));

        $req->refresh();
        $this->assertSame(1, $req->qty);
        $this->assertSame(7, $req->print_count);
        $this->assertSame(BarcodeRequest::STATUS_APPROVED, $req->status);

        $log = ActivityLog::where('action', 'barcode_request.generated')->latest('id')->firstOrFail();
        $this->assertSame(1, $log->old_values['print_count']);
        $this->assertSame(7, $log->new_values['print_count']);
    }

    public function test_material_summary_returns_total_scan_count_and_exports_excel_with_role_scopes(): void
    {
        $this->createScan($this->scanner, ['qty' => 2]);
        $this->createScan($this->scanner, ['qty' => 3]);
        $this->createScan($this->otherScanner, [
            'barcode_raw' => 'RR2P051-00000835B|LOT-S2|5',
            'barcode_material' => 'RR2P051-00000835B',
            'material_code' => '2P',
            'material_name' => 'SKD61',
            'shape_code' => 'RR',
            'shape_name' => 'ROUND',
            'thickness' => null,
            'width' => null,
            'diameter' => 51,
            'length' => 835,
            'qty' => 5,
        ]);

        // Pagination length=1 must still return total_scan_count (3) & total_kg (67.204) across ALL filtered groups
        $adminJson = $this->actingAs($this->admin)
            ->getJson('/admin/api/material-summary?draw=1&start=0&length=1');
        $adminJson->assertOk()
            ->assertJsonPath('recordsFiltered', 2)
            ->assertJsonPath('total_scan_count', 3)
            ->assertJsonPath('total_kg', 67.204)
            ->assertJsonCount(1, 'data');

        // Scanner only counts own scans (2 scans, 0.2355 kg)
        $scannerJson = $this->actingAs($this->scanner)
            ->getJson('/api/scan/material-summary?draw=1&start=0&length=25');
        $scannerJson->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('total_scan_count', 2)
            ->assertJsonPath('total_kg', 0.2355);

        // Validator counts global scans (3 scans, 67.204 kg)
        $validatorJson = $this->actingAs($this->validator)
            ->getJson('/api/scan/material-summary?draw=1&start=0&length=25');
        $validatorJson->assertOk()
            ->assertJsonPath('recordsFiltered', 2)
            ->assertJsonPath('total_scan_count', 3)
            ->assertJsonPath('total_kg', 67.204);

        // Cross-role export forbidden
        $this->actingAs($this->scanner)->get('/admin/material-summary/export/excel')->assertForbidden();
        $this->actingAs($this->admin)->get('/scan/material-summary/export/excel')->assertForbidden();

        // Admin excel export includes all rows + Total Scan + Total Kg summary row
        $adminExport = $this->actingAs($this->admin)->get(route('admin.export.material-summary.excel'));
        $adminExport->assertOk()->assertDownload();
        $adminSheet = IOFactory::load($adminExport->getFile()->getPathname())->getActiveSheet();
        // Header (1) + 2 rows + Total Scan row (4)
        $this->assertSame(4, $adminSheet->getHighestRow());
        $this->assertSame('Total Kg', $adminSheet->getCell('K1')->getValue());
        $this->assertSame('Total Scan', $adminSheet->getCell('B4')->getValue());
        $this->assertSame(3, (int) $adminSheet->getCell('J4')->getValue());
        $this->assertEqualsWithDelta(67.204, (float) $adminSheet->getCell('K4')->getValue(), 0.0001);

        // Regular scanner excel export only includes own rows + own Total Scan (2) + Total Kg (0.2355)
        $scannerExport = $this->actingAs($this->scanner)->get(route('scan.material-summary.export.excel'));
        $scannerExport->assertOk()->assertDownload();
        $scannerSheet = IOFactory::load($scannerExport->getFile()->getPathname())->getActiveSheet();
        $this->assertSame(3, $scannerSheet->getHighestRow());
        $this->assertSame('Total Scan', $scannerSheet->getCell('B3')->getValue());
        $this->assertSame(2, (int) $scannerSheet->getCell('J3')->getValue());
        $this->assertEqualsWithDelta(0.2355, (float) $scannerSheet->getCell('K3')->getValue(), 0.0001);
    }

    public function test_views_use_self_hosted_source_sans_pro_and_clearable_filters(): void
    {
        $this->assertFileExists(public_path('vendor/source-sans-pro/source-sans-pro.css'));
        $this->assertFileExists(public_path('vendor/source-sans-pro/WOFF2/TTF/SourceSansPro-Regular.ttf.woff2'));
        $this->assertFileExists(public_path('vendor/source-sans-pro/WOFF2/TTF/SourceSansPro-Semibold.ttf.woff2'));
        $this->assertFileExists(public_path('vendor/source-sans-pro/WOFF2/TTF/SourceSansPro-Bold.ttf.woff2'));
        $this->assertFileExists(public_path('vendor/source-sans-pro/WOFF2/TTF/SourceSansPro-Black.ttf.woff2'));
        $this->assertDirectoryDoesNotExist(public_path('vendor/@fontsource'));

        $login = $this->get(route('login'));
        $login->assertOk()
            ->assertSee('vendor/source-sans-pro/source-sans-pro.css', false)
            ->assertDontSee('vendor/@fontsource', false);

        foreach ([
            route('admin.dashboard'),
            route('admin.scan-results'),
            route('admin.material-summary'),
            route('admin.material-double'),
            route('admin.generate-barcode'),
            route('admin.rack-confirmation'),
            route('history.delete-barcode'),
        ] as $url) {
            $res = $this->actingAs($this->admin)->get($url);
            $res->assertOk()
                ->assertSee('vendor/source-sans-pro/source-sans-pro.css', false)
                ->assertSee('StoClearableFilters', false)
                ->assertDontSee('vendor/@fontsource', false);
        }

        $this->actingAs($this->scanner)->get(route('scan.history'))
            ->assertOk()
            ->assertSee('vendor/source-sans-pro/source-sans-pro.css', false)
            ->assertSee('StoClearableFilters', false)
            ->assertDontSee('vendor/@fontsource', false);
    }

    public function test_master_material_density_profile_affects_flat_weight_calculation_and_scanner_stores_kg(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/admin/api/master-material', [
                'material_code' => '6B',
                'material_name' => 'ALUMINIUM A5052',
                'density_profile' => 'aluminium',
                'is_active' => true,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('master_materials', [
            'material_code' => '6B',
            'density_profile' => 'aluminium',
        ]);

        $this->actingAs($this->scanner)
            ->postJson(route('api.scan.store'), [
                'qr' => 'RF6B010-00200030B|LOT-ALU|2',
                'plant_id' => $this->plant->id,
                'location_id' => $this->location->id,
                'scan_source' => 'scanner_gun',
            ])
            ->assertOk()
            ->assertJsonPath('data.unit_kg', 0.0164)
            ->assertJsonPath('data.total_kg', 0.0328);

        $this->assertDatabaseHas('scan_results', [
            'barcode_material' => 'RF6B010-00200030B',
            'unit_kg' => 0.0164,
            'total_kg' => 0.0328,
        ]);
    }

    public function test_master_material_density_profile_stores_excel_keterangan_without_breaking_aluminium_weight(): void
    {
        $this->seed(MasterMaterialSeeder::class);

        $this->assertSame(75, MasterMaterial::count());
        $this->assertDatabaseHas('master_materials', ['material_code' => '1H', 'density_profile' => 'Alloy Steel']);
        $this->assertDatabaseHas('master_materials', ['material_code' => '3A', 'density_profile' => 'High Speed Tool Steel']);
        $this->assertDatabaseHas('master_materials', ['material_code' => '2M', 'density_profile' => 'Tool Steel']);
        $this->assertDatabaseHas('master_materials', ['material_code' => '5B', 'density_profile' => 'Carbon Steel']);
        $this->assertDatabaseHas('master_materials', ['material_code' => '5M', 'density_profile' => 'Honed Tube Steel']);
        $this->assertDatabaseHas('master_materials', ['material_code' => '6B', 'density_profile' => 'Other']);
        $this->assertDatabaseHas('master_materials', ['material_code' => '1G', 'density_profile' => 'Other']);
        $this->assertDatabaseMissing('master_materials', ['material_name' => 'SK5']);

        // DataTable returns stored Excel Keterangan directly (not collapsed back to 'steel')
        $this->actingAs($this->admin)
            ->getJson('/admin/api/master-material?draw=1&start=0&length=100')
            ->assertOk()
            ->assertJsonFragment(['material_code' => '1H', 'density_profile' => 'Alloy Steel'])
            ->assertJsonFragment(['material_code' => '5M', 'density_profile' => 'Honed Tube Steel'])
            ->assertJsonFragment(['material_code' => '6B', 'density_profile' => 'Other']);

        // Even with density_profile='Other', 6B Aluminium 1100 still uses aluminium factor 0.00273 on flat
        $this->actingAs($this->scanner)
            ->postJson(route('api.scan.store'), [
                'qr' => 'RF6B010-00200030B|LOT-ALU-OTHER|2',
                'plant_id' => $this->plant->id,
                'location_id' => $this->location->id,
                'scan_source' => 'scanner_gun',
            ])
            ->assertOk()
            ->assertJsonPath('data.unit_kg', 0.0164)
            ->assertJsonPath('data.total_kg', 0.0328);

        // Admin can also save Excel categories via Master Material API and rejects invalid ones
        $this->actingAs($this->admin)
            ->postJson('/admin/api/master-material', [
                'material_code' => '9Z',
                'material_name' => 'TEST TOOL STEEL',
                'density_profile' => 'High Speed Tool Steel',
                'is_active' => true,
            ])
            ->assertOk();

        $this->actingAs($this->admin)
            ->postJson('/admin/api/master-material', [
                'material_code' => '9Y',
                'material_name' => 'INVALID CAT',
                'density_profile' => 'UnknownCategory',
                'is_active' => true,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['density_profile']);
    }

    public function test_hollow_rh_d_inner_must_be_less_than_d_outer_across_request_scan_and_admin_upsert(): void
    {
        // Barcode request rejects d_inner >= d_outer
        $this->actingAs($this->scanner)
            ->postJson(route('api.barcode-request.store'), [
                'material_code' => '1H',
                'shape_code' => 'RH',
                'd_outer' => 20,
                'd_inner' => 20,
                'length' => 30,
                'lot_number' => 'LOT-RH-BAD',
                'plant_id' => $this->plant->id,
                'location_id' => $this->location->id,
                'print_count' => 1,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['d_inner']);

        // Valid RH request succeeds and renders OD x ID x Length
        $this->actingAs($this->scanner)
            ->postJson(route('api.barcode-request.store'), [
                'material_code' => '1H',
                'shape_code' => 'RH',
                'd_outer' => 20,
                'd_inner' => 10,
                'length' => 30,
                'lot_number' => 'LOT-RH-OK',
                'plant_id' => $this->plant->id,
                'location_id' => $this->location->id,
                'print_count' => 1,
            ])
            ->assertCreated();

        $this->assertDatabaseHas('barcode_requests', [
            'lot_number' => 'LOT-RH-OK',
            'shape_code' => 'RH',
            'd_outer' => 20,
            'd_inner' => 10,
        ]);

        // Scanner rejects RH QR where d_inner >= d_outer
        $this->actingAs($this->scanner)
            ->postJson(route('api.scan.store'), [
                'qr' => 'RH1H020-00250030B|LOT-BAD|1',
                'plant_id' => $this->plant->id,
                'location_id' => $this->location->id,
                'scan_source' => 'scanner_gun',
            ])
            ->assertUnprocessable();

        // Admin inline upsert rejects RH where d_inner >= d_outer
        $this->actingAs($this->admin)
            ->postJson('/admin/api/scan-results', [
                'user_id' => $this->scanner->id,
                'plant_id' => $this->plant->id,
                'location_name' => 'CT01',
                'barcode_raw' => 'RH1H020-00200030B|LOT-H2|1',
                'barcode_material' => 'RH1H020-00200030B',
                'lot_number' => 'LOT-H2',
                'qty' => 1,
                'material_code' => '1H',
                'material_name' => 'SKD11',
                'shape_code' => 'RH',
                'shape_name' => 'hollow',
                'd_outer' => 20,
                'd_inner' => 20,
                'length' => 30,
                'keterangan' => 'OK',
                'scan_source' => 'admin',
                'created_at' => '2026-11-16T08:00:00',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['d_inner']);
    }

    public function test_kg_appears_in_material_double_detail_scan_history_delete_history_and_exports(): void
    {
        $first = $this->createScan($this->scanner, [
            'barcode_raw' => 'RH1H020-00100030B|LOT-MD-1|2',
            'barcode_material' => 'RH1H020-00100030B',
            'shape_code' => 'RH',
            'shape_name' => 'hollow',
            'thickness' => null,
            'width' => null,
            'diameter' => null,
            'd_outer' => 20,
            'd_inner' => 10,
            'length' => 30,
            'qty' => 2,
            'lot_number' => 'LOT-MD-1',
        ]);
        $second = $this->createScan($this->otherScanner, [
            'barcode_raw' => 'RH1H020-00100030B|LOT-MD-2|1',
            'barcode_material' => 'RH1H020-00100030B',
            'shape_code' => 'RH',
            'shape_name' => 'hollow',
            'thickness' => null,
            'width' => null,
            'diameter' => null,
            'd_outer' => 20,
            'd_inner' => 10,
            'length' => 30,
            'qty' => 1,
            'lot_number' => 'LOT-MD-2',
        ]);

        // Scan history returns size & total_kg (0.0555 * 2 = 0.111)
        $this->actingAs($this->scanner)
            ->getJson('/api/scan/history')
            ->assertOk()
            ->assertJsonPath('data.0.size', 'OD 20 x ID 10 x 30')
            ->assertJsonPath('data.0.total_kg', 0.111);

        // Material Double group shows OD x ID x L + combined total_kg (0.1665)
        $this->actingAs($this->admin)
            ->getJson('/admin/api/material-double?draw=1&start=0&length=25')
            ->assertOk()
            ->assertJsonPath('data.0.size', 'OD 20 x ID 10 x 30')
            ->assertJsonPath('data.0.total_kg', 0.1665);

        // Material Double Detail shows per-row qty & total_kg
        $this->actingAs($this->admin)
            ->getJson('/admin/api/material-double/detail?'.http_build_query([
                'barcode_material' => 'RH1H020-00100030B',
                'plant_id' => $this->plant->id,
                'location_id' => $this->location->id,
                'draw' => 1,
                'start' => 0,
                'length' => 25,
            ]))
            ->assertOk()
            ->assertJsonPath('data.0.qty', 1)
            ->assertJsonPath('data.0.total_kg', 0.0555)
            ->assertJsonPath('data.1.qty', 2)
            ->assertJsonPath('data.1.total_kg', 0.111);

        // Delete one scan and verify Delete History snapshot & export include total_kg
        $this->actingAs($this->scanner)->deleteJson("/api/scan/{$first->id}")->assertOk();

        $historyRes = $this->actingAs($this->scanner)
            ->getJson('/api/history/delete-barcode?draw=1&start=0&length=25')
            ->assertOk()
            ->assertJsonPath('data.0.size', '20 x 10 x 30');
        $this->assertEqualsWithDelta(0.111, (float) $historyRes->json('data.0.total_kg'), 0.0001);

        $deleteExport = $this->actingAs($this->admin)->get(route('history.delete-barcode.export.excel'));
        $deleteExport->assertOk()->assertDownload();
        $deleteSheet = IOFactory::load($deleteExport->getFile()->getPathname())->getActiveSheet();
        $this->assertSame('Total Kg', $deleteSheet->getCell('J1')->getValue());
        $this->assertEqualsWithDelta(0.111, (float) $deleteSheet->getCell('J2')->getValue(), 0.0001);

        // Clean up unused variable warning check
        $this->assertNotNull($second->id);
    }

    private function createScan(User $user, array $override = []): ScanResult
    {
        $barcodeMaterial = $override['barcode_material'] ?? 'RF1H010-00200030B';
        $lotNumber = $override['lot_number'] ?? 'LOT-001';
        $qty = $override['qty'] ?? 1;

        $attributes = array_merge([
            'user_id' => $user->id,
            'sto_code_id' => $this->stoCode->id,
            'plant_id' => $this->plant->id,
            'location_id' => $this->location->id,
            'sto_code' => $this->stoCode->code,
            'barcode_raw' => "{$barcodeMaterial}|{$lotNumber}|{$qty}",
            'barcode_material' => $barcodeMaterial,
            'lot_number' => $lotNumber,
            'qty' => $qty,
            'material_code' => '1H',
            'material_name' => 'SKD11',
            'shape_code' => 'RF',
            'shape_name' => 'flat',
            'thickness' => 10,
            'width' => 20,
            'diameter' => null,
            'd_inner' => null,
            'd_outer' => null,
            'length' => 30,
            'keterangan' => 'OK',
            'scan_source' => 'manual',
        ], $override);

        if (! array_key_exists('unit_kg', $override) || ! array_key_exists('total_kg', $override)) {
            $weights = app(MaterialWeightService::class)->tryCalculateForAttributes($attributes);
            $attributes['unit_kg'] = $override['unit_kg'] ?? $weights['unit_kg'];
            $attributes['total_kg'] = $override['total_kg'] ?? $weights['total_kg'];
        }

        return ScanResult::create($attributes);
    }
}
