<x-layouts.app :title="'Generate Barcode'">

@push('styles')
<style>
    /* --- Searchable Filter Modal --- */
    .srch-filter-overlay {
        position: fixed; inset: 0;
        background: rgba(0,0,0,0.5);
        z-index: 1050;
        display: flex; align-items: flex-end; justify-content: center;
    }
    .srch-filter-content {
        background: #fff; width: 100%; max-width: 500px; max-height: 85vh;
        border-radius: 16px 16px 0 0;
        display: flex; flex-direction: column;
        animation: slideUp 0.3s ease-out;
    }
    @media (min-width: 768px) {
        .srch-filter-overlay { align-items: center; }
        .srch-filter-content { border-radius: 12px; max-height: 80vh; animation: fadeIn 0.2s ease-out; }
    }
    .srch-filter-header {
        display: flex; justify-content: space-between; align-items: center;
        padding: 16px; border-bottom: 1px solid var(--border-light);
    }
    .srch-filter-search {
        padding: 12px 16px; border-bottom: 1px solid var(--border-light); background: #fafbfc;
    }
    .srch-filter-list { flex: 1; overflow-y: auto; padding: 8px 16px 16px 16px; }
    .srch-filter-item {
        padding: 12px; border-bottom: 1px solid var(--border-light);
        cursor: pointer; font-size: 14px; font-weight: 500; color: var(--text);
        transition: background 0.1s;
    }
    .srch-filter-item:last-child { border-bottom: none; }
    .srch-filter-item:hover { background: #f4f8ff; }
    .srch-filter-item.active {
        background: var(--primary); color: #fff;
        border-radius: 6px; border-bottom: none; margin-bottom: 1px; font-weight: 600;
    }
    .srch-filter-trigger {
        text-align: left; background: #fff; cursor: pointer;
        color: var(--text); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    }
    .srch-filter-trigger.has-value { color: var(--primary); font-weight: 600; }

    .barcode-validation-modal {
        width: min(640px, calc(100vw - 24px));
        max-width: 640px;
    }
    .barcode-validation-modal .modal-body {
        max-height: min(70vh, 620px);
        overflow-y: auto;
    }
    .barcode-validation-loading {
        min-height: 150px;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    .barcode-validation-modal .sr-only {
        position: absolute;
        width: 1px;
        height: 1px;
        padding: 0;
        margin: -1px;
        overflow: hidden;
        clip: rect(0, 0, 0, 0);
        white-space: nowrap;
        border: 0;
    }
    .barcode-validation-summary {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 12px;
        padding: 10px 12px;
        margin-bottom: 14px;
        border: 1px solid var(--border);
        border-radius: 2px;
        background: var(--table-header-bg, #f7f8fa);
    }
    .barcode-validation-summary.is-valid {
        border-color: var(--status-success-border, #9bd67b);
        background: var(--status-success-bg, #d5f6c0);
    }
    .barcode-validation-summary.is-invalid {
        border-color: var(--status-error-border, #e09f9f);
        background: var(--status-error-bg, #f6caca);
    }
    .barcode-validation-summary-main {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        min-width: 0;
    }
    .barcode-validation-summary-icon {
        width: 20px;
        height: 20px;
        flex: 0 0 20px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 18px;
        margin-top: 1px;
    }
    .barcode-validation-summary.is-valid .barcode-validation-summary-icon,
    .barcode-validation-summary.is-valid .barcode-validation-status {
        color: var(--status-success-fg, #134d13);
    }
    .barcode-validation-summary.is-invalid .barcode-validation-summary-icon,
    .barcode-validation-summary.is-invalid .barcode-validation-status {
        color: var(--status-error-fg, #861111);
    }
    .barcode-validation-status {
        display: block;
        font-size: 13px;
        font-weight: 700;
        line-height: 1.3;
    }
    .barcode-validation-summary-text {
        margin-top: 2px;
        color: var(--text-secondary);
        font-size: 12px;
        line-height: 1.4;
    }
    .barcode-validation-code {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 10px 12px;
        margin-bottom: 16px;
        border: 1px solid var(--border);
        border-radius: 2px;
        background: var(--table-header-bg, #f7f8fa);
        color: var(--text);
        overflow-wrap: anywhere;
    }
    .barcode-validation-code-main {
        min-width: 0;
        flex: 1;
    }
    .barcode-validation-code span {
        display: block;
        margin-bottom: 2px;
        color: var(--text-secondary);
        font-size: 11px;
        font-weight: 600;
    }
    .form-control.is-invalid {
        border-color: var(--danger) !important;
        background-color: #fffafa !important;
    }
    .field-error-text {
        display: none;
        color: var(--danger);
        font-size: 11px;
        font-weight: 600;
        margin-top: 4px;
    }
    .field-error-text.is-visible {
        display: block;
    }
    .gb-label-preview {
        border: 1.5px solid #1a1a1a;
        background: #ffffff;
        padding: 10px 12px;
        margin-bottom: 12px;
        border-radius: 2px;
    }
    .gb-label-preview-head {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 8px;
        margin-bottom: 8px;
        font-size: 10px;
        font-weight: 700;
        color: var(--text);
        border-bottom: 1px solid var(--border-light);
        padding-bottom: 5px;
    }
    .gb-label-preview-body {
        display: flex;
        align-items: center;
        gap: 12px;
    }
    .gb-label-preview-qr {
        width: 72px;
        height: 72px;
        flex-shrink: 0;
        border: 1px solid var(--border-light);
        background: #fff;
        display: block;
    }
    .gb-label-preview-meta {
        min-width: 0;
        flex: 1;
    }
    .gb-label-preview-code {
        font-size: 13px;
        font-weight: 700;
        color: var(--primary);
        overflow-wrap: anywhere;
    }
    .gb-label-preview-lot {
        font-size: 12px;
        font-weight: 700;
        color: var(--text);
        margin-top: 2px;
    }
    .gb-label-preview-detail {
        font-size: 12px;
        color: var(--text-secondary);
        margin-top: 3px;
        overflow-wrap: anywhere;
    }
    .gb-qr-qty-note {
        display: inline-block;
        padding: 2px 6px;
        border: 1px solid var(--border);
        background: var(--table-header-bg);
        color: var(--text-secondary);
        font-size: 10px;
        font-weight: 600;
        border-radius: 2px;
    }
    .barcode-validation-code strong {
        display: block;
        color: var(--primary);
        font-size: 15px;
        font-weight: 700;
        line-height: 1.35;
        letter-spacing: 0.01em;
    }
    .barcode-copy-btn {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        min-height: 30px;
        padding: 4px 10px;
        border: 1px solid var(--border);
        border-radius: 2px;
        background: #ffffff;
        color: var(--text);
        font-size: 12px;
        font-weight: 600;
        cursor: pointer;
        flex-shrink: 0;
    }
    .barcode-copy-btn:hover {
        background: var(--row-hover, #f0f0f0);
        border-color: var(--primary);
        color: var(--primary);
    }
    .barcode-copy-btn:focus-visible {
        outline: 2px solid var(--primary);
        outline-offset: 1px;
    }
    .barcode-validation-section-title {
        margin: 0 0 8px;
        color: var(--text);
        font-size: 13px;
        font-weight: 600;
    }
    .barcode-validation-meta {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        column-gap: 20px;
        margin: 0 0 16px;
        border-top: 1px solid var(--border-light);
    }
    .barcode-validation-meta-item {
        min-width: 0;
        padding: 8px 0;
        border-bottom: 1px solid var(--border-light);
    }
    .barcode-validation-meta-label {
        display: block;
        margin: 0 0 2px;
        color: var(--text-secondary);
        font-size: 11px;
    }
    .barcode-validation-meta-value {
        display: block;
        margin: 0;
        color: var(--text);
        font-size: 13px;
        font-weight: 600;
        overflow-wrap: anywhere;
    }
    .barcode-validation-meta-value.is-mono {
        font-family: inherit;
    }
    .barcode-validation-checks {
        list-style: none;
        margin: 0;
        padding: 0;
        border-top: 1px solid var(--border-light);
    }
    .barcode-validation-check {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 12px;
        padding: 9px 0;
        border-bottom: 1px solid var(--border-light);
    }
    .barcode-validation-check-main {
        display: flex;
        align-items: flex-start;
        gap: 8px;
        min-width: 0;
        flex: 1;
    }
    .barcode-validation-check-icon {
        font-size: 16px;
        line-height: 1.25;
        color: var(--status-error-fg, #861111);
        flex-shrink: 0;
    }
    .barcode-validation-check-label {
        color: var(--text);
        font-size: 13px;
        font-weight: 600;
    }
    .barcode-validation-check-detail {
        margin-top: 2px;
        color: var(--text-secondary);
        font-size: 12px;
        line-height: 1.4;
    }
    .barcode-validation-check-state {
        display: inline-block;
        padding: 2px 8px;
        border-radius: 2px;
        font-size: 11px;
        font-weight: 600;
        white-space: nowrap;
        flex-shrink: 0;
    }
    .barcode-validation-check.is-valid .barcode-validation-check-state {
        background: var(--status-success-bg, #d5f6c0);
        border: 1px solid var(--status-success-border, #9bd67b);
        color: var(--status-success-fg, #134d13);
    }
    .barcode-validation-check.is-invalid .barcode-validation-check-state {
        background: var(--status-error-bg, #f6caca);
        border: 1px solid var(--status-error-border, #e09f9f);
        color: var(--status-error-fg, #861111);
    }
    .barcode-validation-error {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        padding: 12px;
        border: 1px solid var(--status-error-border, #e09f9f);
        border-radius: 2px;
        background: var(--status-error-bg, #f6caca);
        color: var(--status-error-fg, #861111);
        font-size: 12px;
        line-height: 1.5;
    }
    .modal-header .btn-icon {
        min-width: 32px;
        min-height: 32px;
    }
    @media (max-width: 560px) {
        .barcode-validation-meta {
            grid-template-columns: 1fr;
        }
        .barcode-validation-code {
            flex-direction: column;
            align-items: flex-start;
        }
        .barcode-copy-btn {
            min-height: 40px;
        }
        .modal-header .btn-icon {
            min-width: 40px;
            min-height: 40px;
        }
    }
    .barcode-validation-error > i {
        padding-top: 1px;
        font-size: 20px;
    }
    .barcode-validation-error p {
        margin: 3px 0 0;
    }
    @media (max-width: 640px) {
        .barcode-validation-meta {
            grid-template-columns: minmax(0, 1fr);
        }
        .barcode-validation-check {
            grid-template-columns: 24px minmax(0, 1fr);
        }
        .barcode-validation-check-state {
            grid-column: 2;
        }
    }
</style>
@endpush

<div class="enterprise-toolbar">
    @if(auth()->user()->isAdmin())
        <button class="btn btn-primary" type="button" onclick="openAddBarcodeModal()">Add Barcode</button>
    @endif
    <button class="btn btn-icon" type="button" onclick="reloadTable()" title="Refresh">Refresh</button>
    <button class="btn btn-icon" type="button" onclick="resetFilters()" title="Reset">Reset</button>
    <div class="toolbar-sep"></div>
    <button class="btn btn-outline-primary" type="button" id="btnBatchGenerate" onclick="bulkGenerate()" title="Klik untuk info: Belum ada data Pending yang dipilih/ceklis">
        Generate Terpilih (Batch)
    </button>
    <button class="btn btn-outline-primary" type="button" id="btnBulkPrint" onclick="bulkPrint()" title="Klik untuk info: Belum ada data Approved yang dipilih/ceklis">
        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="width:14px;height:14px;vertical-align:middle;margin-right:3px;">
            <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
        </svg>
        Cetak Label Terpilih
    </button>
</div>

{{-- Filters --}}
<div class="card" style="border-top:0;display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;" data-filter-panel data-filter-reload="reloadTable">
    <div style="width:130px;">
        <label class="form-label">Plant</label>
        <select id="filterPlant" class="form-control">
            <option value="">All</option>
            @foreach($plants as $plant)
                <option value="{{ $plant->id }}">{{ $plant->name }}</option>
            @endforeach
        </select>
    </div>
    <div style="width:130px;">
        <label class="form-label">Location</label>
        <select id="filterLocation" style="display:none;">
            <option value="">All</option>
            @foreach($locations as $location)
                <option value="{{ $location->id }}">{{ $location->name }}</option>
            @endforeach
        </select>
        <button type="button" id="filterLocationTrigger" class="form-control srch-filter-trigger" onclick="openSrchFilterModal('location')">All</button>
    </div>
    <div style="width:140px;">
        <label class="form-label">Requester</label>
        <select id="filterRequester" style="display:none;">
            <option value="">All</option>
            @foreach($users as $user)
                <option value="{{ $user->id }}">{{ $user->name }}</option>
            @endforeach
        </select>
        <button type="button" id="filterRequesterTrigger" class="form-control srch-filter-trigger" onclick="openSrchFilterModal('requester')">All</button>
    </div>
    <div style="width:150px;">
        <label class="form-label">Material</label>
        <select id="filterMaterial" style="display:none;">
            <option value="">All</option>
            @foreach($materials as $material)
                <option value="{{ $material->material_code }}">{{ $material->material_code }} - {{ $material->material_name }}</option>
            @endforeach
        </select>
        <button type="button" id="filterMaterialTrigger" class="form-control srch-filter-trigger" onclick="openSrchFilterModal('material')">All</button>
    </div>
    <div style="width:120px;">
        <label class="form-label">Status</label>
        <select id="filterStatus" class="form-control">
            <option value="" selected>All</option>
            <option value="pending">Pending</option>
            <option value="approved">Approved</option>
            <option value="printed">Printed</option>
            <option value="rejected">Rejected</option>
        </select>
    </div>
    <button class="btn btn-primary" type="button" onclick="reloadTable()">Filter</button>
</div>

{{-- ─── Modal: Searchable Filter Location ─── --}}
<div id="srchFilterLocationModal" class="srch-filter-overlay" style="display:none;">
    <div class="srch-filter-content">
        <div class="srch-filter-header">
            <h3 style="margin:0;font-size:16px;font-weight:700;">Filter Location</h3>
            <button type="button" class="btn-icon" onclick="closeSrchFilterModal('location')">
                <svg fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" width="20" height="20"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <div class="srch-filter-search">
            <input type="text" id="srchFilterLocationInput" class="form-control" placeholder="Cari lokasi..." oninput="srchFilterSearch('location', this.value)">
        </div>
        <div class="srch-filter-list" id="srchFilterLocationList"></div>
    </div>
</div>

{{-- ─── Modal: Searchable Filter Requester ─── --}}
<div id="srchFilterRequesterModal" class="srch-filter-overlay" style="display:none;">
    <div class="srch-filter-content">
        <div class="srch-filter-header">
            <h3 style="margin:0;font-size:16px;font-weight:700;">Filter Requester</h3>
            <button type="button" class="btn-icon" onclick="closeSrchFilterModal('requester')">
                <svg fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" width="20" height="20"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <div class="srch-filter-search">
            <input type="text" id="srchFilterRequesterInput" class="form-control" placeholder="Cari requester..." oninput="srchFilterSearch('requester', this.value)">
        </div>
        <div class="srch-filter-list" id="srchFilterRequesterList"></div>
    </div>
</div>

{{-- ─── Modal: Searchable Filter Material ─── --}}
<div id="srchFilterMaterialModal" class="srch-filter-overlay" style="display:none;">
    <div class="srch-filter-content">
        <div class="srch-filter-header">
            <h3 style="margin:0;font-size:16px;font-weight:700;">Filter Material</h3>
            <button type="button" class="btn-icon" onclick="closeSrchFilterModal('material')">
                <svg fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" width="20" height="20"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <div class="srch-filter-search">
            <input type="text" id="srchFilterMaterialInput" class="form-control" placeholder="Cari material..." oninput="srchFilterSearch('material', this.value)">
        </div>
        <div class="srch-filter-list" id="srchFilterMaterialList"></div>
    </div>
</div>

{{-- DataTable --}}
<div class="table-container" style="border-top:0;">
    <table id="generateBarcodeTable" class="table-enterprise" style="width:100%;">
        <thead>
            <tr>
                <th style="width:32px;"><input type="checkbox" id="checkAll" title="Pilih semua"></th>
                <th>No</th>
                <th>Material</th>
                <th>Shape</th>
                <th>Size</th>
                <th>Lot Number</th>
                <th>Jumlah Label</th>
                <th>Plant / Location</th>
                <th>Requester</th>
                <th>Status</th>
                <th>Barcode Generated</th>
                <th>Tanggal</th>
                <th>Action</th>
            </tr>
        </thead>
    </table>
</div>

@if(auth()->user()->isAdmin())
<div class="modal-overlay" id="addBarcodeModal">
    <div class="modal-content" style="max-width:720px;">
        <div class="modal-header">
            <strong>Add Barcode</strong>
            <button class="btn-icon" type="button" onclick="closeModal('addBarcodeModal')">&times;</button>
        </div>
        <form id="addBarcodeForm" novalidate>
            <div class="modal-body">
                <div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;">
                    <div class="form-group">
                        <label class="form-label" for="addMaterial">Material</label>
                        <select id="addMaterial" name="material_code" class="form-control" required aria-describedby="add_material_code-error">
                            <option value="">Pilih Material</option>
                            @foreach($materials as $material)
                                <option value="{{ $material->material_code }}">{{ $material->material_code }} - {{ $material->material_name }}</option>
                            @endforeach
                        </select>
                        <div id="add_material_code-error" class="field-error-text" role="alert"></div>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="addShape">Shape</label>
                        <select id="addShape" name="shape_code" class="form-control" required onchange="syncAddDimensions()">
                            <option value="RF">flat (RF)</option>
                            <option value="RR">round (RR)</option>
                            <option value="RH">hollow (RH)</option>
                        </select>
                    </div>
                    <div class="form-group js-add-flat">
                        <label class="form-label" for="addThickness">Thickness</label>
                        <input id="addThickness" name="thickness" type="number" min="1" max="999" class="form-control" aria-describedby="add_thickness-error">
                        <div id="add_thickness-error" class="field-error-text" role="alert"></div>
                    </div>
                    <div class="form-group js-add-flat">
                        <label class="form-label" for="addWidth">Width</label>
                        <input id="addWidth" name="width" type="number" min="1" max="9999" class="form-control" aria-describedby="add_width-error">
                        <div id="add_width-error" class="field-error-text" role="alert"></div>
                    </div>
                    <div class="form-group js-add-hollow" style="display:none;">
                        <label class="form-label" for="addDOuter">D. Outer (OD)</label>
                        <input id="addDOuter" name="d_outer" type="number" min="1" max="999" class="form-control" disabled aria-describedby="add_d_outer-error">
                        <div id="add_d_outer-error" class="field-error-text" role="alert"></div>
                    </div>
                    <div class="form-group js-add-hollow" style="display:none;">
                        <label class="form-label" for="addDInner">D. Inner (ID)</label>
                        <input id="addDInner" name="d_inner" type="number" min="1" max="9999" class="form-control" disabled aria-describedby="add_d_inner-error">
                        <div id="add_d_inner-error" class="field-error-text" role="alert"></div>
                    </div>
                    <div class="form-group js-add-round" style="display:none;">
                        <label class="form-label" for="addDiameter">Diameter</label>
                        <input id="addDiameter" name="diameter" type="number" min="1" max="999" class="form-control" disabled aria-describedby="add_diameter-error">
                        <div id="add_diameter-error" class="field-error-text" role="alert"></div>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="addLength">Length</label>
                        <input id="addLength" name="length" type="number" min="1" class="form-control" required aria-describedby="add_length-error">
                        <div id="add_length-error" class="field-error-text" role="alert"></div>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="addLotNumber">Lot Number</label>
                        <input id="addLotNumber" name="lot_number" type="text" maxlength="255" class="form-control" required aria-describedby="add_lot_number-error">
                        <div id="add_lot_number-error" class="field-error-text" role="alert"></div>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="addPrintCount">Jumlah Label</label>
                        <input id="addPrintCount" name="print_count" type="number" min="1" value="1" class="form-control" required aria-describedby="add_print_count-error">
                        <div id="add_print_count-error" class="field-error-text" role="alert"></div>
                        <small style="color:var(--text-muted);">Qty QR selalu 1.</small>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="addPlant">Plant</label>
                        <select id="addPlant" name="plant_id" class="form-control" required onchange="syncAddLocations()" aria-describedby="add_plant_id-error">
                            <option value="">Pilih Plant</option>
                            @foreach($plants as $plant)<option value="{{ $plant->id }}">{{ $plant->name }}</option>@endforeach
                        </select>
                        <div id="add_plant_id-error" class="field-error-text" role="alert"></div>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="addLocation">Location</label>
                        <select id="addLocation" name="location_id" class="form-control" required
                            data-searchable-location data-search-title="Pilih Location" aria-describedby="add_location_id-error">
                            <option value="">Pilih Plant terlebih dahulu</option>
                        </select>
                        <div id="add_location_id-error" class="field-error-text" role="alert"></div>
                    </div>
                </div>
                <div id="addBarcodeError" style="display:none;color:var(--danger);font-size:12px;margin-top:8px;" role="alert"></div>
            </div>
            <div class="modal-footer">
                <button class="btn" type="button" onclick="closeModal('addBarcodeModal')">Batal</button>
                <button class="btn btn-primary" type="submit" id="btnSaveBarcode">Save</button>
            </div>
        </form>
    </div>
</div>
@endif

{{-- ─── MODAL: Cek Validitas ─── --}}
<div class="modal-overlay" id="validateModal">
    <div class="modal-content barcode-validation-modal" role="dialog" aria-modal="true" aria-labelledby="validateModalTitle" tabindex="-1">
        <div class="modal-header">
            <strong id="validateModalTitle">Cek Validitas Barcode</strong>
            <button class="btn-icon" type="button" aria-label="Tutup dialog" onclick="closeModal('validateModal')">
                <svg aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>
        <div class="modal-body" id="validateModalBody">
            <div class="barcode-validation-loading">
                <div class="loading-equalizer">
                    <div class="bar"></div><div class="bar"></div><div class="bar"></div>
                    <div class="bar"></div><div class="bar"></div>
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn" type="button" onclick="closeModal('validateModal')">Tutup</button>
        </div>
    </div>
</div>

{{-- ─── MODAL: Generate ─── --}}
<div class="modal-overlay" id="generateModal">
    <div class="modal-content" style="max-width:460px;" role="dialog" aria-modal="true" aria-labelledby="generateModalTitle" tabindex="-1">
        <div class="modal-header">
            <strong id="generateModalTitle">Generate Barcode</strong>
            <button class="btn-icon" type="button" aria-label="Tutup dialog" onclick="closeModal('generateModal')">
                <svg aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>
        <div class="modal-body">
            <div id="generateModalInfo"></div>
            <div class="form-group">
                <label class="form-label" for="inputPrintCount">Jumlah Label Dicetak (pcs)</label>
                <input type="number" id="inputPrintCount" class="form-control" min="1" step="1" value="1" required aria-describedby="inputPrintCount-error" style="font-weight: 700; color: var(--primary);">
                <div id="inputPrintCount-error" class="field-error-text" role="alert"></div>
                <small style="display:block;margin-top:4px;color:var(--text-secondary);">Hanya mengubah jumlah lembar label yang dicetak. Qty di dalam QR tetap 1.</small>
            </div>
            <div id="generateModalError" style="display:none;color:var(--danger);font-size:12px;margin-top:6px;" role="alert"></div>
        </div>
        <div class="modal-footer">
            <button class="btn" type="button" onclick="closeModal('generateModal')">Batal</button>
            <button class="btn btn-primary" type="button" id="btnConfirmGenerate" onclick="confirmGenerate()">
                Generate &amp; Approve
            </button>
        </div>
    </div>
</div>

{{-- ─── MODAL: Hasil Generate ─── --}}
<div class="modal-overlay" id="resultModal">
    <div class="modal-content" style="max-width:480px;" role="dialog" aria-modal="true" aria-labelledby="resultModalTitle" tabindex="-1">
        <div class="modal-header">
            <strong id="resultModalTitle">Barcode Berhasil Di-Generate</strong>
            <button class="btn-icon" type="button" aria-label="Tutup dialog" onclick="closeModal('resultModal')">
                <svg aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>
        <div class="modal-body" id="resultModalBody"></div>
        <div class="modal-footer">
            <button class="btn" type="button" onclick="closeModal('resultModal');reloadTable();">Tutup</button>
            <a class="btn btn-primary" id="btnPrintLabel" href="#" target="_blank">
                <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
                </svg>
                Cetak Label PDF
            </a>
        </div>
    </div>
</div>

@push('scripts')
<script>
const ROUTES = {
    datatable:  '{{ route('admin.api.generate-barcode') }}',
    store:      '{{ route('admin.api.generate-barcode.store') }}',
    validate:   (id) => `/admin/api/generate-barcode/${id}/validate`,
    generate:   (id) => `/admin/api/generate-barcode/${id}/generate`,
    label:          (id) => `/admin/generate-barcode/${id}/label`,
    labelBulk:      '{{ route('admin.generate-barcode.label-bulk') }}',
    batchGenerate:  '{{ route('admin.api.generate-barcode.batch-generate') }}',
};

const CSRF = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

let currentRequestId = null;
let gbTable = null;

// ─── DataTable Init ───
document.addEventListener('DOMContentLoaded', function () {
    gbTable = $('#generateBarcodeTable').DataTable({
        processing: true,
        serverSide: true,
        ajax: {
            url: ROUTES.datatable,
            data: function (d) {
                d.filter_plant     = document.getElementById('filterPlant').value;
                d.filter_location  = document.getElementById('filterLocation').value;
                d.filter_requester = document.getElementById('filterRequester').value;
                d.filter_material  = document.getElementById('filterMaterial').value;
                d.filter_status    = document.getElementById('filterStatus').value;
            },
        },
        language: { processing: '<div class="loading-equalizer"><div class="bar"></div><div class="bar"></div><div class="bar"></div><div class="bar"></div><div class="bar"></div></div>' },
        columns: [
            { data: null, orderable: false, render: (d) => ['pending', 'approved', 'printed'].includes(d.status) ? `<input type="checkbox" class="row-check" value="${d.id}" data-id="${d.id}" data-status="${d.status}">` : '' },
            { data: 'no', orderable: false },
            { data: null, render: (d) => `<strong>${d.material_code}</strong><br><span style="color:var(--text-secondary);font-size:11px;">${d.material_name}</span>` },
            { data: 'shape_name' },
            { data: 'size', className: 'mono' },
            { data: 'lot_number', className: 'mono' },
            { data: 'print_count' },
            { data: null, render: (d) => `${d.plant}<br><span style="color:var(--text-secondary);font-size:11px;">${d.location}</span>` },
            { data: 'requester' },
            { data: 'status', render: (d) => statusBadge(d) },
            { data: null, render: (d) => d.generated_barcode_material
                ? `<span class="mono" style="font-size:10px;">${d.generated_barcode_material}</span>`
                : '<span style="color:var(--text-muted);">-</span>' },
            { data: 'created_at' },
            { data: null, orderable: false, render: (d) => actionButtons(d) },
        ],
        pageLength: 25,
        order: [[1, 'desc']],
        drawCallback: function () {
            updateBulkPrintBtn();
        },
    });

    // Check-all
    document.getElementById('checkAll').addEventListener('change', function () {
        document.querySelectorAll('.row-check').forEach(cb => cb.checked = this.checked);
        updateBulkPrintBtn();
    });

    document.querySelector('#generateBarcodeTable').addEventListener('change', function (e) {
        if (e.target.classList.contains('row-check')) updateBulkPrintBtn();
    });
});

function statusBadge(status) {
    const map = {
        pending:  '<span class="badge badge-pending">Pending</span>',
        approved: '<span class="badge badge-valid">Approved</span>',
        printed:  '<span class="badge badge-valid">Printed</span>',
        rejected: '<span class="badge badge-invalid">Rejected</span>',
    };
    return map[status] || status;
}

function actionButtons(d) {
    let btns = '';
    if (d.status === 'pending') {
        btns += `<button class="btn" style="font-size:11px;padding:2px 7px;margin-right:2px;" onclick="openValidate(${d.id})">Cek Validitas</button>`;
        btns += `<button class="btn btn-primary" style="font-size:11px;padding:2px 7px;margin-right:2px;" onclick="openGenerate(${d.id},'${escHtml(d.material_code)}','${escHtml(d.lot_number)}','${escHtml(d.size)}')">Generate</button>`;
    } else if (d.status === 'approved' || d.status === 'printed') {
        btns += `<a class="btn btn-primary" style="font-size:11px;padding:2px 7px;" href="${ROUTES.label(d.id)}" target="_blank">${d.status === 'printed' ? 'Reprint' : 'Cetak Label'}</a>`;
    }
    return btns;
}

function escHtml(s) {
    return String(s).replace(/'/g, "\\'").replace(/"/g, '&quot;');
}

function reloadTable() {
    if (gbTable) gbTable.ajax.reload(null, false);
}

function resetFilters() {
    document.getElementById('filterPlant').value  = '';
    document.getElementById('filterStatus').value = '';
    _srchFilterReset('location');
    _srchFilterReset('requester');
    _srchFilterReset('material');
    window.StoClearableFilters?.syncAll();
    reloadTable();
}

const addBarcodeFieldTargets = {
    material_code: () => document.getElementById('addMaterial'),
    thickness: () => document.getElementById('addThickness'),
    width: () => document.getElementById('addWidth'),
    d_outer: () => document.getElementById('addDOuter'),
    d_inner: () => document.getElementById('addDInner'),
    diameter: () => document.getElementById('addDiameter'),
    length: () => document.getElementById('addLength'),
    lot_number: () => document.getElementById('addLotNumber'),
    print_count: () => document.getElementById('addPrintCount'),
    plant_id: () => document.getElementById('addPlant'),
    location_id: () => {
        const select = document.getElementById('addLocation');
        const next = select?.nextElementSibling;
        return next && next.classList.contains('sto-location-select-trigger') ? next : select;
    },
};

function setAddFieldError(field, message) {
    const errorEl = document.getElementById(`add_${field}-error`);
    const target = addBarcodeFieldTargets[field]?.();
    if (errorEl) {
        errorEl.textContent = message;
        errorEl.classList.add('is-visible');
    }
    if (target) {
        target.classList.add('is-invalid');
        target.setAttribute('aria-invalid', 'true');
    }
    return target;
}

function clearAddFieldError(field) {
    const errorEl = document.getElementById(`add_${field}-error`);
    const target = addBarcodeFieldTargets[field]?.();
    if (errorEl) {
        errorEl.textContent = '';
        errorEl.classList.remove('is-visible');
    }
    if (target) {
        target.classList.remove('is-invalid');
        target.removeAttribute('aria-invalid');
    }
}

function clearAllAddFieldErrors() {
    Object.keys(addBarcodeFieldTargets).forEach(clearAddFieldError);
}

function validateAddBarcodeClient() {
    clearAllAddFieldErrors();
    const invalidTargets = [];
    const shapeCode = document.getElementById('addShape')?.value || 'RF';

    if (!document.getElementById('addMaterial')?.value) {
        invalidTargets.push(setAddFieldError('material_code', 'Nama Material wajib dipilih.'));
    }

    if (shapeCode === 'RF') {
        const t = Number(document.getElementById('addThickness')?.value);
        const w = Number(document.getElementById('addWidth')?.value);
        if (!document.getElementById('addThickness')?.value || !Number.isInteger(t) || t < 1 || t > 999) {
            invalidTargets.push(setAddFieldError('thickness', 'Thickness wajib diisi antara 1 hingga 999 untuk jenis flat.'));
        }
        if (!document.getElementById('addWidth')?.value || !Number.isInteger(w) || w < 1 || w > 9999) {
            invalidTargets.push(setAddFieldError('width', 'Width wajib diisi antara 1 hingga 9999 untuk jenis flat.'));
        }
    } else if (shapeCode === 'RH') {
        const outerRaw = document.getElementById('addDOuter')?.value;
        const innerRaw = document.getElementById('addDInner')?.value;
        const dOuter = Number(outerRaw);
        const dInner = Number(innerRaw);
        const outerValid = Boolean(outerRaw) && Number.isInteger(dOuter) && dOuter >= 1 && dOuter <= 999;
        const innerValid = Boolean(innerRaw) && Number.isInteger(dInner) && dInner >= 1 && dInner <= 9999;
        if (!outerValid) {
            invalidTargets.push(setAddFieldError('d_outer', 'D. Outer (OD) wajib diisi antara 1 hingga 999 untuk jenis hollow.'));
        }
        if (!innerValid) {
            invalidTargets.push(setAddFieldError('d_inner', 'D. Inner (ID) wajib diisi antara 1 hingga 9999 untuk jenis hollow.'));
        }
        if (outerValid && innerValid && dInner >= dOuter) {
            invalidTargets.push(setAddFieldError('d_inner', 'D. Inner (ID) harus lebih kecil dari D. Outer (OD).'));
        }
    } else if (shapeCode === 'RR') {
        const d = Number(document.getElementById('addDiameter')?.value);
        if (!document.getElementById('addDiameter')?.value || !Number.isInteger(d) || d < 1 || d > 999) {
            invalidTargets.push(setAddFieldError('diameter', 'Diameter wajib diisi antara 1 hingga 999 untuk jenis round.'));
        }
    }

    const lenEl = document.getElementById('addLength');
    const lenVal = Number(lenEl?.value);
    if (!lenEl?.value || !Number.isInteger(lenVal) || lenVal < 1 || lenVal > 9999) {
        invalidTargets.push(setAddFieldError('length', 'Length wajib diisi antara 1 hingga 9999.'));
    }

    const lotEl = document.getElementById('addLotNumber');
    if (!String(lotEl?.value || '').trim()) {
        invalidTargets.push(setAddFieldError('lot_number', 'Lot Number wajib diisi.'));
    }

    const printEl = document.getElementById('addPrintCount');
    const printVal = Number(printEl?.value);
    if (!printEl?.value || !Number.isInteger(printVal) || printVal < 1) {
        invalidTargets.push(setAddFieldError('print_count', 'Jumlah Label minimal 1.'));
    }

    if (!document.getElementById('addPlant')?.value) {
        invalidTargets.push(setAddFieldError('plant_id', 'Plant wajib dipilih.'));
    }

    if (!document.getElementById('addLocation')?.value) {
        invalidTargets.push(setAddFieldError('location_id', document.getElementById('addPlant')?.value ? 'Location wajib dipilih.' : 'Pilih Plant lalu pilih Location.'));
    }

    const firstInvalid = invalidTargets.find(Boolean);
    if (firstInvalid) {
        const errorBox = document.getElementById('addBarcodeError');
        errorBox.textContent = `Mohon lengkapi ${invalidTargets.length} kolom wajib yang ditandai merah.`;
        errorBox.style.display = 'block';
        firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
        firstInvalid.focus({ preventScroll: true });
        return false;
    }

    return true;
}

function openAddBarcodeModal() {
    const form = document.getElementById('addBarcodeForm');
    form.reset();
    clearAllAddFieldErrors();
    document.getElementById('addBarcodeError').style.display = 'none';
    syncAddDimensions();
    syncAddLocations();
    openModal('addBarcodeModal');
}

function syncAddDimensions() {
    const shapeCode = document.getElementById('addShape')?.value || 'RF';
    const groups = {
        RF: { selector: '.js-add-flat', inputs: { addThickness: 'thickness', addWidth: 'width' } },
        RH: { selector: '.js-add-hollow', inputs: { addDOuter: 'd_outer', addDInner: 'd_inner' } },
        RR: { selector: '.js-add-round', inputs: { addDiameter: 'diameter' } },
    };

    Object.entries(groups).forEach(([code, cfg]) => {
        const active = code === shapeCode;
        document.querySelectorAll(cfg.selector).forEach(el => {
            el.style.display = active ? 'block' : 'none';
        });
        Object.entries(cfg.inputs).forEach(([inputId, field]) => {
            const input = document.getElementById(inputId);
            if (!input) return;
            input.disabled = !active;
            if (!active) {
                input.value = '';
                clearAddFieldError(field);
            }
        });
    });
}

['addMaterial', 'addPlant', 'addLocation'].forEach(id => {
    const fieldMap = { addMaterial: 'material_code', addPlant: 'plant_id', addLocation: 'location_id' };
    document.getElementById(id)?.addEventListener('change', () => clearAddFieldError(fieldMap[id]));
});
['addThickness', 'addWidth', 'addDOuter', 'addDInner', 'addDiameter', 'addLength', 'addLotNumber', 'addPrintCount'].forEach(id => {
    const fieldMap = {
        addThickness: 'thickness', addWidth: 'width', addDOuter: 'd_outer', addDInner: 'd_inner',
        addDiameter: 'diameter', addLength: 'length', addLotNumber: 'lot_number', addPrintCount: 'print_count',
    };
    document.getElementById(id)?.addEventListener('input', () => clearAddFieldError(fieldMap[id]));
});

let addLocationRequest = null;

async function syncAddLocations() {
    const plantId = document.getElementById('addPlant')?.value || '';
    const select = document.getElementById('addLocation');
    if (!select) return;
    clearAddFieldError('location_id');

    addLocationRequest?.abort();
    select.replaceChildren(new Option(
        plantId ? 'Memuat Location...' : 'Pilih Plant terlebih dahulu',
        '',
    ));
    select.disabled = true;
    window.StoSearchableLocationSelect?.refresh(select);

    if (!plantId) return;

    const requestController = new AbortController();
    addLocationRequest = requestController;

    try {
        const url = new URL(@json(route('admin.api.generate-barcode.locations')), window.location.origin);
        url.searchParams.set('plant_id', plantId);
        const response = await fetch(url, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
            signal: requestController.signal,
        });
        const payload = await response.json();
        if (!response.ok) throw payload;
        if (document.getElementById('addPlant')?.value !== plantId) return;

        select.replaceChildren(new Option(
            payload.data.length ? 'Pilih Location' : 'Location tidak tersedia',
            '',
        ));
        payload.data.forEach(location => {
            select.appendChild(new Option(location.name, location.id));
        });
        select.disabled = payload.data.length === 0;
        select.dispatchEvent(new Event('change', { bubbles: true }));
    } catch (error) {
        if (error.name === 'AbortError') return;
        select.replaceChildren(new Option('Gagal memuat Location', ''));
        select.disabled = true;
        window.StoSearchableLocationSelect?.refresh(select);
        showToast(error.message || 'Location gagal dimuat.', 'error');
    } finally {
        if (addLocationRequest === requestController) addLocationRequest = null;
    }
}

document.getElementById('addBarcodeForm')?.addEventListener('submit', async function (event) {
    event.preventDefault();
    const button = document.getElementById('btnSaveBarcode');
    const errorBox = document.getElementById('addBarcodeError');
    errorBox.style.display = 'none';

    if (!validateAddBarcodeClient()) {
        return;
    }

    button.disabled = true;

    try {
        const response = await fetch(ROUTES.store, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': CSRF, 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify(Object.fromEntries(new FormData(this).entries())),
        });
        const payload = await response.json();
        if (!response.ok) throw payload;
        closeModal('addBarcodeModal');
        showToast(payload.message, 'success');
        reloadTable();
    } catch (error) {
        const fieldErrors = error?.errors || {};
        const invalidTargets = [];
        Object.entries(fieldErrors).forEach(([field, messages]) => {
            if (messages?.[0] && addBarcodeFieldTargets[field]) {
                invalidTargets.push(setAddFieldError(field, messages[0]));
            }
        });
        const firstTarget = invalidTargets.find(Boolean);
        if (firstTarget) {
            firstTarget.scrollIntoView({ behavior: 'smooth', block: 'center' });
            firstTarget.focus({ preventScroll: true });
        }
        errorBox.textContent = error.message || Object.values(fieldErrors)[0]?.[0] || 'Gagal menambahkan barcode.';
        errorBox.style.display = 'block';
    } finally {
        button.disabled = false;
    }
});

// ─── Searchable Filter Modals ───
const _srchFilterCfg = {
    location: {
        selectId: 'filterLocation', triggerId: 'filterLocationTrigger',
        modalId: 'srchFilterLocationModal', inputId: 'srchFilterLocationInput',
        listId: 'srchFilterLocationList', placeholder: 'All',
    },
    requester: {
        selectId: 'filterRequester', triggerId: 'filterRequesterTrigger',
        modalId: 'srchFilterRequesterModal', inputId: 'srchFilterRequesterInput',
        listId: 'srchFilterRequesterList', placeholder: 'All',
    },
    material: {
        selectId: 'filterMaterial', triggerId: 'filterMaterialTrigger',
        modalId: 'srchFilterMaterialModal', inputId: 'srchFilterMaterialInput',
        listId: 'srchFilterMaterialList', placeholder: 'All',
    },
};

function _srchFilterBuildList(type) {
    const cfg = _srchFilterCfg[type];
    const select = document.getElementById(cfg.selectId);
    const list = document.getElementById(cfg.listId);
    list.innerHTML = '';
    Array.from(select.options).forEach(opt => {
        const div = document.createElement('div');
        div.className = 'srch-filter-item' + (opt.selected ? ' active' : '');
        div.dataset.value = opt.value;
        div.dataset.label = opt.text;
        div.textContent = opt.value === '' ? ' All ' : opt.text;
        div.onclick = () => srchFilterSelect(type, opt.value, opt.value === '' ? cfg.placeholder : opt.text);
        list.appendChild(div);
    });
}

function openSrchFilterModal(type) {
    const cfg = _srchFilterCfg[type];
    _srchFilterBuildList(type);
    const modal = document.getElementById(cfg.modalId);
    modal.style.display = 'flex';
    const input = document.getElementById(cfg.inputId);
    input.value = '';
    srchFilterSearch(type, '');
    input.focus();
    setTimeout(() => {
        const active = modal.querySelector('.srch-filter-item.active');
        if (active) active.scrollIntoView({ block: 'center', behavior: 'smooth' });
    }, 50);
}

function closeSrchFilterModal(type) {
    document.getElementById(_srchFilterCfg[type].modalId).style.display = 'none';
}

function srchFilterSelect(type, value, label) {
    const cfg = _srchFilterCfg[type];
    const select = document.getElementById(cfg.selectId);
    select.value = value;
    const trigger = document.getElementById(cfg.triggerId);
    trigger.textContent = label;
    trigger.classList.toggle('has-value', value !== '');
    window.StoClearableFilters?.syncAll();
    closeSrchFilterModal(type);
}

function srchFilterSearch(type, query) {
    const lq = query.toLowerCase();
    document.querySelectorAll(`#${_srchFilterCfg[type].listId} .srch-filter-item`).forEach(item => {
        item.style.display = item.dataset.label.toLowerCase().includes(lq) ? '' : 'none';
    });
}

function _srchFilterReset(type) {
    const cfg = _srchFilterCfg[type];
    const select = document.getElementById(cfg.selectId);
    select.value = '';
    const trigger = document.getElementById(cfg.triggerId);
    trigger.textContent = cfg.placeholder;
    trigger.classList.remove('has-value');
    window.StoClearableFilters?.syncAll();
}

['location', 'requester', 'material'].forEach(type => {
    const modal = document.getElementById(_srchFilterCfg[type].modalId);
    if (modal) modal.addEventListener('click', e => { if (e.target === modal) closeSrchFilterModal(type); });
});

// ─── Bulk Print & Batch Actions ───
function updateBulkPrintBtn() {
    const checkedPending = document.querySelectorAll('.row-check:checked[data-status="pending"]').length;
    const checkedApproved = document.querySelectorAll('.row-check:checked[data-status="approved"], .row-check:checked[data-status="printed"]').length;

    const btnBatchGen = document.getElementById('btnBatchGenerate');
    if (btnBatchGen) {
        btnBatchGen.className = checkedPending > 0 ? 'btn btn-primary' : 'btn btn-outline-primary';
        btnBatchGen.style.opacity = checkedPending > 0 ? '1' : '0.85';
        btnBatchGen.title = checkedPending > 0 
            ? `Generate ${checkedPending} request terpilih` 
            : 'Klik untuk info: Belum ada data berstatus Pending yang dipilih/ceklis';
        btnBatchGen.innerHTML = checkedPending > 0
            ? 'Generate Terpilih (' + checkedPending + ')'
            : 'Generate Terpilih (Batch)';
    }

    const btnPrint = document.getElementById('btnBulkPrint');
    if (btnPrint) {
        btnPrint.className = checkedApproved > 0 ? 'btn btn-primary' : 'btn btn-outline-primary';
        btnPrint.style.opacity = checkedApproved > 0 ? '1' : '0.85';
        btnPrint.title = checkedApproved > 0 
            ? `Cetak ${checkedApproved} label terpilih` 
            : 'Klik untuk info: Belum ada data berstatus Approved yang dipilih/ceklis';
        btnPrint.innerHTML = checkedApproved > 0
            ? `<svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="width:14px;height:14px;vertical-align:middle;margin-right:3px;"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg> Cetak Label Terpilih (${checkedApproved})`
            : `<svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="width:14px;height:14px;vertical-align:middle;margin-right:3px;"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg> Cetak Label Terpilih`;
    }

}

function bulkPrint() {
    const ids = Array.from(document.querySelectorAll('.row-check:checked[data-status="approved"], .row-check:checked[data-status="printed"]')).map(cb => cb.value);
    if (!ids.length) {
        Swal.fire({
            icon: 'info',
            title: 'Belum Ada Label Terpilih',
            html: 'Silakan <b>centang (ceklis)</b> kotak pada kolom kiri minimal satu data request yang berstatus <b style="color:#059669;">Approved</b> di tabel bawah terlebih dahulu untuk dicetak.',
            confirmButtonText: 'Mengerti',
            confirmButtonColor: '#1F5FA6'
        });
        return;
    }

    confirmAction(`Cetak ${ids.length} label QR sekaligus?`, function () {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = ROUTES.labelBulk;
        form.target = '_blank';

        const csrf = document.createElement('input');
        csrf.type  = 'hidden';
        csrf.name  = '_token';
        csrf.value = CSRF;
        form.appendChild(csrf);

        ids.forEach(id => {
            const inp = document.createElement('input');
            inp.type  = 'hidden';
            inp.name  = 'ids[]';
            inp.value = id;
            form.appendChild(inp);
        });

        document.body.appendChild(form);
        form.submit();
        document.body.removeChild(form);
    });
}

function bulkGenerate() {
    const pendingIds = Array.from(document.querySelectorAll('.row-check:checked[data-status="pending"]')).map(cb => cb.value);
    if (!pendingIds.length) {
        Swal.fire({
            icon: 'info',
            title: 'Belum Ada Request Terpilih',
            html: 'Silakan <b>centang (ceklis)</b> kotak pada kolom kiri minimal satu data request yang berstatus <b style="color:#d97706;">Pending</b> di tabel bawah sebelum melakukan Generate Batch.',
            confirmButtonText: 'Mengerti',
            confirmButtonColor: '#1F5FA6'
        });
        return;
    }

    Swal.fire({
        title: 'Batch Generate Barcode',
        text: `Proses generate untuk ${pendingIds.length} request terpilih`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Proses Batch (Qty 1)',
        cancelButtonText: 'Batal',
        confirmButtonColor: '#1F5FA6'
    }).then((result) => {
        if (result.isConfirmed) {
            document.getElementById('btnBatchGenerate').disabled = true;
            fetch(ROUTES.batchGenerate, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': CSRF, 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({ ids: pendingIds, qty: 1 })
            })
            .then(r => r.json())
            .then(data => {
                document.getElementById('btnBatchGenerate').disabled = false;
                if (data.success) {
                    Swal.fire({ icon: 'success', title: 'Berhasil', text: data.message, timer: 2500, showConfirmButton: false });
                    reloadTable();
                } else {
                    Swal.fire({ icon: 'error', title: 'Gagal', text: data.message || 'Gagal memproses batch.' });
                }
            })
            .catch(() => {
                document.getElementById('btnBatchGenerate').disabled = false;
                Swal.fire({ icon: 'error', title: 'Error', text: 'Terjadi kesalahan sistem.' });
            });
        }
    });
}

// ─── Modal helpers ───
const modalTriggerMap = new Map();

function getFocusableInModal(overlay) {
    return Array.from(overlay.querySelectorAll(
        'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
    )).filter(el => el.offsetParent !== null);
}

function openModal(id) {
    const overlay = document.getElementById(id);
    if (!overlay) return;
    if (document.activeElement instanceof HTMLElement) {
        modalTriggerMap.set(id, document.activeElement);
    }
    overlay.classList.add('active');
    const dialog = overlay.querySelector('.modal-content') || overlay;
    requestAnimationFrame(() => {
        const focusables = getFocusableInModal(overlay);
        (focusables[0] || dialog).focus();
    });
}

function closeModal(id) {
    const overlay = document.getElementById(id);
    if (!overlay) return;
    overlay.classList.remove('active');
    const trigger = modalTriggerMap.get(id);
    modalTriggerMap.delete(id);
    if (trigger && trigger.isConnected) {
        trigger.focus();
    }
}

document.addEventListener('keydown', (event) => {
    const activeModals = Array.from(document.querySelectorAll('.modal-overlay.active'));
    if (!activeModals.length) return;
    const topModal = activeModals[activeModals.length - 1];

    if (event.key === 'Escape') {
        event.preventDefault();
        closeModal(topModal.id);
        return;
    }

    if (event.key === 'Tab') {
        const focusables = getFocusableInModal(topModal);
        if (!focusables.length) {
            event.preventDefault();
            return;
        }
        const first = focusables[0];
        const last = focusables[focusables.length - 1];
        if (event.shiftKey && (document.activeElement === first || !topModal.contains(document.activeElement))) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && (document.activeElement === last || !topModal.contains(document.activeElement))) {
            event.preventDefault();
            first.focus();
        }
    }
});

document.querySelectorAll('.modal-overlay').forEach((overlay) => {
    overlay.addEventListener('click', (event) => {
        if (event.target === overlay) {
            closeModal(overlay.id);
        }
    });
});

function copyBarcodeValue(btn, text) {
    if (!text) return;
    const done = () => {
        const original = btn.textContent;
        btn.textContent = 'Tersalin';
        setTimeout(() => { btn.textContent = original; }, 1400);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(done).catch(() => {});
    }
}

// ─── Cek Validitas ───
function validationLoadingMarkup() {
    return `
        <div class="barcode-validation-loading" role="status" aria-live="polite">
            <div>
                <div class="loading-equalizer" aria-hidden="true">
                    <div class="bar"></div><div class="bar"></div><div class="bar"></div>
                    <div class="bar"></div><div class="bar"></div>
                </div>
                <span class="sr-only">Memuat hasil validasi barcode</span>
            </div>
        </div>
    `;
}

function escapeValidationHtml(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function validationErrorMarkup(message) {
    return `
        <div class="barcode-validation-error" role="alert">
            <i class="bx bx-error-circle" aria-hidden="true"></i>
            <div>
                <strong>Validasi tidak dapat dimuat</strong>
                <p>${escapeValidationHtml(message || 'Terjadi kesalahan saat memuat validasi barcode.')}</p>
            </div>
        </div>
    `;
}

function validationResponseMessage(payload, fallback) {
    if (payload?.message) {
        return payload.message;
    }

    if (payload?.errors && typeof payload.errors === 'object') {
        const firstError = Object.values(payload.errors).flat().find(Boolean);
        if (firstError) {
            return firstError;
        }
    }

    return fallback;
}

async function openValidate(requestId) {
    currentRequestId = requestId;
    const modalBody = document.getElementById('validateModalBody');
    modalBody.innerHTML = validationLoadingMarkup();
    openModal('validateModal');

    try {
        const response = await fetch(ROUTES.validate(requestId), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-CSRF-TOKEN': CSRF,
                'Content-Type': 'application/json',
                'Accept': 'application/json',
            },
        });
        const payload = await response.json().catch(() => ({}));

        if (!response.ok) {
            throw new Error(validationResponseMessage(
                payload,
                `Validasi gagal diproses (HTTP ${response.status}).`,
            ));
        }

        renderValidateResult(payload);
    } catch (error) {
        modalBody.innerHTML = validationErrorMarkup(error.message);
    }
}

function renderValidateResult(data) {
    const requestData = data.request_data || {};
    const isValid = Boolean(data.success);
    const checks = Array.isArray(data.checks) ? data.checks : [];
    const failedChecks = checks.filter(check => !check.ok).length;
    const summaryClass = isValid ? 'is-valid' : 'is-invalid';
    const summaryIcon = isValid ? 'bx-check-circle' : 'bx-x-circle';
    const statusText = isValid ? 'VALID' : 'TIDAK VALID';
    const summaryText = isValid
        ? 'Barcode memenuhi seluruh pemeriksaan yang dipersyaratkan.'
        : `${failedChecks || 1} pemeriksaan belum memenuhi persyaratan.`;
    const material = [requestData.material_code, requestData.material_name].filter(Boolean).join(' - ') || '-';
    const barcodeMaterial = data.barcode_material || requestData.barcode_material || '-';
    const metadata = [
        ['Material', material, false],
        ['Shape', requestData.shape_name || '-', false],
        ['Size', requestData.size || '-', true],
        ['Lot', requestData.lot_number || '-', true],
        ['Jumlah Label', `${requestData.print_count || 1} label`, false],
        ['Plant', requestData.plant || '-', false],
        ['Location', requestData.location || '-', false],
    ];

    const metadataHtml = metadata.map(([label, value, isMono]) => `
        <div class="barcode-validation-meta-item">
            <dt class="barcode-validation-meta-label">${escapeValidationHtml(label)}</dt>
            <dd class="barcode-validation-meta-value${isMono ? ' is-mono' : ''}">
                ${escapeValidationHtml(value)}
            </dd>
        </div>
    `).join('');

    const checksHtml = checks.length
        ? checks.map(check => {
            const checkValid = Boolean(check.ok);
            const checkClass = checkValid ? 'is-valid' : 'is-invalid';

            return `
                <li class="barcode-validation-check ${checkClass}">
                    <div class="barcode-validation-check-main">
                        ${checkValid ? '' : '<i class="bx bx-x-circle barcode-validation-check-icon" aria-hidden="true"></i>'}
                        <div>
                            <div class="barcode-validation-check-label">${escapeValidationHtml(check.label || 'Pemeriksaan')}</div>
                            <div class="barcode-validation-check-detail">${escapeValidationHtml(check.detail || '-')}</div>
                        </div>
                    </div>
                    <span class="barcode-validation-check-state">${checkValid ? 'Valid' : 'Tidak Valid'}</span>
                </li>
            `;
        }).join('')
        : `
            <li class="barcode-validation-check is-invalid">
                <div class="barcode-validation-check-main">
                    <i class="bx bx-error-circle barcode-validation-check-icon" aria-hidden="true"></i>
                    <div>
                        <div class="barcode-validation-check-label">Detail pemeriksaan tidak tersedia</div>
                        <div class="barcode-validation-check-detail">Backend tidak mengembalikan daftar pemeriksaan.</div>
                    </div>
                </div>
                <span class="barcode-validation-check-state">Tidak Tersedia</span>
            </li>
        `;

    const html = `
        <section class="barcode-validation-summary ${summaryClass}" aria-live="polite">
            <div class="barcode-validation-summary-main">
                <i class="bx ${summaryIcon} barcode-validation-summary-icon" aria-hidden="true"></i>
                <div>
                    <div class="barcode-validation-status">${statusText}</div>
                    <div class="barcode-validation-summary-text">${escapeValidationHtml(summaryText)}</div>
                </div>
            </div>
        </section>

        <div class="barcode-validation-code">
            <div class="barcode-validation-code-main">
                <span>Barcode Material</span>
                <strong>${escapeValidationHtml(barcodeMaterial)}</strong>
            </div>
            <button type="button" class="barcode-copy-btn" aria-label="Salin barcode material" data-copy-text="${escapeValidationHtml(barcodeMaterial)}" onclick="copyBarcodeValue(this, this.dataset.copyText)">Salin</button>
        </div>

        <h3 class="barcode-validation-section-title">Informasi Barcode</h3>
        <dl class="barcode-validation-meta">${metadataHtml}</dl>

        <h3 class="barcode-validation-section-title">Hasil Pemeriksaan</h3>
        <ul class="barcode-validation-checks">${checksHtml}</ul>
    `;

    document.getElementById('validateModalBody').innerHTML = html;
}

function buildLabelPreviewHtml(payload, fallbackLot = '', fallbackSize = '') {
    const r = payload.request_data || {};
    const company = payload.company_name || 'PT ADASI';
    const barcodeCode = payload.barcode_material || '-';
    const lotText = r.lot_number || fallbackLot || '-';
    const detail = payload.label_detail
        || `${r.material_name || ''} ${r.shape_name || ''} ${r.size || fallbackSize || ''}`.replace(/\s+/g, ' ').trim();
    const qrImg = payload.preview_qr_data_uri
        ? `<img class="gb-label-preview-qr" src="${escapeValidationHtml(payload.preview_qr_data_uri)}" width="72" height="72" alt="Preview QR Barcode">`
        : '';

    return `
        <div class="gb-label-preview">
            <div class="gb-label-preview-head">
                <span>${escapeValidationHtml(company)}</span>
                <span class="gb-qr-qty-note">Isi QR Qty: 1 pcs</span>
            </div>
            <div class="gb-label-preview-body">
                ${qrImg}
                <div class="gb-label-preview-meta">
                    <div class="gb-label-preview-code mono">${escapeValidationHtml(barcodeCode)}</div>
                    <div class="gb-label-preview-lot mono">${escapeValidationHtml(lotText)}</div>
                    <div class="gb-label-preview-detail">${escapeValidationHtml(detail)}</div>
                </div>
            </div>
        </div>
    `;
}

function setGeneratePrintCountError(msg) {
    const input = document.getElementById('inputPrintCount');
    const errEl = document.getElementById('inputPrintCount-error');
    if (msg) {
        input?.classList.add('is-invalid');
        input?.setAttribute('aria-invalid', 'true');
        if (errEl) {
            errEl.textContent = msg;
            errEl.classList.add('is-visible');
        }
    } else {
        input?.classList.remove('is-invalid');
        input?.removeAttribute('aria-invalid');
        if (errEl) {
            errEl.textContent = '';
            errEl.classList.remove('is-visible');
        }
    }
}

document.getElementById('inputPrintCount')?.addEventListener('input', () => setGeneratePrintCountError(''));

// ─── Generate ───
function openGenerate(requestId, materialCode, lotNumber, size) {
    currentRequestId = requestId;
    const printInput = document.getElementById('inputPrintCount');
    document.getElementById('generateModalInfo').innerHTML =
        `<div style="display:flex; justify-content:center; padding:10px 0;"><div class="loading-equalizer"><div class="bar"></div><div class="bar"></div><div class="bar"></div><div class="bar"></div><div class="bar"></div></div></div>`;
    if (printInput) printInput.value = 1;
    setGeneratePrintCountError('');
    document.getElementById('generateModalError').style.display = 'none';
    document.getElementById('btnConfirmGenerate').disabled = true;
    openModal('generateModal');

    fetch(ROUTES.validate(requestId), {
        method:  'POST',
        headers: { 'X-CSRF-TOKEN': CSRF, 'Content-Type': 'application/json', 'Accept': 'application/json' },
    })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const r = data.request_data || {};
                if (printInput && r.print_count) {
                    printInput.value = r.print_count;
                }
                document.getElementById('generateModalInfo').innerHTML = buildLabelPreviewHtml(data, lotNumber, size);
                document.getElementById('btnConfirmGenerate').disabled = false;
            } else {
                const errText = (data.errors || []).map(escapeValidationHtml).join(', ') || 'Validasi gagal.';
                document.getElementById('generateModalInfo').innerHTML = `<div style="color:var(--danger); font-size:12px; text-align:center;">${errText}</div>`;
            }
        })
        .catch(() => {
            document.getElementById('generateModalInfo').innerHTML = '<div style="color:var(--danger); font-size:12px; text-align:center;">Gagal memuat preview barcode</div>';
        });
}

function confirmGenerate() {
    const inputEl = document.getElementById('inputPrintCount');
    const rawValue = String(inputEl?.value ?? '').trim();
    const printCount = Number(rawValue);

    setGeneratePrintCountError('');
    document.getElementById('generateModalError').style.display = 'none';

    if (!rawValue || !Number.isInteger(printCount) || printCount < 1) {
        setGeneratePrintCountError('Jumlah label dicetak minimal 1.');
        inputEl?.focus();
        return;
    }

    confirmAction(`Generate barcode dan set status ke Approved (${printCount} label)?`, function () {
        document.getElementById('btnConfirmGenerate').disabled = true;

        fetch(ROUTES.generate(currentRequestId), {
            method:  'POST',
            headers: { 'X-CSRF-TOKEN': CSRF, 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body:    JSON.stringify({ print_count: printCount }),
        })
            .then(r => r.json())
            .then(data => {
                document.getElementById('btnConfirmGenerate').disabled = false;
                if (data.success) {
                    closeModal('generateModal');
                    showGenerateResult(data);
                } else {
                    const msg = data.errors?.print_count?.[0] || data.message || 'Generate gagal.';
                    if (data.errors?.print_count?.[0]) {
                        setGeneratePrintCountError(msg);
                        inputEl?.focus();
                    } else {
                        showModalError('generateModalError', msg);
                    }
                }
            })
            .catch(() => {
                document.getElementById('btnConfirmGenerate').disabled = false;
                showModalError('generateModalError', 'Terjadi error. Silakan coba lagi.');
            });
    });
}

function showGenerateResult(data) {
    const labelCount = Number(data.print_count || 1);
    document.getElementById('resultModalBody').innerHTML = `
        <p style="margin-bottom:10px;color:var(--success);font-weight:600;">Barcode berhasil dibuat! (Jumlah Label: ${escapeValidationHtml(labelCount)} lembar)</p>
        ${buildLabelPreviewHtml(data)}
        <div class="barcode-validation-code">
            <div class="barcode-validation-code-main">
                <span>Payload QR</span>
                <strong>${escapeValidationHtml(data.full_barcode)}</strong>
            </div>
            <button type="button" class="barcode-copy-btn" aria-label="Salin payload QR" data-copy-text="${escapeValidationHtml(data.full_barcode)}" onclick="copyBarcodeValue(this, this.dataset.copyText)">Salin</button>
        </div>
        <p style="font-size:12px;color:var(--text-secondary);">Klik "Cetak Label PDF" untuk membuka ${escapeValidationHtml(labelCount)} lembar label siap cetak di tab baru.</p>
    `;
    document.getElementById('btnPrintLabel').href = data.label_url;
    openModal('resultModal');
    reloadTable();
}

function showModalError(elId, msg) {
    const el = document.getElementById(elId);
    el.textContent = msg;
    el.style.display = 'block';
}

</script>
@endpush

</x-layouts.app>
