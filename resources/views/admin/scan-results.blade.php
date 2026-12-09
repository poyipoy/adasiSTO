<x-layouts.app :title="$pageTitle ?? 'All Scan Results'">

@push('styles')
    <style>
        /* --- Searchable Filter Modal (Location & Material) --- */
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
    </style>
@endpush

<div class="enterprise-toolbar">
    <button class="btn btn-primary" type="button" onclick="openCreate()">Add Scan</button>
    <button class="btn btn-icon" type="button" onclick="reloadTable()" title="Refresh">Refresh</button>
    <button class="btn btn-icon" type="button" onclick="resetFilters()" title="Reset">Reset</button>
    <div class="toolbar-sep"></div>
    <button class="btn btn-success" type="button" id="exportExcel" onclick="downloadExport('excel')">Export Excel</button>
    <button class="btn" type="button" id="exportPdf" onclick="downloadExport('pdf')">Export PDF</button>
</div>

<div class="card" style="border-top:0;display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;" data-filter-panel data-filter-reload="applyFilter">
    <div style="width:130px;"><label class="form-label">Plant</label><select id="filterPlant" class="form-control"><option value="">All</option>@foreach($plants as $plant)<option value="{{ $plant->id }}">{{ $plant->name }}</option>@endforeach</select></div>
    <div style="width:130px;">
        <label class="form-label">Location</label>
        <select id="filterLocation" style="display:none;">
            <option value="">All</option>
            @foreach($locations as $location)
                <option value="{{ $location->name }}" data-plant-id="{{ $location->plant_id }}">{{ $location->name }}</option>
            @endforeach
        </select>
        <button type="button" id="filterLocationTrigger" class="form-control srch-filter-trigger" onclick="openSrchFilterModal('location')">All</button>
    </div>
    <div style="width:130px;"><label class="form-label">User</label><select id="filterUser" class="form-control"><option value="">All</option>@foreach($users as $user)<option value="{{ $user->id }}">{{ $user->name }}</option>@endforeach</select></div>
    <div style="width:130px;">
        <label class="form-label">Material</label>
        <select id="filterMaterial" style="display:none;">
            <option value="">All</option>
            @foreach($materials as $material)
                <option value="{{ $material->material_code }}">{{ $material->material_code }} - {{ $material->material_name }}</option>
            @endforeach
        </select>
        <button type="button" id="filterMaterialTrigger" class="form-control srch-filter-trigger" onclick="openSrchFilterModal('material')">All</button>
    </div>
    <div style="width:130px;"><label class="form-label">Date From</label><input type="date" id="filterDateFrom" class="form-control"></div>
    <div style="width:130px;"><label class="form-label">Date To</label><input type="date" id="filterDateTo" class="form-control"></div>
    <button class="btn btn-primary" type="button" onclick="applyFilter()">Filter</button>
</div>

<div id="inlineEditorError" class="inline-editor-error"></div>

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

<div class="table-container" style="border-top:0;">
    <table id="adminScanTable" class="table-enterprise" style="width:100%;">
        <colgroup>
            <col style="width:3%;">
            <col style="width:12%;">
            <col style="width:6%;">
            <col style="width:6%;">
            <col style="width:4%;">
            <col style="width:4%;">
            <col style="width:4%;">
            <col style="width:4%;">
            <col style="width:6%;">
            <col style="width:4%;">
            <col style="width:7%;">
            <col style="width:7%;">
            <col style="width:6%;">
            <col style="width:11%;">
            <col style="width:8%;">
            <col style="width:5%;">
        </colgroup>
        <thead>
            <tr>
                <th>No</th><th>QR code</th><th>Material</th><th>Shape</th><th>T</th><th>W</th><th>OD</th><th>ID</th><th>D</th><th>L</th><th>Lot</th><th>Qty</th><th>Kg</th><th>User</th><th>Plant</th><th>Location</th><th>Time</th><th>Status</th><th>Action</th>
            </tr>
        </thead>
    </table>
</div>

<div class="modal-overlay" id="duplicateModal">
    <div class="modal-content">
        <div class="modal-header"><strong>Warning</strong></div>
        <div class="modal-body">QR code sudah pernah discan sebelumnya. Tetap simpan?</div>
        <div class="modal-footer">
            <button class="btn" type="button" onclick="closeDuplicateModal()">Batal</button>
            <button class="btn btn-primary" type="button" onclick="saveScanResult(true)">Ya</button>
        </div>
    </div>
</div>

@push('styles')
    <style>
        #adminScanTable {
            table-layout: fixed;
        }

        #adminScanTable th,
        #adminScanTable td {
            overflow: hidden;
            text-overflow: ellipsis;
        }

        #adminScanTable th:first-child,
        #adminScanTable td:first-child,
        #adminScanTable th:nth-child(5),
        #adminScanTable td:nth-child(5),
        #adminScanTable th:nth-child(6),
        #adminScanTable td:nth-child(6),
        #adminScanTable th:nth-child(7),
        #adminScanTable td:nth-child(7),
        #adminScanTable th:nth-child(8),
        #adminScanTable td:nth-child(8),
        #adminScanTable th:nth-child(9),
        #adminScanTable td:nth-child(9),
        #adminScanTable th:nth-child(10),
        #adminScanTable td:nth-child(10),
        #adminScanTable th:nth-child(12),
        #adminScanTable td:nth-child(12),
        #adminScanTable th:nth-child(13),
        #adminScanTable td:nth-child(13),
        #adminScanTable th:nth-child(18),
        #adminScanTable td:nth-child(18) {
            text-align: center;
            padding-left: 4px;
            padding-right: 4px;
        }

        #adminScanTable th:nth-child(19),
        #adminScanTable td:nth-child(19) {
            overflow: visible;
            text-overflow: clip;
            padding-left: 6px;
            padding-right: 6px;
        }

        #adminScanTable th:nth-child(17),
        #adminScanTable td:nth-child(17) {
            padding-right: 12px;
        }

        #adminScanTable th:nth-child(18),
        #adminScanTable td:nth-child(18) {
            padding-left: 8px;
        }

        #adminScanTable th.sorting,
        #adminScanTable th.sorting_asc,
        #adminScanTable th.sorting_desc {
            padding-right: 18px !important;
            background-position: right 2px center !important;
        }

        .scan-time {
            display: block;
            width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .scan-row-actions {
            display: flex;
            align-items: center;
            justify-content: flex-start;
            gap: 8px;
            white-space: nowrap;
        }

        .scan-row-actions .btn-icon {
            padding: 2px 0;
            font-size: 12px;
        }

        .scan-row-actions .js-row-delete {
            color: var(--danger);
        }

        #adminScanTable td:nth-child(15) .status-badge {
            max-width: 100%;
            overflow: hidden;
            text-overflow: clip;
            white-space: nowrap;
            letter-spacing: 0;
            padding-left: 5px;
            padding-right: 5px;
        }

        #adminScanTable td:nth-child(15) .status-badge:not(.badge-valid) {
            font-size: 9px;
            padding-left: 4px;
            padding-right: 4px;
        }

        #adminScanTable .inline-scan-editor td {
            background: #f8fafc;
            border-top: 1px solid var(--primary);
            border-bottom: 1px solid var(--primary);
            padding: 3px 4px;
            vertical-align: top;
            white-space: normal;
        }

        .inline-editor-label {
            color: var(--primary);
            font-weight: 700;
            white-space: nowrap;
        }

        .inline-input,
        .inline-select {
            width: 100%;
            min-width: 0;
            max-width: 100%;
            height: 26px;
            padding: 2px 4px;
            font-size: 11px;
        }

        .inline-select {
            appearance: none;
            -webkit-appearance: none;
            background-image:
                linear-gradient(45deg, transparent 50%, var(--text) 50%),
                linear-gradient(135deg, var(--text) 50%, transparent 50%);
            background-position:
                calc(100% - 11px) 7px,
                calc(100% - 6px) 7px;
            background-repeat: no-repeat;
            background-size: 5px 5px, 5px 5px;
            padding-right: 18px;
        }

        .inline-select::-ms-expand {
            display: none;
        }

        .inline-input.compact {
            min-width: 0;
        }

        .inline-input.wide,
        .inline-select.wide {
            min-width: 0;
        }

        .inline-actions {
            display: flex;
            gap: 4px;
            min-width: 0;
        }

        .inline-actions .btn {
            flex: 1 1 0;
            min-width: 0;
            padding: 3px 5px;
            font-size: 11px;
            white-space: nowrap;
        }

        .inline-editor-error {
            display: none;
            background: #fff7f7;
            border: 1px solid #f3b4b0;
            color: var(--danger);
            font-size: 12px;
            font-weight: 600;
            padding: 6px 10px;
        }

        .inline-editor-error.active {
            display: block;
        }

        .inline-field.is-invalid {
            border-color: var(--danger);
            box-shadow: 0 0 0 1px rgba(217, 45, 32, 0.12);
        }

        @media (max-width: 768px) {
            #adminScanTable {
                table-layout: auto;
            }
            #adminScanTable colgroup {
                display: none;
            }
            .inline-input,
            .inline-select {
                height: 36px;
                padding: 6px 8px;
                font-size: 13px;
            }
            .inline-actions .btn {
                padding: 6px 8px;
                font-size: 12px;
                min-height: 36px;
            }
            .scan-row-actions {
                flex-wrap: wrap;
                gap: 4px;
            }
        }
    </style>
@endpush

@push('scripts')
    <script>
        let adminTable;
        let activeEditor = null;
        let pendingCreatePayload = null;
        let suppressOutsideUntil = 0;
        window.scanResultRows = {};

        const materialNames = @json($materials->mapWithKeys(fn($material) => [$material->material_code => $material->material_name]));
        const userOptions = @json($users->map(fn($user) => ['id' => $user->id, 'label' => $user->name])->values());
        const plantOptions = @json($plants->map(fn($plant) => ['id' => $plant->id, 'label' => $plant->name])->values());
        const materialOptions = @json($materials->map(fn($material) => ['id' => $material->material_code, 'label' => $material->material_name])->values());
        const keteranganOptions = @json(collect($keteranganList)->map(fn($name) => ['id' => $name, 'label' => $name])->values());
        const isFinishedGood = @json($isFinishedGood ?? false);
        const shapeCodeOptions = isFinishedGood
            ? [{ id: 'F', label: 'flat' }, { id: 'R', label: 'round' }, { id: 'H', label: 'hollow' }]
            : [{ id: 'RF', label: 'flat' }, { id: 'RR', label: 'round' }, { id: 'RH', label: 'hollow' }];
        const scanResultsRoutes = @json($routes ?? []);
        const scanResultsCsrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        const directExportExcelUrl = scanResultsRoutes.exportExcel || @json(route('admin.export.scan-results.excel'));
        const directExportPdfUrl = scanResultsRoutes.exportPdf || @json(route('admin.export.scan-results.pdf'));

         // ─── Searchable Filter Modal (scan-results) ───
        const _srchFilterCfg = {
            location: {
                selectId: 'filterLocation', triggerId: 'filterLocationTrigger',
                modalId: 'srchFilterLocationModal', inputId: 'srchFilterLocationInput',
                listId: 'srchFilterLocationList', placeholder: 'All',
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
                if (opt.disabled) return;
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
            if (!cfg) return;
            const select = document.getElementById(cfg.selectId);
            if (select) select.value = '';
            const trigger = document.getElementById(cfg.triggerId);
            if (trigger) {
                trigger.textContent = cfg.placeholder;
                trigger.classList.remove('has-value');
            }
            window.StoClearableFilters?.syncAll();
        }

        // Close on overlay click
        ['location','material'].forEach(type => {
            const modal = document.getElementById(_srchFilterCfg[type].modalId);
            if (modal) modal.addEventListener('click', e => { if (e.target === modal) closeSrchFilterModal(type); });
        });

        function filters() {
            return {
                plant_id: $('#filterPlant').val(),
                location_name: $('#filterLocation').val(),
                user_id: $('#filterUser').val(),
                material_code: $('#filterMaterial').val(),
                date_from: $('#filterDateFrom').val(),
                date_to: $('#filterDateTo').val(),
            };
        }

        function updateExportLinks() {
            // Export is synchronous via direct link, no polling needed
        }

        $(document).ready(function() {
            $('#filterPlant').on('change', function() {
                const plantId = $(this).val();
                const locationSelect = document.getElementById('filterLocation');
                if (locationSelect) {
                    _srchFilterReset('location');
                    Array.from(locationSelect.options).forEach(opt => {
                        if (opt.value === '') return;
                        const optPlantId = opt.getAttribute('data-plant-id');
                        opt.disabled = !!(plantId && optPlantId && optPlantId !== plantId);
                    });
                }
            });

            adminTable = $('#adminScanTable').DataTable({
                processing: true,
                serverSide: true,
                scrollX: false,
                autoWidth: false,
                ajax: { url: scanResultsRoutes.datatable || '{{ route("admin.api.scan-results") }}', data: d => Object.assign(d, filters()) },
                order: [],
                pageLength: 25,
                columnDefs: [
                    { targets: 0, width: '3%', className: 'dt-center' },
                    { targets: 1, width: '10%' },
                    { targets: [2, 3], width: '5%' },
                    { targets: [4, 5, 6, 7, 8, 9, 11], width: '3.5%', className: 'dt-center' },
                    { targets: 10, width: '5.5%' },
                    { targets: 12, width: '4.5%', className: 'dt-center' },
                    { targets: 13, width: '6%' },
                    { targets: [14, 15], width: '5.5%' },
                    { targets: 16, width: '9%' },
                    { targets: 17, width: '7%', className: 'dt-center' },
                    { targets: 18, width: '8%', orderable: false },
                ],
                columns: [
                    { data: 'no', orderable: false }, { data: 'barcode_material'}, { data: 'material_name' }, { data: 'shape_name' },
                    { data: 'thickness', render: d => d ?? '-' }, { data: 'width', render: d => d ?? '-' },
                    { data: 'd_outer', render: d => d ?? '-' }, { data: 'd_inner', render: d => d ?? '-' },
                    { data: 'diameter', render: d => d ?? '-' }, { data: 'length' },
                    { data: 'lot_number'}, { data: 'qty' },
                    { data: 'total_kg', render: d => formatKgCell(d) },
                    { data: 'user' }, { data: 'plant' }, { data: 'location_name' }, { data: 'created_at', render: d => `<span class="scan-time" title="${escapeAttr(d)}">${escapeHtml(d)}</span>` },
                    { data: 'keterangan', render: d => `<span class="badge status-badge ${d === 'OK' ? 'badge-valid' : 'badge-invalid'}">${escapeHtml(d)}</span>` },
                    { data: null, orderable: false, render: row => {
                        window.scanResultRows[row.id] = row;
                        return `<div class="scan-row-actions"><button class="btn-icon js-row-edit" type="button" data-scan-id="${row.id}" onclick="openEdit(${row.id})">Edit</button><button class="btn-icon js-row-delete" type="button" onclick="deleteRow(${row.id}, '${escapeHtml(row.barcode_material)}')">Delete</button></div>`;
                    }}
                ],
                language: { emptyTable: 'Tidak ada data ditemukan.' }
            });
            updateExportLinks();

            $(document).on('mousedown', function(event) {
                if (!activeEditor || Date.now() < suppressOutsideUntil || $('#duplicateModal').hasClass('active')) return;

                const target = $(event.target);
                if (target.closest('.inline-scan-editor,#duplicateModal,.js-row-edit,.js-row-delete,.enterprise-toolbar,.swal2-container').length) {
                    return;
                }

                if (!closeActiveEditor(true)) {
                    suppressOutsideUntil = Date.now() + 250;
                    event.preventDefault();
                    event.stopPropagation();
                }
            });
        });

        function applyFilter() {
            if (!closeActiveEditor(true, () => applyFilter())) {
                suppressOutsideUntil = Date.now() + 250;
                return;
            }

            updateExportLinks();
            if (typeof adminTable !== 'undefined') {
                adminTable.ajax.reload(null, true);
            }
        }

        function reloadTable(confirmClose = true) {
            if (confirmClose && !closeActiveEditor(true, () => reloadTable(false))) {
                suppressOutsideUntil = Date.now() + 250;
                return;
            }

            updateExportLinks();
            if (typeof adminTable !== 'undefined') {
                adminTable.ajax.reload(null, false);
            }
        }

        function resetFilters() {
            if (!closeActiveEditor(true, () => resetFilters())) {
                suppressOutsideUntil = Date.now() + 250;
                return;
            }

            $('#filterSto,#filterPlant,#filterLocation,#filterUser,#filterMaterial,#filterDateFrom,#filterDateTo').val('');
            _srchFilterReset('location');
            _srchFilterReset('material');
            window.StoClearableFilters?.syncAll();

            const locationSelect = document.getElementById('filterLocation');
            if (locationSelect) {
                Array.from(locationSelect.options).forEach(opt => opt.disabled = false);
            }

            if (typeof adminTable !== 'undefined') {
                adminTable.search('').order([]);
                adminTable.ajax.reload(null, true);
            }
        }

        function openCreate() {
            if (!closeActiveEditor(true, () => openCreate())) {
                suppressOutsideUntil = Date.now() + 250;
                return;
            }

            const createData = defaultCreateData();
            const mainRow = $(inlineEditorRow('create', createData));
            const tbody = $('#adminScanTable tbody');

            tbody.prepend(mainRow);
            activeEditor = { mode: 'create', id: null, mainRow, originalPayload: payloadSnapshot(createData) };
            attachInlineEvents();
            activeEditor.originalPayload = payloadSnapshot(scanPayload());
            mainRow.find('[data-field="barcode_material"]').trigger('focus');
        }

        function openEdit(id) {
            const row = window.scanResultRows[id];
            if (!row) return;

            if (!closeActiveEditor(true, () => openEdit(id))) {
                suppressOutsideUntil = Date.now() + 250;
                return;
            }

            const parentRow = $(`button.js-row-edit[data-scan-id="${id}"]`).closest('tr');
            if (!parentRow.length) return;

            const normalized = normalizeRow(row);
            const mainRow = $(inlineEditorRow('edit', normalized));

            parentRow.after(mainRow);
            activeEditor = { mode: 'edit', id, mainRow, originalPayload: payloadSnapshot(normalized) };
            attachInlineEvents();
            activeEditor.originalPayload = payloadSnapshot(scanPayload());
            mainRow.find('[data-field="barcode_material"]').trigger('focus');
        }

        function closeDuplicateModal() { $('#duplicateModal').removeClass('active'); pendingCreatePayload = null; }

        function saveScanResult(forceSave) {
            if (!activeEditor && !pendingCreatePayload) return;

            const mode = activeEditor?.mode || 'create';
            const id = activeEditor?.id;
            const payload = forceSave && pendingCreatePayload ? pendingCreatePayload : scanPayload();
            payload.force_save = !!forceSave;
            clearInlineErrors();

            const isEdit = mode === 'edit';
            const storeUrl = scanResultsRoutes.store || 'api/scan-results';
            const updateBase = (scanResultsRoutes.updateBase || 'api/scan-results').replace(/\/$/, '');
            const url = isEdit ? `${updateBase}/${encodeURIComponent(id)}` : storeUrl;
            const headers = requestHeaders();

            fetch(url, {
                method: isEdit ? 'PUT' : 'POST',
                headers,
                credentials: 'same-origin',
                body: JSON.stringify(payload)
            })
            .then(async response => {
                const data = await response.json();
                if (!response.ok) throw data;
                return data;
            })
            .then(data => {
                closeDuplicateModal();
                clearActiveEditor();
                showToast(data.message);
                reloadTable(false);
            })
            .catch(error => {
                if (error.duplicate && mode === 'create') {
                    pendingCreatePayload = payload;
                    $('#duplicateModal').addClass('active');
                    return;
                }

                showInlineError(error);
            });
        }

        function scanPayload() {
            if (!activeEditor) return pendingCreatePayload || {};

            return {
                user_id: fieldValue('user_id'),
                plant_id: fieldValue('plant_id'),
                location_name: fieldValue('location_name'),
                barcode_raw: fieldValue('barcode_raw') || fieldValue('barcode_material'),
                barcode_material: fieldValue('barcode_material'),
                lot_number: fieldValue('lot_number'),
                qty: fieldValue('qty'),
                material_code: fieldValue('material_code'),
                material_name: fieldValue('material_name'),
                shape_code: fieldValue('shape_code'),
                shape_name: fieldValue('shape_name'),
                thickness: valueOrNull('thickness'),
                width: valueOrNull('width'),
                d_outer: valueOrNull('d_outer'),
                d_inner: valueOrNull('d_inner'),
                diameter: valueOrNull('diameter'),
                length: fieldValue('length'),
                keterangan: fieldValue('keterangan'),
                scan_source: fieldValue('scan_source') || 'admin',
                created_at: fieldValue('created_at'),
            };
        }

        function valueOrNull(field) {
            const value = fieldValue(field);
            return value === '' ? null : value;
        }

        function errorMessage(error) {
            if (error.message) return error.message;
            const first = Object.values(error.errors || {})[0];
            return first?.[0] || 'Data tidak valid.';
        }

        function showInlineError(error) {
            const messages = error.errors
                ? Object.entries(error.errors).map(([field, values]) => {
                    activeEditor?.mainRow.find(`[data-field="${field}"]`).addClass('is-invalid');
                    return values[0];
                })
                : [errorMessage(error)];

            $('#inlineEditorError').html(messages.map(escapeHtml).join('<br>')).addClass('active');
            showToast(messages[0] || 'Data tidak valid.', 'error');
        }

        function clearInlineErrors() {
            activeEditor?.mainRow.find('.inline-field').removeClass('is-invalid');
            $('#inlineEditorError').removeClass('active').empty();
        }

        function requestHeaders() {
            const headers = { 'Content-Type': 'application/json', Accept: 'application/json' };

            if (scanResultsCsrfToken) {
                headers['X-CSRF-TOKEN'] = scanResultsCsrfToken;
            }

            return headers;
        }

        function downloadExport(format) {
            if (!closeActiveEditor(true, () => downloadExport(format))) {
                suppressOutsideUntil = Date.now() + 250;
                return;
            }

            const url = format === 'pdf' ? directExportPdfUrl : directExportExcelUrl;
            const query = new URLSearchParams(filters()).toString();

            window.location.href = query ? `${url}?${query}` : url;
        }

        function nowForInput() {
            const date = new Date();
            const pad = value => String(value).padStart(2, '0');
            return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}:${pad(date.getSeconds())}`;
        }

        function toDateTimeLocal(value) {
            return value ? value.replace(' ', 'T') : nowForInput();
        }

        function inlineEditorRow(mode, data) {
            const label = mode === 'create' ? '+' : 'Edit';

            return `
                <tr class="inline-scan-editor" data-mode="${mode}">
                    <td class="inline-editor-label">${label}</td>
                    <td>${textField('barcode_material', data.barcode_material, 'wide mono')}</td>
                    <td>
                        ${selectField('material_code', materialOptions, data.material_code, 'wide js-material-select')}
                        ${hiddenField('material_name', data.material_name)}
                    </td>
                    <td>${isFinishedGood
                        ? `${selectField('shape_letter', shapeCodeOptions, (data.shape_code || '').length === 2 ? data.shape_code.charAt(1).toUpperCase() : (data.shape_code || ''), 'js-shape-select')}${hiddenField('shape_code', data.shape_code)}${hiddenField('shape_name', data.shape_name)}`
                        : `${selectField('shape_code', shapeCodeOptions, data.shape_code, 'js-shape-select')}${hiddenField('shape_name', data.shape_name)}`}</td>
                    <td>${numberField('thickness', data.thickness)}</td>
                    <td>${numberField('width', data.width)}</td>
                    <td>${numberField('d_outer', data.d_outer)}</td>
                    <td>${numberField('d_inner', data.d_inner)}</td>
                    <td>${numberField('diameter', data.diameter)}</td>
                    <td>${numberField('length', data.length)}</td>
                    <td>${textField('lot_number', data.lot_number, 'wide')}</td>
                    <td>${numberField('qty', data.qty, 'compact')}</td>
                    <td>${escapeHtml(formatKgCell(data.total_kg))}</td>
                    <td>${selectField('user_id', userOptions, data.user_id, 'wide')}</td>
                    <td>${selectField('plant_id', plantOptions, data.plant_id, 'wide')}</td>
                    <td>${textField('location_name', data.location_name, 'wide')}</td>
                    <td>${dateTimeField('created_at', data.created_at)}</td>
                    <td>${selectField('keterangan', keteranganOptions, data.keterangan, 'wide')}</td>
                    <td>
                        ${hiddenField('barcode_raw', data.barcode_raw)}
                        ${hiddenField('scan_source', data.scan_source || 'admin')}
                        <div class="inline-actions">
                            <button class="btn btn-primary" type="button" onclick="saveScanResult(false)">Save</button>
                            <button class="btn" type="button" onclick="closeActiveEditor(true)">Cancel</button>
                        </div>
                    </td>
                </tr>`;
        }

        function textField(field, value = '', extraClass = '') {
            return `<input class="form-control inline-field inline-input ${extraClass}" data-field="${field}" value="${escapeAttr(value)}" maxlength="255">`;
        }

        function hiddenField(field, value = '') {
            return `<input class="inline-field" data-field="${field}" type="hidden" value="${escapeAttr(value)}">`;
        }

        function numberField(field, value = '', extraClass = '') {
            return `<input class="form-control inline-field inline-input ${extraClass}" data-field="${field}" type="number" min="1" value="${escapeAttr(value)}">`;
        }

        function dateTimeField(field, value = '') {
            return `<input class="form-control inline-field inline-input wide" data-field="${field}" type="datetime-local" step="1" value="${escapeAttr(value)}">`;
        }

        function selectField(field, options, value = '', extraClass = '') {
            const optionHtml = ['<option value=""></option>']
                .concat(options.map(option => `<option value="${escapeAttr(option.id)}"${String(option.id) === String(value ?? '') ? ' selected' : ''}>${escapeHtml(option.label)}</option>`))
                .join('');

            return `<select class="form-control inline-field inline-select ${extraClass}" data-field="${field}">${optionHtml}</select>`;
        }

        function attachInlineEvents() {
            activeEditor.mainRow.find('.js-material-select').on('change', function() {
                const value = this.value;
                const materialNameField = activeEditor.mainRow.find('[data-field="material_name"]');

                materialNameField.val(materialNames[value] || '');
            });

            const shapeSelect = activeEditor.mainRow.find('.js-shape-select');
            const syncShapeFields = () => {
                const shapeVal = String(shapeSelect.val() || '').toUpperCase();
                const shapeLetter = isFinishedGood
                    ? shapeVal
                    : (shapeVal.length === 2 ? shapeVal.charAt(1) : shapeVal);

                activeEditor.mainRow.find('[data-field="shape_name"]').val(
                    shapeLetter === 'R' ? 'round' : (shapeLetter === 'F' ? 'flat' : (shapeLetter === 'H' ? 'hollow' : ''))
                );

                if (isFinishedGood) {
                    const barcodeMat = String(activeEditor.mainRow.find('[data-field="barcode_material"]').val() || '').trim().toUpperCase();
                    const currentCode = String(activeEditor.mainRow.find('[data-field="shape_code"]').val() || '').trim().toUpperCase();
                    const prefix = /^[A-Z]/.test(barcodeMat)
                        ? barcodeMat.charAt(0)
                        : (/^[A-Z][FRH]$/.test(currentCode) ? currentCode.charAt(0) : 'F');
                    activeEditor.mainRow.find('[data-field="shape_code"]').val(shapeLetter ? `${prefix}${shapeLetter}` : '');
                }

                const thickness = activeEditor.mainRow.find('[data-field="thickness"]');
                const width = activeEditor.mainRow.find('[data-field="width"]');
                const dOuter = activeEditor.mainRow.find('[data-field="d_outer"]');
                const dInner = activeEditor.mainRow.find('[data-field="d_inner"]');
                const diameter = activeEditor.mainRow.find('[data-field="diameter"]');

                [thickness, width, dOuter, dInner, diameter].forEach(input => {
                    input.prop('disabled', false).css('background', '');
                });

                if (shapeLetter === 'F') {
                    [dOuter, dInner, diameter].forEach(input => input.prop('disabled', true).val('').css('background', '#e9ecef'));
                } else if (shapeLetter === 'H') {
                    [thickness, width, diameter].forEach(input => input.prop('disabled', true).val('').css('background', '#e9ecef'));
                } else if (shapeLetter === 'R') {
                    [thickness, width, dOuter, dInner].forEach(input => input.prop('disabled', true).val('').css('background', '#e9ecef'));
                }
            };

            shapeSelect.on('change', syncShapeFields);
            if (isFinishedGood) {
                activeEditor.mainRow.find('[data-field="barcode_material"]').on('input change', syncShapeFields);
            }

            // Trigger initial shape logic
            shapeSelect.trigger('change');

            activeEditor.mainRow.find('.inline-field').on('input change', clearInlineErrors);
        }

        function closeActiveEditor(confirmDirty = true, onConfirm = null) {
            if (!activeEditor) return true;

            if (confirmDirty && isEditorDirty()) {
                Swal.fire({
                    title: 'Batalkan perubahan?',
                    text: 'Data scan yang belum disimpan akan hilang.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#f43f5e',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: 'Ya, batalkan',
                    cancelButtonText: 'Kembali edit',
                    background: '#ffffff',
                    color: '#1f2937'
                }).then((result) => {
                    if (result.isConfirmed) {
                        clearActiveEditor();
                        if (onConfirm) onConfirm();
                    }
                });
                return false;
            }

            clearActiveEditor();
            return true;
        }

        function clearActiveEditor() {
            activeEditor?.mainRow.remove();
            activeEditor = null;
            pendingCreatePayload = null;
            clearInlineErrors();
        }

        function isEditorDirty() {
            if (!activeEditor) return false;

            return JSON.stringify(payloadSnapshot(scanPayload())) !== JSON.stringify(activeEditor.originalPayload);
        }

        function emptyPayload() {
            return payloadSnapshot({
                user_id: '',
                sto_code_id: '',
                plant_id: '',
                location_name: '',
                barcode_raw: '',
                barcode_material: '',
                lot_number: '',
                qty: '',
                material_code: '',
                material_name: '',
                shape_code: '',
                shape_name: '',
                thickness: null,
                width: null,
                d_outer: null,
                d_inner: null,
                diameter: null,
                length: '',
                total_kg: null,
                keterangan: '',
                scan_source: '',
                created_at: '',
            });
        }

        function defaultCreateData() {
            return {
                scan_source: 'admin',
            };
        }

        function normalizeRow(row) {
            return {
                user_id: row.user_id ?? '',
                sto_code_id: row.sto_code_id || stoIdsByCode[row.sto_code] || '',
                plant_id: row.plant_id ?? '',
                location_name: row.location_name ?? '',
                barcode_raw: row.barcode_raw ?? '',
                barcode_material: row.barcode_material ?? '',
                lot_number: row.lot_number ?? '',
                qty: row.qty ?? '',
                material_code: row.material_code ?? '',
                material_name: row.material_name ?? '',
                shape_code: row.shape_code ?? '',
                shape_name: row.shape_name ?? '',
                thickness: row.thickness ?? null,
                width: row.width ?? null,
                d_outer: row.d_outer ?? null,
                d_inner: row.d_inner ?? null,
                diameter: row.diameter ?? null,
                length: row.length ?? '',
                total_kg: row.total_kg ?? null,
                keterangan: row.keterangan ?? '',
                scan_source: row.scan_source ?? '',
                created_at: toDateTimeLocal(row.created_at),
            };
        }

        function payloadSnapshot(payload) {
            const normalized = {};

            Object.keys(emptyPayloadFields()).forEach(field => {
                normalized[field] = payload[field] === null || payload[field] === undefined ? '' : String(payload[field]);
            });

            return normalized;
        }

        function emptyPayloadFields() {
            return {
                user_id: '', sto_code_id: '', plant_id: '', location_name: '', barcode_raw: '', barcode_material: '',
                lot_number: '', qty: '', material_code: '', material_name: '', shape_code: '', shape_name: '',
                thickness: '', width: '', d_outer: '', d_inner: '', diameter: '', length: '', keterangan: '', scan_source: '', created_at: '',
            };
        }

        function formatKgCell(value) {
            if (value === null || value === undefined || value === '') return '-';
            const num = Number(value);
            if (!Number.isFinite(num)) return '-';
            return String(Number(num.toFixed(4)));
        }

        function fieldValue(field) {
            return activeEditor?.mainRow.find(`[data-field="${field}"]`).val() ?? '';
        }

        function escapeHtml(value) {
            return String(value ?? '').replace(/[&<>"']/g, char => ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;',
            }[char]));
        }

        function escapeAttr(value) {
            return escapeHtml(value);
        }

        function deleteRow(id, barcode) {
            confirmAction(`Apakah Anda yakin ingin menghapus data scan <b>${barcode}</b>?`, () => {
                clearActiveEditor();
                const deleteBase = (scanResultsRoutes.deleteBase || 'api/scan-results').replace(/\/$/, '');
                const deleteUrl = `${deleteBase}/${encodeURIComponent(id)}`;
                fetch(deleteUrl, { method: 'DELETE', headers: requestHeaders() })
                    .then(r => r.json()).then(payload => { if (payload.success) { showToast(payload.message); reloadTable(); } else showToast(payload.message || 'Gagal hapus', 'error'); });
            });
        }
    </script>
@endpush

</x-layouts.app>
