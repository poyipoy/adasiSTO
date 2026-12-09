<?php

namespace Tests\Feature;

use App\Models\BarcodeDeleteHistory;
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
use App\Support\StoCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class FinishedGoodFeatureTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $scanner;

    private User $validator;

    private User $scannerFg;

    private Plant $plant;

    private StoCode $stoCode;

    private MasterMaterial $material;

    private Location $rmLocation;

    private Location $fgLocation;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        $this->admin = User::factory()->admin()->create(['name' => 'Admin FG']);
        $this->scanner = User::factory()->scanner()->create(['name' => 'Operator RM']);
        $this->validator = User::factory()->validator()->create(['name' => 'Validator RM']);
        $this->scannerFg = User::factory()->scannerFg()->create(['name' => 'Operator FG 1']);

        $this->stoCode = StoCode::create(['code' => 'STO2612', 'is_active' => true]);
        $this->plant = Plant::create(['name' => 'Karawang', 'is_active' => true]);
        $this->material = MasterMaterial::create([
            'material_code' => '1H',
            'material_name' => 'SKD11',
            'density_profile' => 'Alloy Steel',
            'is_active' => true,
        ]);
        MasterKeterangan::create(['name' => 'OK', 'is_active' => true]);

        $this->rmLocation = Location::create([
            'plant_id' => $this->plant->id,
            'category' => StoCategory::RAW_MATERIAL,
            'name' => 'RM-A01',
            'is_active' => true,
            'created_by_user_id' => $this->scanner->id,
        ]);

        $this->fgLocation = Location::create([
            'plant_id' => $this->plant->id,
            'category' => StoCategory::FINISHED_GOOD,
            'name' => 'FG-A01',
            'is_active' => true,
            'created_by_user_id' => $this->scannerFg->id,
        ]);
    }

    public function test_user_management_enforces_scanner_fg_non_validator_and_renders_role_sidebars(): void
    {
        // Admin creates scanner_fg while attempting to set is_validator=true -> must force false
        $this->actingAs($this->admin)
            ->postJson('/admin/api/users', [
                'name' => 'Operator FG New',
                'username' => 'op_fg_new',
                'password' => 'secret123',
                'role' => User::ROLE_SCANNER_FG,
                'is_active' => true,
                'is_validator' => true,
            ])
            ->assertOk();

        $created = User::where('username', 'op_fg_new')->firstOrFail();
        $this->assertSame(User::ROLE_SCANNER_FG, $created->role);
        $this->assertFalse($created->is_validator);
        $this->assertFalse($created->isValidator());
        $this->assertFalse($created->canAccessMaterialDouble());

        // Updating scanner_fg with is_validator=true also keeps is_validator=false
        $this->actingAs($this->admin)
            ->putJson("/admin/api/users/{$created->id}", [
                'name' => 'Operator FG Updated',
                'username' => 'op_fg_new',
                'role' => User::ROLE_SCANNER_FG,
                'is_active' => true,
                'is_validator' => true,
            ])
            ->assertOk();

        $this->assertFalse($created->fresh()->is_validator);

        // Login redirect for scanner_fg goes to /scan/setup
        $this->post('/logout');
        $this->post('/login', [
            'username' => 'op_fg_new',
            'password' => 'secret123',
        ])->assertRedirect(route('scan.setup'));

        // scanner_fg sidebar exposes ONLY the 5 FG operator menus
        $fgOverview = $this->actingAs($created)->get('/scan/overview');
        $fgOverview->assertOk();
        $fgOverview->assertSee('Scan Finished Good', false);
        $fgOverview->assertSee('Overview', false);
        $fgOverview->assertSee('Setup STO', false);
        $fgOverview->assertSee('Scanner', false);
        $fgOverview->assertSee('Scan History Finished Good', false);
        $fgOverview->assertSee(route('scan.material-summary'), false);
        $fgOverview->assertSee('Material Summary Finished Good', false);
        $fgOverview->assertDontSee(route('scan.barcode-request'), false);
        $fgOverview->assertDontSee(route('history.delete-barcode'), false);
        $fgOverview->assertDontSee(route('admin.rack-confirmation'), false);
        $fgOverview->assertDontSee(route('admin.material-double'), false);
        $fgOverview->assertDontSee(route('admin.generate-barcode'), false);

        // Admin sidebar exposes Finished Good with 3 menus (no Generate Barcode, Material Double, or Konfirmasi Rak)
        $adminDashboard = $this->actingAs($this->admin)->get('/admin/dashboard');
        $adminDashboard->assertOk();
        $adminDashboard->assertSee('Finished Good', false);
        $adminDashboard->assertSee(route('admin.fg.scan-results'), false);
        $adminDashboard->assertSee(route('admin.fg.history.delete-barcode'), false);
        $adminDashboard->assertSee(route('admin.fg.material-summary'), false);
        foreach (['generate-barcode', 'material-double', 'rack-confirmation'] as $removedFgModule) {
            $this->assertStringNotContainsString('/admin/finished-good/'.$removedFgModule, $adminDashboard->getContent());
        }

        // Generate Barcode appears as a single, non-nested sidebar anchor without duplicate icon markup
        $adminHtml = $adminDashboard->getContent();
        $generateHref = route('admin.generate-barcode');
        $this->assertSame(1, substr_count($adminHtml, 'href="'.$generateHref.'"'));
        $this->assertSame(
            1,
            preg_match(
                '/<a\b[^>]*href="'.preg_quote($generateHref, '/').'"[^>]*>(?:(?!<a\b).)*?<\/a>/s',
                $adminHtml
            )
        );
    }

    public function test_authorization_matrix_isolates_scanner_fg_scanner_validator_and_admin_fg_routes(): void
    {
        $scannerFgBlockedRoutes = [
            ['GET', '/scan/barcode-request'],
            ['GET', '/api/barcode-request'],
            ['POST', '/api/barcode-request'],
            ['GET', '/history/delete-barcode'],
            ['GET', '/api/history/delete-barcode'],
            ['GET', '/history/delete-barcode/export/excel'],
            ['GET', '/admin/rack-confirmation'],
            ['GET', '/admin/api/rack-confirmation'],
            ['GET', '/admin/material-double'],
            ['GET', '/admin/generate-barcode'],
            ['GET', '/admin/finished-good/scan-results'],
            ['GET', '/admin/finished-good/delete-history'],
            ['GET', '/admin/finished-good/material-summary'],
        ];

        foreach ($scannerFgBlockedRoutes as [$method, $uri]) {
            $this->actingAs($this->scannerFg)
                ->json($method, $uri)
                ->assertForbidden();
        }

        // Neither regular scanner nor RM validator may access ANY /admin/finished-good/* route
        $adminFgRoutes = [
            ['GET', '/admin/finished-good/scan-results'],
            ['GET', '/admin/finished-good/api/scan-results'],
            ['GET', '/admin/finished-good/delete-history'],
            ['GET', '/admin/finished-good/api/delete-history'],
            ['GET', '/admin/finished-good/material-summary'],
            ['GET', '/admin/finished-good/api/material-summary'],
        ];

        foreach ([$this->scanner, $this->validator] as $user) {
            foreach ($adminFgRoutes as [$method, $uri]) {
                $this->actingAs($user)
                    ->json($method, $uri)
                    ->assertForbidden();
            }
        }
    }

    public function test_unified_master_location_category_rules_and_scanner_fg_location_isolation(): void
    {
        // Same (plant_id, name) is allowed across raw_material and finished_good
        $this->actingAs($this->admin)
            ->postJson('/admin/api/master-location', [
                'plant_id' => $this->plant->id,
                'category' => StoCategory::RAW_MATERIAL,
                'name' => 'RAK-SHARED',
                'is_active' => true,
            ])
            ->assertOk();

        $this->actingAs($this->admin)
            ->postJson('/admin/api/master-location', [
                'plant_id' => $this->plant->id,
                'category' => StoCategory::FINISHED_GOOD,
                'name' => 'RAK-SHARED',
                'is_active' => true,
            ])
            ->assertOk();

        // Duplicate within the same (plant_id, category, name) is rejected
        $this->actingAs($this->admin)
            ->postJson('/admin/api/master-location', [
                'plant_id' => $this->plant->id,
                'category' => StoCategory::FINISHED_GOOD,
                'name' => 'RAK-SHARED',
                'is_active' => true,
            ])
            ->assertUnprocessable();

        // Invalid category rejected
        $this->actingAs($this->admin)
            ->postJson('/admin/api/master-location', [
                'plant_id' => $this->plant->id,
                'category' => 'unknown_cat',
                'name' => 'RAK-ERR',
                'is_active' => true,
            ])
            ->assertUnprocessable();

        // Filter datatable by category=finished_good excludes RM-A01 and RM RAK-SHARED
        $fgLocationsTable = $this->actingAs($this->admin)
            ->getJson('/admin/api/master-location?draw=1&start=0&length=25&category=finished_good');
        $fgLocationsTable->assertOk();
        $names = collect($fgLocationsTable->json('data'))->pluck('name')->all();
        $this->assertContains('FG-A01', $names);
        $this->assertContains('RAK-SHARED', $names);
        $this->assertNotContains('RM-A01', $names);

        // scanner_fg /api/locations sees ONLY finished_good locations
        $opLocations = $this->actingAs($this->scannerFg)
            ->getJson("/api/locations?plant_id={$this->plant->id}");
        $opLocations->assertOk();
        $opNames = collect($opLocations->json('data'))->pluck('name')->all();
        $this->assertContains('FG-A01', $opNames);
        $this->assertNotContains('RM-A01', $opNames);

        // scanner_fg can create & delete own unused FG location, but cannot delete RM location or setup on RM location
        $createRes = $this->actingAs($this->scannerFg)
            ->postJson('/api/locations', [
                'plant_id' => $this->plant->id,
                'name' => 'FG-TEMP',
            ])
            ->assertCreated();
        $tempId = $createRes->json('data.id');
        $this->assertDatabaseHas('locations', [
            'id' => $tempId,
            'category' => StoCategory::FINISHED_GOOD,
            'name' => 'FG-TEMP',
        ]);

        $this->actingAs($this->scannerFg)
            ->deleteJson("/api/locations/{$tempId}")
            ->assertOk();

        $this->actingAs($this->scannerFg)
            ->deleteJson("/api/locations/{$this->rmLocation->id}")
            ->assertForbidden();

        $this->actingAs($this->scannerFg)
            ->postJson('/scan/setup', [
                'plant_id' => $this->plant->id,
                'location_id' => $this->rmLocation->id,
            ])
            ->assertUnprocessable();

        // Admin category change succeeds when location is unused
        $unusedSharedFg = Location::where('name', 'RAK-SHARED')
            ->where('category', StoCategory::FINISHED_GOOD)
            ->firstOrFail();

        $unusedRmExtra = Location::create([
            'plant_id' => $this->plant->id,
            'category' => StoCategory::FINISHED_GOOD,
            'name' => 'FG-MOVE',
            'is_active' => true,
        ]);

        $this->actingAs($this->admin)
            ->putJson("/admin/api/master-location/{$unusedRmExtra->id}", [
                'plant_id' => $this->plant->id,
                'category' => StoCategory::RAW_MATERIAL,
                'name' => 'FG-MOVE',
                'is_active' => true,
            ])
            ->assertOk();

        // Admin category change is blocked (422) when location has scans, barcode requests, or rack history
        $this->createScanRow($this->scannerFg, $this->fgLocation, StoCategory::FINISHED_GOOD, 'AF1H059-00960099B|LOT01|1');
        $this->actingAs($this->admin)
            ->putJson("/admin/api/master-location/{$this->fgLocation->id}", [
                'plant_id' => $this->plant->id,
                'category' => StoCategory::RAW_MATERIAL,
                'name' => $this->fgLocation->name,
                'is_active' => true,
            ])
            ->assertUnprocessable();

        BarcodeRequest::create([
            'user_id' => $this->scanner->id,
            'sto_code_id' => $this->stoCode->id,
            'plant_id' => $this->plant->id,
            'location_id' => $this->rmLocation->id,
            'material_code' => '1H',
            'material_name' => 'SKD11',
            'shape_code' => 'RF',
            'shape_name' => 'flat',
            'thickness' => 59,
            'width' => 96,
            'length' => 99,
            'lot_number' => 'LOTREQ',
            'qty' => 1,
            'print_count' => 1,
            'status' => 'pending',
        ]);
        $this->actingAs($this->admin)
            ->putJson("/admin/api/master-location/{$this->rmLocation->id}", [
                'plant_id' => $this->plant->id,
                'category' => StoCategory::FINISHED_GOOD,
                'name' => $this->rmLocation->name,
                'is_active' => true,
            ])
            ->assertUnprocessable();

        $rackHistoryLoc = Location::create([
            'plant_id' => $this->plant->id,
            'category' => StoCategory::FINISHED_GOOD,
            'name' => 'FG-RACKHIST',
            'is_active' => true,
        ]);
        // Legacy FG rack data (from before FG Konfirmasi Rak was removed) still locks the category.
        RackConfirmation::create([
            'sto_code_id' => $this->stoCode->id,
            'location_id' => $rackHistoryLoc->id,
            'status' => RackConfirmation::STATUS_FINISHED,
        ]);
        $this->actingAs($this->admin)
            ->putJson("/admin/api/master-location/{$rackHistoryLoc->id}", [
                'plant_id' => $this->plant->id,
                'category' => StoCategory::RAW_MATERIAL,
                'name' => $rackHistoryLoc->name,
                'is_active' => true,
            ])
            ->assertUnprocessable();
        unset($unusedSharedFg);
    }

    public function test_fg_barcode_scanning_duplicate_isolation_and_delete_audit(): void
    {
        // Setup scanner_fg context
        $this->actingAs($this->scannerFg)
            ->postJson('/scan/setup', [
                'plant_id' => $this->plant->id,
                'location_id' => $this->fgLocation->id,
            ])
            ->assertOk();

        // Preview accepts non-R leading letter for FG (AF, FR, ZH) and R leading letter (RF)
        $this->actingAs($this->scannerFg)
            ->postJson('/api/scan/preview', ['qr' => 'AF1H059-00960099B|LOT01|2'])
            ->assertOk()
            ->assertJsonPath('data.shape_code', 'AF')
            ->assertJsonPath('data.shape_name', 'Flat');

        $this->actingAs($this->scannerFg)
            ->postJson('/api/scan/preview', ['qr' => 'FR1H020-00000100B|LOT02|1'])
            ->assertOk()
            ->assertJsonPath('data.shape_code', 'FR')
            ->assertJsonPath('data.shape_name', 'Round');

        $this->actingAs($this->scannerFg)
            ->postJson('/api/scan/preview', ['qr' => 'ZH1H050-00200100B|LOT03|1'])
            ->assertOk()
            ->assertJsonPath('data.shape_code', 'ZH')
            ->assertJsonPath('data.shape_name', 'Hollow');

        // Reject invalid 2nd letter & unknown material for FG
        $this->actingAs($this->scannerFg)
            ->postJson('/api/scan/preview', ['qr' => 'AX1H059-00960099B|LOT01|1'])
            ->assertUnprocessable();
        $this->actingAs($this->scannerFg)
            ->postJson('/api/scan/preview', ['qr' => 'AFZZ059-00960099B|LOT01|1'])
            ->assertUnprocessable();

        // RM scanner STILL rejects non-R prefix (AF...)
        $this->actingAs($this->scanner)
            ->postJson('/api/scan/preview', ['qr' => 'AF1H059-00960099B|LOT01|1'])
            ->assertUnprocessable();

        // Category isolation for duplicate check on same (plant, location_name)
        $sharedRmLoc = Location::create([
            'plant_id' => $this->plant->id,
            'category' => StoCategory::RAW_MATERIAL,
            'name' => 'SHARED-01',
            'is_active' => true,
        ]);
        $sharedFgLoc = Location::create([
            'plant_id' => $this->plant->id,
            'category' => StoCategory::FINISHED_GOOD,
            'name' => 'SHARED-01',
            'is_active' => true,
        ]);

        // RM scanner scans RF1H059-00960099B
        $this->actingAs($this->scanner)
            ->postJson('/api/scan/store', [
                'plant_id' => $this->plant->id,
                'location_id' => $sharedRmLoc->id,
                'qr' => 'RF1H059-00960099B|LOT-RM|1',
                'scan_source' => 'manual',
            ])
            ->assertOk();

        // FG scanner scans same RF1H059-00960099B in FG SHARED-01 -> must NOT collide with RM
        $this->actingAs($this->scannerFg)
            ->postJson('/api/scan/check-duplicate', [
                'barcode_material' => 'RF1H059-00960099B',
                'plant_id' => $this->plant->id,
                'location_id' => $sharedFgLoc->id,
            ])
            ->assertOk()
            ->assertJsonPath('duplicate', false);

        $firstFgStore = $this->actingAs($this->scannerFg)
            ->postJson('/api/scan/store', [
                'plant_id' => $this->plant->id,
                'location_id' => $sharedFgLoc->id,
                'qr' => 'RF1H059-00960099B|LOT-FG1|1',
                'scan_source' => 'manual',
            ])
            ->assertOk();

        // Re-scanning same barcode in same FG location returns duplicate warning until force_save=true
        $this->actingAs($this->scannerFg)
            ->postJson('/api/scan/store', [
                'plant_id' => $this->plant->id,
                'location_id' => $sharedFgLoc->id,
                'qr' => 'RF1H059-00960099B|LOT-FG2|1',
                'scan_source' => 'manual',
            ])
            ->assertStatus(409)
            ->assertJsonPath('duplicate', true);

        $this->actingAs($this->scannerFg)
            ->postJson('/api/scan/store', [
                'plant_id' => $this->plant->id,
                'location_id' => $sharedFgLoc->id,
                'qr' => 'RF1H059-00960099B|LOT-FG2|1',
                'scan_source' => 'manual',
                'force_save' => true,
            ])
            ->assertOk();

        $fgScanId = $firstFgStore->json('data.id');
        $rmScanId = ScanResult::where('category', StoCategory::RAW_MATERIAL)->value('id');

        // scanner_fg cannot delete RM scan (not visible across categories -> 404)
        $this->actingAs($this->scannerFg)
            ->deleteJson("/api/scan/{$rmScanId}")
            ->assertNotFound();

        // scanner_fg cannot delete another scanner_fg user's FG scan (same category -> 403)
        $otherFgOperator = User::factory()->scannerFg()->create(['name' => 'Operator FG 2']);
        $otherFgScan = $this->createScanRow($otherFgOperator, $sharedFgLoc, StoCategory::FINISHED_GOOD, 'BF1H059-00960099B|LOT-OTH|1');
        $this->actingAs($this->scannerFg)
            ->deleteJson("/api/scan/{$otherFgScan->id}")
            ->assertForbidden();

        // scanner_fg hard-deletes own FG scan with full audit
        $this->actingAs($this->scannerFg)
            ->deleteJson("/api/scan/{$fgScanId}")
            ->assertOk();

        $this->assertDatabaseMissing('scan_results', ['id' => $fgScanId]);
        $this->assertDatabaseHas('barcode_delete_histories', [
            'original_scan_result_id' => $fgScanId,
            'category' => StoCategory::FINISHED_GOOD,
            'deletion_source' => 'scan_history',
            'deleted_by_user_id' => $this->scannerFg->id,
        ]);
        $this->assertDatabaseHas('scan_result_logs', [
            'scan_result_id' => $fgScanId,
            'action' => 'deleted',
            'user_id' => $this->scannerFg->id,
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'scan.deleted',
            'user_id' => $this->scannerFg->id,
        ]);
    }

    public function test_admin_fg_scan_results_delete_history_and_material_summary(): void
    {
        $rmScan = $this->createScanRow($this->scanner, $this->rmLocation, StoCategory::RAW_MATERIAL, 'RF1H059-00960099B|LOT-RM|2');
        $rmDouble = $this->createScanRow($this->scanner, $this->rmLocation, StoCategory::RAW_MATERIAL, 'RF1H059-00960099B|LOT-RM2|1');
        $this->createScanRow($this->scannerFg, $this->fgLocation, StoCategory::FINISHED_GOOD, 'AF1H059-00960099B|LOT-FG1|2');
        $this->createScanRow($this->scannerFg, $this->fgLocation, StoCategory::FINISHED_GOOD, 'AF1H059-00960099B|LOT-FG2|3');
        $this->createScanRow($this->scannerFg, $this->fgLocation, StoCategory::FINISHED_GOOD, 'BR1H020-00000100B|LOT-FG3|1');

        // 1. All Scan Results (FG)
        $fgTable = $this->actingAs($this->admin)
            ->getJson('/admin/finished-good/api/scan-results?draw=1&start=0&length=25');
        $fgTable->assertOk()->assertJsonPath('recordsFiltered', 3);
        $fgIds = collect($fgTable->json('data'))->pluck('id')->all();
        $this->assertNotContains($rmScan->id, $fgIds);

        // Admin manual create on FG requires scanner_fg user_id and supports non-R shape_code
        $this->actingAs($this->admin)
            ->postJson('/admin/finished-good/api/scan-results', [
                'user_id' => $this->scanner->id,
                'plant_id' => $this->plant->id,
                'location_name' => $this->fgLocation->name,
                'barcode_raw' => 'CF1H059-00960099B|LOT-M|1',
                'barcode_material' => 'CF1H059-00960099B',
                'lot_number' => 'LOT-M',
                'qty' => 1,
                'material_code' => '1H',
                'material_name' => 'SKD11',
                'shape_code' => 'CF',
                'shape_name' => 'flat',
                'thickness' => 59,
                'width' => 96,
                'length' => 99,
                'keterangan' => 'OK',
                'created_at' => now()->format('Y-m-d H:i:s'),
            ])
            ->assertUnprocessable();

        $createdManual = $this->actingAs($this->admin)
            ->postJson('/admin/finished-good/api/scan-results', [
                'user_id' => $this->scannerFg->id,
                'plant_id' => $this->plant->id,
                'location_name' => $this->fgLocation->name,
                'barcode_raw' => 'CF1H059-00960099B|LOT-M|1',
                'barcode_material' => 'CF1H059-00960099B',
                'lot_number' => 'LOT-M',
                'qty' => 1,
                'material_code' => '1H',
                'material_name' => 'SKD11',
                'shape_code' => 'CF',
                'shape_name' => 'flat',
                'thickness' => 59,
                'width' => 96,
                'length' => 99,
                'keterangan' => 'OK',
                'created_at' => now()->format('Y-m-d H:i:s'),
            ])
            ->assertCreated();
        $manualFgId = $createdManual->json('data.id');
        $this->assertDatabaseHas('scan_results', [
            'id' => $manualFgId,
            'category' => StoCategory::FINISHED_GOOD,
            'shape_code' => 'CF',
        ]);

        // Admin FG scan-results Excel & PDF exports succeed
        $this->actingAs($this->admin)->get('/admin/finished-good/export/scan-results/excel')->assertOk();
        $this->actingAs($this->admin)->get('/admin/finished-good/export/scan-results/pdf')->assertOk();

        // Admin delete RM scan on FG endpoint fails, delete FG manual scan succeeds
        $this->actingAs($this->admin)
            ->deleteJson("/admin/finished-good/api/scan-results/{$rmScan->id}")
            ->assertNotFound();
        $this->actingAs($this->admin)
            ->deleteJson("/admin/finished-good/api/scan-results/{$manualFgId}")
            ->assertOk();

        // 2. History Delete Barcode (FG) isolated from RM delete history
        $this->actingAs($this->admin)
            ->deleteJson("/admin/api/scan-results/{$rmDouble->id}")
            ->assertOk();

        $fgDeleteHistory = BarcodeDeleteHistory::where('original_scan_result_id', $manualFgId)->firstOrFail();
        $rmDeleteHistory = BarcodeDeleteHistory::where('original_scan_result_id', $rmDouble->id)->firstOrFail();

        $fgHistoryDatatable = $this->actingAs($this->admin)
            ->getJson('/admin/finished-good/api/delete-history?draw=1&start=0&length=25');
        $fgHistoryDatatable->assertOk()->assertJsonPath('recordsFiltered', 1);
        $this->assertSame($fgDeleteHistory->id, $fgHistoryDatatable->json('data.0.id'));

        $this->actingAs($this->admin)
            ->getJson("/admin/finished-good/api/delete-history/{$rmDeleteHistory->id}")
            ->assertForbidden();
        $this->actingAs($this->admin)
            ->getJson("/api/history/delete-barcode/{$fgDeleteHistory->id}")
            ->assertForbidden();
        $this->actingAs($this->admin)
            ->get('/admin/finished-good/delete-history/export/excel')
            ->assertOk();

        // 3. Material Summary (FG) aggregates FG scans only & shape filter supports flat/round/hollow
        $fgSummaryAll = $this->actingAs($this->admin)
            ->getJson('/admin/finished-good/api/material-summary?draw=1&start=0&length=25');
        $fgSummaryAll->assertOk()
            ->assertJsonPath('recordsFiltered', 2)
            ->assertJsonPath('total_scan_count', 3);

        $fgSummaryFlat = $this->actingAs($this->admin)
            ->getJson('/admin/finished-good/api/material-summary?draw=1&start=0&length=25&shape_code=flat');
        $fgSummaryFlat->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.barcode_material', 'AF1H059-00960099B')
            ->assertJsonPath('data.0.qty_total', 5)
            ->assertJsonPath('data.0.scan_count', 2);
        $this->actingAs($this->admin)->get('/admin/finished-good/material-summary/export/excel')->assertOk();
    }

    public function test_fg_material_double_and_rack_confirmation_modules_are_removed(): void
    {
        $fgScan1 = $this->createScanRow($this->scannerFg, $this->fgLocation, StoCategory::FINISHED_GOOD, 'AF1H059-00960099B|LOT-FG1|1');
        $fgScan2 = $this->createScanRow($this->scannerFg, $this->fgLocation, StoCategory::FINISHED_GOOD, 'AF1H059-00960099B|LOT-FG2|1');

        // Former Admin FG Material Double and Konfirmasi Rak URLs no longer exist.
        $removedFgRoutes = [
            ['GET', '/admin/finished-good/material-double'],
            ['GET', '/admin/finished-good/api/material-double'],
            ['POST', '/admin/finished-good/api/material-double/validate'],
            ['DELETE', '/admin/finished-good/api/material-double/delete-selected'],
            ['GET', '/admin/finished-good/api/material-double/export/excel'],
            ['GET', '/admin/finished-good/rack-confirmation'],
            ['GET', '/admin/finished-good/api/rack-confirmation'],
            ['GET', '/admin/finished-good/rack-confirmation/export'],
            ['POST', "/admin/finished-good/api/rack-confirmation/{$this->fgLocation->id}/finish"],
        ];
        foreach ($removedFgRoutes as [$method, $uri]) {
            $this->actingAs($this->admin)->json($method, $uri)->assertNotFound();
        }

        // The RM Material Double module never exposes or acts on FG duplicate groups.
        $rmDoubleTable = $this->actingAs($this->admin)
            ->getJson('/admin/api/material-double?draw=1&start=0&length=25');
        $rmDoubleTable->assertOk()->assertJsonPath('recordsFiltered', 0);

        $fgGroupPayload = [
            'barcode_material' => 'AF1H059-00960099B',
            'plant_id' => $this->plant->id,
            'location_id' => $this->fgLocation->id,
        ];
        $this->actingAs($this->admin)
            ->postJson('/admin/api/material-double/validate', $fgGroupPayload)
            ->assertUnprocessable();
        $this->actingAs($this->admin)
            ->deleteJson('/admin/api/material-double/delete-selected', $fgGroupPayload + ['ids' => [$fgScan2->id]])
            ->assertUnprocessable();
        $this->assertDatabaseHas('scan_results', ['id' => $fgScan1->id]);
        $this->assertDatabaseHas('scan_results', ['id' => $fgScan2->id]);
        $this->assertSame(0, MaterialDoubleValidation::count());

        // The RM Konfirmasi Rak module lists RM locations only and rejects FG location IDs.
        $rmRackList = $this->actingAs($this->admin)
            ->getJson('/admin/api/rack-confirmation?draw=1&start=0&length=25');
        $rmRackList->assertOk()->assertJsonPath('recordsFiltered', 1);
        $this->assertSame($this->rmLocation->id, $rmRackList->json('data.0.id'));

        $this->actingAs($this->scanner)
            ->postJson("/admin/api/rack-confirmation/{$this->fgLocation->id}/finish")
            ->assertNotFound();
        $this->actingAs($this->admin)
            ->postJson("/admin/api/rack-confirmation/{$this->fgLocation->id}/cancel", ['note' => 'Rak FG lama'])
            ->assertNotFound();
        $this->assertDatabaseMissing('rack_confirmations', ['location_id' => $this->fgLocation->id]);

        // RM rules unchanged: Admin cannot finish/validate RM racks.
        $this->actingAs($this->admin)
            ->postJson("/admin/api/rack-confirmation/{$this->rmLocation->id}/finish")
            ->assertForbidden();
        $this->actingAs($this->admin)
            ->postJson("/admin/api/rack-confirmation/{$this->rmLocation->id}/validate")
            ->assertForbidden();
    }

    public function test_admin_dashboard_category_filter_scopes_kpis_and_latest_scan(): void
    {
        $rmScan = $this->createScanRow($this->scanner, $this->rmLocation, StoCategory::RAW_MATERIAL, 'RF1H059-00960099B|LOT-D1|2');
        $fgScan = $this->createScanRow($this->scannerFg, $this->fgLocation, StoCategory::FINISHED_GOOD, 'FF1H059-00960099B|LOT-D2|3');

        // Legacy FG rack data must not leak into the RM-only rack KPIs.
        RackConfirmation::create([
            'sto_code_id' => $this->stoCode->id,
            'location_id' => $this->fgLocation->id,
            'status' => RackConfirmation::STATUS_CONFIRMED,
        ]);
        RackConfirmation::create([
            'sto_code_id' => $this->stoCode->id,
            'location_id' => $this->rmLocation->id,
            'status' => RackConfirmation::STATUS_VALIDATED,
        ]);

        // All categories: scan KPIs combine RM + FG, rack KPIs count RM locations only
        $this->actingAs($this->admin)
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertViewHas('totalScanToday', 2)
            ->assertViewHas('showRackKpis', true)
            ->assertViewHas('validated_locations', 1)
            ->assertViewHas('confirmed_locations', 0)
            ->assertViewHas('total_locations', 1)
            ->assertSee('Lokasi Tervalidasi');

        // RM only
        $this->actingAs($this->admin)
            ->get('/admin/dashboard?category=raw_material')
            ->assertOk()
            ->assertViewHas('selectedCategory', StoCategory::RAW_MATERIAL)
            ->assertViewHas('totalScanToday', 1)
            ->assertViewHas('showRackKpis', true)
            ->assertViewHas('validated_locations', 1)
            ->assertViewHas('confirmed_locations', 0)
            ->assertViewHas('total_locations', 1);

        // FG only: rack KPI cards are hidden
        $this->actingAs($this->admin)
            ->get('/admin/dashboard?category=finished_good')
            ->assertOk()
            ->assertViewHas('selectedCategory', StoCategory::FINISHED_GOOD)
            ->assertViewHas('totalScanToday', 1)
            ->assertViewHas('showRackKpis', false)
            ->assertDontSee('Lokasi Tervalidasi')
            ->assertDontSee('Lokasi Terkonfirmasi')
            ->assertSee(route('admin.fg.scan-results'), false);

        // Operator FG overview hides rack KPIs; RM scanner overview keeps them (RM locations only)
        $this->actingAs($this->scannerFg)
            ->get(route('scan.overview'))
            ->assertOk()
            ->assertDontSee('Lokasi Tervalidasi')
            ->assertDontSee('Lokasi Terkonfirmasi');
        $this->actingAs($this->scannerFg)
            ->getJson(route('api.scan.overview'))
            ->assertOk()
            ->assertJsonMissingPath('data.scan_overview.locations_total');
        $this->actingAs($this->scanner)
            ->getJson(route('api.scan.overview'))
            ->assertOk()
            ->assertJsonPath('data.scan_overview.locations_total', 1)
            ->assertJsonPath('data.scan_overview.locations_validated', 1)
            ->assertJsonPath('data.scan_overview.locations_confirmed', 0);

        // Latest Scan datatable respects category filter
        $fgLatest = $this->actingAs($this->admin)
            ->getJson('/admin/api/dashboard/latest-scan?draw=1&start=0&length=25&category=finished_good');
        $fgLatest->assertOk()->assertJsonPath('recordsFiltered', 1);
        $this->assertSame($fgScan->barcode_material, $fgLatest->json('data.0.barcode_material'));

        $rmLatest = $this->actingAs($this->admin)
            ->getJson('/admin/api/dashboard/latest-scan?draw=1&start=0&length=25&category=raw_material');
        $rmLatest->assertOk()->assertJsonPath('recordsFiltered', 1);
        $this->assertSame($rmScan->barcode_material, $rmLatest->json('data.0.barcode_material'));
    }

    public function test_scanner_fg_material_summary_shows_only_own_fg_scans(): void
    {
        $otherFg = User::factory()->scannerFg()->create(['name' => 'Operator FG 2']);

        $this->createScanRow($this->scannerFg, $this->fgLocation, StoCategory::FINISHED_GOOD, 'SF1H059-00960099B|LOT-OWN|2');
        $this->createScanRow($otherFg, $this->fgLocation, StoCategory::FINISHED_GOOD, 'AF1H059-00960099B|LOT-OTHER|1');
        $this->createScanRow($this->scannerFg, $this->rmLocation, StoCategory::RAW_MATERIAL, 'RF1H059-00960099B|LOT-RM|1');

        $page = $this->actingAs($this->scannerFg)->get('/scan/material-summary');
        $page->assertOk();
        $page->assertSee('Material Summary Finished Good', false);
        $page->assertSee('Menampilkan scan Finished Good milik Anda di STO aktif.', false);
        $page->assertSee('<option value="flat">flat</option>', false);
        $page->assertDontSee('<option value="RF">flat (RF)</option>', false);

        $data = $this->actingAs($this->scannerFg)
            ->getJson('/api/scan/material-summary?draw=1&start=0&length=25');
        $data->assertOk()->assertJsonPath('recordsFiltered', 1);
        $this->assertSame('SF1H059-00960099B', $data->json('data.0.barcode_material'));

        $this->actingAs($this->scannerFg)
            ->getJson('/api/scan/material-summary?draw=1&start=0&length=25&shape_code=flat')
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1);

        $this->actingAs($this->scannerFg)->get('/scan/material-summary/export/excel')->assertOk();

        // RM scanner page keeps its RM shape filter and RM-only data.
        $rmPage = $this->actingAs($this->scanner)->get('/scan/material-summary');
        $rmPage->assertOk();
        $rmPage->assertSee('Menampilkan scan Raw Material milik Anda di STO aktif.', false);
        $rmPage->assertSee('<option value="RF">flat (RF)</option>', false);
    }

    public function test_scanner_fg_zero_qty_label_is_stored_as_one(): void
    {
        $response = $this->actingAs($this->scannerFg)
            ->postJson('/api/scan/store', [
                'plant_id' => $this->plant->id,
                'location_id' => $this->fgLocation->id,
                'qr' => 'SF1H059-00960099B|LOT-ZERO|0',
                'scan_source' => 'manual',
            ]);
        $response->assertOk();

        $scan = ScanResult::query()->where('lot_number', 'LOT-ZERO')->firstOrFail();
        $this->assertSame(1, (int) $scan->qty);
        $this->assertSame('SF1H059-00960099B|LOT-ZERO|0', $scan->barcode_raw);
        $this->assertEquals($scan->unit_kg, $scan->total_kg);
    }

    public function test_scanner_fg_stores_barcode_without_lot_or_qty(): void
    {
        $this->actingAs($this->scannerFg)
            ->postJson('/api/scan/store', [
                'plant_id' => $this->plant->id,
                'location_id' => $this->fgLocation->id,
                'qr' => 'SF1H059-00960099C',
                'scan_source' => 'manual',
            ])
            ->assertOk();

        $scan = ScanResult::query()->where('barcode_material', 'SF1H059-00960099C')->firstOrFail();
        $this->assertSame('-', $scan->lot_number);
        $this->assertSame(1, (int) $scan->qty);
        $this->assertSame(StoCategory::FINISHED_GOOD, $scan->category);

        // RM keeps the strict three-part format.
        $this->actingAs($this->scanner)
            ->postJson('/api/scan/store', [
                'plant_id' => $this->plant->id,
                'location_id' => $this->rmLocation->id,
                'qr' => 'RF1H059-00960099B',
                'scan_source' => 'manual',
            ])
            ->assertUnprocessable();
    }

    public function test_operator_pages_show_category_banner_and_fg_history_remark_column(): void
    {
        $this->actingAs($this->scannerFg)
            ->postJson('/scan/setup', [
                'plant_id' => $this->plant->id,
                'location_id' => $this->fgLocation->id,
            ])
            ->assertOk();

        $fgSetup = $this->actingAs($this->scannerFg)->get('/scan/setup');
        $fgSetup->assertOk();
        $fgBanner = 'class="sto-category-banner sto-category-banner--fg"';
        $rmBanner = 'class="sto-category-banner sto-category-banner--rm"';

        $fgSetup->assertSee($fgBanner, false);
        $fgSetup->assertSee('Setup Scan', false);

        $fgScanner = $this->actingAs($this->scannerFg)->get('/scan/scanner');
        $fgScanner->assertOk();
        $fgScanner->assertSee($fgBanner, false);
        $fgScanner->assertSee('Scan QR / Barcode', false);

        $fgHistory = $this->actingAs($this->scannerFg)->get('/scan/history');
        $fgHistory->assertOk();
        $fgHistory->assertSee('<th>Remark</th>', false);

        $rmSetup = $this->actingAs($this->scanner)->get('/scan/setup');
        $rmSetup->assertOk();
        $rmSetup->assertSee($rmBanner, false);
        $rmSetup->assertDontSee($fgBanner, false);

        $rmHistory = $this->actingAs($this->scanner)->get('/scan/history');
        $rmHistory->assertOk();
        $rmHistory->assertDontSee('<th>Remark</th>', false);
    }

    private function createScanRow(User $user, Location $location, string $category, string $qr): ScanResult
    {
        [$barcodeMaterial, $lot, $qty] = explode('|', $qr);

        return ScanResult::create([
            'user_id' => $user->id,
            'sto_code_id' => $this->stoCode->id,
            'sto_code' => $this->stoCode->code,
            'plant_id' => $location->plant_id,
            'location_id' => $location->id,
            'category' => $category,
            'barcode_raw' => $qr,
            'barcode_material' => $barcodeMaterial,
            'lot_number' => $lot,
            'qty' => (int) $qty,
            'material_code' => '1H',
            'material_name' => 'SKD11',
            'shape_code' => substr($barcodeMaterial, 0, 2),
            'shape_name' => str_starts_with(substr($barcodeMaterial, 1, 1), 'R') ? 'round' : 'flat',
            'thickness' => str_ends_with(substr($barcodeMaterial, 0, 2), 'R') ? null : 59,
            'width' => str_ends_with(substr($barcodeMaterial, 0, 2), 'R') ? null : 96,
            'diameter' => str_ends_with(substr($barcodeMaterial, 0, 2), 'R') ? 20 : null,
            'length' => str_ends_with(substr($barcodeMaterial, 0, 2), 'R') ? 100 : 99,
            'unit_kg' => 4.3999,
            'total_kg' => 4.3999 * (int) $qty,
            'scan_source' => 'manual',
            'keterangan' => 'OK',
        ]);
    }
}
