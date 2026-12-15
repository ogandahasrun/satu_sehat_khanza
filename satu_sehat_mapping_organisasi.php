<?php
$page_title = "Mapping Organisasi (Departemen)";
$current_page = "mapping_organisasi";
include 'layout/header.php';
?>

<style>
.org-banner {
    background: linear-gradient(135deg, #ffffff 0%, #f0fdf4 100%);
    border: 1px solid #bbf7d0;
    border-left: 4px solid var(--ss-green);
    border-radius: var(--radius);
    padding: 16px 20px;
    margin-bottom: 18px;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    box-shadow: var(--shadow-sm);
}
.org-banner-main h3 {
    font-size: 16px;
    font-weight: 700;
    color: var(--text-main);
    margin-bottom: 6px;
    display: flex;
    align-items: center;
    gap: 8px;
}
.org-meta-row {
    display: flex;
    flex-wrap: wrap;
    gap: 14px;
    font-size: 12.5px;
    color: #475569;
}
.org-meta-row span {
    display: inline-flex;
    align-items: center;
    gap: 5px;
}
.org-meta-row code {
    background: #dcfce7;
    color: #166534;
    padding: 2px 7px;
    border-radius: 6px;
    font-weight: 600;
    font-size: 12px;
}

.kpi-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
    gap: 14px;
    margin-bottom: 18px;
}
.kpi-card {
    background: #fff;
    border: 1px solid var(--border);
    border-radius: var(--radius);
    padding: 16px 18px;
    display: flex;
    align-items: center;
    gap: 14px;
    box-shadow: var(--shadow-sm);
    cursor: pointer;
    transition: var(--transition);
}
.kpi-card:hover { transform: translateY(-2px); box-shadow: var(--shadow-md); }
.kpi-icon {
    width: 44px; height: 44px;
    border-radius: 12px;
    display: flex; align-items: center; justify-content: center;
    font-size: 18px; flex-shrink: 0;
}
.kpi-val { font-size: 22px; font-weight: 700; line-height: 1.2; }
.kpi-lbl { font-size: 12px; color: var(--text-muted); margin-top: 2px; }

.org-tabs {
    display: flex;
    gap: 6px;
    border-bottom: 1px solid var(--border);
    margin-bottom: 16px;
}
.org-tab {
    padding: 10px 18px;
    background: none;
    border: none;
    border-bottom: 2px solid transparent;
    font-family: inherit;
    font-size: 13.5px;
    font-weight: 600;
    color: var(--text-muted);
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 7px;
}
.org-tab.active {
    color: var(--ss-green);
    border-bottom-color: var(--ss-green);
}
.tab-pane { display: none; }
.tab-pane.active { display: block; }

.org-toolbar {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    align-items: center;
    justify-content: space-between;
    background: #fff;
    padding: 14px 18px;
    border-radius: var(--radius);
    border: 1px solid var(--border);
    box-shadow: var(--shadow-sm);
    margin-bottom: 16px;
}
.org-toolbar-group {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    align-items: center;
}

.org-input, .org-select {
    padding: 8px 11px;
    border: 1px solid var(--border);
    border-radius: 8px;
    font-family: inherit;
    font-size: 13px;
    color: var(--text-main);
    background: #fff;
}
.org-input:focus, .org-select:focus {
    outline: none;
    border-color: var(--ss-green);
    box-shadow: 0 0 0 3px rgba(0, 166, 81, 0.12);
}

.org-btn {
    padding: 8px 13px;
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
    white-space: nowrap;
}
.org-btn:disabled { opacity: 0.55; cursor: not-allowed; }
.org-btn-primary { background: var(--ss-green); color: #fff; }
.org-btn-primary:hover:not(:disabled) { background: var(--ss-green-dark); }
.org-btn-blue { background: #2563eb; color: #fff; }
.org-btn-blue:hover:not(:disabled) { background: #1d4ed8; }
.org-btn-outline { background: #fff; border-color: var(--border); color: var(--text-main); }
.org-btn-outline:hover:not(:disabled) { background: #f1f5f9; }
.org-btn-amber { background: #fffbeb; border-color: #fcd34d; color: #b45309; }
.org-btn-amber:hover:not(:disabled) { background: #fef3c7; }
.org-btn-danger { background: #fef2f2; border-color: #fecaca; color: #b91c1c; }
.org-btn-danger:hover:not(:disabled) { background: #fee2e2; }
.org-btn-sm { padding: 5px 9px; font-size: 12px; }

.org-table-wrap {
    overflow-x: auto;
    background: #fff;
    border: 1px solid var(--border);
    border-radius: var(--radius);
    box-shadow: var(--shadow-sm);
}
.org-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
}
.org-table th {
    background: #f8fafc;
    text-align: left;
    padding: 11px 13px;
    font-weight: 600;
    color: #475569;
    border-bottom: 1px solid var(--border);
    white-space: nowrap;
}
.org-table td {
    padding: 10px 13px;
    border-bottom: 1px solid #f1f5f9;
    vertical-align: middle;
}
.org-table tr:hover td { background: #f8fafc; }

.badge {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 3px 9px;
    border-radius: 999px;
    font-size: 11.5px;
    font-weight: 600;
    white-space: nowrap;
}
.badge-green  { background: #dcfce7; color: #166534; }
.badge-amber  { background: #fef3c7; color: #92400e; }
.badge-blue   { background: #dbeafe; color: #1e40af; }
.badge-red    { background: #fee2e2; color: #991b1b; }
.badge-gray   { background: #f1f5f9; color: #475569; }

.code-pill {
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    background: #f1f5f9;
    border: 1px solid #e2e8f0;
    padding: 2px 7px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: 600;
    color: #0f172a;
}
.uuid-wrap {
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.uuid-text {
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 12px;
    color: #0f172a;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    padding: 3px 8px;
    border-radius: 6px;
}
.copy-btn {
    border: none;
    background: none;
    color: #64748b;
    cursor: pointer;
    padding: 3px 5px;
    border-radius: 5px;
}
.copy-btn:hover { background: #e2e8f0; color: #0f172a; }

.loc-sub {
    font-size: 11px;
    color: var(--text-muted);
    margin-top: 3px;
    line-height: 1.35;
}
.action-group {
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
}

/* Modal */
.org-modal-backdrop {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, 0.55);
    z-index: 1000;
    align-items: center;
    justify-content: center;
    padding: 18px;
}
.org-modal-backdrop.open { display: flex; }
.org-modal {
    background: #fff;
    width: 100%;
    max-width: 680px;
    max-height: 92vh;
    border-radius: 12px;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    box-shadow: 0 20px 25px -5px rgba(0,0,0,0.15);
}
.org-modal.wide { max-width: 820px; }
.org-modal-head {
    padding: 15px 20px;
    border-bottom: 1px solid var(--border);
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    background: #f8fafc;
}
.org-modal-head h4 {
    font-size: 15px;
    font-weight: 700;
    display: flex;
    align-items: center;
    gap: 8px;
}
.org-modal-body {
    padding: 18px 20px;
    overflow-y: auto;
    font-size: 13px;
}
.org-modal-foot {
    padding: 13px 20px;
    border-top: 1px solid var(--border);
    display: flex;
    justify-content: flex-end;
    gap: 8px;
    background: #f8fafc;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 13px;
}
.form-group {
    display: flex;
    flex-direction: column;
    gap: 5px;
}
.form-group.full { grid-column: 1 / -1; }
.form-group label {
    font-size: 12px;
    font-weight: 600;
    color: #334155;
}
.form-group .hint {
    font-size: 11px;
    color: var(--text-muted);
}
.form-group input, .form-group select {
    width: 100%;
    padding: 8px 11px;
    border: 1px solid var(--border);
    border-radius: 8px;
    font-family: inherit;
    font-size: 13px;
    color: var(--text-main);
    background: #fff;
}
.form-group input:focus, .form-group select:focus {
    outline: none;
    border-color: var(--ss-green);
    box-shadow: 0 0 0 3px rgba(0, 166, 81, 0.12);
}
.form-group input[readonly] {
    background: #f8fafc;
    color: #475569;
}
.form-check-row {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 9px 12px;
    background: #f8fafc;
    border: 1px solid var(--border);
    border-radius: 8px;
    font-size: 12.5px;
    cursor: pointer;
}
.form-check-row input[type="checkbox"] {
    width: auto;
    margin: 0;
}

.info-box {
    background: #eff6ff;
    border: 1px solid #bfdbfe;
    color: #1e40af;
    padding: 10px 13px;
    border-radius: 8px;
    font-size: 12.5px;
    margin-bottom: 14px;
    line-height: 1.45;
}
.warn-box {
    background: #fffbeb;
    border: 1px solid #fde68a;
    color: #92400e;
    padding: 10px 13px;
    border-radius: 8px;
    font-size: 12.5px;
    margin-bottom: 14px;
    line-height: 1.45;
}
.json-pre {
    background: #0f172a;
    color: #e2e8f0;
    padding: 14px;
    border-radius: 8px;
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 12px;
    overflow-x: auto;
    max-height: 460px;
    white-space: pre-wrap;
    word-break: break-word;
    line-height: 1.5;
}

.toast-box {
    position: fixed;
    bottom: 20px;
    right: 20px;
    z-index: 9999;
    max-width: 440px;
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.toast-item {
    padding: 12px 16px;
    border-radius: 10px;
    color: #fff;
    font-size: 13px;
    box-shadow: var(--shadow-md);
    display: flex;
    align-items: flex-start;
    gap: 9px;
    line-height: 1.4;
}
.toast-ok { background: #166534; }
.toast-err { background: #991b1b; }
.toast-info { background: #1e40af; }

@media (max-width: 680px) {
    .form-grid { grid-template-columns: 1fr; }
}
</style>

<!-- Banner Profil Organisasi Induk (Root) -->
<div class="org-banner">
    <div class="org-banner-main">
        <h3>
            <i class="fas fa-hospital" style="color: var(--ss-green);"></i>
            <span id="profNama">Memuat profil faskes...</span>
        </h3>
        <div class="org-meta-row">
            <span>
                <i class="fas fa-fingerprint"></i>
                Root Org ID: <code id="profOrgId">-</code>
                <button type="button" class="copy-btn" title="Salin Root Org ID" onclick="copyText(state.profile?.org_id || '')">
                    <i class="far fa-copy"></i>
                </button>
            </span>
            <span><i class="fas fa-map-marker-alt"></i> <span id="profAlamat">-</span></span>
            <span><i class="fas fa-phone"></i> <span id="profKontak">-</span></span>
            <span><i class="fas fa-envelope"></i> <span id="profEmail">-</span></span>
            <span><i class="fas fa-globe-asia"></i> Wilayah: <span id="profWilayah">-</span></span>
        </div>
    </div>
    <div class="org-toolbar-group">
        <button type="button" class="org-btn org-btn-outline" onclick="openFhirDetail(state.profile?.org_id || '', 'Profil Organisasi Induk (Root)')">
            <i class="fas fa-code"></i> Cek Profil Root (FHIR)
        </button>
    </div>
</div>

<!-- KPI Summary Cards -->
<div class="kpi-grid">
    <div class="kpi-card" onclick="quickFilterStatus('')">
        <div class="kpi-icon" style="background:#f1f5f9; color:#334155;">
            <i class="fas fa-sitemap"></i>
        </div>
        <div>
            <div class="kpi-val" id="kpiTotal">-</div>
            <div class="kpi-lbl">Total Departemen SIMRS</div>
        </div>
    </div>
    <div class="kpi-card" onclick="quickFilterStatus('mapped')">
        <div class="kpi-icon" style="background:#dcfce7; color:#15803d;">
            <i class="fas fa-check-circle"></i>
        </div>
        <div>
            <div class="kpi-val" id="kpiMapped" style="color:#15803d;">-</div>
            <div class="kpi-lbl">Sudah Ter-mapping</div>
        </div>
    </div>
    <div class="kpi-card" onclick="quickFilterStatus('unmapped')">
        <div class="kpi-icon" style="background:#fef3c7; color:#b45309;">
            <i class="fas fa-exclamation-triangle"></i>
        </div>
        <div>
            <div class="kpi-val" id="kpiUnmapped" style="color:#b45309;">-</div>
            <div class="kpi-lbl">Belum Ter-mapping</div>
        </div>
    </div>
    <div class="kpi-card" onclick="quickFilterStatus('mapped')">
        <div class="kpi-icon" style="background:#dbeafe; color:#1d4ed8;">
            <i class="fas fa-map-marked-alt"></i>
        </div>
        <div>
            <div class="kpi-val" id="kpiLocations" style="color:#1d4ed8;">-</div>
            <div class="kpi-lbl">Total Lokasi Terhubung</div>
        </div>
    </div>
</div>

<!-- Tabs -->
<div class="org-tabs">
    <button type="button" class="org-tab active" data-tab="simrs" onclick="switchTab('simrs')">
        <i class="fas fa-building"></i> Mapping Departemen SIMRS
    </button>
    <button type="button" class="org-tab" data-tab="satusehat" onclick="switchTab('satusehat')">
        <i class="fas fa-cloud-download-alt"></i> Organisasi di Server SATUSEHAT
    </button>
</div>

<!-- TAB 1: Departemen SIMRS & Mapping -->
<div id="tab-simrs" class="tab-pane active">
    <div class="org-toolbar">
        <div class="org-toolbar-group">
            <input type="text" id="searchDept" class="org-input" style="min-width:240px;"
                   placeholder="Cari kode, nama departemen, atau UUID..." oninput="renderDeptTable()">
            <select id="filterStatus" class="org-select" onchange="renderDeptTable()">
                <option value="">Semua Status</option>
                <option value="mapped">Sudah Ter-mapping</option>
                <option value="unmapped">Belum Ter-mapping</option>
            </select>
        </div>
        <div class="org-toolbar-group">
            <button type="button" class="org-btn org-btn-primary" onclick="openAddDeptModal()">
                <i class="fas fa-plus"></i> Tambah Departemen SIMRS
            </button>
            <button type="button" class="org-btn org-btn-blue" onclick="switchTab('satusehat', true)">
                <i class="fas fa-sync-alt"></i> Tarik dari SATUSEHAT
            </button>
            <button type="button" class="org-btn org-btn-outline" onclick="loadLocalData()">
                <i class="fas fa-redo"></i> Refresh
            </button>
        </div>
    </div>

    <div class="org-table-wrap">
        <table class="org-table">
            <thead>
                <tr>
                    <th style="width:48px;">No</th>
                    <th style="width:95px;">Kode</th>
                    <th>Nama Departemen (SIMRS)</th>
                    <th style="width:140px;">Status Mapping</th>
                    <th>ID Organisasi SATUSEHAT</th>
                    <th style="width:200px;">Lokasi Terhubung</th>
                    <th style="width:280px;">Aksi</th>
                </tr>
            </thead>
            <tbody id="deptTableBody">
                <tr><td colspan="7" style="text-align:center; padding:28px; color:var(--text-muted);">Memuat data departemen...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- TAB 2: Data Organisasi dari Server SATUSEHAT -->
<div id="tab-satusehat" class="tab-pane">
    <div class="org-toolbar">
        <div class="org-toolbar-group">
            <label style="font-size:12.5px; font-weight:600; color:#475569;">Induk Organisasi (partOf):</label>
            <select id="ssPartOfSelect" class="org-select" style="min-width:270px;" onchange="loadSatuSehatOrgs()">
                <option value="">Root Organization (Default)</option>
            </select>
        </div>
        <div class="org-toolbar-group">
            <button type="button" class="org-btn org-btn-primary" id="btnFetchSS" onclick="loadSatuSehatOrgs()">
                <i class="fas fa-cloud-download-alt"></i> Muat Data dari SATUSEHAT
            </button>
        </div>
    </div>

    <div class="info-box">
        <i class="fas fa-info-circle"></i>
        Tab ini menampilkan daftar resource <strong>Organization</strong> yang sudah terdaftar di server SATUSEHAT di bawah induk terpilih (<code>GET /Organization?partof=...</code>).
        Jika departemen sudah ada di SATUSEHAT namun belum tersimpan di tabel <code>satu_sehat_mapping_departemen</code> SIMRS, gunakan tombol <strong>Tautkan ke SIMRS</strong> agar tidak terjadi duplikasi Organization di SATUSEHAT.
    </div>

    <div class="org-table-wrap">
        <table class="org-table">
            <thead>
                <tr>
                    <th style="width:48px;">No</th>
                    <th style="width:110px;">Identifier</th>
                    <th>Nama Organisasi (SATUSEHAT)</th>
                    <th style="width:140px;">Tipe</th>
                    <th style="width:90px;">Status</th>
                    <th>Organization ID</th>
                    <th>Status di SIMRS</th>
                    <th style="width:190px;">Aksi</th>
                </tr>
            </thead>
            <tbody id="ssTableBody">
                <tr><td colspan="8" style="text-align:center; padding:28px; color:var(--text-muted);">Klik <strong>Muat Data dari SATUSEHAT</strong> untuk menarik daftar organisasi.</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- MODAL 1: Kirim Baru (POST) / Update (PUT) ke SATUSEHAT -->
<div id="orgFormModal" class="org-modal-backdrop" onclick="closeBackdrop(event, 'orgFormModal')">
    <div class="org-modal">
        <div class="org-modal-head">
            <h4 id="orgModalTitle"><i class="fas fa-paper-plane" style="color:var(--ss-green);"></i> Kirim Organisasi ke SATUSEHAT</h4>
            <button type="button" class="org-btn org-btn-outline org-btn-sm" onclick="closeModal('orgFormModal')">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <form id="orgForm" onsubmit="submitOrgForm(event)">
            <div class="org-modal-body">
                <input type="hidden" id="fMode" value="create">
                <input type="hidden" id="fDepId" value="">
                <input type="hidden" id="fExistingOrgId" value="">

                <div id="fModeNotice" class="info-box" style="display:none;"></div>

                <div class="form-grid">
                    <div class="form-group">
                        <label>Kode Departemen SIMRS (dep_id)</label>
                        <input type="text" id="fDepIdView" readonly>
                    </div>
                    <div class="form-group">
                        <label>Identifier Value (FHIR) <span style="color:#dc2626;">*</span></label>
                        <input type="text" id="fIdentifier" required placeholder="Contoh: IGD, LAB, RAD">
                        <span class="hint">Default sama dengan kode departemen (dep_id)</span>
                    </div>

                    <div class="form-group full">
                        <label>Nama Organisasi di SATUSEHAT <span style="color:#dc2626;">*</span></label>
                        <input type="text" id="fName" required placeholder="Contoh: Instalasi Gawat Darurat">
                    </div>

                    <div class="form-group">
                        <label>Tipe Organisasi (Organization Type)</label>
                        <select id="fTypeCode"></select>
                    </div>
                    <div class="form-group">
                        <label>Induk Organisasi (partOf)</label>
                        <select id="fPartOf"></select>
                        <span class="hint">Default ke Organization ID utama RS</span>
                    </div>

                    <div class="form-group">
                        <label>Telepon (Work)</label>
                        <input type="text" id="fPhone" placeholder="Nomor telepon faskes">
                    </div>
                    <div class="form-group">
                        <label>Email (Work)</label>
                        <input type="email" id="fEmail" placeholder="Email faskes">
                    </div>

                    <div class="form-group full">
                        <label>Alamat (Line)</label>
                        <input type="text" id="fAddressLine" placeholder="Alamat instansi">
                    </div>

                    <div class="form-group">
                        <label>Kota / Kabupaten</label>
                        <input type="text" id="fCityName" placeholder="Contoh: PRINGSEWU">
                    </div>
                    <div class="form-group">
                        <label>Kode Pos</label>
                        <input type="text" id="fPostalCode" placeholder="Contoh: 35375">
                    </div>

                    <div class="form-group full" style="border-top:1px dashed var(--border); padding-top:10px; margin-top:2px;">
                        <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap;">
                            <label style="margin:0;">Kode Wilayah Administratif (Format Kemendagri)</label>
                            <button type="button" class="org-btn org-btn-outline org-btn-sm" id="btnPullRootWilayah" onclick="pullRootWilayah()">
                                <i class="fas fa-magic"></i> Tarik dari Profil Root SATUSEHAT
                            </button>
                        </div>
                        <span class="hint">Wajib kode Kemendagri (Kecamatan 6 digit, Desa/Kelurahan 10 digit). Jika kode BPS masih terisi, sistem otomatis mengonversi saat kirim.</span>
                    </div>
                    <div class="form-group">
                        <label>Kode Provinsi (2 digit)</label>
                        <input type="text" id="fWilProv" placeholder="Contoh: 18">
                    </div>
                    <div class="form-group">
                        <label>Kode Kab/Kota (4 digit)</label>
                        <input type="text" id="fWilCity" placeholder="Contoh: 1810">
                    </div>
                    <div class="form-group">
                        <label>Kode Kecamatan (6 digit Kemendagri)</label>
                        <input type="text" id="fWilDist" placeholder="Contoh: 181001">
                    </div>
                    <div class="form-group">
                        <label>Kode Kelurahan/Desa (10 digit Kemendagri)</label>
                        <input type="text" id="fWilVill" placeholder="Contoh: 1810012015">
                    </div>

                    <div class="form-group full" id="fActiveWrap" style="display:none;">
                        <label class="form-check-row">
                            <input type="checkbox" id="fActive" checked>
                            <span><strong>Status Aktif (active = true)</strong> &mdash; Hapus centang jika ingin menonaktifkan Organization ini di SATUSEHAT.</span>
                        </label>
                    </div>
                </div>

                <div id="fResponseBox" style="margin-top:14px; display:none;">
                    <label style="font-size:12px; font-weight:600; color:#991b1b; display:block; margin-bottom:6px;">Detail Response SATUSEHAT:</label>
                    <pre id="fResponsePre" class="json-pre" style="max-height:200px;"></pre>
                </div>
            </div>
            <div class="org-modal-foot">
                <button type="button" class="org-btn org-btn-outline" onclick="closeModal('orgFormModal')">Batal</button>
                <button type="submit" class="org-btn org-btn-primary" id="btnSubmitOrg">
                    <i class="fas fa-paper-plane"></i> Kirim ke SATUSEHAT
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL 2: Tautkan ID SATUSEHAT Manual -->
<div id="linkModal" class="org-modal-backdrop" onclick="closeBackdrop(event, 'linkModal')">
    <div class="org-modal">
        <div class="org-modal-head">
            <h4><i class="fas fa-link" style="color:#2563eb;"></i> Tautkan ID Organisasi SATUSEHAT</h4>
            <button type="button" class="org-btn org-btn-outline org-btn-sm" onclick="closeModal('linkModal')">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <form id="linkForm" onsubmit="submitLinkForm(event)">
            <div class="org-modal-body">
                <div class="info-box">
                    Gunakan fitur ini jika Organization sudah pernah dibuat di SATUSEHAT sebelumnya (misalnya lewat Khanza Java atau API lain), lalu ingin ditautkan ke tabel <code>satu_sehat_mapping_departemen</code>.
                </div>
                <div class="form-grid">
                    <div class="form-group full">
                        <label>Pilih Departemen SIMRS (Belum Ter-mapping) <span style="color:#dc2626;">*</span></label>
                        <select id="lDepId" required></select>
                    </div>
                    <div class="form-group full">
                        <label>ID Organisasi SATUSEHAT (UUID) <span style="color:#dc2626;">*</span></label>
                        <input type="text" id="lOrgId" required placeholder="Contoh: 88511d90-7c26-4728-a71d-ac195b2d8fd5">
                    </div>
                    <div class="form-group full">
                        <label class="form-check-row">
                            <input type="checkbox" id="lVerifyApi" checked>
                            <span>Verifikasi langsung ke server SATUSEHAT (<code>GET /Organization/{id}</code>) sebelum menyimpan ke SIMRS</span>
                        </label>
                    </div>
                </div>
            </div>
            <div class="org-modal-foot">
                <button type="button" class="org-btn org-btn-outline" onclick="closeModal('linkModal')">Batal</button>
                <button type="submit" class="org-btn org-btn-blue" id="btnSubmitLink">
                    <i class="fas fa-link"></i> Simpan Tautan
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL 3: Tambah Master Departemen SIMRS -->
<div id="addDeptModal" class="org-modal-backdrop" onclick="closeBackdrop(event, 'addDeptModal')">
    <div class="org-modal" style="max-width:480px;">
        <div class="org-modal-head">
            <h4><i class="fas fa-plus-circle" style="color:var(--ss-green);"></i> Tambah Departemen SIMRS</h4>
            <button type="button" class="org-btn org-btn-outline org-btn-sm" onclick="closeModal('addDeptModal')">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <form id="addDeptForm" onsubmit="submitAddDept(event)">
            <div class="org-modal-body">
                <div class="warn-box">
                    Data akan ditambahkan ke tabel master <code>departemen</code> SIMRS Khanza. Setelah ditambahkan, Anda dapat langsung mengirimnya ke SATUSEHAT.
                </div>
                <div class="form-grid">
                    <div class="form-group">
                        <label>Kode Departemen (dep_id) <span style="color:#dc2626;">*</span></label>
                        <input type="text" id="aDepId" required maxlength="4" placeholder="Maks 4 huruf, misal: LAB" oninput="this.value=this.value.toUpperCase()">
                        <span class="hint">Batas kolom DB Khanza: char(4)</span>
                    </div>
                    <div class="form-group">
                        <label>Nama Departemen <span style="color:#dc2626;">*</span></label>
                        <input type="text" id="aDepNama" required maxlength="25" placeholder="Misal: Laboratorium">
                        <span class="hint">Batas kolom DB Khanza: varchar(25)</span>
                    </div>
                </div>
            </div>
            <div class="org-modal-foot">
                <button type="button" class="org-btn org-btn-outline" onclick="closeModal('addDeptModal')">Batal</button>
                <button type="submit" class="org-btn org-btn-primary" id="btnSubmitAddDept">
                    <i class="fas fa-save"></i> Simpan Departemen
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL 4: Detail FHIR JSON -->
<div id="jsonModal" class="org-modal-backdrop" onclick="closeBackdrop(event, 'jsonModal')">
    <div class="org-modal wide">
        <div class="org-modal-head">
            <h4 id="jsonModalTitle"><i class="fas fa-code" style="color:#2563eb;"></i> Detail Resource FHIR Organization</h4>
            <div class="org-toolbar-group">
                <button type="button" class="org-btn org-btn-outline org-btn-sm" onclick="copyText(document.getElementById('jsonPre').textContent)">
                    <i class="far fa-copy"></i> Salin JSON
                </button>
                <button type="button" class="org-btn org-btn-outline org-btn-sm" onclick="closeModal('jsonModal')">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        </div>
        <div class="org-modal-body">
            <pre id="jsonPre" class="json-pre">Memuat...</pre>
        </div>
    </div>
</div>

<div class="toast-box" id="toastBox"></div>

<script>
const API_URL = 'mapping_organisasi_api.php';
const state = {
    profile: null,
    summary: null,
    departments: [],
    orgTypes: {},
    ssItems: [],
    ssLoaded: false
};

function esc(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function showToast(msg, type = 'info') {
    const box = document.getElementById('toastBox');
    const div = document.createElement('div');
    const icon = type === 'ok' ? 'fa-check-circle' : (type === 'err' ? 'fa-times-circle' : 'fa-info-circle');
    div.className = 'toast-item toast-' + type;
    div.innerHTML = `<i class="fas ${icon}" style="margin-top:2px;"></i><span>${esc(msg)}</span>`;
    box.appendChild(div);
    setTimeout(() => div.remove(), 5000);
}

function copyText(text) {
    if (!text) return;
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(() => showToast('Disalin: ' + text.slice(0, 60), 'ok'));
    } else {
        const ta = document.createElement('textarea');
        ta.value = text;
        document.body.appendChild(ta);
        ta.select();
        document.execCommand('copy');
        ta.remove();
        showToast('Berhasil disalin ke clipboard.', 'ok');
    }
}

function openModal(id) {
    document.getElementById(id).classList.add('open');
}
function closeModal(id) {
    document.getElementById(id).classList.remove('open');
}
function closeBackdrop(e, id) {
    if (e.target.id === id) closeModal(id);
}

function switchTab(tabName, autoFetch = false) {
    document.querySelectorAll('.org-tab').forEach(btn => {
        btn.classList.toggle('active', btn.dataset.tab === tabName);
    });
    document.querySelectorAll('.tab-pane').forEach(pane => {
        pane.classList.toggle('active', pane.id === 'tab-' + tabName);
    });
    if (tabName === 'satusehat' && (autoFetch || !state.ssLoaded)) {
        loadSatuSehatOrgs();
    }
}

function quickFilterStatus(status) {
    switchTab('simrs');
    document.getElementById('filterStatus').value = status;
    renderDeptTable();
}

async function apiGet(params) {
    const qs = new URLSearchParams(params).toString();
    const resp = await fetch(`${API_URL}?${qs}`, { cache: 'no-store' });
    return await resp.json();
}

async function apiPost(action, payloadObj) {
    const fd = new FormData();
    fd.append('action', action);
    Object.entries(payloadObj).forEach(([k, v]) => fd.append(k, v ?? ''));
    const resp = await fetch(API_URL, { method: 'POST', body: fd });
    return await resp.json();
}

async function loadLocalData() {
    try {
        const data = await apiGet({ action: 'list' });
        if (!data.success) throw new Error(data.message || 'Gagal memuat data.');

        state.profile = data.profile;
        state.summary = data.summary;
        state.departments = data.departments || [];
        state.orgTypes = data.org_types || {};

        renderProfile();
        renderKpis();
        populateParentSelects();
        renderDeptTable();
    } catch (err) {
        showToast(err.message, 'err');
        document.getElementById('deptTableBody').innerHTML =
            `<tr><td colspan="7" style="text-align:center; padding:24px; color:#b91c1c;">${esc(err.message)}</td></tr>`;
    }
}

function renderProfile() {
    const p = state.profile || {};
    const w = p.wilayah || {};
    document.getElementById('profNama').textContent = p.nama_instansi || 'Profil Faskes';
    document.getElementById('profOrgId').textContent = p.org_id || '-';
    document.getElementById('profAlamat').textContent = [p.alamat_instansi, p.kabupaten].filter(Boolean).join(', ') || '-';
    document.getElementById('profKontak').textContent = p.kontak || '-';
    document.getElementById('profEmail').textContent = p.email || '-';
    const wilStr = `Prov ${w.province || '-'} / Kab ${w.city || '-'} / Kec ${w.district || '-'} / Kel ${w.village || '-'} (${w.postal_code || '-'})`;
    document.getElementById('profWilayah').textContent = wilStr;
}

function renderKpis() {
    const s = state.summary || {};
    document.getElementById('kpiTotal').textContent = s.total_departemen ?? 0;
    document.getElementById('kpiMapped').textContent = s.mapped ?? 0;
    document.getElementById('kpiUnmapped').textContent = s.unmapped ?? 0;
    document.getElementById('kpiLocations').textContent = s.total_locations ?? 0;
}

function populateParentSelects() {
    const rootId = state.profile?.org_id || '';
    const rootName = state.profile?.nama_instansi || 'Faskes Induk';

    const buildOptions = (excludeOrgId = '') => {
        let html = `<option value="${esc(rootId)}">Root RS: ${esc(rootName)} (${esc(rootId)})</option>`;
        state.departments.filter(d => d.is_mapped && d.id_organisasi_satusehat !== excludeOrgId).forEach(d => {
            html += `<option value="${esc(d.id_organisasi_satusehat)}">${esc(d.dep_id)} - ${esc(d.nama)} (${esc(d.id_organisasi_satusehat)})</option>`;
        });
        return html;
    };

    const ssSel = document.getElementById('ssPartOfSelect');
    const prevVal = ssSel.value;
    ssSel.innerHTML = buildOptions();
    if (prevVal && [...ssSel.options].some(o => o.value === prevVal)) {
        ssSel.value = prevVal;
    }

    const typeSel = document.getElementById('fTypeCode');
    typeSel.innerHTML = Object.entries(state.orgTypes)
        .map(([code, disp]) => `<option value="${esc(code)}">${esc(code)} - ${esc(disp)}</option>`)
        .join('');
}

function renderDeptTable() {
    const tbody = document.getElementById('deptTableBody');
    const q = (document.getElementById('searchDept').value || '').trim().toLowerCase();
    const st = document.getElementById('filterStatus').value;

    const filtered = state.departments.filter(d => {
        if (st === 'mapped' && !d.is_mapped) return false;
        if (st === 'unmapped' && d.is_mapped) return false;
        if (q) {
            const hay = `${d.dep_id} ${d.nama} ${d.id_organisasi_satusehat}`.toLowerCase();
            if (!hay.includes(q)) return false;
        }
        return true;
    });

    if (filtered.length === 0) {
        tbody.innerHTML = `<tr><td colspan="7" style="text-align:center; padding:26px; color:var(--text-muted);">Tidak ada data departemen yang sesuai filter.</td></tr>`;
        return;
    }

    tbody.innerHTML = filtered.map((d, idx) => {
        const statusBadge = d.is_mapped
            ? `<span class="badge badge-green"><i class="fas fa-check"></i> Ter-mapping</span>`
            : `<span class="badge badge-amber"><i class="fas fa-clock"></i> Belum Mapping</span>`;

        const idCell = d.is_mapped
            ? `<div class="uuid-wrap">
                   <span class="uuid-text">${esc(d.id_organisasi_satusehat)}</span>
                   <button type="button" class="copy-btn" title="Salin ID" onclick="copyText('${esc(d.id_organisasi_satusehat)}')">
                       <i class="far fa-copy"></i>
                   </button>
               </div>`
            : `<span style="color:#94a3b8; font-size:12px;">Belum ada ID</span>`;

        let locCell = `<span class="badge badge-gray">0 lokasi</span>`;
        if (d.location_count > 0) {
            const breakdownLines = Object.entries(d.location_breakdown || {})
                .map(([lbl, cnt]) => `${esc(lbl)}: <strong>${cnt}</strong>`)
                .join(' &bull; ');
            locCell = `<span class="badge badge-blue"><i class="fas fa-map-pin"></i> ${d.location_count} lokasi</span>
                       <div class="loc-sub">${breakdownLines}</div>`;
        }

        let actions = '';
        if (!d.is_mapped) {
            actions = `
                <div class="action-group">
                    <button type="button" class="org-btn org-btn-primary org-btn-sm" onclick="openSendModal('${esc(d.dep_id)}')">
                        <i class="fas fa-paper-plane"></i> Kirim SATUSEHAT
                    </button>
                    <button type="button" class="org-btn org-btn-outline org-btn-sm" onclick="openLinkModal('${esc(d.dep_id)}', '')">
                        <i class="fas fa-link"></i> Tautkan ID
                    </button>
                </div>`;
        } else {
            const delDisabled = d.location_count > 0
                ? `disabled title="Dilindungi: masih dipakai oleh ${d.location_count} lokasi (ON DELETE CASCADE)"`
                : `title="Hapus mapping lokal dari SIMRS"`;
            actions = `
                <div class="action-group">
                    <button type="button" class="org-btn org-btn-outline org-btn-sm" onclick="openFhirDetail('${esc(d.id_organisasi_satusehat)}', 'FHIR Organization: ${esc(d.dep_id)} - ${esc(d.nama)}')">
                        <i class="fas fa-code"></i> Detail
                    </button>
                    <button type="button" class="org-btn org-btn-amber org-btn-sm" onclick="openEditModal('${esc(d.dep_id)}')">
                        <i class="fas fa-edit"></i> Update
                    </button>
                    <button type="button" class="org-btn org-btn-danger org-btn-sm" ${delDisabled} onclick="unlinkDept('${esc(d.dep_id)}', '${esc(d.nama)}')">
                        <i class="fas fa-unlink"></i> Hapus
                    </button>
                </div>`;
        }

        return `
            <tr>
                <td>${idx + 1}</td>
                <td><span class="code-pill">${esc(d.dep_id)}</span></td>
                <td><strong>${esc(d.nama)}</strong></td>
                <td>${statusBadge}</td>
                <td>${idCell}</td>
                <td>${locCell}</td>
                <td>${actions}</td>
            </tr>`;
    }).join('');
}

/* ==================== MODAL SEND (POST) & UPDATE (PUT) ==================== */
function fillPartOfModalOptions(excludeOrgId = '') {
    const rootId = state.profile?.org_id || '';
    const rootName = state.profile?.nama_instansi || 'Faskes Induk';
    const sel = document.getElementById('fPartOf');
    let html = `<option value="${esc(rootId)}">Root RS: ${esc(rootName)} (${esc(rootId)})</option>`;
    state.departments.filter(d => d.is_mapped && d.id_organisasi_satusehat !== excludeOrgId).forEach(d => {
        html += `<option value="${esc(d.id_organisasi_satusehat)}">${esc(d.dep_id)} - ${esc(d.nama)} (${esc(d.id_organisasi_satusehat)})</option>`;
    });
    sel.innerHTML = html;
}

function openSendModal(depId) {
    const dept = state.departments.find(d => d.dep_id === depId);
    if (!dept) return;
    const p = state.profile || {};

    document.getElementById('fMode').value = 'create';
    document.getElementById('fDepId').value = dept.dep_id;
    document.getElementById('fExistingOrgId').value = '';
    document.getElementById('fDepIdView').value = `${dept.dep_id} - ${dept.nama}`;
    document.getElementById('fIdentifier').value = dept.dep_id;
    document.getElementById('fName').value = dept.nama;
    document.getElementById('fTypeCode').value = 'dept';
    fillPartOfModalOptions('');
    document.getElementById('fPartOf').value = p.org_id || '';
    document.getElementById('fPhone').value = p.kontak || '';
    document.getElementById('fEmail').value = p.email || '';
    document.getElementById('fAddressLine').value = p.alamat_instansi || '';
    document.getElementById('fCityName').value = p.kabupaten || '';
    document.getElementById('fPostalCode').value = p.wilayah?.postal_code || '';
    document.getElementById('fWilProv').value = p.wilayah?.province || '';
    document.getElementById('fWilCity').value = p.wilayah?.city || '';
    document.getElementById('fWilDist').value = p.wilayah?.district || '';
    document.getElementById('fWilVill').value = p.wilayah?.village || '';
    document.getElementById('fActive').checked = true;
    document.getElementById('fActiveWrap').style.display = 'none';
    document.getElementById('fResponseBox').style.display = 'none';

    const notice = document.getElementById('fModeNotice');
    notice.style.display = 'block';
    notice.innerHTML = `<i class="fas fa-info-circle"></i> Mengirim <strong>POST /Organization</strong> ke SATUSEHAT dan menyimpan ID hasil ke tabel <code>satu_sehat_mapping_departemen</code>.`;

    document.getElementById('orgModalTitle').innerHTML = `<i class="fas fa-paper-plane" style="color:var(--ss-green);"></i> Kirim Organisasi Baru ke SATUSEHAT`;
    document.getElementById('btnSubmitOrg').innerHTML = `<i class="fas fa-paper-plane"></i> Kirim &amp; Simpan Mapping`;
    openModal('orgFormModal');
}

async function openEditModal(depId) {
    const dept = state.departments.find(d => d.dep_id === depId);
    if (!dept || !dept.id_organisasi_satusehat) return;
    const p = state.profile || {};

    document.getElementById('fMode').value = 'update';
    document.getElementById('fDepId').value = dept.dep_id;
    document.getElementById('fExistingOrgId').value = dept.id_organisasi_satusehat;
    document.getElementById('fDepIdView').value = `${dept.dep_id} - ${dept.nama}`;
    document.getElementById('fIdentifier').value = dept.dep_id;
    document.getElementById('fName').value = dept.nama;
    document.getElementById('fTypeCode').value = 'dept';
    fillPartOfModalOptions(dept.id_organisasi_satusehat);
    document.getElementById('fPartOf').value = p.org_id || '';
    document.getElementById('fPhone').value = p.kontak || '';
    document.getElementById('fEmail').value = p.email || '';
    document.getElementById('fAddressLine').value = p.alamat_instansi || '';
    document.getElementById('fCityName').value = p.kabupaten || '';
    document.getElementById('fPostalCode').value = p.wilayah?.postal_code || '';
    document.getElementById('fWilProv').value = p.wilayah?.province || '';
    document.getElementById('fWilCity').value = p.wilayah?.city || '';
    document.getElementById('fWilDist').value = p.wilayah?.district || '';
    document.getElementById('fWilVill').value = p.wilayah?.village || '';
    document.getElementById('fActive').checked = true;
    document.getElementById('fActiveWrap').style.display = 'block';
    document.getElementById('fResponseBox').style.display = 'none';

    const notice = document.getElementById('fModeNotice');
    notice.style.display = 'block';
    notice.innerHTML = `<i class="fas fa-spinner fa-spin"></i> Mengambil data terkini dari SATUSEHAT untuk <code>${esc(dept.id_organisasi_satusehat)}</code>...`;

    document.getElementById('orgModalTitle').innerHTML = `<i class="fas fa-edit" style="color:#d97706;"></i> Update Organisasi di SATUSEHAT (PUT)`;
    document.getElementById('btnSubmitOrg').innerHTML = `<i class="fas fa-save"></i> Simpan Perubahan ke SATUSEHAT`;
    openModal('orgFormModal');

    // Tarik data live dari SATUSEHAT agar form terisi data aktual
    try {
        const res = await apiGet({ action: 'satusehat_detail', org_id: dept.id_organisasi_satusehat });
        if (res.success && res.resource) {
            const r = res.resource;
            if (r.name) document.getElementById('fName').value = r.name;
            if (r.identifier?.[0]?.value) document.getElementById('fIdentifier').value = r.identifier[0].value;
            const tCode = r.type?.[0]?.coding?.[0]?.code;
            if (tCode && state.orgTypes[tCode]) document.getElementById('fTypeCode').value = tCode;
            if (typeof r.active === 'boolean') document.getElementById('fActive').checked = r.active;

            const partRef = (r.partOf?.reference || '').replace(/^Organization\//, '');
            if (partRef) {
                const sel = document.getElementById('fPartOf');
                if ([...sel.options].some(o => o.value === partRef)) sel.value = partRef;
            }
            const phone = (r.telecom || []).find(t => t.system === 'phone')?.value;
            const email = (r.telecom || []).find(t => t.system === 'email')?.value;
            if (phone) document.getElementById('fPhone').value = phone.trim();
            if (email) document.getElementById('fEmail').value = email.trim();
            if (r.address?.[0]?.line?.[0]) document.getElementById('fAddressLine').value = r.address[0].line[0];
            if (r.address?.[0]?.city) document.getElementById('fCityName').value = r.address[0].city;
            if (r.address?.[0]?.postalCode) document.getElementById('fPostalCode').value = r.address[0].postalCode;

            const admExt = (r.address?.[0]?.extension || []).find(ex => String(ex.url || '').includes('administrativeCode'));
            if (admExt && Array.isArray(admExt.extension)) {
                admExt.extension.forEach(sub => {
                    if (sub.url === 'province' && sub.valueCode) document.getElementById('fWilProv').value = sub.valueCode;
                    if (sub.url === 'city' && sub.valueCode) document.getElementById('fWilCity').value = sub.valueCode;
                    if (sub.url === 'district' && sub.valueCode) document.getElementById('fWilDist').value = sub.valueCode;
                    if (sub.url === 'village' && sub.valueCode) document.getElementById('fWilVill').value = sub.valueCode;
                });
            }

            notice.innerHTML = `<i class="fas fa-check-circle"></i> Data saat ini berhasil dimuat dari SATUSEHAT (<code>PUT /Organization/${esc(dept.id_organisasi_satusehat)}</code>).`;
        } else {
            notice.innerHTML = `<i class="fas fa-exclamation-circle"></i> Tidak dapat memuat data live (${esc(res.message || '')}). Menggunakan data default SIMRS.`;
        }
    } catch (err) {
        notice.innerHTML = `<i class="fas fa-exclamation-circle"></i> Gagal memuat data live: ${esc(err.message)}.`;
    }
}

async function submitOrgForm(e) {
    e.preventDefault();
    const btn = document.getElementById('btnSubmitOrg');
    const mode = document.getElementById('fMode').value;
    const action = mode === 'update' ? 'update_satusehat' : 'send_new';

    btn.disabled = true;
    const oldHtml = btn.innerHTML;
    btn.innerHTML = `<i class="fas fa-spinner fa-spin"></i> Mengirim ke SATUSEHAT...`;
    document.getElementById('fResponseBox').style.display = 'none';

    try {
        const res = await apiPost(action, {
            dep_id: document.getElementById('fDepId').value,
            identifier: document.getElementById('fIdentifier').value,
            name: document.getElementById('fName').value,
            type_code: document.getElementById('fTypeCode').value,
            part_of: document.getElementById('fPartOf').value,
            active: document.getElementById('fActive').checked ? '1' : '0',
            phone: document.getElementById('fPhone').value,
            email: document.getElementById('fEmail').value,
            address_line: document.getElementById('fAddressLine').value,
            city_name: document.getElementById('fCityName').value,
            postal_code: document.getElementById('fPostalCode').value,
            province: document.getElementById('fWilProv').value.trim(),
            city: document.getElementById('fWilCity').value.trim(),
            district: document.getElementById('fWilDist').value.trim(),
            village: document.getElementById('fWilVill').value.trim(),
        });

        if (res.success) {
            showToast(res.message || 'Berhasil!', 'ok');
            closeModal('orgFormModal');
            await loadLocalData();
            if (state.ssLoaded) loadSatuSehatOrgs();
        } else {
            showToast(res.message || 'Gagal memproses ke SATUSEHAT.', 'err');
            if (res.response_data) {
                document.getElementById('fResponseBox').style.display = 'block';
                document.getElementById('fResponsePre').textContent =
                    typeof res.response_data === 'string'
                        ? res.response_data
                        : JSON.stringify(res.response_data, null, 2);
            }
        }
    } catch (err) {
        showToast(err.message, 'err');
    } finally {
        btn.disabled = false;
        btn.innerHTML = oldHtml;
    }
}

async function pullRootWilayah() {
    const btn = document.getElementById('btnPullRootWilayah');
    btn.disabled = true;
    const oldHtml = btn.innerHTML;
    btn.innerHTML = `<i class="fas fa-spinner fa-spin"></i> Menarik...`;
    try {
        const res = await apiGet({ action: 'root_wilayah' });
        if (!res.success || !res.wilayah) throw new Error(res.message || 'Gagal menarik kode wilayah.');
        const w = res.wilayah;
        if (w.province) document.getElementById('fWilProv').value = w.province;
        if (w.city) document.getElementById('fWilCity').value = w.city;
        if (w.district) document.getElementById('fWilDist').value = w.district;
        if (w.village) document.getElementById('fWilVill').value = w.village;
        if (w.postal_code && !document.getElementById('fPostalCode').value) document.getElementById('fPostalCode').value = w.postal_code;
        showToast(`Kode wilayah Kemendagri berhasil ditarik (${w.province}/${w.city}/${w.district}/${w.village}).`, 'ok');
    } catch (err) {
        showToast(err.message, 'err');
    } finally {
        btn.disabled = false;
        btn.innerHTML = oldHtml;
    }
}

/* ==================== MODAL LINK MANUAL ==================== */
function openLinkModal(preDepId = '', preOrgId = '') {
    const unmapped = state.departments.filter(d => !d.is_mapped);
    if (unmapped.length === 0) {
        showToast('Semua departemen di SIMRS sudah memiliki mapping SATUSEHAT.', 'info');
        return;
    }
    const sel = document.getElementById('lDepId');
    sel.innerHTML = unmapped.map(d => `<option value="${esc(d.dep_id)}">${esc(d.dep_id)} - ${esc(d.nama)}</option>`).join('');
    if (preDepId && unmapped.some(d => d.dep_id === preDepId)) {
        sel.value = preDepId;
    }
    document.getElementById('lOrgId').value = preOrgId || '';
    document.getElementById('lVerifyApi').checked = true;
    openModal('linkModal');
}

async function submitLinkForm(e) {
    e.preventDefault();
    const btn = document.getElementById('btnSubmitLink');
    btn.disabled = true;
    const oldHtml = btn.innerHTML;
    btn.innerHTML = `<i class="fas fa-spinner fa-spin"></i> Memverifikasi &amp; Menyimpan...`;

    try {
        const res = await apiPost('link_manual', {
            dep_id: document.getElementById('lDepId').value,
            id_organisasi_satusehat: document.getElementById('lOrgId').value.trim(),
            verify_api: document.getElementById('lVerifyApi').checked ? '1' : '0',
        });
        if (!res.success) throw new Error(res.message || 'Gagal menautkan.');
        showToast(res.message, 'ok');
        closeModal('linkModal');
        await loadLocalData();
        if (state.ssLoaded) loadSatuSehatOrgs();
    } catch (err) {
        showToast(err.message, 'err');
    } finally {
        btn.disabled = false;
        btn.innerHTML = oldHtml;
    }
}

/* ==================== UNLINK (DELETE MAPPING LOKAL) ==================== */
async function unlinkDept(depId, nama) {
    if (!confirm(`Hapus mapping lokal untuk departemen "${depId} - ${nama}" dari tabel satu_sehat_mapping_departemen?\n\nCatatan: Resource Organization di server SATUSEHAT tidak akan dihapus.`)) {
        return;
    }
    try {
        const res = await apiPost('unlink', { dep_id: depId });
        if (!res.success) throw new Error(res.message || 'Gagal menghapus mapping.');
        showToast(res.message, 'ok');
        await loadLocalData();
        if (state.ssLoaded) loadSatuSehatOrgs();
    } catch (err) {
        showToast(err.message, 'err');
    }
}

/* ==================== TAMBAH MASTER DEPARTEMEN ==================== */
function openAddDeptModal() {
    document.getElementById('aDepId').value = '';
    document.getElementById('aDepNama').value = '';
    openModal('addDeptModal');
    setTimeout(() => document.getElementById('aDepId').focus(), 80);
}

async function submitAddDept(e) {
    e.preventDefault();
    const btn = document.getElementById('btnSubmitAddDept');
    btn.disabled = true;
    const oldHtml = btn.innerHTML;
    btn.innerHTML = `<i class="fas fa-spinner fa-spin"></i> Menyimpan...`;

    try {
        const res = await apiPost('create_department', {
            dep_id: document.getElementById('aDepId').value.trim(),
            nama: document.getElementById('aDepNama').value.trim(),
        });
        if (!res.success) throw new Error(res.message || 'Gagal menambah departemen.');
        showToast(res.message, 'ok');
        closeModal('addDeptModal');
        await loadLocalData();
    } catch (err) {
        showToast(err.message, 'err');
    } finally {
        btn.disabled = false;
        btn.innerHTML = oldHtml;
    }
}

/* ==================== TAB 2: FETCH SATUSEHAT ==================== */
async function loadSatuSehatOrgs() {
    const tbody = document.getElementById('ssTableBody');
    const btn = document.getElementById('btnFetchSS');
    const partOf = document.getElementById('ssPartOfSelect').value || '';

    btn.disabled = true;
    tbody.innerHTML = `<tr><td colspan="8" style="text-align:center; padding:26px; color:var(--text-muted);"><i class="fas fa-spinner fa-spin"></i> Menarik daftar Organization dari server SATUSEHAT...</td></tr>`;

    try {
        const res = await apiGet({ action: 'satusehat_list', part_of: partOf });
        if (!res.success) throw new Error(res.message || 'Gagal menarik data dari SATUSEHAT.');

        state.ssItems = res.items || [];
        state.ssLoaded = true;

        if (state.ssItems.length === 0) {
            tbody.innerHTML = `<tr><td colspan="8" style="text-align:center; padding:26px; color:var(--text-muted);">Belum ada sub-organisasi terdaftar di bawah <code>${esc(res.part_of)}</code>.</td></tr>`;
            return;
        }

        tbody.innerHTML = state.ssItems.map((item, idx) => {
            const activeBadge = item.active
                ? `<span class="badge badge-green">Active</span>`
                : `<span class="badge badge-red">Inactive</span>`;

            const simrsCell = item.linked_dep_id
                ? `<span class="badge badge-green"><i class="fas fa-check-circle"></i> ${esc(item.linked_dep_id)} - ${esc(item.linked_dep_nama)}</span>`
                : `<span class="badge badge-amber"><i class="fas fa-unlink"></i> Belum ditautkan</span>`;

            const linkBtn = !item.linked_dep_id
                ? `<button type="button" class="org-btn org-btn-blue org-btn-sm" onclick="openLinkModal('${esc(item.suggested_dep_id)}', '${esc(item.id)}')">
                       <i class="fas fa-link"></i> Tautkan
                   </button>`
                : '';

            return `
                <tr>
                    <td>${idx + 1}</td>
                    <td>${item.identifier ? `<span class="code-pill">${esc(item.identifier)}</span>` : '<span style="color:#94a3b8;">-</span>'}</td>
                    <td><strong>${esc(item.name || '-')}</strong></td>
                    <td><span class="badge badge-gray">${esc(item.type_code || '-')}</span> <span style="font-size:11.5px; color:var(--text-muted);">${esc(item.type_display || '')}</span></td>
                    <td>${activeBadge}</td>
                    <td>
                        <div class="uuid-wrap">
                            <span class="uuid-text">${esc(item.id)}</span>
                            <button type="button" class="copy-btn" title="Salin ID" onclick="copyText('${esc(item.id)}')">
                                <i class="far fa-copy"></i>
                            </button>
                        </div>
                    </td>
                    <td>${simrsCell}</td>
                    <td>
                        <div class="action-group">
                            ${linkBtn}
                            <button type="button" class="org-btn org-btn-outline org-btn-sm" onclick="openFhirDetail('${esc(item.id)}', 'FHIR Organization: ${esc(item.name)}')">
                                <i class="fas fa-code"></i> JSON
                            </button>
                        </div>
                    </td>
                </tr>`;
        }).join('');
    } catch (err) {
        showToast(err.message, 'err');
        tbody.innerHTML = `<tr><td colspan="8" style="text-align:center; padding:24px; color:#b91c1c;">${esc(err.message)}</td></tr>`;
    } finally {
        btn.disabled = false;
    }
}

/* ==================== MODAL DETAIL FHIR JSON ==================== */
async function openFhirDetail(orgId, title = 'Detail Resource FHIR Organization') {
    document.getElementById('jsonModalTitle').innerHTML = `<i class="fas fa-code" style="color:#2563eb;"></i> ${esc(title)}`;
    document.getElementById('jsonPre').textContent = 'Mengambil data dari server SATUSEHAT...';
    openModal('jsonModal');

    try {
        const res = await apiGet({ action: 'satusehat_detail', org_id: orgId });
        if (!res.success) throw new Error(res.message || 'Gagal mengambil detail.');
        document.getElementById('jsonPre').textContent = JSON.stringify(res.resource, null, 2);
    } catch (err) {
        document.getElementById('jsonPre').textContent = 'Error: ' + err.message;
    }
}

document.addEventListener('DOMContentLoaded', () => {
    loadLocalData();
});
</script>

<?php include 'layout/footer.php'; ?>
