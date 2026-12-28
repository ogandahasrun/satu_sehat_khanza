<?php
$page_title = "Monitoring Per Pasien";
$current_page = "patient_monitor";
include 'layout/header.php';
$today = date('Y-m-d');
?>

<style>
.pm-toolbar {
    display: flex; flex-wrap: wrap; gap: 10px; align-items: center;
    background: #fff; padding: 16px 20px; border-radius: var(--radius);
    border: 1px solid var(--border); box-shadow: var(--shadow-sm); margin-bottom: 18px;
}
.pm-field { display: flex; flex-direction: column; gap: 4px; }
.pm-field label { font-size: 11px; font-weight: 600; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.4px; }
.pm-input, .pm-select {
    padding: 8px 10px; border: 1px solid var(--border); border-radius: 8px;
    font-family: inherit; font-size: 13px; color: var(--text-main); background: #fff;
}
.pm-btn {
    padding: 8px 14px; border-radius: 8px; border: 1px solid transparent;
    font-family: inherit; font-size: 13px; font-weight: 500; cursor: pointer;
    display: inline-flex; align-items: center; gap: 6px; transition: var(--transition);
}
.pm-btn:disabled { opacity: 0.6; cursor: not-allowed; }
.pm-btn-primary { background: var(--ss-green); color: #fff; }
.pm-btn-primary:hover:not(:disabled) { background: var(--ss-green-dark); }
.pm-btn-blue { background: #2563eb; color: #fff; }
.pm-btn-blue:hover:not(:disabled) { background: #1d4ed8; }
.pm-btn-outline { background: #fff; border-color: var(--border); color: var(--text-main); }
.pm-btn-outline:hover:not(:disabled) { background: #f1f5f9; }
.pm-btn-sm { padding: 5px 9px; font-size: 12px; }

.pm-check {
    display: inline-flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 600;
    color: #b45309; background: #fffbeb; border: 1px solid #fde68a;
    padding: 7px 10px; border-radius: 8px; cursor: pointer; align-self: flex-end;
}

.kpi-grid {
    display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
    gap: 14px; margin-bottom: 18px;
}
.kpi-card {
    background: #fff; border: 1px solid var(--border); border-radius: var(--radius);
    padding: 16px 18px; display: flex; align-items: center; gap: 14px; box-shadow: var(--shadow-sm);
    cursor: pointer; transition: var(--transition);
}
.kpi-card:hover { transform: translateY(-2px); box-shadow: var(--shadow-md); }
.kpi-icon {
    width: 44px; height: 44px; border-radius: 12px;
    display: flex; align-items: center; justify-content: center; font-size: 18px; flex-shrink: 0;
}
.kpi-val { font-size: 22px; font-weight: 700; line-height: 1.2; }
.kpi-lbl { font-size: 12px; color: var(--text-muted); margin-top: 2px; }

.pm-table-wrap {
    overflow-x: auto; background: #fff; border: 1px solid var(--border); border-radius: var(--radius);
}
.pm-table { width: 100%; border-collapse: collapse; font-size: 12.5px; }
.pm-table th {
    background: #f8fafc; text-align: left; padding: 10px 10px; font-weight: 600;
    color: #475569; border-bottom: 1px solid var(--border); white-space: nowrap;
}
.pm-table td {
    padding: 9px 10px; border-bottom: 1px solid #f1f5f9; vertical-align: middle;
}
.pm-table tr:hover td { background: #f8fafc; }

.badge {
    display: inline-flex; align-items: center; gap: 3px; padding: 2px 7px;
    border-radius: 999px; font-size: 11px; font-weight: 600; white-space: nowrap;
}
.badge-green  { background: #dcfce7; color: #166534; }
.badge-red    { background: #fee2e2; color: #991b1b; }
.badge-amber  { background: #fef3c7; color: #92400e; }
.badge-blue   { background: #dbeafe; color: #1e40af; }
.badge-purple { background: #f3e8ff; color: #6b21a8; }
.badge-gray   { background: #f1f5f9; color: #64748b; }

.m-cell { text-align: center; white-space: nowrap; }
.err-text {
    max-width: 210px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
    display: block; color: #b91c1c; font-size: 11px; margin-top: 3px;
}

.pm-pager {
    display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;
    padding: 12px 16px; background: #f8fafc; border-top: 1px solid var(--border); font-size: 13px;
}

.pm-modal-backdrop {
    display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.55);
    z-index: 1000; align-items: center; justify-content: center; padding: 18px;
}
.pm-modal-backdrop.open { display: flex; }
.pm-modal {
    background: #fff; width: 100%; max-width: 1120px; max-height: 92vh;
    border-radius: 12px; overflow: hidden; display: flex; flex-direction: column;
}
.pm-modal-head {
    padding: 14px 20px; border-bottom: 1px solid var(--border);
    display: flex; justify-content: space-between; align-items: center; gap: 10px;
}
.pm-modal-body { padding: 16px 20px; overflow-y: auto; font-size: 13px; }
.verif-banner {
    border-radius: 10px; padding: 12px 15px; margin-bottom: 14px; border: 1px solid var(--border);
}
.verif-banner.ready { background: #f0fdf4; border-color: #bbf7d0; }
.verif-banner.notes { background: #fffbeb; border-color: #fde68a; }
.verif-banner.blocked { background: #fef2f2; border-color: #fecaca; }
.verif-head {
    display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;
    margin-bottom: 10px; font-weight: 700; font-size: 13.5px;
}
.verif-checks {
    display: flex; flex-wrap: wrap; gap: 6px;
}
.v-pill {
    display: inline-flex; align-items: center; gap: 5px; padding: 4px 9px;
    border-radius: 7px; font-size: 11.5px; font-weight: 500; border: 1px solid transparent;
}
.v-pill.ok      { background: #dcfce7; color: #166534; border-color: #bbf7d0; }
.v-pill.warn    { background: #fef3c7; color: #92400e; border-color: #fde68a; }
.v-pill.error   { background: #fee2e2; color: #991b1b; border-color: #fecaca; }
.v-pill.na      { background: #f1f5f9; color: #64748b; border-color: #e2e8f0; }

.dm-tabs {
    display: flex; flex-wrap: wrap; gap: 4px; border-bottom: 1px solid var(--border); margin-bottom: 14px;
}
.dm-tab {
    padding: 8px 14px; background: none; border: none; border-bottom: 2px solid transparent;
    font-family: inherit; font-size: 13px; font-weight: 600; color: var(--text-muted);
    cursor: pointer; display: inline-flex; align-items: center; gap: 6px;
}
.dm-tab.active { color: var(--ss-green); border-bottom-color: var(--ss-green); }
.dm-pane { display: none; }
.dm-pane.active { display: block; }

.sec-title {
    font-weight: 700; font-size: 13px; color: #1e293b; margin: 14px 0 8px;
    display: flex; align-items: center; justify-content: space-between; gap: 8px;
}
.sec-title:first-child { margin-top: 0; }
.empty-note {
    padding: 16px; background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 8px;
    color: var(--text-muted); font-size: 12.5px; text-align: center;
}
.exam-card {
    border: 1px solid var(--border); border-radius: 9px; margin-bottom: 10px; overflow: hidden;
}
.exam-card-head {
    background: #f8fafc; padding: 8px 12px; border-bottom: 1px solid var(--border);
    display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; font-size: 12px;
}
.ttv-grid {
    display: grid; grid-template-columns: repeat(auto-fill, minmax(110px, 1fr));
    gap: 6px; padding: 10px 12px; background: #fff; border-bottom: 1px solid #f1f5f9;
}
.ttv-box {
    background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 5px 8px;
}
.ttv-box .lbl { font-size: 10px; color: var(--text-muted); text-transform: uppercase; font-weight: 600; }
.ttv-box .val { font-size: 12.5px; font-weight: 600; color: var(--text-main); margin-top: 1px; }
.soap-grid {
    display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 8px; padding: 10px 12px; background: #fff; font-size: 12px;
}
.soap-item { background: #f8fafc; border-radius: 6px; padding: 7px 10px; border: 1px solid #f1f5f9; }
.soap-item .lbl { font-size: 10.5px; font-weight: 700; color: #475569; margin-bottom: 3px; text-transform: uppercase; }
.soap-item .txt { white-space: pre-wrap; word-break: break-word; color: #1e293b; line-height: 1.4; }
.issue-strip {
    padding: 7px 12px; background: #fffbeb; border-top: 1px solid #fde68a;
    color: #92400e; font-size: 11.5px;
}
.res-grid {
    display: grid; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr));
    gap: 8px; margin: 12px 0 18px;
}
.res-card {
    border: 1px solid var(--border); border-radius: 8px; padding: 8px 10px;
    display: flex; justify-content: space-between; align-items: center; background: #fff;
}
.json-pre {
    background: #0f172a; color: #e2e8f0; padding: 10px; border-radius: 8px;
    font-size: 11.5px; overflow-x: auto; max-height: 220px; white-space: pre-wrap; word-break: break-word;
}
.toast-box {
    position: fixed; bottom: 20px; right: 20px; z-index: 9999;
    max-width: 420px; display: flex; flex-direction: column; gap: 8px;
}
.toast-item { padding: 12px 16px; border-radius: 10px; color: #fff; font-size: 13px; box-shadow: var(--shadow-md); }
.toast-ok { background: #166534; }
.toast-err { background: #991b1b; }
.toast-info { background: #1e40af; }
</style>

<!-- Filter Toolbar -->
<div class="pm-toolbar">
    <div class="pm-field">
        <label>Tanggal Dari</label>
        <input type="date" id="fTgl1" class="pm-input" value="<?php echo $today; ?>" onchange="loadPatients(1)">
    </div>
    <div class="pm-field">
        <label>Tanggal Sampai</label>
        <input type="date" id="fTgl2" class="pm-input" value="<?php echo $today; ?>" onchange="loadPatients(1)">
    </div>
    <div class="pm-field">
        <label>Jenis Bayar (Penjab)</label>
        <select id="fKdPj" class="pm-select" onchange="loadPatients(1)">
            <option value="">Semua Penjab</option>
        </select>
    </div>
    <div class="pm-field">
        <label>Status Pasien</label>
        <select id="fStatusLanjut" class="pm-select" onchange="onStatusLanjutChange()">
            <option value="">Semua (Ralan &amp; Ranap)</option>
            <option value="Ralan">Rawat Jalan (Ralan)</option>
            <option value="Ranap">Rawat Inap (Ranap)</option>
        </select>
    </div>
    <div class="pm-field" id="fieldPoli" style="display:none;">
        <label>Poliklinik</label>
        <select id="fKdPoli" class="pm-select" onchange="loadPatients(1)">
            <option value="">Semua Poliklinik</option>
        </select>
    </div>
    <div class="pm-field">
        <label>Status Bayar</label>
        <select id="fStatusBayar" class="pm-select" onchange="loadPatients(1)">
            <option value="">Semua</option>
            <option value="Sudah Bayar">Sudah Bayar</option>
            <option value="Belum Bayar">Belum Bayar</option>
        </select>
    </div>
    <div class="pm-field">
        <label>Status Pengiriman</label>
        <select id="fSyncFilter" class="pm-select" onchange="loadPatients(1)">
            <option value="all">Semua Kunjungan</option>
            <option value="has_error">Ada Log Gagal Kirim</option>
            <option value="no_encounter">Belum Punya Encounter</option>
            <option value="has_encounter">Sudah Punya Encounter</option>
        </select>
    </div>
    <div class="pm-field" style="flex:1;min-width:190px;">
        <label>Cari Pasien</label>
        <input type="text" id="fSearch" class="pm-input" placeholder="No.Rawat / No.RM / Nama / NIK..." onkeyup="if(event.key==='Enter') loadPatients(1)">
    </div>
    <div style="display:flex;gap:8px;align-self:flex-end;">
        <button class="pm-btn pm-btn-outline" onclick="loadPatients(1)"><i class="fas fa-search"></i> Tampilkan</button>
        <button class="pm-btn pm-btn-primary" id="btnSendFiltered" onclick="syncFiltered()"><i class="fas fa-paper-plane"></i> Kirim Sesuai Filter</button>
    </div>
</div>

<!-- KPI Summary -->
<div class="kpi-grid">
    <div class="kpi-card" onclick="quickFilter('all')">
        <div class="kpi-icon" style="background:#eff6ff;color:#2563eb;"><i class="fas fa-users"></i></div>
        <div>
            <div class="kpi-val" id="kpiTotal">0</div>
            <div class="kpi-lbl">Total Kunjungan (Filter Aktif)</div>
        </div>
    </div>
    <div class="kpi-card" onclick="quickFilter('has_encounter')">
        <div class="kpi-icon" style="background:#dcfce7;color:#16a34a;"><i class="fas fa-check-circle"></i></div>
        <div>
            <div class="kpi-val" id="kpiWithEnc" style="color:#16a34a;">0</div>
            <div class="kpi-lbl">Encounter Terkirim</div>
        </div>
    </div>
    <div class="kpi-card" onclick="quickFilter('no_encounter')">
        <div class="kpi-icon" style="background:#fef3c7;color:#d97706;"><i class="fas fa-hourglass-half"></i></div>
        <div>
            <div class="kpi-val" id="kpiNoEnc" style="color:#d97706;">0</div>
            <div class="kpi-lbl">Encounter Belum Terkirim</div>
        </div>
    </div>
    <div class="kpi-card" onclick="quickFilter('has_error')">
        <div class="kpi-icon" style="background:#fee2e2;color:#dc2626;"><i class="fas fa-exclamation-circle"></i></div>
        <div>
            <div class="kpi-val" id="kpiErr" style="color:#dc2626;">0</div>
            <div class="kpi-lbl">Kunjungan Ada Log Gagal</div>
        </div>
    </div>
</div>

<!-- Tabel Matriks Per Pasien -->
<div class="pm-table-wrap">
    <table class="pm-table">
        <thead>
            <tr>
                <th>Kunjungan &amp; Pasien</th>
                <th>Unit / Penjab / Dokter</th>
                <th class="m-cell" title="Encounter">Enc</th>
                <th class="m-cell" title="Observation TTV">TTV</th>
                <th class="m-cell" title="Diagnosa (Condition)">Diag</th>
                <th class="m-cell" title="Prosedur (ICD-9)">Pros</th>
                <th class="m-cell" title="ClinicalImpression / CarePlan / Alergi / Diet">SOAP/CP</th>
                <th class="m-cell" title="MedicationRequest / Dispense / Statement / Telaah">Farmasi</th>
                <th class="m-cell" title="Radiologi">Rad</th>
                <th class="m-cell" title="Laboratorium">Lab</th>
                <th>Status Log Error</th>
                <th style="text-align:right;">Aksi</th>
            </tr>
        </thead>
        <tbody id="tbodyPatients">
            <tr><td colspan="12" style="text-align:center;padding:30px;color:var(--text-muted);">Memuat data kunjungan pasien...</td></tr>
        </tbody>
    </table>
    <div class="pm-pager">
        <div id="pagerInfo">Menampilkan 0 data</div>
        <div style="display:flex;gap:8px;align-items:center;">
            <select id="fPerPage" class="pm-select" style="padding:5px 8px;" onchange="loadPatients(1)">
                <option value="25" selected>25 / hal</option>
                <option value="50">50 / hal</option>
                <option value="100">100 / hal</option>
            </select>
            <button class="pm-btn pm-btn-outline pm-btn-sm" id="btnPrev" onclick="loadPatients(curPage - 1)">&laquo; Prev</button>
            <span id="pagerPage" style="font-weight:600;">1 / 1</span>
            <button class="pm-btn pm-btn-outline pm-btn-sm" id="btnNext" onclick="loadPatients(curPage + 1)">Next &raquo;</button>
        </div>
    </div>
</div>

<!-- Modal Detail Pasien -->
<div class="pm-modal-backdrop" id="detailModal" onclick="if(event.target===this) closeDetail()">
    <div class="pm-modal">
        <div class="pm-modal-head">
            <div>
                <h3 style="font-size:16px;" id="detailTitle">Detail Pengiriman Pasien</h3>
                <div style="font-size:12px;color:var(--text-muted);" id="detailSub"></div>
            </div>
            <div style="display:flex;gap:8px;">
                <button class="pm-btn pm-btn-primary pm-btn-sm" id="btnModalRetry" onclick="retryCurrentPatient()">
                    <i class="fas fa-redo"></i> Kirim Ulang Pasien Ini
                </button>
                <button class="pm-btn pm-btn-outline pm-btn-sm" onclick="closeDetail()"><i class="fas fa-times"></i> Tutup</button>
            </div>
        </div>
        <div class="pm-modal-body" id="detailBody">Memuat...</div>
    </div>
</div>

<!-- Modal JSON Log -->
<div class="pm-modal-backdrop" id="jsonModal" style="z-index:1100;" onclick="if(event.target===this) document.getElementById('jsonModal').classList.remove('open')">
    <div class="pm-modal" style="max-width:820px;">
        <div class="pm-modal-head">
            <h3 style="font-size:15px;" id="jsonModalTitle">Detail JSON</h3>
            <button class="pm-btn pm-btn-outline pm-btn-sm" onclick="document.getElementById('jsonModal').classList.remove('open')"><i class="fas fa-times"></i> Tutup</button>
        </div>
        <div class="pm-modal-body" id="jsonModalBody"></div>
    </div>
</div>

<div class="toast-box" id="toastBox"></div>

<script>
let curPage = 1;
let totalPages = 1;
let activeNoRawat = '';
let activeTglReg = '';
let busy = false;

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

function modBadge(m, isSingle = false) {
    if (!m) return '<span class="badge badge-gray">-</span>';
    if (isSingle) {
        return m.sent > 0
            ? '<span class="badge badge-green"><i class="fas fa-check"></i></span>'
            : '<span class="badge badge-red"><i class="fas fa-times"></i></span>';
    }
    if (m.src === 0 && m.sent === 0) return '<span style="color:#cbd5e1;">&mdash;</span>';
    if (m.sent > 0 && m.src > 0 && m.sent >= m.src) {
        return `<span class="badge badge-green">${m.sent}</span>`;
    }
    if (m.sent > 0) {
        return `<span class="badge badge-amber" title="Terkirim: ${m.sent} / Sumber: ${m.src}">${m.sent}/${m.src}</span>`;
    }
    return `<span class="badge badge-gray" title="Belum terkirim (Sumber: ${m.src})">0/${m.src}</span>`;
}

function quickFilter(val) {
    document.getElementById('fSyncFilter').value = val;
    loadPatients(1);
}

async function loadPenjab() {
    try {
        const res = await fetch('service_api.php?action=penjab_list');
        const data = await res.json();
        if (!data.success) return;
        const sel = document.getElementById('fKdPj');
        data.penjab.forEach(p => {
            const opt = document.createElement('option');
            opt.value = p.kd_pj;
            opt.textContent = `${p.png_jawab} (${p.kd_pj})`;
            sel.appendChild(opt);
        });
    } catch (e) {}
}

async function loadPoli() {
    try {
        const res = await fetch('service_api.php?action=poli_list');
        const data = await res.json();
        if (!data.success) return;
        const sel = document.getElementById('fKdPoli');
        data.poli.forEach(p => {
            const opt = document.createElement('option');
            opt.value = p.kd_poli;
            opt.textContent = `${p.nm_poli} (${p.kd_poli})`;
            sel.appendChild(opt);
        });
    } catch (e) {}
}

function togglePoliField() {
    const isRalan = document.getElementById('fStatusLanjut').value === 'Ralan';
    const wrap = document.getElementById('fieldPoli');
    const sel = document.getElementById('fKdPoli');
    wrap.style.display = isRalan ? 'flex' : 'none';
    if (!isRalan) {
        sel.value = '';
    }
}

function onStatusLanjutChange() {
    togglePoliField();
    loadPatients(1);
}

async function loadPatients(page = 1) {
    curPage = Math.max(1, page);
    const stLanjut = document.getElementById('fStatusLanjut').value;
    const kdPoli = stLanjut === 'Ralan' ? document.getElementById('fKdPoli').value : '';
    const params = new URLSearchParams({
        action: 'patients',
        tgl1: document.getElementById('fTgl1').value,
        tgl2: document.getElementById('fTgl2').value,
        kd_pj: document.getElementById('fKdPj').value,
        status_lanjut: stLanjut,
        kd_poli: kdPoli,
        status_bayar: document.getElementById('fStatusBayar').value,
        sync_filter: document.getElementById('fSyncFilter').value,
        search: document.getElementById('fSearch').value.trim(),
        page: curPage,
        per_page: document.getElementById('fPerPage').value
    });

    const tbody = document.getElementById('tbodyPatients');
    tbody.innerHTML = '<tr><td colspan="12" style="text-align:center;padding:28px;color:var(--text-muted);"><i class="fas fa-spinner fa-spin"></i> Memuat data pasien...</td></tr>';

    try {
        const res = await fetch('service_api.php?' + params.toString());
        const data = await res.json();
        if (!data.success) throw new Error(data.message || 'Gagal memuat data');

        document.getElementById('kpiTotal').textContent = data.summary.total;
        document.getElementById('kpiWithEnc').textContent = data.summary.with_encounter;
        document.getElementById('kpiNoEnc').textContent = data.summary.without_encounter;
        document.getElementById('kpiErr').textContent = data.summary.with_error;

        totalPages = data.pagination.total_pages;
        document.getElementById('pagerPage').textContent = `${data.pagination.page} / ${totalPages}`;
        document.getElementById('pagerInfo').textContent = `Total ${data.pagination.total} kunjungan (menampilkan ${data.rows.length} baris)`;
        document.getElementById('btnPrev').disabled = curPage <= 1;
        document.getElementById('btnNext').disabled = curPage >= totalPages;

        if (!data.rows.length) {
            tbody.innerHTML = '<tr><td colspan="12" style="text-align:center;padding:28px;color:var(--text-muted);">Tidak ada data kunjungan untuk filter ini.</td></tr>';
            return;
        }

        tbody.innerHTML = data.rows.map(r => {
            const stBadge = r.status_lanjut === 'Ranap'
                ? '<span class="badge badge-purple">Ranap</span>'
                : '<span class="badge badge-blue">Ralan</span>';
            const payBadge = r.status_bayar === 'Sudah Bayar'
                ? '<span class="badge badge-green">Lunas</span>'
                : '<span class="badge badge-amber">Belum Bayar</span>';
            const nikWarn = (!r.no_ktp || r.no_ktp.length < 16 || r.no_ktp === '-')
                ? `<span class="badge badge-red" title="NIK Pasien tidak valid">NIK: ${esc(r.no_ktp || 'Kosong')}</span>`
                : `<span style="font-size:11px;color:var(--text-muted);">NIK: ${esc(r.no_ktp)}</span>`;
            const dokWarn = (!r.ktp_dokter || r.ktp_dokter.length < 16 || r.ktp_dokter === '-')
                ? ` <span class="badge badge-amber" title="NIK Dokter belum lengkap">NIK Dokter!</span>` : '';

            let errCell = '<span class="badge badge-gray">Aman</span>';
            if (r.errors.failed > 0) {
                errCell = `<span class="badge badge-red">${r.errors.failed} Gagal</span>`
                        + (r.errors.skipped > 0 ? ` <span class="badge badge-amber">${r.errors.skipped} Skip</span>` : '')
                        + `<span class="err-text" title="${esc(r.errors.last_module + ': ' + r.errors.last_message)}">${esc(r.errors.last_module)}: ${esc(r.errors.last_message)}</span>`;
            } else if (r.errors.skipped > 0) {
                errCell = `<span class="badge badge-amber">${r.errors.skipped} Dilewati</span>`
                        + `<span class="err-text" style="color:#92400e;" title="${esc(r.errors.last_message)}">${esc(r.errors.last_message)}</span>`;
            }

            return `<tr>
                <td>
                    <div style="font-weight:600;">${esc(r.nm_pasien)}</div>
                    <div style="font-size:11px;color:var(--text-muted);">
                        <code>${esc(r.no_rawat)}</code> &bull; RM: ${esc(r.no_rkm_medis)} &bull; ${esc(r.tgl_registrasi)} ${esc(r.jam_reg)}
                    </div>
                    <div style="margin-top:3px;">${nikWarn}</div>
                </td>
                <td>
                    <div>${stBadge} <span class="badge badge-gray">${esc(r.png_jawab)}</span> ${payBadge}</div>
                    <div style="font-size:11.5px;margin-top:3px;">${esc(r.nm_poli)}</div>
                    <div style="font-size:11px;color:var(--text-muted);">${esc(r.nm_dokter)}${dokWarn}</div>
                </td>
                <td class="m-cell">${modBadge(r.modules.encounter, true)}</td>
                <td class="m-cell">${modBadge(r.modules.ttv)}</td>
                <td class="m-cell">${modBadge(r.modules.condition)}</td>
                <td class="m-cell">${modBadge(r.modules.procedure)}</td>
                <td class="m-cell">${modBadge(r.modules.clinical)}</td>
                <td class="m-cell">${modBadge(r.modules.farmasi)}</td>
                <td class="m-cell">${modBadge(r.modules.radiologi)}</td>
                <td class="m-cell">${modBadge(r.modules.lab)}</td>
                <td>${errCell}</td>
                <td style="text-align:right;white-space:nowrap;">
                    <button class="pm-btn pm-btn-outline pm-btn-sm" onclick="openDetail('${esc(r.no_rawat)}')" title="Lihat rincian resource & log error">
                        <i class="fas fa-eye"></i> Detail
                    </button>
                    <button class="pm-btn pm-btn-primary pm-btn-sm" onclick="syncSinglePatient('${esc(r.no_rawat)}','${esc(r.tgl_registrasi)}')" title="Kirim / Retry semua modul untuk pasien ini">
                        <i class="fas fa-redo"></i>
                    </button>
                </td>
            </tr>`;
        }).join('');
    } catch (e) {
        tbody.innerHTML = `<tr><td colspan="12" style="text-align:center;color:#dc2626;padding:24px;">Error: ${esc(e.message)}</td></tr>`;
    }
}

function switchDetailTab(tabKey) {
    document.querySelectorAll('#detailModal .dm-tab').forEach(b => {
        b.classList.toggle('active', b.dataset.dtab === tabKey);
    });
    document.querySelectorAll('#detailModal .dm-pane').forEach(p => {
        p.classList.toggle('active', p.id === 'dm-pane-' + tabKey);
    });
}

function valOrDash(v) {
    const s = String(v ?? '').trim();
    return (s === '' || s === '-') ? '<span style="color:#94a3b8;">-</span>' : esc(s);
}

async function openDetail(noRawat) {
    activeNoRawat = noRawat;
    document.getElementById('detailModal').classList.add('open');
    document.getElementById('detailTitle').textContent = 'Verifikasi Data Pasien — ' + noRawat;
    document.getElementById('detailSub').textContent = 'Memuat preview data sebelum kirim...';
    document.getElementById('detailBody').innerHTML = '<div style="padding:30px;text-align:center;color:var(--text-muted);"><i class="fas fa-spinner fa-spin"></i> Memuat rincian data SIMRS...</div>';

    try {
        const res = await fetch('service_api.php?action=patient_detail&no_rawat=' + encodeURIComponent(noRawat));
        const data = await res.json();
        if (!data.success) throw new Error(data.message || 'Gagal memuat detail');

        const v = data.visit;
        const pv = data.preview || {};
        const rd = pv.readiness || { overall: 'ready', error_count: 0, warn_count: 0, checks: [] };
        const exams = pv.examinations || [];
        const diags = pv.diagnoses || [];
        const procs = pv.procedures || [];
        const gizi = pv.gizi || [];
        const pharm = pv.pharmacy || [];
        const labs = pv.lab || [];
        const rads = pv.radiologi || [];

        activeTglReg = v.tgl_registrasi;
        document.getElementById('detailTitle').textContent = `${v.nm_pasien} (${v.no_rawat})`;
        document.getElementById('detailSub').textContent = `RM: ${v.no_rkm_medis} | ${v.status_lanjut} | ${v.png_jawab} | ${v.nm_poli} | ${v.status_bayar}`;

        // 1. Banner Kesiapan Kirim (Pre-Send Quality Check)
        const bannerCls = rd.overall === 'blocked' ? 'blocked' : (rd.overall === 'ready_with_notes' ? 'notes' : 'ready');
        const bannerTitle = rd.overall === 'blocked'
            ? `<span style="color:#991b1b;"><i class="fas fa-times-circle"></i> Perlu Perbaikan (${rd.error_count} kendala wajib${rd.warn_count ? ', ' + rd.warn_count + ' catatan' : ''})</span>`
            : (rd.overall === 'ready_with_notes'
                ? `<span style="color:#92400e;"><i class="fas fa-exclamation-triangle"></i> Siap dengan Catatan (${rd.warn_count} catatan verifikasi)</span>`
                : `<span style="color:#166534;"><i class="fas fa-check-circle"></i> Kualitas Data Baik &amp; Siap Kirim</span>`);

        const checkPills = (rd.checks || []).map(c => {
            const ic = c.status === 'ok' ? 'fa-check-circle'
                : (c.status === 'error' ? 'fa-times-circle'
                : (c.status === 'warn' ? 'fa-exclamation-triangle' : 'fa-minus-circle'));
            return `<span class="v-pill ${c.status}" title="${esc(c.detail)}"><i class="fas ${ic}"></i> <b>${esc(c.label)}:</b> ${esc(c.detail)}</span>`;
        }).join('');

        const ihsPas = data.ihs_patient ? `<span class="badge badge-green">IHS: ${esc(data.ihs_patient)}</span>` : '<span class="badge badge-gray">Belum di cache</span>';
        const ihsDok = data.ihs_dokter ? `<span class="badge badge-green">IHS: ${esc(data.ihs_dokter)}</span>` : '<span class="badge badge-gray">Belum di cache</span>';
        const locBadge = v.id_lokasi_satusehat
            ? `<code style="color:#166534;">${esc(v.id_lokasi_satusehat)}</code>`
            : '<span class="badge badge-red">Belum di-mapping</span>';

        // 2. Tab Klinis & TTV (Encounter, Diagnosa, Prosedur, TTV & SOAP, Gizi)
        const diagHtml = diags.length
            ? `<table class="pm-table" style="border:1px solid var(--border);margin-bottom:10px;">
                <thead><tr><th style="width:90px;">Kode ICD-10</th><th>Nama Penyakit</th><th style="width:95px;">Prioritas</th><th style="width:80px;">Status</th><th style="width:120px;">SATUSEHAT</th></tr></thead>
                <tbody>${diags.map(d => `<tr>
                    <td><code><b>${esc(d.kd_penyakit)}</b></code></td>
                    <td>${esc(d.nm_penyakit)}</td>
                    <td>${d.prioritas == 1 ? '<span class="badge badge-blue">Primer (1)</span>' : `<span class="badge badge-gray">Sekunder (${esc(d.prioritas)})</span>`}</td>
                    <td><span class="badge badge-gray">${esc(d.status)}</span></td>
                    <td>${d.id_condition ? `<span class="badge badge-green" title="${esc(d.id_condition)}"><i class="fas fa-check"></i> Terkirim</span>` : '<span class="badge badge-amber">Siap Kirim</span>'}</td>
                </tr>`).join('')}</tbody>
               </table>`
            : '<div class="empty-note" style="margin-bottom:10px;">Belum ada diagnosa ICD-10 pada kunjungan ini.</div>';

        const procHtml = procs.length
            ? `<div class="sec-title"><span><i class="fas fa-procedures" style="color:var(--ss-green);"></i> Prosedur / Tindakan (ICD-9-CM)</span><span class="badge badge-blue">${procs.length} item</span></div>
               <table class="pm-table" style="border:1px solid var(--border);margin-bottom:10px;">
                <thead><tr><th style="width:90px;">Kode ICD-9</th><th>Deskripsi Prosedur</th><th style="width:80px;">Prioritas</th><th style="width:80px;">Status</th><th style="width:120px;">SATUSEHAT</th></tr></thead>
                <tbody>${procs.map(p => `<tr>
                    <td><code><b>${esc(p.kode)}</b></code></td>
                    <td>${esc(p.deskripsi_panjang)}</td>
                    <td>${esc(p.prioritas)}</td>
                    <td><span class="badge badge-gray">${esc(p.status)}</span></td>
                    <td>${p.id_procedure ? `<span class="badge badge-green" title="${esc(p.id_procedure)}"><i class="fas fa-check"></i> Terkirim</span>` : '<span class="badge badge-amber">Siap Kirim</span>'}</td>
                </tr>`).join('')}</tbody>
               </table>`
            : '';

        const examsHtml = exams.length
            ? exams.map(ex => {
                const ciBadge = ex.id_ci ? '<span class="badge badge-green" title="ClinicalImpression terkirim">CI OK</span>' : (ex.penilaian ? '<span class="badge badge-amber">CI Siap</span>' : '');
                const cpBadge = ex.id_cp ? '<span class="badge badge-green" title="CarePlan terkirim">CP OK</span>' : (ex.rtl ? '<span class="badge badge-amber">CP Siap</span>' : '');
                const aiBadge = ex.id_ai ? '<span class="badge badge-green" title="Alergi terkirim">Alergi OK</span>' : '';
                const issueHtml = (ex.issues && ex.issues.length)
                    ? `<div class="issue-strip"><i class="fas fa-exclamation-triangle"></i> <b>Perlu dicek:</b> ${ex.issues.map(esc).join(' &bull; ')}</div>`
                    : '';
                return `<div class="exam-card">
                    <div class="exam-card-head">
                        <div>
                            <span class="badge ${ex.status === 'Ranap' ? 'badge-purple' : 'badge-blue'}">${esc(ex.status)}</span>
                            <b>${esc(ex.tgl_perawatan)} ${esc(ex.jam_rawat)}</b>
                            <span style="color:var(--text-muted);">&bull; Petugas: ${esc(ex.nm_petugas)}</span>
                        </div>
                        <div style="display:flex;gap:4px;flex-wrap:wrap;">${ciBadge} ${cpBadge} ${aiBadge}</div>
                    </div>
                    <div class="ttv-grid">
                        <div class="ttv-box"><div class="lbl">Suhu (&deg;C)</div><div class="val">${valOrDash(ex.suhu_tubuh)}</div></div>
                        <div class="ttv-box"><div class="lbl">Tensi (mmHg)</div><div class="val">${valOrDash(ex.tensi)}</div></div>
                        <div class="ttv-box"><div class="lbl">Nadi (/mnt)</div><div class="val">${valOrDash(ex.nadi)}</div></div>
                        <div class="ttv-box"><div class="lbl">Respirasi (/mnt)</div><div class="val">${valOrDash(ex.respirasi)}</div></div>
                        <div class="ttv-box"><div class="lbl">SpO2 (%)</div><div class="val">${valOrDash(ex.spo2)}</div></div>
                        <div class="ttv-box"><div class="lbl">GCS</div><div class="val">${valOrDash(ex.gcs)}</div></div>
                        <div class="ttv-box"><div class="lbl">Kesadaran</div><div class="val">${valOrDash(ex.kesadaran)}</div></div>
                        <div class="ttv-box"><div class="lbl">TB (cm)</div><div class="val">${valOrDash(ex.tinggi)}</div></div>
                        <div class="ttv-box"><div class="lbl">BB (kg)</div><div class="val">${valOrDash(ex.berat)}</div></div>
                        ${ex.status === 'Ralan' ? `<div class="ttv-box"><div class="lbl">Lingkar Perut</div><div class="val">${valOrDash(ex.lingkar_perut)}</div></div>` : ''}
                    </div>
                    <div class="soap-grid">
                        <div class="soap-item"><div class="lbl">Keluhan (Subjektif)</div><div class="txt">${valOrDash(ex.keluhan)}</div></div>
                        <div class="soap-item"><div class="lbl">Pemeriksaan (Objektif)</div><div class="txt">${valOrDash(ex.pemeriksaan)}</div></div>
                        <div class="soap-item"><div class="lbl">Penilaian / Asesmen (CI)</div><div class="txt">${valOrDash(ex.penilaian)}</div></div>
                        <div class="soap-item"><div class="lbl">RTL / Rencana (CarePlan)</div><div class="txt">${valOrDash(ex.rtl)}</div></div>
                        <div class="soap-item"><div class="lbl">Alergi</div><div class="txt">${valOrDash(ex.alergi)}</div></div>
                    </div>
                    ${issueHtml}
                </div>`;
            }).join('')
            : '<div class="empty-note">Belum ada catatan pemeriksaan TTV / SOAP (pemeriksaan_ralan / pemeriksaan_ranap) pada kunjungan ini.</div>';

        const giziHtml = gizi.length
            ? `<div class="sec-title"><span><i class="fas fa-utensils" style="color:var(--ss-green);"></i> Diet &amp; Asuhan Gizi</span><span class="badge badge-blue">${gizi.length} catatan</span></div>
               <table class="pm-table" style="border:1px solid var(--border);">
                <thead><tr><th>Sumber &amp; Tanggal</th><th>Instruksi / Intervensi Gizi</th><th>Petugas</th><th>SATUSEHAT</th></tr></thead>
                <tbody>${gizi.map(g => `<tr>
                    <td style="white-space:nowrap;"><span class="badge badge-gray">${esc(g.sumber)}</span><div style="font-size:11px;color:var(--text-muted);margin-top:2px;">${esc(g.tanggal)}</div></td>
                    <td><div style="white-space:pre-wrap;">${valOrDash(g.isi)}</div>${g.diagnosis ? `<div style="font-size:11px;color:var(--text-muted);margin-top:2px;">Dx Gizi: ${esc(g.diagnosis)}</div>` : ''}</td>
                    <td>${esc(g.nm_petugas)}</td>
                    <td style="white-space:nowrap;">
                        ${g.id_diet ? '<span class="badge badge-green">Diet OK</span>' : '<span class="badge badge-amber">Diet Siap</span>'}
                        ${g.id_nutritionorder ? '<span class="badge badge-green">NutrOrder OK</span>' : '<span class="badge badge-gray">NutrOrder -</span>'}
                    </td>
                </tr>`).join('')}</tbody>
               </table>`
            : '';

        // 3. Tab Farmasi (opsional)
        const unmappedPharm = pharm.filter(i => !i.mapping_ok).length;
        const pharmHtml = pharm.length
            ? `<table class="pm-table" style="border:1px solid var(--border);">
                <thead><tr><th>No. Resep / Tgl</th><th>Obat (SIMRS)</th><th>Jml &amp; Aturan Pakai</th><th>Mapping KFA &amp; Medication</th><th>Status Kirim</th></tr></thead>
                <tbody>${pharm.map(p => {
                    const mapCell = p.mapping_ok
                        ? `<span class="badge badge-green">KFA: ${esc(p.kfa_code)}</span>
                           <div style="font-size:11px;color:#334155;margin-top:2px;">${esc(p.obat_display)}</div>
                           ${p.route_display ? `<div style="font-size:10.5px;color:var(--text-muted);">Rute: ${esc(p.route_display)}</div>` : ''}`
                        : `${p.kfa_code ? `<span class="badge badge-amber">KFA: ${esc(p.kfa_code)}</span>` : '<span class="badge badge-red">Belum Mapping KFA</span>'}
                           ${!p.id_medication ? '<div style="font-size:11px;color:#b91c1c;margin-top:2px;">Master Medication belum terkirim</div>' : ''}`;
                    return `<tr>
                        <td style="white-space:nowrap;"><code>${esc(p.no_resep)}</code><div style="font-size:11px;color:var(--text-muted);">${esc(p.tgl_peresepan)} ${esc(p.jam_peresepan)}</div><span class="badge badge-gray">${esc(p.jenis)}</span></td>
                        <td><b>${esc(p.nama_brng)}</b><div style="font-size:11px;color:var(--text-muted);">Kode: ${esc(p.kode_brng)}${p.nama_racik ? ' &bull; Racikan: ' + esc(p.nama_racik) : ''}</div></td>
                        <td><b>${esc(p.jml)}</b><div style="font-size:11.5px;color:#334155;">${valOrDash(p.aturan_pakai)}</div></td>
                        <td>${mapCell}</td>
                        <td style="white-space:nowrap;">
                            ${p.id_medicationrequest ? '<span class="badge badge-green">Req OK</span>' : (p.mapping_ok ? '<span class="badge badge-amber">Req Siap</span>' : '<span class="badge badge-red">Tertahan</span>')}
                            ${p.id_medicationstatement ? ' <span class="badge badge-green">Stmt OK</span>' : ''}
                        </td>
                    </tr>`;
                }).join('')}</tbody>
               </table>`
            : '<div class="empty-note"><i class="fas fa-pills"></i> Pasien ini tidak memiliki resep obat pada kunjungan ini (opsional &mdash; tidak menghalangi pengiriman kunjungan).</div>';

        // 4. Tab Lab & Radiologi (opsional)
        const unmappedLabRad = labs.filter(i => !i.mapping_ok).length + rads.filter(i => !i.mapping_ok).length;
        let labRadHtml = '';
        if (labs.length === 0 && rads.length === 0) {
            labRadHtml = '<div class="empty-note"><i class="fas fa-flask"></i> Pasien ini tidak memiliki permintaan laboratorium maupun radiologi pada kunjungan ini (opsional &mdash; tidak menghalangi pengiriman kunjungan).</div>';
        } else {
            if (labs.length > 0) {
                labRadHtml += `<div class="sec-title"><span><i class="fas fa-vials" style="color:var(--ss-green);"></i> Pemeriksaan Laboratorium (PK / MB)</span><span class="badge badge-blue">${labs.length} parameter</span></div>
                <table class="pm-table" style="border:1px solid var(--border);margin-bottom:14px;">
                    <thead><tr><th>No. Order</th><th>Pemeriksaan</th><th>Hasil &amp; Rujukan</th><th>Mapping LOINC</th><th>Status Kirim</th></tr></thead>
                    <tbody>${labs.map(l => `<tr>
                        <td style="white-space:nowrap;"><code>${esc(l.noorder)}</code><div><span class="badge badge-gray">${esc(l.jenis)}</span></div><div style="font-size:10.5px;color:var(--text-muted);">${esc(l.tgl_permintaan)}</div></td>
                        <td><b>${esc(l.pemeriksaan)}</b>${l.diagnosa_klinis ? `<div style="font-size:11px;color:var(--text-muted);">Klinis: ${esc(l.diagnosa_klinis)}</div>` : ''}</td>
                        <td>${l.nilai !== '' ? `<b>${esc(l.nilai)}</b> ${esc(l.satuan || '')}` : '<span class="badge badge-gray">Belum ada hasil</span>'}${l.nilai_rujukan ? `<div style="font-size:10.5px;color:var(--text-muted);">Rujukan: ${esc(l.nilai_rujukan)}</div>` : ''}</td>
                        <td>${l.mapping_ok ? `<span class="badge badge-green">${esc(l.loinc_code)}</span><div style="font-size:11px;color:#334155;margin-top:2px;">${esc(l.loinc_display)}</div>` : '<span class="badge badge-red">Belum Mapping LOINC</span>'}</td>
                        <td style="white-space:nowrap;">
                            ${l.id_servicerequest ? '<span class="badge badge-green">SR OK</span>' : (l.mapping_ok ? '<span class="badge badge-amber">SR Siap</span>' : '<span class="badge badge-red">Tertahan</span>')}
                            ${l.id_observation ? ' <span class="badge badge-green">Obs OK</span>' : ''}
                        </td>
                    </tr>`).join('')}</tbody>
                </table>`;
            }
            if (rads.length > 0) {
                labRadHtml += `<div class="sec-title"><span><i class="fas fa-x-ray" style="color:var(--ss-green);"></i> Pemeriksaan Radiologi</span><span class="badge badge-blue">${rads.length} pemeriksaan</span></div>
                <table class="pm-table" style="border:1px solid var(--border);">
                    <thead><tr><th>No. Order</th><th>Pemeriksaan</th><th>Hasil Bacaan</th><th>Mapping LOINC</th><th>Status Kirim</th></tr></thead>
                    <tbody>${rads.map(r => `<tr>
                        <td style="white-space:nowrap;"><code>${esc(r.noorder)}</code><div style="font-size:10.5px;color:var(--text-muted);">${esc(r.tgl_permintaan)}</div></td>
                        <td><b>${esc(r.nm_perawatan)}</b>${r.diagnosa_klinis ? `<div style="font-size:11px;color:var(--text-muted);">Klinis: ${esc(r.diagnosa_klinis)}</div>` : ''}</td>
                        <td style="max-width:300px;"><div style="white-space:pre-wrap;font-size:11.5px;max-height:110px;overflow-y:auto;">${r.hasil ? esc(r.hasil) : '<span class="badge badge-gray">Belum ada bacaan</span>'}</div></td>
                        <td>${r.mapping_ok ? `<span class="badge badge-green">${esc(r.loinc_code)}</span><div style="font-size:11px;color:#334155;margin-top:2px;">${esc(r.loinc_display)}</div>` : '<span class="badge badge-red">Belum Mapping LOINC</span>'}</td>
                        <td style="white-space:nowrap;">
                            ${r.id_servicerequest ? '<span class="badge badge-green">SR OK</span>' : (r.mapping_ok ? '<span class="badge badge-amber">SR Siap</span>' : '<span class="badge badge-red">Tertahan</span>')}
                            ${r.id_diagnosticreport ? ' <span class="badge badge-green">DR OK</span>' : ''}
                        </td>
                    </tr>`).join('')}</tbody>
                </table>`;
            }
        }

        // 5. Tab Status Resource & Log Error (tampilan asli tetap lengkap)
        const resCards = data.resources.map(r => {
            const hasSrc = typeof r.src !== 'undefined';
            const badge = r.sent > 0
                ? `<span class="badge badge-green">${r.sent}${hasSrc ? '/' + r.src : ''}</span>`
                : (hasSrc && r.src > 0 ? `<span class="badge badge-red">0/${r.src}</span>` : '<span class="badge badge-gray">0</span>');
            return `<div class="res-card">
                <div>
                    <div style="font-weight:600;font-size:12px;">${esc(r.name)}</div>
                    <div style="font-size:10.5px;color:var(--text-muted);">${esc(r.group)}</div>
                </div>
                ${badge}
            </div>`;
        }).join('');

        const logsHtml = data.logs.length
            ? `<table class="pm-table" style="border:1px solid var(--border);">
                <thead><tr><th>Waktu</th><th>Modul</th><th>Status</th><th>HTTP</th><th>Resource ID / Pesan Error</th><th>JSON</th></tr></thead>
                <tbody>${data.logs.map(l => {
                    const cls = l.status === 'sent' ? 'badge-green' : (l.status === 'failed' ? 'badge-red' : (l.status === 'dry_run' ? 'badge-blue' : 'badge-amber'));
                    return `<tr>
                        <td style="white-space:nowrap;font-size:11px;">${esc(l.created_at)}</td>
                        <td><code>${esc(l.module_key)}</code></td>
                        <td><span class="badge ${cls}">${esc(l.status)}</span></td>
                        <td>${esc(l.http_method)} ${l.http_code || ''}</td>
                        <td style="font-size:11.5px;">
                            ${l.resource_id ? `<code style="color:#166534;">${esc(l.resource_id)}</code>` : ''}
                            ${l.error_message ? `<div style="color:#b91c1c;">${esc(l.error_message)}</div>` : ''}
                        </td>
                        <td><button class="pm-btn pm-btn-outline pm-btn-sm" onclick="openJsonLog(${l.id})"><i class="fas fa-code"></i></button></td>
                    </tr>`;
                }).join('')}</tbody>
               </table>`
            : '<div class="empty-note">Belum ada riwayat log pengiriman untuk No. Rawat ini di database monitoring lokal.</div>';

        const pharmBadge = pharm.length === 0
            ? '<span class="badge badge-gray">0</span>'
            : (unmappedPharm > 0 ? `<span class="badge badge-amber">${pharm.length} (!${unmappedPharm})</span>` : `<span class="badge badge-green">${pharm.length}</span>`);
        const labRadCount = labs.length + rads.length;
        const labRadBadge = labRadCount === 0
            ? '<span class="badge badge-gray">0</span>'
            : (unmappedLabRad > 0 ? `<span class="badge badge-amber">${labRadCount} (!${unmappedLabRad})</span>` : `<span class="badge badge-green">${labRadCount}</span>`);

        document.getElementById('detailBody').innerHTML = `
            <div class="verif-banner ${bannerCls}">
                <div class="verif-head">
                    <div>${bannerTitle}</div>
                    <div style="font-size:12px;font-weight:500;color:#475569;">
                        ID Encounter: ${v.id_encounter ? `<code style="color:#166534;">${esc(v.id_encounter)}</code>` : '<span class="badge badge-amber">Belum Terkirim</span>'}
                    </div>
                </div>
                <div class="verif-checks">${checkPills}</div>
            </div>

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:8px;background:#f8fafc;padding:10px 13px;border-radius:8px;border:1px solid var(--border);margin-bottom:14px;font-size:12px;">
                <div><b>NIK Pasien:</b> <code>${esc(v.no_ktp || '-')}</code> ${ihsPas}</div>
                <div><b>Dokter:</b> ${esc(v.nm_dokter)} (<code>${esc(v.ktp_dokter || '-')}</code>) ${ihsDok}</div>
                <div><b>Lokasi Poli/Kamar:</b> ${esc(v.nm_poli)} &rarr; ${locBadge}</div>
            </div>

            <div class="dm-tabs">
                <button type="button" class="dm-tab active" data-dtab="klinis" onclick="switchDetailTab('klinis')">
                    <i class="fas fa-stethoscope"></i> Klinis &amp; TTV <span class="badge badge-blue">${exams.length + diags.length + procs.length}</span>
                </button>
                <button type="button" class="dm-tab" data-dtab="farmasi" onclick="switchDetailTab('farmasi')">
                    <i class="fas fa-pills"></i> Farmasi ${pharmBadge}
                </button>
                <button type="button" class="dm-tab" data-dtab="labrad" onclick="switchDetailTab('labrad')">
                    <i class="fas fa-flask"></i> Lab &amp; Radiologi ${labRadBadge}
                </button>
                <button type="button" class="dm-tab" data-dtab="reslog" onclick="switchDetailTab('reslog')">
                    <i class="fas fa-clipboard-list"></i> Resource &amp; Log <span class="badge badge-gray">${data.logs.length}</span>
                </button>
            </div>

            <div id="dm-pane-klinis" class="dm-pane active">
                <div class="sec-title"><span><i class="fas fa-diagnoses" style="color:var(--ss-green);"></i> Diagnosa (ICD-10)</span><span class="badge ${diags.length ? 'badge-blue' : 'badge-amber'}">${diags.length} diagnosa</span></div>
                ${diagHtml}
                ${procHtml}
                <div class="sec-title"><span><i class="fas fa-heartbeat" style="color:var(--ss-green);"></i> Pemeriksaan TTV &amp; SOAP</span><span class="badge ${exams.length ? 'badge-blue' : 'badge-amber'}">${exams.length} pemeriksaan</span></div>
                ${examsHtml}
                ${giziHtml}
            </div>

            <div id="dm-pane-farmasi" class="dm-pane">
                ${pharmHtml}
            </div>

            <div id="dm-pane-labrad" class="dm-pane">
                ${labRadHtml}
            </div>

            <div id="dm-pane-reslog" class="dm-pane">
                <div class="sec-title">Status Resource di Database SIMRS</div>
                <div class="res-grid">${resCards}</div>
                <div class="sec-title">Riwayat Log &amp; Error Pasien Ini (${data.logs.length})</div>
                ${logsHtml}
            </div>
        `;
    } catch (e) {
        document.getElementById('detailBody').innerHTML = `<div style="color:#dc2626;padding:20px;">Error: ${esc(e.message)}</div>`;
    }
}

function closeDetail() {
    document.getElementById('detailModal').classList.remove('open');
}

async function openJsonLog(id) {
    const res = await fetch('service_api.php?action=log_detail&id=' + id);
    const data = await res.json();
    if (!data.success) return;
    const d = data.detail;
    const pretty = s => { if (!s) return '(kosong)'; try { return JSON.stringify(JSON.parse(s), null, 2); } catch { return s; } };
    document.getElementById('jsonModalTitle').textContent = `Log #${d.id} — ${d.module_key} (${d.ref_id})`;
    document.getElementById('jsonModalBody').innerHTML = `
        ${d.error_message ? `<div style="margin-bottom:10px;padding:10px;background:#fee2e2;color:#991b1b;border-radius:8px;"><b>Error:</b> ${esc(d.error_message)}</div>` : ''}
        <div style="font-weight:600;margin-bottom:4px;">Request JSON</div>
        <pre class="json-pre">${esc(pretty(d.request_json))}</pre>
        <div style="font-weight:600;margin:10px 0 4px;">Response JSON</div>
        <pre class="json-pre">${esc(pretty(d.response_json))}</pre>
    `;
    document.getElementById('jsonModal').classList.add('open');
}

async function syncSinglePatient(noRawat, tglReg) {
    if (busy) { showToast('Proses kirim lain sedang berjalan.', 'info'); return; }
    if (!confirm(`Kirim ulang semua modul SatuSehat untuk No. Rawat ${noRawat}?`)) return;

    busy = true;
    showToast(`Mengirim data ${noRawat} ke SatuSehat...`, 'info');
    const fd = new FormData();
    fd.append('action', 'run_sync');
    fd.append('mode', 'all');
    fd.append('tgl1', tglReg);
    fd.append('tgl2', tglReg);
    fd.append('no_rawat', noRawat);

    try {
        const res = await fetch('service_api.php', { method: 'POST', body: fd });
        const data = await res.json();
        if (!data.success) {
            showToast(data.message || 'Gagal memproses pasien', 'err');
        } else {
            const t = data.totals;
            showToast(`Selesai ${noRawat}: Ditemukan=${t.found}, Terkirim=${t.sent}, Gagal=${t.failed}, Skip=${t.skipped}`, t.failed > 0 ? 'err' : 'ok');
            loadPatients(curPage);
            if (document.getElementById('detailModal').classList.contains('open') && activeNoRawat === noRawat) {
                openDetail(noRawat);
            }
        }
    } catch (e) {
        showToast('Error: ' + e.message, 'err');
    } finally {
        busy = false;
    }
}

function retryCurrentPatient() {
    if (activeNoRawat && activeTglReg) {
        syncSinglePatient(activeNoRawat, activeTglReg);
    }
}

async function syncFiltered() {
    if (busy) { showToast('Proses kirim lain sedang berjalan.', 'info'); return; }
    const tgl1 = document.getElementById('fTgl1').value;
    const tgl2 = document.getElementById('fTgl2').value;
    const kdPj = document.getElementById('fKdPj').value;
    const stLanjut = document.getElementById('fStatusLanjut').value;
    const selPoli = document.getElementById('fKdPoli');
    const kdPoli = stLanjut === 'Ralan' ? selPoli.value : '';
    const poliLabel = kdPoli ? `, Poli=${selPoli.options[selPoli.selectedIndex]?.textContent || kdPoli}` : '';

    const filterLabel = `Tgl ${tgl1} s.d. ${tgl2}, Penjab=${kdPj || 'Semua'}, Status=${stLanjut || 'Semua'}${poliLabel}`;
    if (!confirm(`Kirim data ke SatuSehat untuk filter:\n${filterLabel}\nLanjutkan?`)) return;

    busy = true;
    document.getElementById('btnSendFiltered').disabled = true;
    showToast(`Menjalankan pengiriman (${filterLabel})...`, 'info');

    const fd = new FormData();
    fd.append('action', 'run_sync');
    fd.append('mode', 'all');
    fd.append('tgl1', tgl1);
    fd.append('tgl2', tgl2);
    fd.append('kd_pj', kdPj);
    fd.append('status_lanjut', stLanjut);
    if (kdPoli) fd.append('kd_poli', kdPoli);

    try {
        const res = await fetch('service_api.php', { method: 'POST', body: fd });
        const data = await res.json();
        if (!data.success) {
            showToast(data.message || 'Gagal mengirim', 'err');
        } else {
            const t = data.totals;
            showToast(`Selesai Run #${data.run_id}: Ditemukan=${t.found}, Terkirim=${t.sent}, Gagal=${t.failed}, Skip=${t.skipped}`, t.failed > 0 ? 'err' : 'ok');
            loadPatients(curPage);
        }
    } catch (e) {
        showToast('Error: ' + e.message, 'err');
    } finally {
        busy = false;
        document.getElementById('btnSendFiltered').disabled = false;
    }
}

Promise.all([loadPenjab(), loadPoli()]).then(() => {
    togglePoliField();
    loadPatients(1);
});
</script>

<?php include 'layout/footer.php'; ?>
