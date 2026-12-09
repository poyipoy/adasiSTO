<x-layouts.app :title="'Request QR/Barcode'">

@push('styles')
<style>
    /* --- Custom Search Filter Modal --- */
    .custom-filter-overlay {
        position: fixed;
        inset: 0;
        background: rgba(0, 0, 0, 0.5);
        z-index: 1050;
        display: flex;
        align-items: flex-end;
        justify-content: center;
    }
    .custom-filter-content {
        background: #fff;
        width: 100%;
        max-width: 500px;
        max-height: 85vh;
        border-radius: 16px 16px 0 0;
        display: flex;
        flex-direction: column;
        animation: slideUp 0.3s ease-out;
    }
    @media (min-width: 768px) {
        .custom-filter-overlay { align-items: center; }
        .custom-filter-content {
            border-radius: 12px;
            max-height: 80vh;
            animation: fadeIn 0.2s ease-out;
        }
    }
    .custom-filter-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 16px;
        border-bottom: 1px solid var(--border-light);
    }
    .custom-filter-search {
        padding: 12px 16px;
        border-bottom: 1px solid var(--border-light);
        background: #fafbfc;
    }
    .custom-filter-list {
        flex: 1;
        overflow-y: auto;
        padding: 8px 16px 16px 16px;
    }
    .custom-filter-item {
        padding: 12px;
        border-bottom: 1px solid var(--border-light);
        cursor: pointer;
        font-size: 14px;
        font-weight: 600;
        color: var(--text);
        transition: background 0.1s;
    }
    .custom-filter-item:last-child { border-bottom: none; }
    .custom-filter-item:active { background: #f0f0f0; }
    .custom-filter-item.active {
        background: var(--primary);
        color: #fff;
        border-radius: 6px;
        border-bottom: none;
        margin-bottom: 1px;
    }
    .form-control.is-invalid {
        border-color: var(--danger) !important;
        background-color: #fffafa !important;
    }
    .field-error-text {
        display: none;
        color: var(--danger);
        font-size: 12px;
        font-weight: 600;
        margin-top: 4px;
    }
    .field-error-text.is-visible {
        display: block;
    }
</style>
@endpush

<div class="card">
    <div class="card-title">Buat Request Barcode Baru</div>
    
    <form id="requestForm" action="{{ route('api.barcode-request.store') }}" method="POST" novalidate>
        @csrf
        
        <div class="form-group">
            <label class="form-label" for="material_code">Nama Material</label>
            <select id="material_code" name="material_code" class="form-control" required style="display:none;">
                <option value="">Pilih Material</option>
                @foreach($materials as $material)
                    <option value="{{ $material->material_code }}">{{ $material->material_name }} ({{ $material->material_code }})</option>
                @endforeach
            </select>
            <button type="button" id="materialFilterTrigger" class="form-control" aria-describedby="material_code-error" onclick="openMaterialFilterModal()" style="text-align: left; background: #fff; cursor: pointer; color: var(--text); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                Pilih Material
            </button>
            <div id="material_code-error" class="field-error-text" role="alert"></div>
        </div>
        
        <div class="form-group">
            <label class="form-label">Jenis</label>
            <div style="display: flex; gap: 16px;">
                <label style="display: flex; align-items: center; gap: 6px;">
                    <input type="radio" name="shape_code" value="RF" class="js-shape-radio" checked> flat (RF)
                </label>
                <label style="display: flex; align-items: center; gap: 6px;">
                    <input type="radio" name="shape_code" value="RR" class="js-shape-radio"> round (RR)
                </label>
                <label style="display: flex; align-items: center; gap: 6px;">
                    <input type="radio" name="shape_code" value="RH" class="js-shape-radio"> hollow (RH)
                </label>
            </div>
        </div>
        
        <div class="form-group" style="display: flex; gap: 10px; flex-wrap: wrap;">
            <div class="js-dim-rf" style="flex: 1; min-width: 110px;">
                <label class="form-label" for="thickness">Thickness</label>
                <input type="number" id="thickness" name="thickness" class="form-control dim-field" min="1" max="999" required aria-describedby="thickness-error">
                <div id="thickness-error" class="field-error-text" role="alert"></div>
            </div>
            <div class="js-dim-rf" style="flex: 1; min-width: 110px;">
                <label class="form-label" for="width">Width</label>
                <input type="number" id="width" name="width" class="form-control dim-field" min="1" max="9999" required aria-describedby="width-error">
                <div id="width-error" class="field-error-text" role="alert"></div>
            </div>
            <div class="js-dim-rh" style="flex: 1; min-width: 110px; display: none;">
                <label class="form-label" for="d_outer">D. Outer (OD)</label>
                <input type="number" id="d_outer" name="d_outer" class="form-control dim-field" min="1" max="999" disabled aria-describedby="d_outer-error">
                <div id="d_outer-error" class="field-error-text" role="alert"></div>
            </div>
            <div class="js-dim-rh" style="flex: 1; min-width: 110px; display: none;">
                <label class="form-label" for="d_inner">D. Inner (ID)</label>
                <input type="number" id="d_inner" name="d_inner" class="form-control dim-field" min="1" max="9999" disabled aria-describedby="d_inner-error">
                <div id="d_inner-error" class="field-error-text" role="alert"></div>
            </div>
            <div class="js-dim-rr" style="flex: 1; min-width: 110px; display: none;">
                <label class="form-label" for="diameter">Diameter</label>
                <input type="number" id="diameter" name="diameter" class="form-control dim-field" min="1" max="999" disabled aria-describedby="diameter-error">
                <div id="diameter-error" class="field-error-text" role="alert"></div>
            </div>
            <div style="flex: 1; min-width: 110px;">
                <label class="form-label" for="length">Length</label>
                <input type="number" id="length" name="length" class="form-control" min="1" max="9999" required aria-describedby="length-error">
                <div id="length-error" class="field-error-text" role="alert"></div>
            </div>
        </div>
        
        <div class="form-group">
            <label class="form-label" for="lot_number">Lot Number</label>
            <input type="text" id="lot_number" name="lot_number" class="form-control" required maxlength="255" aria-describedby="lot_number-error">
            <div id="lot_number-error" class="field-error-text" role="alert"></div>
            <div id="lotNumberSuggestionBox" style="display:none; margin-top: 8px; background: #f0f7ff; border: 1px solid #cce3ff; border-radius: 8px; padding: 10px 12px;"></div>
        </div>

        <div class="form-group">
            <label class="form-label" for="print_count">Jumlah Barcode Dicetak</label>
            <input type="number" id="print_count" name="print_count" class="form-control" value="1" min="1" required aria-describedby="print_count-error">
            <div id="print_count-error" class="field-error-text" role="alert"></div>
            <small style="color:var(--text-muted);">Jumlah label yang dicetak. Qty di dalam QR tetap 1.</small>
        </div>
        
        <div class="form-group">
            <label class="form-label" for="plant_id">Plant</label>
            <select id="plant_id" name="plant_id" class="form-control" required aria-describedby="plant_id-error">
                <option value="">Pilih Plant</option>
                @foreach($plants as $plant)
                    <option value="{{ $plant->id }}">{{ $plant->name }}</option>
                @endforeach
            </select>
            <div id="plant_id-error" class="field-error-text" role="alert"></div>
        </div>
        
        <div class="form-group">
            <label class="form-label" for="location_id">Lokasi</label>
            <select id="location_id" name="location_id" class="form-control" required style="display:none;">
                <option value="">Pilih Plant terlebih dahulu</option>
            </select>
            <button type="button" id="locationFilterTrigger" class="form-control" aria-describedby="location_id-error" onclick="openLocationFilterModal()" style="text-align: left; background: #fff; cursor: pointer; color: var(--text); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                Pilih Plant terlebih dahulu
            </button>
            <div id="location_id-error" class="field-error-text" role="alert"></div>
        </div>
        
        <button type="submit" class="btn btn-primary" style="margin-top: 10px; min-width: 150px;" id="btnSubmit">Submit Request</button>
    </form>
</div>

<div class="card" style="margin-top: 20px;">
    <div class="card-title">Riwayat Request Saya</div>
    <div class="table-container">
        <table id="requests-table" class="table-enterprise" style="width:100%;">
            <thead>
                <tr>
                    <th>Material</th>
                    <th>Jenis</th>
                    <th>Dimensi</th>
                    <th>Lot Number</th>
                    <th>Jumlah Label</th>
                    <th>Plant</th>
                    <th>Lokasi</th>
                    <th>Status</th>
                    <th>Dibuat Tanggal</th>
                    <th>Action</th>
                </tr>
            </thead>
        </table>
    </div>
</div>

<!-- Material Filter Modal -->
<div id="materialFilterModalContainer" class="custom-filter-overlay" style="display: none;">
    <div class="custom-filter-content">
        <div class="custom-filter-header">
            <h3 style="margin: 0; font-size: 16px; font-weight: 700;">Select Material</h3>
            <button type="button" class="btn-icon" onclick="closeMaterialFilterModal()">
                <svg fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" width="20" height="20">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>
        </div>
        <div class="custom-filter-search">
            <input type="text" id="materialFilterSearchInput" class="form-control" placeholder="Cari material..." oninput="filterMaterials(this.value)">
        </div>
        <div class="custom-filter-list" id="materialFilterList">
            <!-- Dynamically populated via JS -->
        </div>
    </div>
</div>

<!-- Location Filter Modal -->
<div id="locationFilterModalContainer" class="custom-filter-overlay" style="display: none;">
    <div class="custom-filter-content">
        <div class="custom-filter-header">
            <h3 style="margin: 0; font-size: 16px; font-weight: 700;">Select Location</h3>
            <button type="button" class="btn-icon" onclick="closeLocationFilterModal()">
                <svg fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" width="20" height="20">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>
        </div>
        <div class="custom-filter-search">
            <input type="text" id="locationFilterSearchInput" class="form-control" placeholder="Cari lokasi..." oninput="filterLocations(this.value)">
        </div>
        <div class="custom-filter-list" id="locationFilterList">
            <!-- Dynamically populated via JS -->
        </div>
    </div>
</div>

@push('scripts')
<script>
    const plantSelect = document.getElementById('plant_id');
    const locationSelect = document.getElementById('location_id');
    let requestsTable;

    // --- Material Filter Modal JS Logic ---
    const materialSelect = document.getElementById('material_code');
    const materialFilterTrigger = document.getElementById('materialFilterTrigger');
    const materialFilterModal = document.getElementById('materialFilterModalContainer');
    const materialFilterSearchInput = document.getElementById('materialFilterSearchInput');
    const materialFilterList = document.getElementById('materialFilterList');

    function syncMaterialFilterList() {
        if (!materialFilterList) return;
        materialFilterList.innerHTML = '';
        let selectedText = 'Pilih Material';

        Array.from(materialSelect.options).forEach(opt => {
            if (opt.value === "") return;
            
            const id = opt.value;
            const name = opt.text;
            const isActive = opt.selected;
            if (isActive) selectedText = name;
            
            const div = document.createElement('div');
            div.className = 'custom-filter-item' + (isActive ? ' active' : '');
            div.setAttribute('data-id', id);
            div.setAttribute('data-name', name);
            div.onclick = function() { selectMaterialFilter(id, name); };
            div.textContent = name;
            materialFilterList.appendChild(div);
        });
        
        materialFilterTrigger.textContent = selectedText;
    }

    function openMaterialFilterModal() {
        materialFilterModal.style.display = 'flex';
        materialFilterSearchInput.value = '';
        filterMaterials('');
        materialFilterSearchInput.focus();

        setTimeout(() => {
            const activeItem = materialFilterModal.querySelector('.custom-filter-item.active');
            if (activeItem) activeItem.scrollIntoView({ block: 'center', behavior: 'smooth' });
        }, 50);
    }

    function closeMaterialFilterModal() {
        materialFilterModal.style.display = 'none';
    }

    // --- Inline Validation Helpers (Item #9) ---
    const requestFieldTargetMap = {
        material_code: () => materialFilterTrigger,
        thickness: () => document.getElementById('thickness'),
        width: () => document.getElementById('width'),
        d_outer: () => document.getElementById('d_outer'),
        d_inner: () => document.getElementById('d_inner'),
        diameter: () => document.getElementById('diameter'),
        length: () => document.getElementById('length'),
        lot_number: () => document.getElementById('lot_number'),
        print_count: () => document.getElementById('print_count'),
        plant_id: () => plantSelect,
        location_id: () => locationFilterTrigger,
    };

    function setRequestFieldError(field, message) {
        const errorEl = document.getElementById(`${field}-error`);
        const target = requestFieldTargetMap[field]?.();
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

    function clearRequestFieldError(field) {
        const errorEl = document.getElementById(`${field}-error`);
        const target = requestFieldTargetMap[field]?.();
        if (errorEl) {
            errorEl.textContent = '';
            errorEl.classList.remove('is-visible');
        }
        if (target) {
            target.classList.remove('is-invalid');
            target.removeAttribute('aria-invalid');
        }
    }

    function clearAllRequestFieldErrors() {
        Object.keys(requestFieldTargetMap).forEach(clearRequestFieldError);
    }

    function validateRequestFormClient() {
        clearAllRequestFieldErrors();
        const invalidTargets = [];
        const shapeVal = document.querySelector('.js-shape-radio:checked')?.value || 'RF';

        if (!materialSelect.value) {
            invalidTargets.push(setRequestFieldError('material_code', 'Nama Material wajib dipilih.'));
        }

        if (shapeVal === 'RF') {
            const thicknessVal = Number(document.getElementById('thickness').value);
            const widthVal = Number(document.getElementById('width').value);
            if (!document.getElementById('thickness').value || !Number.isInteger(thicknessVal) || thicknessVal < 1 || thicknessVal > 999) {
                invalidTargets.push(setRequestFieldError('thickness', 'Thickness wajib diisi antara 1 hingga 999 untuk jenis flat.'));
            }
            if (!document.getElementById('width').value || !Number.isInteger(widthVal) || widthVal < 1 || widthVal > 9999) {
                invalidTargets.push(setRequestFieldError('width', 'Width wajib diisi antara 1 hingga 9999 untuk jenis flat.'));
            }
        } else if (shapeVal === 'RH') {
            const dOuterRaw = document.getElementById('d_outer').value;
            const dInnerRaw = document.getElementById('d_inner').value;
            const dOuterVal = Number(dOuterRaw);
            const dInnerVal = Number(dInnerRaw);
            const outerValid = Boolean(dOuterRaw) && Number.isInteger(dOuterVal) && dOuterVal >= 1 && dOuterVal <= 999;
            const innerValid = Boolean(dInnerRaw) && Number.isInteger(dInnerVal) && dInnerVal >= 1 && dInnerVal <= 9999;
            if (!outerValid) {
                invalidTargets.push(setRequestFieldError('d_outer', 'D. Outer (OD) wajib diisi antara 1 hingga 999 untuk jenis hollow.'));
            }
            if (!innerValid) {
                invalidTargets.push(setRequestFieldError('d_inner', 'D. Inner (ID) wajib diisi antara 1 hingga 9999 untuk jenis hollow.'));
            }
            if (outerValid && innerValid && dInnerVal >= dOuterVal) {
                invalidTargets.push(setRequestFieldError('d_inner', 'D. Inner (ID) harus lebih kecil dari D. Outer (OD).'));
            }
        } else if (shapeVal === 'RR') {
            const diameterVal = Number(document.getElementById('diameter').value);
            if (!document.getElementById('diameter').value || !Number.isInteger(diameterVal) || diameterVal < 1 || diameterVal > 999) {
                invalidTargets.push(setRequestFieldError('diameter', 'Diameter wajib diisi antara 1 hingga 999 untuk jenis round.'));
            }
        }

        const lengthEl = document.getElementById('length');
        const lengthVal = Number(lengthEl.value);
        if (!lengthEl.value || !Number.isInteger(lengthVal) || lengthVal < 1 || lengthVal > 9999) {
            invalidTargets.push(setRequestFieldError('length', 'Length wajib diisi antara 1 hingga 9999.'));
        }

        const lotEl = document.getElementById('lot_number');
        if (!String(lotEl.value || '').trim()) {
            invalidTargets.push(setRequestFieldError('lot_number', 'Lot Number wajib diisi.'));
        }

        const printCountEl = document.getElementById('print_count');
        const printCountVal = Number(printCountEl.value);
        if (!printCountEl.value || !Number.isInteger(printCountVal) || printCountVal < 1) {
            invalidTargets.push(setRequestFieldError('print_count', 'Jumlah Barcode Dicetak minimal 1.'));
        }

        if (!plantSelect.value) {
            invalidTargets.push(setRequestFieldError('plant_id', 'Plant wajib dipilih.'));
        }

        if (!locationSelect.value) {
            invalidTargets.push(setRequestFieldError('location_id', plantSelect.value ? 'Lokasi wajib dipilih.' : 'Pilih Plant lalu pilih Lokasi.'));
        }

        const firstInvalid = invalidTargets.find(Boolean);
        if (firstInvalid) {
            showToast(`Mohon lengkapi ${invalidTargets.length} kolom wajib yang ditandai merah.`, 'error');
            firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
            firstInvalid.focus({ preventScroll: true });
            return false;
        }

        return true;
    }

    function selectMaterialFilter(id, name) {
        materialSelect.value = id;
        materialFilterTrigger.textContent = name;
        clearRequestFieldError('material_code');
        
        const items = materialFilterModal.querySelectorAll('.custom-filter-item');
        items.forEach(item => {
            if (item.getAttribute('data-id') === String(id)) item.classList.add('active');
            else item.classList.remove('active');
        });

        closeMaterialFilterModal();
        materialSelect.dispatchEvent(new Event('change'));
    }

    function filterMaterials(query) {
        const lowerQuery = query.toLowerCase();
        const items = materialFilterModal.querySelectorAll('.custom-filter-item');
        items.forEach(item => {
            const name = item.getAttribute('data-name').toLowerCase();
            if (name.includes(lowerQuery)) item.style.display = 'block';
            else item.style.display = 'none';
        });
    }

    materialFilterModal.addEventListener('click', function(e) {
        if (e.target === this) closeMaterialFilterModal();
    });

    // Initialize Material filter list
    syncMaterialFilterList();


    // --- Location Filter Modal JS Logic ---
    const locationFilterTrigger = document.getElementById('locationFilterTrigger');
    const locationFilterModal = document.getElementById('locationFilterModalContainer');
    const locationFilterSearchInput = document.getElementById('locationFilterSearchInput');
    const locationFilterList = document.getElementById('locationFilterList');

    function syncLocationFilterList() {
        if (!locationFilterList) return;
        locationFilterList.innerHTML = '';
        let selectedText = 'Pilih Lokasi';

        if (locationSelect.options.length === 1 && locationSelect.options[0].value === "") {
            locationFilterTrigger.textContent = locationSelect.options[0].text;
            return;
        }

        Array.from(locationSelect.options).forEach(opt => {
            if (opt.value === "") return;
            
            const id = opt.value;
            const name = opt.text;
            const isActive = opt.selected;
            if (isActive) selectedText = name;
            
            const div = document.createElement('div');
            div.className = 'custom-filter-item' + (isActive ? ' active' : '');
            div.setAttribute('data-id', id);
            div.setAttribute('data-name', name);
            div.onclick = function() { selectLocationFilter(id, name); };
            div.textContent = name;
            locationFilterList.appendChild(div);
        });
        
        locationFilterTrigger.textContent = selectedText;
    }

    function openLocationFilterModal() {
        if (!plantSelect.value) {
            showToast('Pilih Plant terlebih dahulu.', 'error');
            return;
        }
        if (locationSelect.options.length <= 1) {
            showToast('Lokasi kosong atau sedang dimuat.', 'error');
            return;
        }
        
        locationFilterModal.style.display = 'flex';
        locationFilterSearchInput.value = '';
        filterLocations('');
        locationFilterSearchInput.focus();

        setTimeout(() => {
            const activeItem = locationFilterModal.querySelector('.custom-filter-item.active');
            if (activeItem) activeItem.scrollIntoView({ block: 'center', behavior: 'smooth' });
        }, 50);
    }

    function closeLocationFilterModal() {
        locationFilterModal.style.display = 'none';
    }

    function selectLocationFilter(id, name) {
        locationSelect.value = id;
        locationFilterTrigger.textContent = name;
        clearRequestFieldError('location_id');
        
        const items = locationFilterModal.querySelectorAll('.custom-filter-item');
        items.forEach(item => {
            if (item.getAttribute('data-id') === String(id)) item.classList.add('active');
            else item.classList.remove('active');
        });

        closeLocationFilterModal();
    }

    function filterLocations(query) {
        const lowerQuery = query.toLowerCase();
        const items = locationFilterModal.querySelectorAll('.custom-filter-item');
        items.forEach(item => {
            const name = item.getAttribute('data-name').toLowerCase();
            if (name.includes(lowerQuery)) item.style.display = 'block';
            else item.style.display = 'none';
        });
    }

    locationFilterModal.addEventListener('click', function(e) {
        if (e.target === this) closeLocationFilterModal();
    });


    // --- Location Loading Logic ---
    function loadLocations() {
        const plantId = plantSelect.value;
        locationSelect.innerHTML = '<option value="">Memuat...</option>';
        syncLocationFilterList();

        if (!plantId) {
            locationSelect.innerHTML = '<option value="">Pilih Plant terlebih dahulu</option>';
            syncLocationFilterList();
            return;
        }

        fetch(`/api/locations?plant_id=${plantId}`, { headers: { Accept: 'application/json' } })
            .then(response => response.json())
            .then(payload => {
                locationSelect.innerHTML = '<option value="">Pilih Lokasi</option>';
                payload.data.forEach(location => {
                    const option = new Option(location.name, location.id);
                    locationSelect.appendChild(option);
                });
                syncLocationFilterList();
            })
            .catch(() => {
                locationSelect.innerHTML = '<option value="">Gagal memuat lokasi</option>';
                syncLocationFilterList();
            });
    }

    plantSelect?.addEventListener('change', loadLocations);

    // Dimension toggle logic
    function syncRequestDimensionFields(shapeVal) {
        const groups = {
            RF: { selector: '.js-dim-rf', fields: ['thickness', 'width'] },
            RH: { selector: '.js-dim-rh', fields: ['d_outer', 'd_inner'] },
            RR: { selector: '.js-dim-rr', fields: ['diameter'] },
        };

        Object.entries(groups).forEach(([code, cfg]) => {
            const isActive = code === shapeVal;
            document.querySelectorAll(cfg.selector).forEach(wrapper => {
                wrapper.style.display = isActive ? '' : 'none';
            });
            cfg.fields.forEach(fieldId => {
                const input = document.getElementById(fieldId);
                if (!input) return;
                input.disabled = !isActive;
                input.required = isActive;
                if (!isActive) {
                    input.value = '';
                    clearRequestFieldError(fieldId);
                }
            });
        });
    }

    document.querySelectorAll('.js-shape-radio').forEach(radio => {
        radio.addEventListener('change', function() {
            syncRequestDimensionFields(this.value);
        });
    });

    // Clear inline validation errors on user input / selection
    ['thickness', 'width', 'd_outer', 'd_inner', 'diameter', 'length', 'lot_number', 'print_count'].forEach(field => {
        document.getElementById(field)?.addEventListener('input', () => clearRequestFieldError(field));
    });
    plantSelect?.addEventListener('change', () => {
        clearRequestFieldError('plant_id');
        clearRequestFieldError('location_id');
    });

    // Trigger initial state
    document.querySelector('.js-shape-radio:checked').dispatchEvent(new Event('change'));

    // --- Auto-Suggestion Lot Number ---
    function fetchDimensionSuggestions() {
        const materialCode = materialSelect.value;
        const lotBox = document.getElementById('lotNumberSuggestionBox');
        if (!materialCode) {
            if (lotBox) lotBox.style.display = 'none';
            return;
        }

        fetch(`/api/barcode-request/suggestions?material_code=${encodeURIComponent(materialCode)}`, {
            headers: { 'Accept': 'application/json' }
        })
        .then(res => res.json())
        .then(payload => {
            if (!payload.success) return;

            // Tampilkan riwayat lot number di lotNumberSuggestionBox
            if (lotBox) {
                if (payload.lot_history && payload.lot_history.length > 0) {
                    let lotHtml = '<div style="font-weight: 600; font-size: 13px; color: var(--primary); margin-bottom: 6px; display: flex; align-items: center; gap: 6px;"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="width:16px;height:16px;"><path stroke-linecap="round" stroke-linejoin="round" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"></path></svg> Riwayat Lot Number material ini (klik untuk otomatis mengisi):</div>';
                    lotHtml += '<div style="display: flex; gap: 8px; flex-wrap: wrap;">';
                    payload.lot_history.forEach(lot => {
                        const escLot = encodeURIComponent(lot);
                        lotHtml += `<button type="button" class="btn btn-sm" style="background: #fff; border: 1px solid #b6effb; color: #0d6efd; font-size: 12px; padding: 4px 10px; border-radius: 20px; transition: all 0.2s; cursor: pointer;" onclick="document.getElementById('lot_number').value = decodeURIComponent('${escLot}'); clearRequestFieldError('lot_number');" onmouseover="this.style.background='#d0ebff'" onmouseout="this.style.background='#fff'">
                            <strong>${lot}</strong>
                        </button>`;
                    });
                    lotHtml += '</div>';
                    lotBox.innerHTML = lotHtml;
                    lotBox.style.display = 'block';
                } else {
                    lotBox.style.display = 'none';
                }
            }
        })
        .catch(err => console.error('Gagal memuat saran lot:', err));
    }

    materialSelect.addEventListener('change', fetchDimensionSuggestions);

    // Form submit
    document.getElementById('requestForm').addEventListener('submit', function(e) {
        e.preventDefault();

        if (!validateRequestFormClient()) {
            return;
        }
        
        const btn = document.getElementById('btnSubmit');
        const originalText = btn.textContent;
        btn.disabled = true;
        btn.textContent = 'Menyimpan...';

        const formData = new FormData(this);
        const data = Object.fromEntries(formData.entries());

        fetch(this.action, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('input[name="_token"]').value
            },
            body: JSON.stringify(data)
        })
        .then(async response => {
            const payload = await response.json();
            if (!response.ok) throw payload;
            return payload;
        })
        .then(payload => {
            showToast(payload.message || 'Request berhasil dibuat', 'success');
            
            // Reset form but keep plant if possible
            const plantId = plantSelect.value;
            this.reset();
            clearAllRequestFieldErrors();
            plantSelect.value = plantId;
            document.querySelector('.js-shape-radio:checked').dispatchEvent(new Event('change'));
            
            // Sync triggers back
            syncMaterialFilterList();
            loadLocations();
            
            if (requestsTable) requestsTable.ajax.reload(null, false);
        })
        .catch(error => {
            const fieldErrors = error?.errors || {};
            const invalidTargets = [];
            Object.entries(fieldErrors).forEach(([field, messages]) => {
                if (messages?.[0] && requestFieldTargetMap[field]) {
                    invalidTargets.push(setRequestFieldError(field, messages[0]));
                }
            });
            const firstTarget = invalidTargets.find(Boolean);
            if (firstTarget) {
                firstTarget.scrollIntoView({ behavior: 'smooth', block: 'center' });
                firstTarget.focus({ preventScroll: true });
            }
            const msg = error.message || Object.values(fieldErrors)[0]?.[0] || 'Terjadi kesalahan.';
            showToast(msg, 'error');
        })
        .finally(() => {
            btn.disabled = false;
            btn.textContent = originalText;
        });
    });

    // DataTable init
    $(document).ready(function() {
        requestsTable = $('#requests-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: '{{ route("api.barcode-request") }}',
            order: [[8, 'desc']],
            columns: [
                { data: 'material_info', name: 'material_name' },
                { data: 'shape_name', name: 'shape_name' },
                { data: 'size', name: 'size', searchable: false, orderable: false, render: function(data, type, row) {
                    if (data) return data;
                    if (row.shape_code === 'RF') return `${row.thickness} x ${row.width} x ${row.length}`;
                    if (row.shape_code === 'RH') {
                        return (row.d_outer !== null || row.d_inner !== null)
                            ? `OD ${row.d_outer ?? '-'} x ID ${row.d_inner ?? '-'} x ${row.length}`
                            : `${row.thickness ?? '-'} x ${row.width ?? '-'} x ${row.length}`;
                    }
                    if (row.shape_code === 'RR') return `\u2300${row.diameter} x ${row.length}`;
                    return '-';
                }},
                { data: 'lot_number', name: 'lot_number' },
                { data: 'print_count', name: 'print_count' },
                { data: 'plant_name', name: 'plant.name' },
                { data: 'location_name', name: 'location.name' },
                { data: 'status', name: 'status', render: function(data) {
                    let badgeClass = data === 'pending' ? 'badge-warning' : (data === 'approved' || data === 'printed' ? 'badge-success' : 'badge-danger');
                    return `<span class="badge ${badgeClass}" style="padding: 4px 8px; border-radius: 4px;">${String(data).toUpperCase()}</span>`;
                }},
                { data: 'created_at', name: 'created_at' },
                { data: null, searchable: false, orderable: false, render: function(data, type, row) {
                    if (row.status === 'pending') {
                        return `<button class="btn btn-sm btn-danger" onclick="cancelRequest(${row.id})" style="padding: 2px 8px; font-size: 12px; border: 1px solid #dc3545; background: #fff; color: #dc3545; border-radius: 4px;">Batalkan</button>`;
                    }
                    return '';
                }}
            ],
            language: { emptyTable: 'Belum ada request barcode.' }
        });
    });

    window.cancelRequest = function(id) {
        if (typeof confirmAction === 'function') {
            confirmAction('Batalkan request ini?', () => doCancel(id));
        } else {
            if (confirm('Batalkan request ini?')) doCancel(id);
        }
    };
    
    function doCancel(id) {
        fetch(`/api/barcode-request/${id}`, {
            method: 'DELETE',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('input[name="_token"]').value
            }
        })
        .then(async response => {
            const payload = await response.json();
            if (!response.ok) throw payload;
            return payload;
        })
        .then(payload => {
            showToast(payload.message || 'Request dibatalkan', 'success');
            if (requestsTable) requestsTable.ajax.reload(null, false);
        })
        .catch(error => {
            showToast(error.message || 'Gagal membatalkan request', 'error');
        });
    }
</script>
@endpush

</x-layouts.app>
