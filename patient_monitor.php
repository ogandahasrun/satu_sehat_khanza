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
    background: #fff; width: 100%; max-width: 960px; max-height: 92vh;
    border-radius: 12px; overflow: hidden; display: flex; flex-direction: column;
}
.pm-modal-head {
    padding: 14px 20px; border-bottom: 1px solid var(--border);
    display: flex; justify-content: space-between; align-items: center; gap: 10px;
}
.pm-modal-body { padding: 18px 20px; overflow-y: auto; font-size: 13px; }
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
        <select id="fStatusLanjut" class="pm-select" onchange="loadPatients(1)">
            <option value="">Semua (Ralan &amp; Ranap)</option>
            <option value="Ralan">Rawat Jalan (Ralan)</option>
            <option value="Ranap">Rawat Inap (Ranap)</option>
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
    <label class="pm-check" title="Jika dicentang, tombol Kirim hanya simulasi tanpa mengirim ke SatuSehat">
        <input type="checkbox" id="chkDryRun" checked>
        <span><i class="fas fa-flask"></i> Dry-Run</span>
    </label>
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

async function loadPatients(page = 1) {
    curPage = Math.max(1, page);
    const params = new URLSearchParams({
        action: 'patients',
        tgl1: document.getElementById('fTgl1').value,
        tgl2: document.getElementById('fTgl2').value,
        kd_pj: document.getElementById('fKdPj').value,
        status_lanjut: document.getElementById('fStatusLanjut').value,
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

async function openDetail(noRawat) {
    activeNoRawat = noRawat;
    document.getElementById('detailModal').classList.add('open');
    document.getElementById('detailTitle').textContent = 'Detail Pasien — ' + noRawat;
    document.getElementById('detailSub').textContent = 'Memuat rincian...';
    document.getElementById('detailBody').innerHTML = '<div style="padding:30px;text-align:center;color:var(--text-muted);"><i class="fas fa-spinner fa-spin"></i> Memuat data...</div>';

    try {
        const res = await fetch('service_api.php?action=patient_detail&no_rawat=' + encodeURIComponent(noRawat));
        const data = await res.json();
        if (!data.success) throw new Error(data.message || 'Gagal memuat detail');

        const v = data.visit;
        activeTglReg = v.tgl_registrasi;
        document.getElementById('detailTitle').textContent = `${v.nm_pasien} (${v.no_rawat})`;
        document.getElementById('detailSub').textContent = `RM: ${v.no_rkm_medis} | ${v.status_lanjut} | ${v.png_jawab} | ${v.nm_poli} | ${v.status_bayar}`;

        const ihsPas = data.ihs_patient ? `<span class="badge badge-green">IHS: ${esc(data.ihs_patient)}</span>` : '<span class="badge badge-gray">Belum di cache</span>';
        const ihsDok = data.ihs_dokter ? `<span class="badge badge-green">IHS: ${esc(data.ihs_dokter)}</span>` : '<span class="badge badge-gray">Belum di cache</span>';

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
            : '<div style="padding:14px;background:#f8fafc;border-radius:8px;color:var(--text-muted);font-size:12.5px;">Belum ada riwayat log pengiriman untuk No. Rawat ini di database monitoring lokal.</div>';

        document.getElementById('detailBody').innerHTML = `
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:10px;background:#f8fafc;padding:12px 14px;border-radius:8px;border:1px solid var(--border);margin-bottom:14px;font-size:12.5px;">
                <div><b>NIK Pasien:</b> <code>${esc(v.no_ktp || '-')}</code> ${ihsPas}</div>
                <div><b>Dokter:</b> ${esc(v.nm_dokter)} (NIK: <code>${esc(v.ktp_dokter || '-')}</code>) ${ihsDok}</div>
                <div><b>ID Encounter:</b> ${v.id_encounter ? `<code style="color:#166534;">${esc(v.id_encounter)}</code>` : '<span class="badge badge-red">Belum Terkirim</span>'}</div>
            </div>
            <div style="font-weight:700;margin-bottom:4px;">Status Resource di Database SIMRS</div>
            <div class="res-grid">${resCards}</div>
            <div style="font-weight:700;margin-bottom:8px;">Riwayat Log &amp; Error Pasien Ini (${data.logs.length})</div>
            ${logsHtml}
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
    const dryRun = document.getElementById('chkDryRun').checked;
    if (!dryRun && !confirm(`Kirim ulang semua modul SatuSehat untuk No. Rawat ${noRawat}?`)) return;

    busy = true;
    showToast(`Memproses ${noRawat}${dryRun ? ' (Dry-Run)' : ''}...`, 'info');
    const fd = new FormData();
    fd.append('action', 'run_sync');
    fd.append('mode', 'all');
    fd.append('tgl1', tglReg);
    fd.append('tgl2', tglReg);
    fd.append('no_rawat', noRawat);
    fd.append('dry_run', dryRun ? '1' : '0');

    try {
        const res = await fetch('service_api.php', { method: 'POST', body: fd });
        const data = await res.json();
        if (!data.success) {
            showToast(data.message || 'Gagal memproses pasien', 'err');
        } else {
            const t = data.totals;
            showToast(`Selesai ${noRawat}: Ditemukan=${t.found}, ${dryRun ? 'Siap Kirim' : 'Terkirim'}=${t.sent}, Gagal=${t.failed}, Skip=${t.skipped}`, t.failed > 0 ? 'err' : 'ok');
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
    const dryRun = document.getElementById('chkDryRun').checked;

    const filterLabel = `Tgl ${tgl1} s.d. ${tgl2}, Penjab=${kdPj || 'Semua'}, Status=${stLanjut || 'Semua'}`;
    if (!dryRun && !confirm(`Kirim data PRODUKSI ke SatuSehat untuk filter:\n${filterLabel}\nLanjutkan?`)) return;

    busy = true;
    document.getElementById('btnSendFiltered').disabled = true;
    showToast(`Menjalankan pengiriman (${filterLabel})${dryRun ? ' [Dry-Run]' : ''}...`, 'info');

    const fd = new FormData();
    fd.append('action', 'run_sync');
    fd.append('mode', 'all');
    fd.append('tgl1', tgl1);
    fd.append('tgl2', tgl2);
    fd.append('kd_pj', kdPj);
    fd.append('status_lanjut', stLanjut);
    fd.append('dry_run', dryRun ? '1' : '0');

    try {
        const res = await fetch('service_api.php', { method: 'POST', body: fd });
        const data = await res.json();
        if (!data.success) {
            showToast(data.message || 'Gagal mengirim', 'err');
        } else {
            const t = data.totals;
            showToast(`Selesai Run #${data.run_id}: Ditemukan=${t.found}, ${dryRun ? 'Siap Kirim' : 'Terkirim'}=${t.sent}, Gagal=${t.failed}, Skip=${t.skipped}`, t.failed > 0 ? 'err' : 'ok');
            loadPatients(curPage);
        }
    } catch (e) {
        showToast('Error: ' + e.message, 'err');
    } finally {
        busy = false;
        document.getElementById('btnSendFiltered').disabled = false;
    }
}

loadPenjab().then(() => loadPatients(1));
</script>

<?php include 'layout/footer.php'; ?>
