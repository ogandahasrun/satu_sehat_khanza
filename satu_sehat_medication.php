<?php
$page_title = "Master Medication (Obat KFA)";
$current_page = "medication";
include 'layout/header.php';
?>

<style>
.med-banner {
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
.med-banner h3 {
    font-size: 16px;
    font-weight: 700;
    color: var(--text-main);
    margin-bottom: 4px;
    display: flex;
    align-items: center;
    gap: 8px;
}
.med-banner p {
    font-size: 12.5px;
    color: #475569;
    margin: 0;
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
.kpi-card.active-kpi { border-color: var(--ss-green); box-shadow: 0 0 0 2px rgba(0, 166, 81, 0.15); }
.kpi-icon {
    width: 44px; height: 44px;
    border-radius: 12px;
    display: flex; align-items: center; justify-content: center;
    font-size: 18px; flex-shrink: 0;
}
.kpi-val { font-size: 22px; font-weight: 700; line-height: 1.2; }
.kpi-lbl { font-size: 12px; color: var(--text-muted); margin-top: 2px; }

.med-tabs {
    display: flex;
    gap: 6px;
    border-bottom: 1px solid var(--border);
    margin-bottom: 16px;
}
.med-tab {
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
.med-tab.active {
    color: var(--ss-green);
    border-bottom-color: var(--ss-green);
}
.tab-pane { display: none; }
.tab-pane.active { display: block; }

.med-toolbar {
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
    margin-bottom: 14px;
}
.med-toolbar-group {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    align-items: center;
}
.med-input, .med-select {
    padding: 8px 11px;
    border: 1px solid var(--border);
    border-radius: 8px;
    font-family: inherit;
    font-size: 13px;
    color: var(--text-main);
    background: #fff;
}
.med-input:focus, .med-select:focus {
    outline: none;
    border-color: var(--ss-green);
    box-shadow: 0 0 0 3px rgba(0, 166, 81, 0.12);
}

.med-btn {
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
.med-btn:disabled { opacity: 0.55; cursor: not-allowed; }
.med-btn-primary { background: var(--ss-green); color: #fff; }
.med-btn-primary:hover:not(:disabled) { background: var(--ss-green-dark); }
.med-btn-blue { background: #2563eb; color: #fff; }
.med-btn-blue:hover:not(:disabled) { background: #1d4ed8; }
.med-btn-outline { background: #fff; border-color: var(--border); color: var(--text-main); }
.med-btn-outline:hover:not(:disabled) { background: #f1f5f9; }
.med-btn-amber { background: #fffbeb; border-color: #fcd34d; color: #b45309; }
.med-btn-amber:hover:not(:disabled) { background: #fef3c7; }
.med-btn-danger { background: #fef2f2; border-color: #fecaca; color: #b91c1c; }
.med-btn-danger:hover:not(:disabled) { background: #fee2e2; }
.med-btn-sm { padding: 5px 9px; font-size: 12px; }

.med-table-wrap {
    overflow-x: auto;
    background: #fff;
    border: 1px solid var(--border);
    border-radius: var(--radius);
    box-shadow: var(--shadow-sm);
}
.med-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 12.8px;
}
.med-table th {
    background: #f8fafc;
    color: #475569;
    font-weight: 600;
    text-align: left;
    padding: 11px 12px;
    border-bottom: 1px solid var(--border);
    white-space: nowrap;
}
.med-table td {
    padding: 10px 12px;
    border-bottom: 1px solid #f1f5f9;
    vertical-align: top;
}
.med-table tbody tr:hover { background: #f8fafc; }

.badge-pill {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 3px 8px;
    border-radius: 999px;
    font-size: 11.5px;
    font-weight: 600;
    white-space: nowrap;
}
.badge-green { background: #dcfce7; color: #166534; }
.badge-amber { background: #fef3c7; color: #92400e; }
.badge-red   { background: #fee2e2; color: #991b1b; }
.badge-slate { background: #f1f5f9; color: #475569; }
.badge-blue  { background: #dbeafe; color: #1e40af; }

.code-chip {
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
    font-size: 11.5px;
    background: #f1f5f9;
    color: #0f172a;
    padding: 2px 6px;
    border-radius: 5px;
    display: inline-block;
}
.id-med-chip {
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
    font-size: 11px;
    background: #ecfdf5;
    color: #065f46;
    border: 1px solid #a7f3d0;
    padding: 2px 6px;
    border-radius: 5px;
    display: inline-block;
    max-width: 175px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    vertical-align: middle;
}

.pagination-bar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 12px 16px;
    background: #f8fafc;
    border-top: 1px solid var(--border);
    font-size: 12.5px;
    color: #475569;
}

/* Batch Progress Panel */
.batch-panel {
    display: none;
    background: #fff;
    border: 1px solid #bbf7d0;
    border-left: 4px solid var(--ss-green);
    border-radius: var(--radius);
    padding: 14px 18px;
    margin-bottom: 14px;
    box-shadow: var(--shadow-sm);
}
.batch-panel.show { display: block; }
.progress-track {
    width: 100%;
    height: 10px;
    background: #e2e8f0;
    border-radius: 999px;
    overflow: hidden;
    margin: 10px 0;
}
.progress-fill {
    height: 100%;
    width: 0%;
    background: linear-gradient(90deg, var(--ss-green), #10b981);
    transition: width 0.25s ease;
}
.batch-log {
    max-height: 160px;
    overflow-y: auto;
    background: #0f172a;
    color: #e2e8f0;
    border-radius: 8px;
    padding: 10px 12px;
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
    font-size: 11.5px;
    line-height: 1.5;
}
.batch-log .ok  { color: #4ade80; }
.batch-log .err { color: #f87171; }
.batch-log .inf { color: #93c5fd; }

/* Modal */
.med-modal-backdrop {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, 0.55);
    z-index: 9999;
    align-items: center;
    justify-content: center;
    padding: 16px;
}
.med-modal-backdrop.open { display: flex; }
.med-modal {
    background: #fff;
    border-radius: 14px;
    width: 100%;
    max-width: 780px;
    max-height: 92vh;
    display: flex;
    flex-direction: column;
    box-shadow: 0 20px 50px rgba(0, 0, 0, 0.25);
    overflow: hidden;
}
.med-modal-header {
    padding: 15px 20px;
    border-bottom: 1px solid var(--border);
    display: flex;
    align-items: center;
    justify-content: space-between;
    background: #f8fafc;
}
.med-modal-header h4 { font-size: 15px; font-weight: 700; margin: 0; }
.med-modal-body {
    padding: 18px 20px;
    overflow-y: auto;
    flex: 1;
}
.med-modal-footer {
    padding: 13px 20px;
    border-top: 1px solid var(--border);
    background: #f8fafc;
    display: flex;
    justify-content: flex-end;
    gap: 8px;
}
.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 12px;
}
@media (max-width: 640px) { .form-grid { grid-template-columns: 1fr; } }
.form-group label {
    display: block;
    font-size: 12px;
    font-weight: 600;
    color: #334155;
    margin-bottom: 4px;
}
.form-group input, .form-group select {
    width: 100%;
    padding: 8px 10px;
    border: 1px solid var(--border);
    border-radius: 8px;
    font-size: 13px;
    font-family: inherit;
}
.form-group.full { grid-column: 1 / -1; }

.kfa-search-box {
    background: #f0fdf4;
    border: 1px solid #bbf7d0;
    border-radius: 10px;
    padding: 12px 14px;
    margin-bottom: 14px;
}
.kfa-results {
    max-height: 200px;
    overflow-y: auto;
    margin-top: 10px;
    border: 1px solid #dcfce7;
    border-radius: 8px;
    background: #fff;
    display: none;
}
.kfa-results.show { display: block; }
.kfa-item {
    padding: 8px 11px;
    border-bottom: 1px solid #f1f5f9;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    font-size: 12.5px;
}
.kfa-item:hover { background: #f8fafc; }
.kfa-item:last-child { border-bottom: none; }

.json-pre {
    background: #0f172a;
    color: #e2e8f0;
    padding: 14px;
    border-radius: 8px;
    font-size: 12px;
    max-height: 60vh;
    overflow: auto;
    white-space: pre-wrap;
    word-break: break-word;
}
.toast-box {
    position: fixed;
    right: 20px;
    bottom: 20px;
    z-index: 10050;
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.toast-item {
    padding: 11px 16px;
    border-radius: 10px;
    color: #fff;
    font-size: 13px;
    font-weight: 500;
    box-shadow: 0 8px 25px rgba(0, 0, 0, 0.18);
    display: flex;
    align-items: center;
    gap: 8px;
    max-width: 420px;
}
.toast-ok  { background: #059669; }
.toast-err { background: #dc2626; }
.toast-inf { background: #2563eb; }
</style>

<!-- Header Banner -->
<div class="med-banner">
    <div>
        <h3><i class="fas fa-pills" style="color:var(--ss-green);"></i> Master Medication &amp; Mapping KFA SATUSEHAT</h3>
        <p>Kelola mapping kode KFA Kemenkes (<code>satu_sehat_mapping_obat</code>), daftarkan <code>POST /Medication</code>, dan perbarui <code>PUT /Medication</code> ke SATUSEHAT.</p>
    </div>
    <div class="med-toolbar-group">
        <button class="med-btn med-btn-primary" id="btnSendAllUnsent" onclick="startBatchUnsent()">
            <i class="fas fa-paper-plane"></i> Kirim Semua Belum Terdaftar (<span id="lblUnsentBtn">0</span>)
        </button>
        <button class="med-btn med-btn-outline" onclick="refreshCurrentTab()">
            <i class="fas fa-sync-alt"></i> Refresh
        </button>
    </div>
</div>

<!-- KPI Summary -->
<div class="kpi-grid">
    <div class="kpi-card" id="kpiAll" onclick="quickFilter('all')">
        <div class="kpi-icon" style="background:#eff6ff;color:#2563eb;"><i class="fas fa-capsules"></i></div>
        <div>
            <div class="kpi-val" id="valTotalMapped">-</div>
            <div class="kpi-lbl">Total Obat Termapping KFA</div>
        </div>
    </div>
    <div class="kpi-card" id="kpiSent" onclick="quickFilter('sudah_kirim')">
        <div class="kpi-icon" style="background:#dcfce7;color:#16a34a;"><i class="fas fa-check-circle"></i></div>
        <div>
            <div class="kpi-val" id="valSent">-</div>
            <div class="kpi-lbl">Sudah Punya ID Medication</div>
        </div>
    </div>
    <div class="kpi-card" id="kpiUnsent" onclick="quickFilter('belum_kirim')">
        <div class="kpi-icon" style="background:#fef3c7;color:#d97706;"><i class="fas fa-clock"></i></div>
        <div>
            <div class="kpi-val" id="valUnsent">-</div>
            <div class="kpi-lbl">Belum Terdaftar (Siap POST)</div>
        </div>
    </div>
    <div class="kpi-card" id="kpiUnmapped" onclick="switchTab('unmapped')">
        <div class="kpi-icon" style="background:#fee2e2;color:#dc2626;"><i class="fas fa-exclamation-triangle"></i></div>
        <div>
            <div class="kpi-val" id="valUnmapped">-</div>
            <div class="kpi-lbl">Obat Aktif Belum Mapping KFA</div>
        </div>
    </div>
</div>

<!-- Batch Sync Progress Panel -->
<div class="batch-panel" id="batchPanel">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
        <div style="font-weight:700;font-size:13.5px;">
            <i class="fas fa-spinner fa-spin" id="batchSpinner" style="color:var(--ss-green);"></i>
            <span id="batchTitle">Mengirim Medication ke SATUSEHAT...</span>
        </div>
        <div style="display:flex;gap:8px;align-items:center;">
            <span id="batchCounter" class="badge-pill badge-blue">0 / 0</span>
            <button class="med-btn med-btn-danger med-btn-sm" id="btnStopBatch" onclick="stopBatch()">
                <i class="fas fa-stop"></i> Hentikan
            </button>
            <button class="med-btn med-btn-outline med-btn-sm" id="btnCloseBatch" style="display:none;" onclick="closeBatchPanel()">
                Tutup
            </button>
        </div>
    </div>
    <div class="progress-track"><div class="progress-fill" id="batchProgress"></div></div>
    <div class="batch-log" id="batchLog"></div>
</div>

<!-- Tabs -->
<div class="med-tabs">
    <button class="med-tab active" id="tabBtnMapped" onclick="switchTab('mapped')">
        <i class="fas fa-list-check"></i> Master Mapping &amp; Sync Medication
    </button>
    <button class="med-tab" id="tabBtnUnmapped" onclick="switchTab('unmapped')">
        <i class="fas fa-plus-circle"></i> Obat Aktif Belum Termapping KFA
    </button>
</div>

<!-- TAB 1: MAPPED MEDICATIONS -->
<div class="tab-pane active" id="paneMapped">
    <div class="med-toolbar">
        <div class="med-toolbar-group">
            <select id="filterStatus" class="med-select" onchange="loadMapped(1)">
                <option value="all">Semua Mapping</option>
                <option value="belum_kirim">Belum Terdaftar (Siap POST)</option>
                <option value="sudah_kirim">Sudah Punya ID Medication</option>
                <option value="aktif">Barang Aktif Saja</option>
                <option value="nonaktif">Barang Non-Aktif</option>
            </select>
            <input type="text" id="searchMapped" class="med-input" style="min-width:260px;"
                   placeholder="Cari kode barang, nama obat, kode KFA, ID Medication..."
                   onkeydown="if(event.key==='Enter') loadMapped(1)">
            <button class="med-btn med-btn-outline" onclick="loadMapped(1)">
                <i class="fas fa-search"></i> Cari
            </button>
        </div>
        <div class="med-toolbar-group">
            <button class="med-btn med-btn-blue med-btn-sm" id="btnBatchSelectedPost" disabled onclick="sendSelected('auto')">
                <i class="fas fa-upload"></i> Kirim / Update Terpilih (<span id="selCount">0</span>)
            </button>
            <button class="med-btn med-btn-amber med-btn-sm" id="btnBatchSelectedPut" disabled onclick="sendSelected('put')">
                <i class="fas fa-sync"></i> Paksa PUT Update Terpilih
            </button>
        </div>
    </div>

    <div class="med-table-wrap">
        <table class="med-table">
            <thead>
                <tr>
                    <th style="width:34px;"><input type="checkbox" id="chkAll" onchange="toggleSelectAll(this)"></th>
                    <th>Kode &amp; Nama Obat (SIMRS)</th>
                    <th>Kode &amp; Display KFA</th>
                    <th>Bentuk Sediaan / Rute</th>
                    <th>Status SATUSEHAT (ID Medication)</th>
                    <th style="text-align:right;">Aksi</th>
                </tr>
            </thead>
            <tbody id="tbodyMapped">
                <tr><td colspan="6" style="text-align:center;padding:30px;color:#64748b;">Memuat data medication...</td></tr>
            </tbody>
        </table>
        <div class="pagination-bar" id="pagMapped"></div>
    </div>
</div>

<!-- TAB 2: UNMAPPED ACTIVE DRUGS -->
<div class="tab-pane" id="paneUnmapped">
    <div class="med-toolbar">
        <div class="med-toolbar-group">
            <label style="font-size:13px;display:inline-flex;align-items:center;gap:6px;cursor:pointer;">
                <input type="checkbox" id="chkOnlyObat" checked onchange="loadUnmapped(1)">
                Hanya kategori Obat (sembunyikan BMHP/Alkes)
            </label>
            <input type="text" id="searchUnmapped" class="med-input" style="min-width:260px;"
                   placeholder="Cari kode barang atau nama obat belum mapping..."
                   onkeydown="if(event.key==='Enter') loadUnmapped(1)">
            <button class="med-btn med-btn-outline" onclick="loadUnmapped(1)">
                <i class="fas fa-search"></i> Cari
            </button>
        </div>
    </div>

    <div class="med-table-wrap">
        <table class="med-table">
            <thead>
                <tr>
                    <th>Kode Barang</th>
                    <th>Nama Obat / Barang (SIMRS)</th>
                    <th>Kategori</th>
                    <th>Jenis</th>
                    <th>Satuan</th>
                    <th style="text-align:right;">Aksi</th>
                </tr>
            </thead>
            <tbody id="tbodyUnmapped">
                <tr><td colspan="6" style="text-align:center;padding:30px;color:#64748b;">Klik tab ini untuk memuat data...</td></tr>
            </tbody>
        </table>
        <div class="pagination-bar" id="pagUnmapped"></div>
    </div>
</div>

<!-- MODAL: EDIT / ADD MAPPING KFA -->
<div class="med-modal-backdrop" id="modalMapping">
    <div class="med-modal">
        <div class="med-modal-header">
            <h4 id="modalMapTitle"><i class="fas fa-edit" style="color:var(--ss-green);"></i> Mapping KFA Obat</h4>
            <button class="med-btn med-btn-outline med-btn-sm" onclick="closeModal('modalMapping')"><i class="fas fa-times"></i></button>
        </div>
        <div class="med-modal-body">
            <!-- Live KFA v2 Search -->
            <div class="kfa-search-box">
                <div style="font-size:12.5px;font-weight:700;color:#166534;margin-bottom:6px;">
                    <i class="fas fa-search"></i> Cari Kode KFA Langsung dari API Kemenkes (KFA v2)
                </div>
                <div style="display:flex;gap:8px;">
                    <input type="text" id="kfaKeyword" class="med-input" style="flex:1;"
                           placeholder="Ketik nama zat aktif / merek obat (mis. Paracetamol 500, Omeprazole 40, Amlodipine)..."
                           onkeydown="if(event.key==='Enter'){event.preventDefault(); searchKfaLive();}">
                    <button type="button" class="med-btn med-btn-primary med-btn-sm" id="btnSearchKfa" onclick="searchKfaLive()">
                        <i class="fas fa-cloud-download-alt"></i> Cari KFA
                    </button>
                </div>
                <div class="kfa-results" id="kfaResults"></div>
            </div>

            <form id="formMapping" onsubmit="return false;">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Kode Barang SIMRS</label>
                        <input type="text" id="fKodeBrng" readonly style="background:#f8fafc;font-weight:600;">
                    </div>
                    <div class="form-group">
                        <label>Nama Barang SIMRS</label>
                        <input type="text" id="fNamaBrng" readonly style="background:#f8fafc;">
                    </div>
                    <div class="form-group">
                        <label>Kode KFA (<code>obat_code</code>) *</label>
                        <input type="text" id="fObatCode" maxlength="15" required placeholder="Contoh: 93000418">
                    </div>
                    <div class="form-group">
                        <label>Nama / Display KFA (<code>obat_display</code>, maks 80 char) *</label>
                        <input type="text" id="fObatDisplay" maxlength="80" required placeholder="Contoh: Omeprazole 40 mg Serbuk Injeksi">
                    </div>
                    <div class="form-group">
                        <label>Kode Bentuk Sediaan (<code>form_code</code>) *</label>
                        <input type="text" id="fFormCode" maxlength="30" required placeholder="Contoh: BS066 / BS034 / BS035">
                    </div>
                    <div class="form-group">
                        <label>Nama Bentuk Sediaan (<code>form_display</code>) *</label>
                        <input type="text" id="fFormDisplay" maxlength="80" required placeholder="Contoh: Tablet / Larutan Injeksi / Infus">
                    </div>
                    <div class="form-group">
                        <label>Rute Pemberian (<code>route_code</code>)</label>
                        <select id="fRouteCode" onchange="syncRouteDisplay()">
                            <option value="O" data-disp="Oral">O — Oral</option>
                            <option value="P" data-disp="Parenteral">P — Parenteral (IV/IM/SC/Infus)</option>
                            <option value="Inhal" data-disp="Inhalation">Inhal — Inhalation</option>
                            <option value="N" data-disp="Nasal">N — Nasal</option>
                            <option value="R" data-disp="Rectal">R — Rectal</option>
                            <option value="SL" data-disp="Sublingual">SL — Sublingual</option>
                            <option value="V" data-disp="Vaginal">V — Vaginal</option>
                            <option value="Topical" data-disp="Topical">Topical — Topical</option>
                            <option value="Ophthalmic" data-disp="Ophthalmic">Ophthalmic — Ophthalmic</option>
                            <option value="Otic" data-disp="Otic">Otic — Otic</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Display Rute (<code>route_display</code>)</label>
                        <input type="text" id="fRouteDisplay" maxlength="80" value="Oral">
                    </div>
                    <div class="form-group">
                        <label>Satuan Dosis (<code>numerator_code</code> UCUM)</label>
                        <select id="fNumCode">
                            <option value="mg">mg</option>
                            <option value="g">g</option>
                            <option value="ug">ug (mcg)</option>
                            <option value="[iU]">[iU] (IU)</option>
                            <option value="mL">mL</option>
                            <option value="U">U</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Satuan Kemasan (<code>denominator_code</code>)</label>
                        <select id="fDenCode">
                            <option value="TAB">TAB (Tablet/Kaplet)</option>
                            <option value="CAP">CAP (Kapsul)</option>
                            <option value="INJ">INJ (Injeksi)</option>
                            <option value="IVSOL">IVSOL (Infus)</option>
                            <option value="SYR">SYR (Sirup)</option>
                            <option value="SUSP">SUSP (Suspensi)</option>
                            <option value="ORALSOL">ORALSOL (Larutan Oral / Drops)</option>
                            <option value="POWD">POWD (Serbuk)</option>
                            <option value="CRM">CRM (Krim)</option>
                            <option value="OINT">OINT (Salep)</option>
                            <option value="GEL">GEL (Gel)</option>
                            <option value="OPDROP">OPDROP (Tetes Mata)</option>
                            <option value="OPOINT">OPOINT (Salep Mata)</option>
                            <option value="OTDROP">OTDROP (Tetes Telinga)</option>
                            <option value="ORINHL">ORINHL (Inhaler)</option>
                            <option value="INHLSOL">INHLSOL (Larutan Inhalasi)</option>
                            <option value="NSPRAY">NSPRAY (Nasal Spray)</option>
                            <option value="SUPP">SUPP (Suppositoria)</option>
                            <option value="ENEMA">ENEMA (Enema)</option>
                            <option value="CHWTAB">CHWTAB (Tablet Kunyah)</option>
                        </select>
                    </div>
                </div>
            </form>
        </div>
        <div class="med-modal-footer">
            <button type="button" class="med-btn med-btn-outline" onclick="closeModal('modalMapping')">Batal</button>
            <button type="button" class="med-btn med-btn-blue" id="btnSaveOnly" onclick="saveMapping(false)">
                <i class="fas fa-save"></i> Simpan Mapping
            </button>
            <button type="button" class="med-btn med-btn-primary" id="btnSaveAndSend" onclick="saveMapping(true)">
                <i class="fas fa-paper-plane"></i> Simpan &amp; Kirim ke SATUSEHAT
            </button>
        </div>
    </div>
</div>

<!-- MODAL: DETAIL JSON SATUSEHAT -->
<div class="med-modal-backdrop" id="modalDetail">
    <div class="med-modal">
        <div class="med-modal-header">
            <h4 id="modalDetailTitle"><i class="fas fa-code" style="color:#2563eb;"></i> Detail Resource Medication SATUSEHAT</h4>
            <button class="med-btn med-btn-outline med-btn-sm" onclick="closeModal('modalDetail')"><i class="fas fa-times"></i></button>
        </div>
        <div class="med-modal-body">
            <pre class="json-pre" id="detailJsonPre">Memuat...</pre>
        </div>
        <div class="med-modal-footer">
            <button type="button" class="med-btn med-btn-outline" onclick="closeModal('modalDetail')">Tutup</button>
        </div>
    </div>
</div>

<div class="toast-box" id="toastBox"></div>

<script>
const API_URL = 'medication_api.php';
let activeTab = 'mapped';
let mappedPage = 1;
let unmappedPage = 1;
let mappedCache = {};
let batchRunning = false;
let batchStopFlag = false;

function esc(str) {
    return String(str ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
}

function showToast(msg, type = 'ok') {
    const box = document.getElementById('toastBox');
    const el = document.createElement('div');
    el.className = 'toast-item toast-' + type;
    const icon = type === 'ok' ? 'fa-check-circle' : (type === 'err' ? 'fa-times-circle' : 'fa-info-circle');
    el.innerHTML = `<i class="fas ${icon}"></i><span>${esc(msg)}</span>`;
    box.appendChild(el);
    setTimeout(() => el.remove(), 4200);
}

function updateSummaryUI(s) {
    if (!s) return;
    document.getElementById('valTotalMapped').textContent = (s.total_mapped ?? 0).toLocaleString('id-ID');
    document.getElementById('valSent').textContent        = (s.sent ?? 0).toLocaleString('id-ID');
    document.getElementById('valUnsent').textContent      = (s.unsent ?? 0).toLocaleString('id-ID');
    document.getElementById('valUnmapped').textContent    = (s.unmapped_obat ?? 0).toLocaleString('id-ID');
    document.getElementById('lblUnsentBtn').textContent   = (s.unsent ?? 0).toLocaleString('id-ID');
    document.getElementById('btnSendAllUnsent').disabled  = !(s.unsent > 0) || batchRunning;
}

function switchTab(tab) {
    activeTab = tab;
    document.getElementById('tabBtnMapped').classList.toggle('active', tab === 'mapped');
    document.getElementById('tabBtnUnmapped').classList.toggle('active', tab === 'unmapped');
    document.getElementById('paneMapped').classList.toggle('active', tab === 'mapped');
    document.getElementById('paneUnmapped').classList.toggle('active', tab === 'unmapped');
    if (tab === 'mapped') loadMapped(mappedPage);
    else loadUnmapped(unmappedPage);
}

function quickFilter(f) {
    switchTab('mapped');
    document.getElementById('filterStatus').value = f;
    loadMapped(1);
}

function refreshCurrentTab() {
    if (activeTab === 'mapped') loadMapped(mappedPage);
    else loadUnmapped(unmappedPage);
}

async function loadMapped(page = 1) {
    mappedPage = page;
    const filter = document.getElementById('filterStatus').value;
    const search = document.getElementById('searchMapped').value.trim();
    const tbody = document.getElementById('tbodyMapped');
    tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;padding:28px;color:#64748b;"><i class="fas fa-spinner fa-spin"></i> Memuat data...</td></tr>';

    try {
        const qs = new URLSearchParams({ action: 'list', filter, search, page, per_page: 50 });
        const resp = await fetch(`${API_URL}?${qs}`);
        const json = await resp.json();
        if (!json.success) throw new Error(json.message || 'Gagal memuat data.');

        updateSummaryUI(json.summary);
        mappedCache = {};
        document.getElementById('chkAll').checked = false;
        updateSelectionUI();

        if (!json.rows.length) {
            tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;padding:30px;color:#64748b;">Tidak ada data yang cocok dengan filter.</td></tr>';
        } else {
            tbody.innerHTML = json.rows.map(r => {
                mappedCache[r.kode_brng] = r;
                const hasId = (r.id_medication || '').trim() !== '';
                const stBadge = r.status === '1'
                    ? '<span class="badge-pill badge-slate">Aktif</span>'
                    : '<span class="badge-pill badge-red">Non-Aktif</span>';
                const medStatus = hasId
                    ? `<span class="badge-pill badge-green"><i class="fas fa-check"></i> Terdaftar</span><div style="margin-top:4px;"><span class="id-med-chip" title="${esc(r.id_medication)}">${esc(r.id_medication)}</span></div>`
                    : `<span class="badge-pill badge-amber"><i class="fas fa-clock"></i> Belum Terdaftar</span>`;
                const actionSend = hasId
                    ? `<button class="med-btn med-btn-amber med-btn-sm" title="PUT Update ke SATUSEHAT" onclick="sendSingle('${esc(r.kode_brng)}','put')"><i class="fas fa-sync"></i> PUT</button>
                       <button class="med-btn med-btn-outline med-btn-sm" title="Lihat JSON di SATUSEHAT" onclick="viewSatusehatDetail('${esc(r.id_medication)}','${esc(r.nama_brng)}')"><i class="fas fa-eye"></i></button>`
                    : `<button class="med-btn med-btn-primary med-btn-sm" title="POST Baru ke SATUSEHAT" onclick="sendSingle('${esc(r.kode_brng)}','post')"><i class="fas fa-paper-plane"></i> Kirim</button>`;
                const btnDel = !hasId
                    ? `<button class="med-btn med-btn-danger med-btn-sm" title="Hapus Mapping" onclick="deleteMapping('${esc(r.kode_brng)}')"><i class="fas fa-trash"></i></button>`
                    : '';

                return `<tr>
                    <td><input type="checkbox" class="row-chk" value="${esc(r.kode_brng)}" onchange="updateSelectionUI()"></td>
                    <td>
                        <div style="font-weight:600;color:#0f172a;">${esc(r.nama_brng)}</div>
                        <div style="margin-top:3px;display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
                            <span class="code-chip">${esc(r.kode_brng)}</span>
                            ${stBadge}
                            <span style="font-size:11.5px;color:#64748b;">${esc(r.jenis)}</span>
                        </div>
                    </td>
                    <td>
                        <div><span class="code-chip" style="background:#eff6ff;color:#1d4ed8;font-weight:600;">KFA ${esc(r.obat_code)}</span></div>
                        <div style="margin-top:3px;color:#334155;font-size:12.3px;">${esc(r.obat_display)}</div>
                    </td>
                    <td>
                        <div style="font-size:12.3px;font-weight:500;">${esc(r.form_display)} <span class="code-chip">${esc(r.form_code)}</span></div>
                        <div style="margin-top:3px;font-size:11.5px;color:#64748b;">
                            Rute: <b>${esc(r.route_code)}</b> (${esc(r.route_display)}) &middot; ${esc(r.numerator_code)}/${esc(r.denominator_code)}
                        </div>
                    </td>
                    <td>${medStatus}</td>
                    <td style="text-align:right;white-space:nowrap;">
                        <div style="display:inline-flex;gap:4px;">
                            ${actionSend}
                            <button class="med-btn med-btn-outline med-btn-sm" title="Edit Mapping KFA" onclick="openEditModal('${esc(r.kode_brng)}')"><i class="fas fa-edit"></i></button>
                            ${btnDel}
                        </div>
                    </td>
                </tr>`;
            }).join('');
        }

        renderPagination('pagMapped', json.page, json.total_pages, json.total_filtered, 'loadMapped');
    } catch (e) {
        tbody.innerHTML = `<tr><td colspan="6" style="text-align:center;padding:28px;color:#dc2626;">Error: ${esc(e.message)}</td></tr>`;
    }
}

async function loadUnmapped(page = 1) {
    unmappedPage = page;
    const onlyObat = document.getElementById('chkOnlyObat').checked ? '1' : '0';
    const search = document.getElementById('searchUnmapped').value.trim();
    const tbody = document.getElementById('tbodyUnmapped');
    tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;padding:28px;color:#64748b;"><i class="fas fa-spinner fa-spin"></i> Memuat data...</td></tr>';

    try {
        const qs = new URLSearchParams({ action: 'list_unmapped', only_obat: onlyObat, search, page, per_page: 50 });
        const resp = await fetch(`${API_URL}?${qs}`);
        const json = await resp.json();
        if (!json.success) throw new Error(json.message || 'Gagal memuat data.');

        if (!json.rows.length) {
            tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;padding:30px;color:#16a34a;"><i class="fas fa-check-circle"></i> Semua obat aktif pada filter ini sudah termapping KFA!</td></tr>';
        } else {
            tbody.innerHTML = json.rows.map(r => `<tr>
                <td><span class="code-chip">${esc(r.kode_brng)}</span></td>
                <td style="font-weight:600;">${esc(r.nama_brng)}</td>
                <td>${esc(r.kategori)}</td>
                <td>${esc(r.jenis)}</td>
                <td>${esc(r.kode_sat)}</td>
                <td style="text-align:right;">
                    <button class="med-btn med-btn-primary med-btn-sm" onclick="openAddModal('${esc(r.kode_brng)}', '${esc(r.nama_brng).replace(/'/g, "\\'")}')">
                        <i class="fas fa-link"></i> Mapping KFA
                    </button>
                </td>
            </tr>`).join('');
        }
        renderPagination('pagUnmapped', json.page, json.total_pages, json.total_filtered, 'loadUnmapped');
    } catch (e) {
        tbody.innerHTML = `<tr><td colspan="6" style="text-align:center;padding:28px;color:#dc2626;">Error: ${esc(e.message)}</td></tr>`;
    }
}

function renderPagination(elId, page, totalPages, totalRows, fnName) {
    const el = document.getElementById(elId);
    el.innerHTML = `
        <div>Menampilkan halaman <b>${page}</b> dari <b>${totalPages}</b> (total <b>${totalRows.toLocaleString('id-ID')}</b> item)</div>
        <div style="display:flex;gap:6px;">
            <button class="med-btn med-btn-outline med-btn-sm" ${page <= 1 ? 'disabled' : ''} onclick="${fnName}(1)">&laquo;</button>
            <button class="med-btn med-btn-outline med-btn-sm" ${page <= 1 ? 'disabled' : ''} onclick="${fnName}(${page - 1})">Sebelumnya</button>
            <button class="med-btn med-btn-outline med-btn-sm" ${page >= totalPages ? 'disabled' : ''} onclick="${fnName}(${page + 1})">Berikutnya</button>
            <button class="med-btn med-btn-outline med-btn-sm" ${page >= totalPages ? 'disabled' : ''} onclick="${fnName}(${totalPages})">&raquo;</button>
        </div>`;
}

function toggleSelectAll(master) {
    document.querySelectorAll('.row-chk').forEach(c => c.checked = master.checked);
    updateSelectionUI();
}

function getSelectedCodes() {
    return Array.from(document.querySelectorAll('.row-chk:checked')).map(c => c.value);
}

function updateSelectionUI() {
    const cnt = getSelectedCodes().length;
    document.getElementById('selCount').textContent = cnt;
    document.getElementById('btnBatchSelectedPost').disabled = cnt === 0 || batchRunning;
    document.getElementById('btnBatchSelectedPut').disabled  = cnt === 0 || batchRunning;
}

// ============================================================
// SEND SINGLE & BATCH MEDICATION
// ============================================================
async function sendSingle(kodeBrng, mode = 'auto') {
    try {
        const fd = new FormData();
        fd.append('action', 'send_medication');
        fd.append('kode_brng', kodeBrng);
        fd.append('mode', mode);
        showToast(`Mengirim ${kodeBrng} ke SATUSEHAT (${mode.toUpperCase()})...`, 'inf');
        const resp = await fetch(API_URL, { method: 'POST', body: fd });
        const json = await resp.json();
        if (!json.success) {
            showToast(`Gagal ${kodeBrng}: ${json.message}`, 'err');
            return;
        }
        showToast(json.message, 'ok');
        if (json.summary) updateSummaryUI(json.summary);
        loadMapped(mappedPage);
    } catch (e) {
        showToast(`Error: ${e.message}`, 'err');
    }
}

async function startBatchUnsent() {
    if (batchRunning) return;
    try {
        const resp = await fetch(`${API_URL}?action=list_unsent_codes`);
        const json = await resp.json();
        if (!json.success) throw new Error(json.message);
        if (!json.items.length) {
            showToast('Semua obat yang termapping sudah memiliki ID Medication!', 'ok');
            return;
        }
        if (!confirm(`Kirim POST /Medication ke SATUSEHAT untuk ${json.items.length} obat yang belum terdaftar?`)) return;
        runBatchQueue(json.items.map(x => ({ kode_brng: x.kode_brng, nama_brng: x.nama_brng })), 'post', `Mendaftarkan ${json.items.length} Medication Baru (POST)`);
    } catch (e) {
        showToast(`Error: ${e.message}`, 'err');
    }
}

function sendSelected(mode) {
    if (batchRunning) return;
    const codes = getSelectedCodes();
    if (!codes.length) return;
    const label = mode === 'put' ? `PUT Update ${codes.length} Medication Terpilih` : `Kirim/Update ${codes.length} Medication Terpilih`;
    if (!confirm(`${label} ke SATUSEHAT sekarang?`)) return;
    const items = codes.map(k => ({ kode_brng: k, nama_brng: (mappedCache[k]?.nama_brng || k) }));
    runBatchQueue(items, mode, label);
}

async function runBatchQueue(items, mode, title) {
    batchRunning = true;
    batchStopFlag = false;
    const panel = document.getElementById('batchPanel');
    const logEl = document.getElementById('batchLog');
    panel.classList.add('show');
    logEl.innerHTML = '';
    document.getElementById('batchTitle').textContent = title;
    document.getElementById('batchSpinner').style.display = 'inline-block';
    document.getElementById('btnStopBatch').style.display = 'inline-flex';
    document.getElementById('btnCloseBatch').style.display = 'none';
    document.getElementById('btnSendAllUnsent').disabled = true;
    updateSelectionUI();

    let ok = 0, fail = 0;
    const total = items.length;
    const appendLog = (cls, text) => {
        const div = document.createElement('div');
        div.className = cls;
        div.textContent = text;
        logEl.appendChild(div);
        logEl.scrollTop = logEl.scrollHeight;
    };

    appendLog('inf', `[START] Memproses ${total} item (mode=${mode})...`);

    for (let i = 0; i < total; i++) {
        if (batchStopFlag) {
            appendLog('err', `[STOP] Dihentikan oleh pengguna pada item ke-${i + 1}.`);
            break;
        }
        const it = items[i];
        document.getElementById('batchCounter').textContent = `${i + 1} / ${total}`;
        document.getElementById('batchProgress').style.width = `${Math.round(((i + 1) / total) * 100)}%`;

        try {
            const fd = new FormData();
            fd.append('action', 'send_medication');
            fd.append('kode_brng', it.kode_brng);
            fd.append('mode', mode);
            const resp = await fetch(API_URL, { method: 'POST', body: fd });
            const json = await resp.json();
            if (json.success) {
                ok++;
                appendLog('ok', `[OK] ${it.kode_brng} (${it.nama_brng}) -> ${json.method} ID: ${json.id_medication}`);
                if (json.summary) updateSummaryUI(json.summary);
            } else {
                fail++;
                appendLog('err', `[GAGAL] ${it.kode_brng} (${it.nama_brng}) -> ${json.message}`);
            }
        } catch (err) {
            fail++;
            appendLog('err', `[ERR] ${it.kode_brng} -> ${err.message}`);
        }
    }

    batchRunning = false;
    document.getElementById('batchSpinner').style.display = 'none';
    document.getElementById('btnStopBatch').style.display = 'none';
    document.getElementById('btnCloseBatch').style.display = 'inline-flex';
    document.getElementById('batchTitle').textContent = `Selesai: ${ok} berhasil, ${fail} gagal dari ${total} item.`;
    appendLog('inf', `[DONE] Berhasil: ${ok}, Gagal: ${fail}.`);
    showToast(`Batch selesai: ${ok} berhasil, ${fail} gagal.`, fail > 0 ? 'err' : 'ok');
    loadMapped(mappedPage);
}

function stopBatch() { batchStopFlag = true; }
function closeBatchPanel() { document.getElementById('batchPanel').classList.remove('show'); }

// ============================================================
// MODAL EDIT / ADD MAPPING & LIVE KFA SEARCH
// ============================================================
function openModal(id)  { document.getElementById(id).classList.add('open'); }
function closeModal(id) { document.getElementById(id).classList.remove('open'); }

function syncRouteDisplay() {
    const sel = document.getElementById('fRouteCode');
    const opt = sel.options[sel.selectedIndex];
    document.getElementById('fRouteDisplay').value = opt.getAttribute('data-disp') || opt.value;
}

function openEditModal(kodeBrng) {
    const r = mappedCache[kodeBrng];
    if (!r) return;
    document.getElementById('modalMapTitle').innerHTML = '<i class="fas fa-edit" style="color:var(--ss-green);"></i> Edit Mapping KFA Obat';
    document.getElementById('fKodeBrng').value    = r.kode_brng;
    document.getElementById('fNamaBrng').value    = r.nama_brng;
    document.getElementById('fObatCode').value    = r.obat_code || '';
    document.getElementById('fObatDisplay').value = r.obat_display || '';
    document.getElementById('fFormCode').value    = r.form_code || '';
    document.getElementById('fFormDisplay').value = r.form_display || '';
    document.getElementById('fRouteCode').value   = r.route_code || 'O';
    document.getElementById('fRouteDisplay').value= r.route_display || 'Oral';
    document.getElementById('fNumCode').value     = r.numerator_code || 'mg';
    document.getElementById('fDenCode').value     = r.denominator_code || 'TAB';
    document.getElementById('kfaKeyword').value   = r.nama_brng.split('-')[0].trim();
    document.getElementById('kfaResults').classList.remove('show');
    document.getElementById('kfaResults').innerHTML = '';
    openModal('modalMapping');
}

function openAddModal(kodeBrng, namaBrng) {
    document.getElementById('modalMapTitle').innerHTML = '<i class="fas fa-plus-circle" style="color:var(--ss-green);"></i> Tambah Mapping KFA Obat Baru';
    document.getElementById('fKodeBrng').value    = kodeBrng;
    document.getElementById('fNamaBrng').value    = namaBrng;
    document.getElementById('fObatCode').value    = '';
    document.getElementById('fObatDisplay').value = '';
    document.getElementById('fFormCode').value    = 'BS066';
    document.getElementById('fFormDisplay').value = 'Tablet';
    document.getElementById('fRouteCode').value   = 'O';
    document.getElementById('fRouteDisplay').value= 'Oral';
    document.getElementById('fNumCode').value     = 'mg';
    document.getElementById('fDenCode').value     = 'TAB';
    document.getElementById('kfaKeyword').value   = namaBrng.split('-')[0].trim();
    document.getElementById('kfaResults').classList.remove('show');
    document.getElementById('kfaResults').innerHTML = '';
    openModal('modalMapping');
}

async function searchKfaLive() {
    const kw = document.getElementById('kfaKeyword').value.trim();
    if (!kw) return;
    const box = document.getElementById('kfaResults');
    const btn = document.getElementById('btnSearchKfa');
    btn.disabled = true;
    box.classList.add('show');
    box.innerHTML = '<div style="padding:12px;text-align:center;color:#64748b;"><i class="fas fa-spinner fa-spin"></i> Mencari di API KFA v2 Kemenkes...</div>';

    try {
        const resp = await fetch(`${API_URL}?action=search_kfa&keyword=${encodeURIComponent(kw)}`);
        const json = await resp.json();
        if (!json.success) throw new Error(json.message);
        if (!json.items.length) {
            box.innerHTML = '<div style="padding:12px;text-align:center;color:#64748b;">Tidak ditemukan hasil di KFA Kemenkes. Coba kata kunci generik/zat aktif.</div>';
        } else {
            window._kfaItems = json.items;
            box.innerHTML = json.items.map((it, idx) => `
                <div class="kfa-item">
                    <div>
                        <div><span class="code-chip" style="background:#eff6ff;color:#1d4ed8;font-weight:700;">${esc(it.kfa_code)}</span>
                             <span class="code-chip">${esc(it.form_code || '-')} ${esc(it.form_display || '')}</span></div>
                        <div style="margin-top:2px;font-weight:500;">${esc(it.name)}</div>
                    </div>
                    <button type="button" class="med-btn med-btn-primary med-btn-sm" onclick="pickKfa(${idx})">Pilih</button>
                </div>
            `).join('');
        }
    } catch (e) {
        box.innerHTML = `<div style="padding:12px;color:#dc2626;">Error KFA API: ${esc(e.message)}</div>`;
    } finally {
        btn.disabled = false;
    }
}

function pickKfa(idx) {
    const it = (window._kfaItems || [])[idx];
    if (!it) return;
    document.getElementById('fObatCode').value    = it.kfa_code;
    document.getElementById('fObatDisplay').value = (it.name || '').substring(0, 80);
    if (it.form_code)    document.getElementById('fFormCode').value = it.form_code;
    if (it.form_display) document.getElementById('fFormDisplay').value = it.form_display;

    // Auto-detect route & denominator from form_display
    const fd = (it.form_display || '').toLowerCase();
    if (fd.includes('infus')) {
        setSelect('fRouteCode', 'P'); setSelect('fDenCode', 'IVSOL');
    } else if (fd.includes('injeksi')) {
        setSelect('fRouteCode', 'P'); setSelect('fDenCode', 'INJ');
    } else if (fd.includes('tetes mata')) {
        setSelect('fRouteCode', 'Ophthalmic'); setSelect('fDenCode', 'OPDROP');
    } else if (fd.includes('salep mata')) {
        setSelect('fRouteCode', 'Ophthalmic'); setSelect('fDenCode', 'OPOINT');
    } else if (fd.includes('tetes telinga')) {
        setSelect('fRouteCode', 'Otic'); setSelect('fDenCode', 'OTDROP');
    } else if (fd.includes('krim')) {
        setSelect('fRouteCode', 'Topical'); setSelect('fDenCode', 'CRM');
    } else if (fd.includes('salep')) {
        setSelect('fRouteCode', 'Topical'); setSelect('fDenCode', 'OINT');
    } else if (fd.includes('gel')) {
        setSelect('fRouteCode', 'Topical'); setSelect('fDenCode', 'GEL');
    } else if (fd.includes('inhal')) {
        setSelect('fRouteCode', 'Inhal'); setSelect('fDenCode', 'ORINHL');
    } else if (fd.includes('sirup')) {
        setSelect('fRouteCode', 'O'); setSelect('fDenCode', 'SYR');
    } else if (fd.includes('suspensi')) {
        setSelect('fRouteCode', 'O'); setSelect('fDenCode', 'SUSP');
    } else if (fd.includes('kapsul')) {
        setSelect('fRouteCode', 'O'); setSelect('fDenCode', 'CAP');
    } else if (fd.includes('suppos')) {
        setSelect('fRouteCode', 'R'); setSelect('fDenCode', 'SUPP');
    } else if (fd.includes('tablet')) {
        setSelect('fRouteCode', 'O'); setSelect('fDenCode', 'TAB');
    }
    syncRouteDisplay();
    showToast(`KFA ${it.kfa_code} dipilih.`, 'inf');
}

function setSelect(id, val) {
    const el = document.getElementById(id);
    if (Array.from(el.options).some(o => o.value === val)) el.value = val;
}

async function saveMapping(andSend) {
    const kodeBrng = document.getElementById('fKodeBrng').value.trim();
    const fd = new FormData();
    fd.append('action', 'save_mapping');
    fd.append('kode_brng', kodeBrng);
    fd.append('obat_code', document.getElementById('fObatCode').value.trim());
    fd.append('obat_display', document.getElementById('fObatDisplay').value.trim());
    fd.append('form_code', document.getElementById('fFormCode').value.trim());
    fd.append('form_display', document.getElementById('fFormDisplay').value.trim());
    fd.append('route_code', document.getElementById('fRouteCode').value);
    fd.append('route_display', document.getElementById('fRouteDisplay').value.trim());
    fd.append('numerator_code', document.getElementById('fNumCode').value);
    fd.append('denominator_code', document.getElementById('fDenCode').value);

    const b1 = document.getElementById('btnSaveOnly');
    const b2 = document.getElementById('btnSaveAndSend');
    b1.disabled = b2.disabled = true;

    try {
        const resp = await fetch(API_URL, { method: 'POST', body: fd });
        const json = await resp.json();
        if (!json.success) throw new Error(json.message);

        showToast(json.message, 'ok');
        if (json.summary) updateSummaryUI(json.summary);

        if (andSend) {
            const fd2 = new FormData();
            fd2.append('action', 'send_medication');
            fd2.append('kode_brng', kodeBrng);
            fd2.append('mode', 'auto');
            const r2 = await fetch(API_URL, { method: 'POST', body: fd2 });
            const j2 = await r2.json();
            if (j2.success) {
                showToast(j2.message, 'ok');
                if (j2.summary) updateSummaryUI(j2.summary);
            } else {
                showToast('Mapping tersimpan, namun kirim SATUSEHAT gagal: ' + j2.message, 'err');
            }
        }
        closeModal('modalMapping');
        refreshCurrentTab();
    } catch (e) {
        showToast('Error: ' + e.message, 'err');
    } finally {
        b1.disabled = b2.disabled = false;
    }
}

async function deleteMapping(kodeBrng) {
    if (!confirm(`Hapus mapping KFA untuk obat ${kodeBrng}?`)) return;
    try {
        const fd = new FormData();
        fd.append('action', 'delete_mapping');
        fd.append('kode_brng', kodeBrng);
        const resp = await fetch(API_URL, { method: 'POST', body: fd });
        const json = await resp.json();
        if (!json.success) throw new Error(json.message);
        showToast(json.message, 'ok');
        if (json.summary) updateSummaryUI(json.summary);
        loadMapped(mappedPage);
    } catch (e) {
        showToast('Error: ' + e.message, 'err');
    }
}

async function viewSatusehatDetail(medId, namaBrng) {
    document.getElementById('modalDetailTitle').innerHTML = `<i class="fas fa-code" style="color:#2563eb;"></i> Medication/${esc(medId)} — ${esc(namaBrng)}`;
    document.getElementById('detailJsonPre').textContent = 'Mengambil data dari server SATUSEHAT...';
    openModal('modalDetail');
    try {
        const resp = await fetch(`${API_URL}?action=satusehat_detail&id_medication=${encodeURIComponent(medId)}`);
        const json = await resp.json();
        if (!json.success) {
            document.getElementById('detailJsonPre').textContent = `HTTP ${json.http_code}: ${json.message}`;
        } else {
            document.getElementById('detailJsonPre').textContent = JSON.stringify(json.data, null, 2);
        }
    } catch (e) {
        document.getElementById('detailJsonPre').textContent = 'Error: ' + e.message;
    }
}

// Initial load
loadMapped(1);
</script>

<?php
include 'layout/footer.php';
?>
