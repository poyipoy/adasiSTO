<x-layouts.app :title="($isFinishedGood ?? false) ? 'Material Summary Finished Good' : 'Material Summary'">

@push('styles')
    <style>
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
        .material-summary-total-bar {
            display: inline-flex; align-items: center; gap: 6px; flex-wrap: wrap;
            margin: 0; padding: 0; background: transparent; border: 0;
        }
        #summaryTable_wrapper .dataTables_filter {
            display: inline-flex; align-items: center; justify-content: flex-end; gap: 10px; flex-wrap: wrap;
        }
        #summaryTable_wrapper .dataTables_filter label {
            margin: 0; display: inline-flex; align-items: center; gap: 6px;
        }
        .material-summary-total-box {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 3px 8px; border: 1px solid var(--border); border-radius: 2px; background: var(--table-header-bg);
            line-height: 1.2;
        }
        .material-summary-scope {
            flex-basis: 100%; margin: 0; font-size: 12px; color: var(--text-secondary);
        }
        /* The table scrolls sideways on mobile; keep the empty message inside the visible area. */
        .material-summary-empty {
            display: block; position: sticky; left: 0;
            width: min(480px, calc(100vw - 72px));
            white-space: normal; text-align: left;
        }
        .material-summary-total-label { font-size: 11px; font-weight: 600; color: var(--text-secondary); }
        .material-summary-total-value { font-size: 12px; font-weight: 700; color: var(--text); font-variant-numeric: tabular-nums; }
        @media (max-width: 768px) {
            #summaryTable_wrapper .dataTables_filter {
                display: flex; flex-direction: column; align-items: stretch; gap: 6px;
            }
            #summaryTable_wrapper .dataTables_filter label {
                width: 100%; justify-content: space-between;
            }
            .material-summary-total-bar { width: 100%; }
            .material-summary-total-box { flex: 1 1 auto; justify-content: space-between; }
        }
    </style>
@endpush

<div class="enterprise-toolbar">
    <button class="btn btn-icon" type="button" onclick="reloadMaterialSummary()">Refresh</button>
    <button class="btn btn-icon" type="button" onclick="resetMaterialSummaryFilters()">Reset</button>
    <div class="toolbar-sep"></div>
    <button class="btn btn-success" type="button" id="exportMaterialSummaryExcel" onclick="downloadMaterialSummaryExport()">Export Excel</button>
</div>

<div class="card" style="border-top:0;display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;" data-filter-panel data-filter-reload="applyMaterialSummaryFilters">
    <div style="width:150px;">
        <label class="form-label">Plant</label>
        <select id="filterPlant" class="form-control">
            <option value="">All</option>
            @foreach($plants as $plant)
                <option value="{{ $plant->id }}">{{ $plant->name }}</option>
            @endforeach
        </select>
    </div>
    <div style="width:150px;">
        <label class="form-label">Location</label>
        <select id="filterLocation" style="display:none;">
            <option value="">All</option>
            @foreach($locations as $location)
                <option value="{{ $location->id }}" data-plant-id="{{ $location->plant_id }}">{{ $location->name }}</option>
            @endforeach
        </select>
        <button type="button" id="filterLocationTrigger" class="form-control srch-filter-trigger" onclick="openSrchFilterModal('location')">All</button>
    </div>
    <div style="width:130px;"><label class="form-label">Material Code</label><input type="text" id="filterMaterialCode" class="form-control" placeholder="Code..."></div>
    <div style="width:130px;"><label class="form-label">Material</label><input type="text" id="filterMaterialName" class="form-control" placeholder="Name..."></div>
    <div style="width:130px;">
        <label class="form-label">Shape</label>
        <select id="filterShape" class="form-control">
            <option value="">All</option>
            @if($isFinishedGood ?? false)
                <option value="flat">flat</option>
                <option value="round">round</option>
                <option value="hollow">hollow</option>
            @else
                <option value="RF">flat (RF)</option>
                <option value="RR">round (RR)</option>
                <option value="RH">hollow (RH)</option>
            @endif
        </select>
    </div>
    <div style="width:150px;"><label class="form-label">Date From</label><input type="date" id="filterDateFrom" class="form-control"></div>
    <div style="width:150px;"><label class="form-label">Date To</label><input type="date" id="filterDateTo" class="form-control"></div>
    <button class="btn btn-primary" type="button" onclick="applyMaterialSummaryFilters()">Filter</button>
    <p class="material-summary-scope">
        Menampilkan scan {{ ($isFinishedGood ?? false) ? 'Finished Good' : 'Raw Material' }} {{ ($isGlobalScope ?? false) ? 'seluruh operator' : 'milik Anda' }} di STO aktif.
    </p>
</div>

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

<div class="material-summary-total-bar">
    <div class="material-summary-total-box" aria-live="polite">
        <span class="material-summary-total-label">Total Scan</span>
        <strong id="materialSummaryTotalScan" class="material-summary-total-value">0</strong>
    </div>
    <div class="material-summary-total-box" aria-live="polite">
        <span class="material-summary-total-label">Total Kg</span>
        <strong id="materialSummaryTotalKg" class="material-summary-total-value">0</strong>
    </div>
</div>

<div class="table-container" style="border-top:0;">
    <table id="summaryTable" class="table-enterprise" style="width:100%;">
        <thead>
            <tr>
                <th>No</th>
                <th>QR Code</th>
                <th>Material Code</th>
                <th>Material</th>
                <th>Plant</th>
                <th>Location</th>
                <th>Shape</th>
                <th>Size</th>
                <th>Qty Total</th>
                <th>Total Scan Count</th>
                <th>Kg</th>
            </tr>
        </thead>
    </table>
</div>

@push('scripts')
<script>
    let summaryTable;
    const summaryExportUrl = @json(route('scan.material-summary.export.excel'));
    const _srchFilterCfg = {
        location: {
            selectId: 'filterLocation', triggerId: 'filterLocationTrigger',
            modalId: 'srchFilterLocationModal', inputId: 'srchFilterLocationInput',
            listId: 'srchFilterLocationList', placeholder: 'All',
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
        const lower = query.toLowerCase();
        const list = document.getElementById(_srchFilterCfg[type].listId);
        Array.from(list.children).forEach(child => {
            const label = (child.dataset.label || '').toLowerCase();
            child.style.display = label.includes(lower) ? '' : 'none';
        });
    }

    function materialSummaryFilterParams() {
        const searchValue = summaryTable ? summaryTable.search() : '';
        return {
            plant_id: $('#filterPlant').val() || '',
            location_id: $('#filterLocation').val() || '',
            material_code: $('#filterMaterialCode').val() || '',
            material_name: $('#filterMaterialName').val() || '',
            shape_code: $('#filterShape').val() || '',
            date_from: $('#filterDateFrom').val() || '',
            date_to: $('#filterDateTo').val() || '',
            search: searchValue || '',
        };
    }

    function applyMaterialSummaryFilters() {
        summaryTable?.ajax.reload(null, true);
    }

    function reloadMaterialSummary() {
        summaryTable?.ajax.reload(null, false);
    }

    function resetMaterialSummaryFilters() {
        $('#filterPlant,#filterMaterialCode,#filterMaterialName,#filterShape,#filterDateFrom,#filterDateTo').val('');
        const locationSelect = document.getElementById('filterLocation');
        if (locationSelect) {
            Array.from(locationSelect.options).forEach(opt => opt.disabled = false);
        }
        srchFilterSelect('location', '', 'All');
        window.StoClearableFilters?.syncAll();
        if (summaryTable) {
            summaryTable.search('').order([]).ajax.reload(null, true);
        }
    }

    function downloadMaterialSummaryExport() {
        const btn = document.getElementById('exportMaterialSummaryExcel');
        if (btn?.disabled) return;
        const origText = btn ? btn.textContent : 'Export Excel';
        if (btn) {
            btn.disabled = true;
            btn.textContent = 'Mengunduh...';
        }
        const params = new URLSearchParams();
        Object.entries(materialSummaryFilterParams()).forEach(([key, val]) => {
            if (val !== '') params.set(key, val);
        });
        const query = params.toString();
        window.location.href = query ? `${summaryExportUrl}?${query}` : summaryExportUrl;
        setTimeout(() => {
            if (btn) {
                btn.disabled = false;
                btn.textContent = origText;
            }
        }, 1800);
    }

    $(document).ready(function() {
        $('#filterPlant').on('change', function() {
            const plantId = $(this).val();
            const locationSelect = document.getElementById('filterLocation');
            srchFilterSelect('location', '', 'All');
            Array.from(locationSelect.options).forEach(opt => {
                if (opt.value === '') return;
                const optPlantId = opt.getAttribute('data-plant-id');
                opt.disabled = !!(plantId && optPlantId && optPlantId !== plantId);
            });
        });

        $(document).on('click', '.srch-filter-overlay', function(e) {
            if (e.target === this) {
                this.style.display = 'none';
            }
        });

        // Replace DataTables' native alert() with the page error state below.
        $.fn.dataTable.ext.errMode = 'none';

        summaryTable = $('#summaryTable').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: '{{ route("api.scan.material-summary") }}',
                data: d => {
                    d.plant_id = $('#filterPlant').val();
                    d.location_id = $('#filterLocation').val();
                    d.material_code = $('#filterMaterialCode').val();
                    d.material_name = $('#filterMaterialName').val();
                    d.shape_code = $('#filterShape').val();
                    d.date_from = $('#filterDateFrom').val();
                    d.date_to = $('#filterDateTo').val();
                }
            },
            order: [],
            columns: [
                { data: 'no', orderable: false },
                { data: 'barcode_material' },
                { data: 'material_code' },
                { data: 'material_name' },
                { data: 'plant' },
                { data: 'location' },
                { data: 'shape_name' },
                { data: 'size' },
                { data: 'qty_total' },
                { data: 'scan_count' },
                { data: 'kg_total', render: d => {
                    if (d === null || d === undefined || d === '') return '-';
                    const num = Number(d);
                    return Number.isFinite(num) ? new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 4 }).format(num) : '-';
                } }
            ],
            language: {
                emptyTable: '<span class="material-summary-empty">Belum ada scan pada STO aktif yang cocok dengan filter. Ubah filter atau lakukan scan dari menu Scanner.</span>',
                zeroRecords: '<span class="material-summary-empty">Tidak ada data yang cocok dengan pencarian. Ubah kata kunci atau tekan Reset.</span>'
            }
        });

        $('#summaryTable').on('error.dt', function () {
            const swal = window.top.Swal || Swal;
            swal.fire({
                title: 'Gagal',
                text: 'Gagal memuat Material Summary. Periksa koneksi lalu tekan Refresh.',
                icon: 'error',
                confirmButtonColor: '#2b2d30',
                confirmButtonText: 'Tutup'
            });
        });

        const summaryFilterEl = document.getElementById('summaryTable_filter');
        const summaryTotalBar = document.querySelector('.material-summary-total-bar');
        if (summaryFilterEl && summaryTotalBar) {
            summaryFilterEl.prepend(summaryTotalBar);
        }

        $('#summaryTable').on('xhr.dt', function (e, settings, json) {
            const el = document.getElementById('materialSummaryTotalScan');
            if (el && json && typeof json.total_scan_count !== 'undefined') {
                el.textContent = new Intl.NumberFormat('id-ID').format(Number(json.total_scan_count || 0));
            }
            const kgEl = document.getElementById('materialSummaryTotalKg');
            if (kgEl && json && typeof json.total_kg !== 'undefined') {
                kgEl.textContent = new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 4 }).format(Number(json.total_kg || 0));
            }
        });
    });
</script>
@endpush

</x-layouts.app>
