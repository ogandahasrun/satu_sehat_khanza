<?php
$page_title = "Monitoring Service Otomatis";
$current_page = "service_monitor";
include 'layout/header.php';
$today = date('Y-m-d');
?>

<style>
.mon-toolbar {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    align-items: center;
    justify-content: space-between;
    background: #fff;
    padding: 16px 20px;
    border-radius: var(--radius);
    border: 1px solid var(--border);
    box-shadow: var(--shadow-sm);
    margin-bottom: 20px;
}
.mon-toolbar-group {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    align-items: center;
}
.mon-input, .mon-select {
    padding: 8px 12px;
    border: 1px solid var(--border);
    border-radius: 8px;
    font-family: inherit;
    font-size: 13px;
    color: var(--text-main);
    background: #fff;
}
.mon-btn {
    padding: 8px 14px;
    border-radius: 8px;
    border: 1px solid transparent;
    font-family: inherit;
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    transition: var(--transition);
}
.mon-btn:disabled { opacity: 0.6; cursor: not-allowed; }
.mon-btn-primary { background: var(--ss-green); color: #fff; }
.mon-btn-primary:hover:not(:disabled) { background: var(--ss-green-dark); }
.mon-btn-blue { background: #2563eb; color: #fff; }
.mon-btn-blue:hover:not(:disabled) { background: #1d4ed8; }
.mon-btn-outline { background: #fff; border-color: var(--border); color: var(--text-main); }
.mon-btn-outline:hover:not(:disabled) { background: #f1f5f9; }
.mon-btn-sm { padding: 5px 10px; font-size: 12px; }
.mon-check {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 13px;
    font-weight: 500;
    color: #b45309;
    background: #fffbeb;
    border: 1px solid #fde68a;
    padding: 6px 10px;
    border-radius: 8px;
    cursor: pointer;
}
.kpi-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 16px;
    margin-bottom: 20px;
}
.kpi-card {
    background: #fff;
    border: 1px solid var(--border);
    border-radius: var(--radius);
    padding: 18px 20px;
    display: flex;
    align-items: center;
    gap: 16px;
    box-shadow: var(--shadow-sm);
}
.kpi-icon {
    width: 48px; height: 48px;
    border-radius: 12px;
    display: flex; align-items: center; justify-content: center;
    font-size: 20px; flex-shrink: 0;
}
.kpi-val { font-size: 24px; font-weight: 700; line-height: 1.2; }
.kpi-lbl { font-size: 12px; color: var(--text-muted); margin-top: 2px; }
.kpi-sub { font-size: 11px; color: var(--text-muted); margin-top: 4px; }

.mon-tabs {
    display: flex;
    gap: 6px;
    border-bottom: 1px solid var(--border);
    margin-bottom: 16px;
}
.mon-tab {
    padding: 10px 18px;
    background: none;
    border: none;
    border-bottom: 2px solid transparent;
    font-family: inherit;
    font-size: 14px;
    font-weight: 600;
    color: var(--text-muted);
    cursor: pointer;
}
.mon-tab.active {
    color: var(--ss-green);
    border-bottom-color: var(--ss-green);
}
.tab-pane { display: none; }
.tab-pane.active { display: block; }

.mon-table-wrap {
    overflow-x: auto;
    background: #fff;
    border: 1px solid var(--border);
    border-radius: var(--radius);
}
.mon-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
}
.mon-table th {
    background: #f8fafc;
    text-align: left;
    padding: 11px 14px;
    font-weight: 600;
    color: #475569;
    border-bottom: 1px solid var(--border);
    white-space: nowrap;
}
.mon-table td {
    padding: 10px 14px;
    border-bottom: 1px solid #f1f5f9;
    vertical-align: middle;
}
.mon-table tr:hover td { background: #f8fafc; }

.badge {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 3px 8px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 600;
    white-space: nowrap;
}
.badge-green  { background: #dcfce7; color: #166534; }
.badge-red    { background: #fee2e2; color: #991b1b; }
.badge-amber  { background: #fef3c7; color: #92400e; }
.badge-blue   { background: #dbeafe; color: #1e40af; }
.badge-gray   { background: #f1f5f9; color: #475569; }

.switch {
    position: relative; display: inline-block; width: 36px; height: 20px;
}
.switch input { opacity: 0; width: 0; height: 0; }
.slider {
    position: absolute; cursor: pointer; top: 0; left: 0; right: 0; bottom: 0;
    background: #cbd5e1; transition: .2s; border-radius: 20px;
}
.slider:before {
    position: absolute; content: ""; height: 14px; width: 14px;
    left: 3px; bottom: 3px; background: #fff; transition: .2s; border-radius: 50%;
}
input:checked + .slider { background: var(--ss-green); }
input:checked + .slider:before { transform: translateX(16px); }

.cat-pills { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 12px; }
.cat-pill {
    padding: 6px 12px; border-radius: 999px; border: 1px solid var(--border);
    background: #fff; font-size: 12px; font-weight: 500; cursor: pointer;
}
.cat-pill.active { background: var(--ss-green); color: #fff; border-color: var(--ss-green); }

.toast-box {
    position: fixed; bottom: 20px; right: 20px; z-index: 9999;
    max-width: 420px; display: flex; flex-direction: column; gap: 8px;
}
.toast-item {
    padding: 12px 16px; border-radius: 10px; color: #fff;
    font-size: 13px; box-shadow: var(--shadow-md);
}
.toast-ok  { background: #166534; }
.toast-err { background: #991b1b; }
.toast-info { background: #1e40af; }

/* Modal */
.mon-modal-backdrop {
    display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.55);
    z-index: 1000; align-items: center; justify-content: center; padding: 20px;
}
.mon-modal-backdrop.open { display: flex; }
.mon-modal {
    background: #fff; width: 100%; max-width: 860px; max-height: 90vh;
    border-radius: 12px; overflow: hidden; display: flex; flex-direction: column;
}
.mon-modal-head {
    padding: 16px 20px; border-bottom: 1px solid var(--border);
    display: flex; justify-content: space-between; align-items: center;
}
.mon-modal-body {
    padding: 18px 20px; overflow-y: auto; font-size: 13px;
}
.json-pre {
    background: #0f172a; color: #e2e8f0; padding: 12px; border-radius: 8px;
    font-size: 12px; overflow-x: auto; max-height: 260px; white-space: pre-wrap; word-break: break-word;
}
.err-trunc {
    max-width: 240px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; display: inline-block;
    color: #b91c1c; font-size: 12px;
}
.guide-box {
    background: #f8fafc; border: 1px solid var(--border); border-radius: var(--radius);
    padding: 18px 20px; margin-bottom: 16px; font-size: 13px; line-height: 1.6;
}
.guide-box code {
    background: #e2e8f0; padding: 2px 6px; border-radius: 4px; font-size: 12px;
}
.active-filter-bar {
    display: flex;
    flex-wrap: wrap;
    gap: 10px 18px;
    align-items: center;
    justify-content: space-between;
    background: #f0fdf4;
    border: 1px solid #bbf7d0;
    color: #166534;
    padding: 10px 16px;
    border-radius: var(--radius);
    margin-top: -10px;
    margin-bottom: 18px;
    font-size: 13px;
}
.active-filter-bar.dirty {
    background: #fffbeb;
    border-color: #fde68a;
    color: #92400e;
}
.active-filter-items {
    display: flex;
    flex-wrap: wrap;
    gap: 8px 16px;
    align-items: center;
}
</style>

<!-- Toolbar Kontrol -->
<div class="mon-toolbar">
    <div class="mon-toolbar-group">
        <label style="font-size:13px;font-weight:600;">Tanggal:</label>
        <input type="date" id="tgl1" class="mon-input" value="<?php echo $today; ?>" onchange="onFilterInputChange()">
        <span style="font-size:12px;color:var(--text-muted);">s.d.</span>
        <input type="date" id="tgl2" class="mon-input" value="<?php echo $today; ?>" onchange="onFilterInputChange()">
        <select id="selKdPj" class="mon-select" title="Filter Jenis Bayar (Penjab)" onchange="onFilterInputChange()">
            <option value="">Semua Penjab</option>
        </select>
        <select id="selStatusLanjut" class="mon-select" title="Filter Status Pasien" onchange="onStatusLanjutChange()">
            <option value="">Ralan &amp; Ranap</option>
            <option value="Ralan">Ralan Saja</option>
            <option value="Ranap">Ranap Saja</option>
        </select>
        <select id="selKdPoli" class="mon-select" style="display:none;" title="Filter Poliklinik (Rawat Jalan)" onchange="onFilterInputChange()">
            <option value="">Semua Poliklinik</option>
        </select>
        <button class="mon-btn mon-btn-primary" id="btnTampilkan" onclick="applyFilters()" title="Tampilkan data &amp; terapkan filter tanggal, penjab, dan status pasien">
            <i class="fas fa-filter"></i> Tampilkan
        </button>
        <button class="mon-btn mon-btn-outline mon-btn-sm" onclick="saveDefaultFilters()" title="Simpan pilihan Penjab &amp; Ralan/Ranap ini sebagai filter default jadwal otomatis (Task Scheduler)">
            <i class="fas fa-save"></i> Set Default Jadwal
        </button>
    </div>
    <div class="mon-toolbar-group">
        <button class="mon-btn mon-btn-blue" id="btnRunFast" onclick="runSync('fast')">
            <i class="fas fa-bolt"></i> Jalankan Cepat (3 Modul)
        </button>
        <button class="mon-btn mon-btn-primary" id="btnRunAll" onclick="runSync('all')">
            <i class="fas fa-play"></i> <span id="lblRunAll">Jalankan Semua (30 Modul)</span>
        </button>
        <button class="mon-btn mon-btn-outline" id="btnTestConn" onclick="testConnection()">
            <i class="fas fa-plug"></i> Tes Koneksi &amp; Token
        </button>
        <button class="mon-btn mon-btn-outline" onclick="refreshAll()" title="Muat ulang data">
            <i class="fas fa-sync-alt"></i>
        </button>
    </div>
</div>

<!-- Info Periode & Filter Aktif -->
<div class="active-filter-bar" id="activeFilterBar">
    <div class="active-filter-items">
        <span><i class="fas fa-calendar-check"></i> <b>Periode Aktif:</b> <span id="lblActivePeriod"><?php echo $today; ?> s.d. <?php echo $today; ?></span></span>
        <span id="lblActiveFilters" style="opacity:0.9;">Penjab: Semua &bull; Status: Ralan &amp; Ranap</span>
        <span id="lblVisitStats" style="font-weight:600;"></span>
    </div>
    <div id="lblFilterDirty" style="display:none;font-weight:600;">
        <i class="fas fa-exclamation-circle"></i> Filter diubah — klik <b>Tampilkan</b> untuk memperbarui tampilan
    </div>
</div>

<!-- KPI Summary -->
<div class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-icon" style="background:#dcfce7;color:#16a34a;"><i class="fas fa-check-circle"></i></div>
        <div>
            <div class="kpi-val" id="kpiSent">0</div>
            <div class="kpi-lbl" id="kpiSentLbl">Terkirim (Hari Ini)</div>
            <div class="kpi-sub" id="kpiTotalItems">Total diproses: 0</div>
        </div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon" style="background:#fee2e2;color:#dc2626;"><i class="fas fa-exclamation-triangle"></i></div>
        <div>
            <div class="kpi-val" id="kpiFailed" style="color:#dc2626;">0</div>
            <div class="kpi-lbl" id="kpiFailedLbl">Gagal (Hari Ini)</div>
            <div class="kpi-sub" id="kpiSkipped">Dilewati: 0</div>
        </div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon" style="background:#dbeafe;color:#2563eb;"><i class="fas fa-key"></i></div>
        <div>
            <div class="kpi-val" id="kpiToken" style="font-size:16px;">Memeriksa...</div>
            <div class="kpi-lbl">OAuth2 Token &amp; Cache IHS</div>
            <div class="kpi-sub" id="kpiIhs">IHS Cache: 0</div>
        </div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon" style="background:#f3e8ff;color:#7c3aed;"><i class="fas fa-clock"></i></div>
        <div>
            <div class="kpi-val" id="kpiLastRun" style="font-size:15px;">Belum Pernah</div>
            <div class="kpi-lbl">Eksekusi Terakhir</div>
            <div class="kpi-sub" id="kpiOrg">Org ID: -</div>
        </div>
    </div>
</div>

<!-- Tabs -->
<div class="mon-tabs">
    <button class="mon-tab active" onclick="switchTab('modules', this)"><i class="fas fa-cubes"></i> <span id="lblTabModules">Status 30 Modul</span></button>
    <button class="mon-tab" onclick="switchTab('logs', this)"><i class="fas fa-list-alt"></i> Log Pengiriman</button>
    <button class="mon-tab" onclick="switchTab('runs', this)"><i class="fas fa-history"></i> Riwayat Eksekusi &amp; Jadwal</button>
</div>

<!-- Tab 1: Status Modul -->
<div id="tab-modules" class="tab-pane active">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:10px;">
        <div class="cat-pills" id="catPills">
            <button class="cat-pill active" id="pillAll" onclick="filterCategory('ALL', this)">Semua (30)</button>
            <button class="cat-pill" onclick="filterCategory('Encounter', this)">Encounter</button>
            <button class="cat-pill" onclick="filterCategory('Klinis', this)">Klinis</button>
            <button class="cat-pill" onclick="filterCategory('Farmasi', this)">Farmasi</button>
            <button class="cat-pill" onclick="filterCategory('Radiologi', this)">Radiologi</button>
            <button class="cat-pill" onclick="filterCategory('Laboratorium', this)">Laboratorium</button>
        </div>
        <div style="display:flex;gap:8px;">
            <button class="mon-btn mon-btn-outline mon-btn-sm" onclick="clearCache('token')"><i class="fas fa-eraser"></i> Reset Token Cache</button>
            <button class="mon-btn mon-btn-outline mon-btn-sm" onclick="clearCache('ihs')"><i class="fas fa-eraser"></i> Reset IHS Cache</button>
        </div>
    </div>
    <div class="mon-table-wrap">
        <table class="mon-table">
            <thead>
                <tr>
                    <th style="width:55px;">Aktif</th>
                    <th>Modul &amp; Resource FHIR</th>
                    <th>Jadwal</th>
                    <th id="thPeriodCounts">Periode Terpilih (Sukses / Gagal / Skip)</th>
                    <th>Status Terakhir</th>
                    <th>Terakhir Jalan</th>
                    <th>Keterangan / Error Terakhir</th>
                    <th style="text-align:right;">Aksi</th>
                </tr>
            </thead>
            <tbody id="tbodyModules">
                <tr><td colspan="8" style="text-align:center;padding:30px;color:var(--text-muted);">Memuat data modul...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Tab 2: Log Pengiriman -->
<div id="tab-logs" class="tab-pane">
    <div class="mon-toolbar" style="margin-bottom:12px;padding:12px 16px;">
        <div class="mon-toolbar-group">
            <select id="logFilterModule" class="mon-select" onchange="loadLogs()">
                <option value="">Semua Modul</option>
            </select>
            <select id="logFilterStatus" class="mon-select" onchange="loadLogs()">
                <option value="">Semua Status</option>
                <option value="sent">Terkirim (sent)</option>
                <option value="failed">Gagal (failed)</option>
                <option value="skipped">Dilewati (skipped)</option>
            </select>
            <input type="date" id="logFilterTgl1" class="mon-input" value="<?php echo $today; ?>" onchange="loadLogs()">
            <span style="font-size:12px;color:var(--text-muted);">s.d.</span>
            <input type="date" id="logFilterTgl2" class="mon-input" value="<?php echo $today; ?>" onchange="loadLogs()">
            <input type="text" id="logFilterSearch" class="mon-input" placeholder="Cari No.Rawat / Pasien / Error..." onkeyup="if(event.key==='Enter') loadLogs()">
            <button class="mon-btn mon-btn-primary mon-btn-sm" onclick="loadLogs()"><i class="fas fa-search"></i> Tampilkan Log</button>
        </div>
    </div>
    <div class="mon-table-wrap">
        <table class="mon-table">
            <thead>
                <tr>
                    <th>Waktu</th>
                    <th>Modul</th>
                    <th>Ref ID</th>
                    <th>Pasien / Item</th>
                    <th>HTTP</th>
                    <th>Status</th>
                    <th>FHIR Resource ID / Pesan</th>
                    <th style="text-align:right;">JSON</th>
                </tr>
            </thead>
            <tbody id="tbodyLogs">
                <tr><td colspan="8" style="text-align:center;padding:30px;color:var(--text-muted);">Pilih tab untuk memuat log...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Tab 3: Riwayat Eksekusi & Jadwal -->
<div id="tab-runs" class="tab-pane">
    <div class="guide-box">
        <strong><i class="fas fa-terminal"></i> Pengaturan Pengiriman Otomatis (Windows Task Scheduler &amp; Ubuntu systemd)</strong><br>
        <b>Windows:</b> Jalankan <code>service\setup_task_scheduler.bat</code> dengan <b>Run as Administrator</b>.<br>
        <b>Ubuntu / Linux (<code>systemctl</code>):</b> Jalankan <code>sudo bash service/setup_systemd_ubuntu.sh</code> untuk otomatis membuat &amp; mengaktifkan timer <code>satusehat-fast.timer</code> (5 menit) dan <code>satusehat-full.timer</code> (4 jam) sebagai user <code>www-data</code>.
        <ul style="margin:6px 0 6px 20px;">
            <li><b>Setiap 5 Menit</b> (<code>--mode=fast</code>): <b>Encounter Kunjungan</b> (POST <code>arrived</code> tanpa tunggu billing &amp; PUT <code>finished</code> saat Sudah Bayar) + Encounter Radiologi + ServiceRequest Radiologi</li>
            <li><b>Setiap 4 Jam</b> (<code>--mode=full</code>): Seluruh modul SatuSehat berurutan (Encounter, Master Obat, 10 TTV, Vaksin, Prosedur, Diagnosa, EpisodeOfCare, ClinicalImpression, Diet, NutritionOrder, Farmasi, Radiologi, Lab PK/MB, CarePlan, Telaah Resep, Alergi, Orthanc DICOM Router)</li>
        </ul>
        <span style="color:var(--text-muted);font-size:12px;">Catatan: Pengaturan Orthanc &amp; batas batch ada di <code>service/config.php</code>. File mapping alergi ada di <code>service/cache/alergisatusehat.json</code>.</span>
    </div>

    <div class="mon-table-wrap">
        <table class="mon-table">
            <thead>
                <tr>
                    <th>Run #</th>
                    <th>Mode</th>
                    <th>Pemicu</th>
                    <th>Rentang Tanggal</th>
                    <th>Status</th>
                    <th>Mulai</th>
                    <th>Selesai</th>
                    <th>Ditemukan</th>
                    <th>Terkirim</th>
                    <th>Gagal</th>
                    <th>Dilewati</th>
                </tr>
            </thead>
            <tbody id="tbodyRuns">
                <tr><td colspan="11" style="text-align:center;padding:30px;color:var(--text-muted);">Memuat riwayat...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Detail JSON -->
<div class="mon-modal-backdrop" id="jsonModal" onclick="if(event.target===this) closeModal()">
    <div class="mon-modal">
        <div class="mon-modal-head">
            <h3 style="font-size:16px;" id="modalTitle">Detail Pengiriman</h3>
            <button class="mon-btn mon-btn-outline mon-btn-sm" onclick="closeModal()"><i class="fas fa-times"></i> Tutup</button>
        </div>
        <div class="mon-modal-body" id="modalBody"></div>
    </div>
</div>

<div class="toast-box" id="toastBox"></div>

<script>
let allModules = [];
let activeCategory = 'ALL';
let isRunning = false;
let defaultFiltersLoaded = false;
const SERVER_TODAY = '<?php echo $today; ?>';
let activeFilters = {
    tgl1: SERVER_TODAY,
    tgl2: SERVER_TODAY,
    kd_pj: '',
    status_lanjut: '',
    kd_poli: ''
};

function togglePoliSelect() {
    const isRalan = document.getElementById('selStatusLanjut').value === 'Ralan';
    const selPoli = document.getElementById('selKdPoli');
    selPoli.style.display = isRalan ? 'inline-block' : 'none';
    if (!isRalan) {
        selPoli.value = '';
    }
}

function onStatusLanjutChange() {
    togglePoliSelect();
    onFilterInputChange();
}

function getFormFilters() {
    let tgl1 = document.getElementById('tgl1').value || SERVER_TODAY;
    let tgl2 = document.getElementById('tgl2').value || SERVER_TODAY;
    if (tgl1 > tgl2) {
        [tgl1, tgl2] = [tgl2, tgl1];
        document.getElementById('tgl1').value = tgl1;
        document.getElementById('tgl2').value = tgl2;
    }
    const status_lanjut = document.getElementById('selStatusLanjut').value || '';
    const kd_poli = status_lanjut === 'Ralan' ? (document.getElementById('selKdPoli').value || '') : '';
    return {
        tgl1,
        tgl2,
        kd_pj: document.getElementById('selKdPj').value || '',
        status_lanjut,
        kd_poli
    };
}

function onFilterInputChange() {
    const cur = getFormFilters();
    const dirty = (
        cur.tgl1 !== activeFilters.tgl1 ||
        cur.tgl2 !== activeFilters.tgl2 ||
        cur.kd_pj !== activeFilters.kd_pj ||
        cur.status_lanjut !== activeFilters.status_lanjut ||
        cur.kd_poli !== activeFilters.kd_poli
    );
    document.getElementById('activeFilterBar').classList.toggle('dirty', dirty);
    document.getElementById('lblFilterDirty').style.display = dirty ? 'block' : 'none';
}

async function applyFilters() {
    const cur = getFormFilters();
    activeFilters = { ...cur };
    document.getElementById('logFilterTgl1').value = activeFilters.tgl1;
    document.getElementById('logFilterTgl2').value = activeFilters.tgl2;
    document.getElementById('activeFilterBar').classList.remove('dirty');
    document.getElementById('lblFilterDirty').style.display = 'none';

    const btn = document.getElementById('btnTampilkan');
    btn.disabled = true;
    try {
        await loadOverview();
        if (document.getElementById('tab-logs').classList.contains('active')) {
            await loadLogs();
        }
        showToast(`Filter diterapkan: ${activeFilters.tgl1} s.d. ${activeFilters.tgl2}`, 'info');
    } finally {
        btn.disabled = false;
    }
}

async function loadPenjabOptions(selectedVal = '') {
    try {
        const res = await fetch('service_api.php?action=penjab_list');
        const data = await res.json();
        if (!data.success) return;
        const sel = document.getElementById('selKdPj');
        const cur = selectedVal || sel.value;
        sel.innerHTML = '<option value="">Semua Penjab</option>';
        data.penjab.forEach(p => {
            const opt = document.createElement('option');
            opt.value = p.kd_pj;
            opt.textContent = `${p.png_jawab} (${p.kd_pj})`;
            if (p.kd_pj === cur) opt.selected = true;
            sel.appendChild(opt);
        });
    } catch (e) {}
}

async function loadPoliOptions(selectedVal = '') {
    try {
        const res = await fetch('service_api.php?action=poli_list');
        const data = await res.json();
        if (!data.success) return;
        const sel = document.getElementById('selKdPoli');
        const cur = selectedVal || sel.value;
        sel.innerHTML = '<option value="">Semua Poliklinik</option>';
        data.poli.forEach(p => {
            const opt = document.createElement('option');
            opt.value = p.kd_poli;
            opt.textContent = `${p.nm_poli} (${p.kd_poli})`;
            if (p.kd_poli === cur) opt.selected = true;
            sel.appendChild(opt);
        });
    } catch (e) {}
}

async function saveDefaultFilters() {
    const fd = new FormData();
    fd.append('action', 'save_default_filters');
    fd.append('kd_pj', document.getElementById('selKdPj').value);
    fd.append('status_lanjut', document.getElementById('selStatusLanjut').value);
    try {
        const res = await fetch('service_api.php', { method: 'POST', body: fd });
        const data = await res.json();
        showToast(data.message || 'Tersimpan', data.success ? 'ok' : 'err');
    } catch (e) {
        showToast('Gagal menyimpan filter default: ' + e.message, 'err');
    }
}

function esc(s) {
    if (s === null || s === undefined) return '';
    return String(s).replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
}

function showToast(msg, type = 'info') {
    const box = document.getElementById('toastBox');
    const el = document.createElement('div');
    el.className = 'toast-item ' + (type === 'ok' ? 'toast-ok' : (type === 'err' ? 'toast-err' : 'toast-info'));
    el.textContent = msg;
    box.appendChild(el);
    setTimeout(() => el.remove(), 5000);
}

function statusBadge(st) {
    const map = {
        'sent':    ['badge-green', 'Terkirim'],
        'done':    ['badge-green', 'Sukses'],
        'failed':  ['badge-red',   'Gagal'],
        'error':   ['badge-red',   'Error'],
        'partial': ['badge-amber', 'Sebagian Gagal'],
        'skipped': ['badge-gray',  'Dilewati'],
        'dry_run': ['badge-blue',  'Simulasi'],
        'running': ['badge-blue',  'Berjalan...'],
    };
    const [cls, lbl] = map[st] || ['badge-gray', st || 'Belum Jalan'];
    return `<span class="badge ${cls}">${esc(lbl)}</span>`;
}

function switchTab(tab, btn) {
    document.querySelectorAll('.mon-tab').forEach(b => b.classList.remove('active'));
    document.querySelectorAll('.tab-pane').forEach(p => p.classList.remove('active'));
    btn.classList.add('active');
    document.getElementById('tab-' + tab).classList.add('active');
    if (tab === 'logs') loadLogs();
    if (tab === 'runs') loadRuns();
}

function filterCategory(cat, btn) {
    activeCategory = cat;
    document.querySelectorAll('.cat-pill').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
    renderModules();
}

async function loadOverview() {
    try {
        const qs = new URLSearchParams({
            action: 'overview',
            tgl1: activeFilters.tgl1,
            tgl2: activeFilters.tgl2,
            kd_pj: activeFilters.kd_pj,
            status_lanjut: activeFilters.status_lanjut,
            kd_poli: activeFilters.kd_poli
        });
        const res = await fetch('service_api.php?' + qs.toString());
        const data = await res.json();
        if (!data.success) throw new Error(data.message || 'Gagal memuat overview');

        const f = data.filters || activeFilters;
        const isToday = (f.tgl1 === SERVER_TODAY && f.tgl2 === SERVER_TODAY);
        const periodLabel = isToday ? 'Hari Ini' : (f.tgl1 === f.tgl2 ? f.tgl1 : `${f.tgl1} s.d. ${f.tgl2}`);

        const t = data.summary.period || data.summary.today;
        document.getElementById('kpiSent').textContent = t.sent;
        document.getElementById('kpiSentLbl').textContent = `Terkirim (${periodLabel})`;
        document.getElementById('kpiTotalItems').textContent = 'Total diproses: ' + (t.total_items || 0);
        document.getElementById('kpiFailed').textContent = t.failed;
        document.getElementById('kpiFailedLbl').textContent = `Gagal (${periodLabel})`;
        document.getElementById('kpiSkipped').textContent = 'Dilewati (NIK/Validasi): ' + t.skipped;
        document.getElementById('thPeriodCounts').textContent = `${isToday ? 'Hari Ini' : 'Periode Terpilih'} (Sukses / Gagal / Skip)`;

        // Update bar periode aktif & statistik kunjungan SIMRS
        document.getElementById('lblActivePeriod').textContent = `${f.tgl1} s.d. ${f.tgl2}`;
        const selPj = document.getElementById('selKdPj');
        const pjText = f.kd_pj
            ? (selPj.options[selPj.selectedIndex]?.textContent || f.kd_pj)
            : 'Semua';
        const stText = f.status_lanjut || 'Ralan & Ranap';
        const selPoli = document.getElementById('selKdPoli');
        const poliText = (f.status_lanjut === 'Ralan' && f.kd_poli)
            ? ` &bull; Poli: <b>${esc(selPoli.options[selPoli.selectedIndex]?.textContent || f.kd_poli)}</b>`
            : '';
        document.getElementById('lblActiveFilters').innerHTML = `Penjab: <b>${esc(pjText)}</b> &bull; Status: <b>${esc(stText)}</b>${poliText}`;
        const vsEl = document.getElementById('lblVisitStats');
        if (data.visit_stats) {
            const v = data.visit_stats;
            vsEl.innerHTML = `&bull; Kunjungan SIMRS: ${v.total_kunjungan.toLocaleString('id-ID')} (Sudah Bayar: ${v.sudah_bayar.toLocaleString('id-ID')} | Encounter Terkirim: ${v.encounter_sent.toLocaleString('id-ID')})`;
        } else {
            vsEl.textContent = '';
        }

        document.getElementById('kpiToken').innerHTML = data.summary.token_active
            ? '<span style="color:#16a34a;">Aktif (Tercache)</span>'
            : '<span style="color:#64748b;">Siap Request</span>';
        const ihs = data.summary.ihs_cache;
        document.getElementById('kpiIhs').textContent = `IHS Cache: ${ihs.patients_found || 0} Pasien, ${ihs.practitioners_found || 0} Praktisi`;

        const lr = data.summary.last_run;
        document.getElementById('kpiLastRun').textContent = lr ? `${lr.mode} (${lr.tgl1}..${lr.tgl2})` : 'Belum Pernah';
        const df = data.default_filters || {};
        const dfLbl = (df.kd_pj || df.status_lanjut) ? ` | Default: ${df.kd_pj || 'Semua PJ'}/${df.status_lanjut || 'All'}` : '';
        document.getElementById('kpiOrg').textContent = 'Org ID: ' + (data.org_id || '-') + dfLbl;

        if (!defaultFiltersLoaded) {
            defaultFiltersLoaded = true;
            if (df.status_lanjut) {
                document.getElementById('selStatusLanjut').value = df.status_lanjut;
                activeFilters.status_lanjut = df.status_lanjut;
            }
            if (df.kd_pj) {
                activeFilters.kd_pj = df.kd_pj;
            }
            togglePoliSelect();
            loadPenjabOptions(df.kd_pj || '');
            loadPoliOptions('');
        }

        allModules = data.modules;
        const modCount = allModules.length;
        document.getElementById('lblRunAll').textContent = `Jalankan Semua (${modCount} Modul)`;
        document.getElementById('lblTabModules').textContent = `Status ${modCount} Modul`;
        document.getElementById('pillAll').textContent = `Semua (${modCount})`;
        populateModuleDropdown();
        renderModules();
    } catch (e) {
        showToast('Error memuat dashboard: ' + e.message, 'err');
    }
}

function populateModuleDropdown() {
    const sel = document.getElementById('logFilterModule');
    if (sel.options.length > 1) return;
    allModules.forEach(m => {
        const opt = document.createElement('option');
        opt.value = m.key;
        opt.textContent = `${m.category} - ${m.name}`;
        sel.appendChild(opt);
    });
}

function renderModules() {
    const tbody = document.getElementById('tbodyModules');
    const list = activeCategory === 'ALL' ? allModules : allModules.filter(m => m.category === activeCategory);
    if (!list.length) {
        tbody.innerHTML = '<tr><td colspan="8" style="text-align:center;padding:24px;color:var(--text-muted);">Tidak ada modul</td></tr>';
        return;
    }
    tbody.innerHTML = list.map(m => {
        const lr = m.last_run;
        const schedBadge = m.schedule === 'fast'
            ? '<span class="badge badge-blue"><i class="fas fa-bolt"></i> 5 Menit</span>'
            : '<span class="badge badge-gray"><i class="fas fa-clock"></i> 4 Jam</span>';
        const lastStatus = lr ? statusBadge(lr.status) : '<span class="badge badge-gray">Belum Pernah</span>';
        const lrRange = (lr && lr.tgl1)
            ? `<br><small style="color:#2563eb;font-weight:500;">Periode: ${esc(lr.tgl1)}${lr.tgl2 && lr.tgl2 !== lr.tgl1 ? ' s.d. ' + esc(lr.tgl2) : ''}${lr.dry_run ? ' [DRY]' : ''}</small>`
            : '';
        const lastTime = lr ? `${esc(lr.finished_at)}${lrRange}<br><small style="color:var(--text-muted);">${lr.duration_ms} ms | found: ${lr.found}</small>` : '-';
        const errHtml = (lr && lr.last_error)
            ? `<span class="err-trunc" title="${esc(lr.last_error)}">${esc(lr.last_error)}</span>`
            : `<span style="color:var(--text-muted);font-size:12px;">${esc(m.desc)}</span>`;

        return `<tr>
            <td>
                <label class="switch">
                    <input type="checkbox" ${m.enabled ? 'checked' : ''} onchange="toggleModule('${esc(m.key)}', this.checked)">
                    <span class="slider"></span>
                </label>
            </td>
            <td>
                <div style="font-weight:600;">${esc(m.name)}</div>
                <div style="font-size:11px;color:var(--text-muted);"><code>${esc(m.key)}</code> &bull; ${esc(m.category)} &bull; FHIR <b>${esc(m.fhir)}</b></div>
            </td>
            <td>${schedBadge}</td>
            <td>
                <span class="badge badge-green">${m.today.sent}</span>
                <span class="badge ${m.today.failed > 0 ? 'badge-red' : 'badge-gray'}">${m.today.failed}</span>
                <span class="badge badge-gray">${m.today.skipped}</span>
            </td>
            <td>${lastStatus}</td>
            <td style="font-size:12px;">${lastTime}</td>
            <td>${errHtml}</td>
            <td style="text-align:right;white-space:nowrap;">
                <button class="mon-btn mon-btn-outline mon-btn-sm" onclick="runSync('module','${esc(m.key)}')" title="Jalankan &amp; kirim modul ini sesuai filter tanggal di atas">
                    <i class="fas fa-play"></i> Jalankan
                </button>
            </td>
        </tr>`;
    }).join('');
}

async function toggleModule(key, enabled) {
    const fd = new FormData();
    fd.append('action', 'toggle_module');
    fd.append('module_key', key);
    fd.append('enabled', enabled ? '1' : '0');
    try {
        const res = await fetch('service_api.php', { method: 'POST', body: fd });
        const data = await res.json();
        if (!data.success) throw new Error(data.message);
        showToast(`Modul ${key} ${enabled ? 'diaktifkan' : 'dinonaktifkan'}`, 'ok');
    } catch (e) {
        showToast('Gagal mengubah status modul: ' + e.message, 'err');
        loadOverview();
    }
}

async function runSync(mode, moduleKey = '') {
    if (isRunning) {
        showToast('Masih ada proses pengiriman yang berjalan di browser ini.', 'info');
        return;
    }
    const cur = getFormFilters();
    activeFilters = { ...cur };
    document.getElementById('logFilterTgl1').value = activeFilters.tgl1;
    document.getElementById('logFilterTgl2').value = activeFilters.tgl2;
    document.getElementById('activeFilterBar').classList.remove('dirty');
    document.getElementById('lblFilterDirty').style.display = 'none';

    const tgl1 = cur.tgl1;
    const tgl2 = cur.tgl2;
    const kdPj = cur.kd_pj;
    const stLanjut = cur.status_lanjut;
    const kdPoli = cur.kd_poli;

    const label = mode === 'module' ? `modul "${moduleKey}"` : `mode "${mode}"`;
    const selPoli = document.getElementById('selKdPoli');
    const poliStr = kdPoli ? `, Poli=${selPoli.options[selPoli.selectedIndex]?.textContent || kdPoli}` : '';
    const flt = `Penjab=${kdPj || 'Semua'}, Status=${stLanjut || 'Semua'}${poliStr}`;
    if (!confirm(`Kirim data ke SatuSehat untuk ${label} tanggal ${tgl1} s.d. ${tgl2} (${flt})?`)) {
        return;
    }

    isRunning = true;
    document.getElementById('btnRunFast').disabled = true;
    document.getElementById('btnRunAll').disabled = true;
    document.getElementById('btnTampilkan').disabled = true;
    showToast(`Menjalankan ${moduleKey || mode} untuk ${tgl1} s.d. ${tgl2}...`, 'info');

    const fd = new FormData();
    fd.append('action', 'run_sync');
    fd.append('mode', mode);
    if (moduleKey) fd.append('module', moduleKey);
    fd.append('tgl1', tgl1);
    fd.append('tgl2', tgl2);
    fd.append('kd_pj', kdPj);
    fd.append('status_lanjut', stLanjut);
    if (kdPoli) fd.append('kd_poli', kdPoli);

    try {
        const res = await fetch('service_api.php', { method: 'POST', body: fd });
        const data = await res.json();
        if (!data.success) {
            showToast(data.message || 'Gagal menjalankan sinkronisasi', 'err');
        } else {
            const t = data.totals;
            showToast(`Selesai Run #${data.run_id} (${tgl1} s.d. ${tgl2}): Ditemukan=${t.found}, Terkirim=${t.sent}, Gagal=${t.failed}, Dilewati=${t.skipped}`, t.failed > 0 ? 'err' : 'ok');
        }
    } catch (e) {
        showToast('Error: ' + e.message, 'err');
    } finally {
        isRunning = false;
        document.getElementById('btnRunFast').disabled = false;
        document.getElementById('btnRunAll').disabled = false;
        document.getElementById('btnTampilkan').disabled = false;
        refreshAll();
    }
}

async function testConnection() {
    const btn = document.getElementById('btnTestConn');
    btn.disabled = true;
    try {
        const res = await fetch('service_api.php?action=test_connection');
        const data = await res.json();
        if (data.success) {
            showToast(`Koneksi DB OK & ${data.token} (Org: ${data.org_id})`, 'ok');
        } else {
            showToast(`DB: ${data.db_ok ? 'OK' : 'GAGAL'} | Token: ${data.token}`, 'err');
        }
        loadOverview();
    } catch (e) {
        showToast('Gagal tes koneksi: ' + e.message, 'err');
    } finally {
        btn.disabled = false;
    }
}

async function clearCache(type) {
    const fd = new FormData();
    fd.append('action', 'clear_cache');
    fd.append('type', type);
    const res = await fetch('service_api.php', { method: 'POST', body: fd });
    const data = await res.json();
    showToast(data.message || 'Cache dibersihkan', data.success ? 'ok' : 'err');
    loadOverview();
}

async function loadLogs() {
    let t1 = document.getElementById('logFilterTgl1').value;
    let t2 = document.getElementById('logFilterTgl2').value;
    if (t1 && t2 && t1 > t2) {
        [t1, t2] = [t2, t1];
        document.getElementById('logFilterTgl1').value = t1;
        document.getElementById('logFilterTgl2').value = t2;
    }
    const params = new URLSearchParams({
        action: 'logs',
        module_key: document.getElementById('logFilterModule').value,
        status: document.getElementById('logFilterStatus').value,
        tgl1: t1,
        tgl2: t2,
        search: document.getElementById('logFilterSearch').value,
        limit: 120
    });
    const tbody = document.getElementById('tbodyLogs');
    tbody.innerHTML = '<tr><td colspan="8" style="text-align:center;padding:24px;color:var(--text-muted);">Memuat log...</td></tr>';
    try {
        const res = await fetch('service_api.php?' + params.toString());
        const data = await res.json();
        if (!data.success || !data.logs.length) {
            tbody.innerHTML = '<tr><td colspan="8" style="text-align:center;padding:24px;color:var(--text-muted);">Tidak ada log pengiriman untuk filter ini.</td></tr>';
            return;
        }
        tbody.innerHTML = data.logs.map(l => `<tr>
            <td style="white-space:nowrap;font-size:12px;">${esc(l.created_at)}</td>
            <td><code>${esc(l.module_key)}</code></td>
            <td style="font-size:12px;">${esc(l.ref_id)}</td>
            <td>${esc(l.patient_name)}</td>
            <td style="white-space:nowrap;font-size:12px;"><b>${esc(l.http_method)}</b> ${l.http_code ? '(' + l.http_code + ')' : ''}</td>
            <td>${statusBadge(l.status)}</td>
            <td style="font-size:12px;">
                ${l.resource_id ? `<span style="color:#166534;"><code>${esc(l.resource_id)}</code></span>` : ''}
                ${l.error_message ? `<div style="color:#b91c1c;">${esc(l.error_message)}</div>` : ''}
            </td>
            <td style="text-align:right;">
                <button class="mon-btn mon-btn-outline mon-btn-sm" onclick="openLogDetail(${l.id})"><i class="fas fa-code"></i></button>
            </td>
        </tr>`).join('');
    } catch (e) {
        tbody.innerHTML = `<tr><td colspan="8" style="text-align:center;color:#dc2626;">Error: ${esc(e.message)}</td></tr>`;
    }
}

async function openLogDetail(id) {
    const res = await fetch('service_api.php?action=log_detail&id=' + id);
    const data = await res.json();
    if (!data.success) {
        showToast(data.message || 'Gagal memuat detail', 'err');
        return;
    }
    const d = data.detail;
    const pretty = s => {
        if (!s) return '(kosong)';
        try { return JSON.stringify(JSON.parse(s), null, 2); } catch { return s; }
    };
    document.getElementById('modalTitle').textContent = `Log #${d.id} — ${d.module_key} (${d.ref_id})`;
    document.getElementById('modalBody').innerHTML = `
        <div style="margin-bottom:12px;display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
            ${statusBadge(d.status)}
            <span><b>Method:</b> ${esc(d.http_method)} ${esc(d.endpoint)}</span>
            <span><b>HTTP:</b> ${d.http_code}</span>
            <span><b>Waktu:</b> ${esc(d.created_at)}</span>
        </div>
        ${d.resource_id ? `<div style="margin-bottom:10px;"><b>Resource ID:</b> <code>${esc(d.resource_id)}</code></div>` : ''}
        ${d.error_message ? `<div style="margin-bottom:12px;padding:10px;background:#fee2e2;color:#991b1b;border-radius:8px;"><b>Pesan:</b> ${esc(d.error_message)}</div>` : ''}
        <div style="margin-bottom:12px;">
            <div style="font-weight:600;margin-bottom:4px;">Request JSON</div>
            <pre class="json-pre">${esc(pretty(d.request_json))}</pre>
        </div>
        <div>
            <div style="font-weight:600;margin-bottom:4px;">Response JSON</div>
            <pre class="json-pre">${esc(pretty(d.response_json))}</pre>
        </div>
    `;
    document.getElementById('jsonModal').classList.add('open');
}

function closeModal() {
    document.getElementById('jsonModal').classList.remove('open');
}

async function loadRuns() {
    const tbody = document.getElementById('tbodyRuns');
    const res = await fetch('service_api.php?action=runs&limit=30');
    const data = await res.json();
    if (!data.success || !data.runs.length) {
        tbody.innerHTML = '<tr><td colspan="11" style="text-align:center;padding:24px;color:var(--text-muted);">Belum ada riwayat eksekusi.</td></tr>';
        return;
    }
    tbody.innerHTML = data.runs.map(r => `<tr>
        <td><b>#${r.id}</b></td>
        <td><code>${esc(r.mode)}</code> ${r.dry_run == 1 ? '<span class="badge badge-blue">DRY-RUN</span>' : ''}</td>
        <td><span class="badge badge-gray">${esc(r.trigger_source)}</span></td>
        <td style="font-size:12px;">${esc(r.tgl1)} s.d. ${esc(r.tgl2)}</td>
        <td>${statusBadge(r.status)}</td>
        <td style="font-size:12px;">${esc(r.started_at)}</td>
        <td style="font-size:12px;">${esc(r.finished_at || '-')}</td>
        <td>${r.total_found}</td>
        <td><b style="color:#16a34a;">${r.total_sent}</b></td>
        <td><b style="color:${r.total_failed > 0 ? '#dc2626' : '#64748b'};">${r.total_failed}</b></td>
        <td>${r.total_skipped}</td>
    </tr>`).join('');
}

function refreshAll() {
    loadOverview();
    if (document.getElementById('tab-logs').classList.contains('active')) loadLogs();
    if (document.getElementById('tab-runs').classList.contains('active')) loadRuns();
}

loadOverview();
setInterval(() => { if (!isRunning) loadOverview(); }, 20000);
</script>

<?php include 'layout/footer.php'; ?>
