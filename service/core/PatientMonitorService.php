<?php
/**
 * PatientMonitorService - Pemantauan status pengiriman SatuSehat per kunjungan pasien (no_rawat).
 * Dioptimasi agar ringan ke DB produksi: menggunakan pagination + query batch IN (...)
 * hanya untuk 25-50 no_rawat yang tampil di halaman aktif, digabung dengan error log SQLite lokal.
 */
class PatientMonitorService
{
    private mysqli $db;
    private MonitorStore $store;

    public function __construct(mysqli $db, MonitorStore $store)
    {
        $this->db = $db;
        $this->store = $store;
    }

    public function getPenjabList(): array
    {
        $rows = [];
        $res = @$this->db->query("SELECT kd_pj, png_jawab FROM penjab WHERE status = '1' ORDER BY png_jawab ASC");
        if (!$res) {
            $res = $this->db->query("SELECT kd_pj, png_jawab FROM penjab ORDER BY png_jawab ASC");
        }
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $rows[] = [
                    'kd_pj'     => (string)$r['kd_pj'],
                    'png_jawab' => (string)$r['png_jawab'],
                ];
            }
        }
        return $rows;
    }

    public function getPoliList(): array
    {
        $rows = [];
        $res = @$this->db->query("SELECT kd_poli, nm_poli FROM poliklinik WHERE status = '1' AND kd_poli <> '-' ORDER BY nm_poli ASC");
        if (!$res) {
            $res = $this->db->query("SELECT kd_poli, nm_poli FROM poliklinik WHERE kd_poli <> '-' ORDER BY nm_poli ASC");
        }
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $rows[] = [
                    'kd_poli' => (string)$r['kd_poli'],
                    'nm_poli' => (string)$r['nm_poli'],
                ];
            }
        }
        return $rows;
    }

    public function listPatients(array $q): array
    {
        $today = date('Y-m-d');
        $tgl1 = !empty($q['tgl1']) ? trim((string)$q['tgl1']) : $today;
        $tgl2 = !empty($q['tgl2']) ? trim((string)$q['tgl2']) : $today;
        $kdPj = trim((string)($q['kd_pj'] ?? ''));
        $statusLanjut = trim((string)($q['status_lanjut'] ?? ''));
        $kdPoli = trim((string)($q['kd_poli'] ?? ''));
        $statusBayar = trim((string)($q['status_bayar'] ?? ''));
        $syncFilter = trim((string)($q['sync_filter'] ?? 'all'));
        $search = trim((string)($q['search'] ?? ''));
        $page = max(1, (int)($q['page'] ?? 1));
        $perPage = min(100, max(10, (int)($q['per_page'] ?? 25)));
        $offset = ($page - 1) * $perPage;

        $where = ["reg_periksa.tgl_registrasi BETWEEN ? AND ?"];
        $types = 'ss';
        $params = [$tgl1, $tgl2];

        if ($kdPj !== '') {
            $where[] = "reg_periksa.kd_pj = ?";
            $types .= 's';
            $params[] = $kdPj;
        }
        if ($statusLanjut === 'Ralan' || $statusLanjut === 'Ranap') {
            $where[] = "reg_periksa.status_lanjut = ?";
            $types .= 's';
            $params[] = $statusLanjut;
        }
        if ($kdPoli !== '') {
            $where[] = "reg_periksa.kd_poli = ?";
            $types .= 's';
            $params[] = $kdPoli;
        }
        if ($statusBayar === 'Sudah Bayar' || $statusBayar === 'Belum Bayar') {
            $where[] = "reg_periksa.status_bayar = ?";
            $types .= 's';
            $params[] = $statusBayar;
        }
        if ($search !== '') {
            $where[] = "(reg_periksa.no_rawat LIKE ? OR reg_periksa.no_rkm_medis LIKE ? OR pasien.nm_pasien LIKE ? OR pasien.no_ktp LIKE ?)";
            $like = '%' . $search . '%';
            $types .= 'ssss';
            array_push($params, $like, $like, $like, $like);
        }

        // Ambil daftar no_rawat yang punya log gagal di SQLite untuk filter has_error & KPI
        $failedNoRawats = $this->store->getFailedNoRawats($tgl1, $tgl2);

        if ($syncFilter === 'no_encounter') {
            $where[] = "(satu_sehat_encounter.id_encounter IS NULL OR satu_sehat_encounter.id_encounter = '')";
        } elseif ($syncFilter === 'has_encounter') {
            $where[] = "(satu_sehat_encounter.id_encounter IS NOT NULL AND satu_sehat_encounter.id_encounter <> '')";
        } elseif ($syncFilter === 'has_error') {
            if (empty($failedNoRawats)) {
                return [
                    'summary'    => ['total' => 0, 'with_encounter' => 0, 'without_encounter' => 0, 'with_error' => 0],
                    'pagination' => ['page' => $page, 'per_page' => $perPage, 'total' => 0, 'total_pages' => 1],
                    'rows'       => [],
                ];
            }
            // Batasi maksimal 500 agar SQL IN tetap sangat cepat
            $slice = array_slice($failedNoRawats, 0, 500);
            $ph = implode(',', array_fill(0, count($slice), '?'));
            $where[] = "reg_periksa.no_rawat IN ({$ph})";
            $types .= str_repeat('s', count($slice));
            foreach ($slice as $nr) {
                $params[] = $nr;
            }
        }

        $baseFrom = "
            FROM reg_periksa
            INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
            INNER JOIN poliklinik ON reg_periksa.kd_poli = poliklinik.kd_poli
            INNER JOIN penjab ON reg_periksa.kd_pj = penjab.kd_pj
            LEFT JOIN pegawai ON pegawai.nik = reg_periksa.kd_dokter
            LEFT JOIN satu_sehat_encounter ON satu_sehat_encounter.no_rawat = reg_periksa.no_rawat
        ";
        $whereSql = 'WHERE ' . implode(' AND ', $where);

        // 1. Summary KPI & total pagination (1 query ringan)
        $sumRow = $this->queryOne(
            "SELECT COUNT(*) AS total,
                    SUM(CASE WHEN satu_sehat_encounter.id_encounter IS NOT NULL AND satu_sehat_encounter.id_encounter <> '' THEN 1 ELSE 0 END) AS with_enc
             {$baseFrom} {$whereSql}",
            $types,
            $params
        );
        $total = (int)($sumRow['total'] ?? 0);
        $withEnc = (int)($sumRow['with_enc'] ?? 0);

        // Hitung jumlah kunjungan yang memiliki log gagal sesuai filter aktif (termasuk poli/penjab/status)
        $withErrorCount = 0;
        if (!empty($failedNoRawats)) {
            if ($syncFilter === 'has_error') {
                $withErrorCount = $total;
            } else {
                $sliceErr = array_slice($failedNoRawats, 0, 500);
                $phErr = implode(',', array_fill(0, count($sliceErr), '?'));
                $errRow = $this->queryOne(
                    "SELECT COUNT(*) AS c {$baseFrom} {$whereSql} AND reg_periksa.no_rawat IN ({$phErr})",
                    $types . str_repeat('s', count($sliceErr)),
                    array_merge($params, $sliceErr)
                );
                $withErrorCount = (int)($errRow['c'] ?? 0);
            }
        }

        // 2. Ambil 1 halaman data kunjungan
        $sqlData = "SELECT reg_periksa.no_rawat, reg_periksa.tgl_registrasi, reg_periksa.jam_reg,
                           reg_periksa.no_rkm_medis, pasien.nm_pasien, pasien.no_ktp,
                           reg_periksa.kd_pj, penjab.png_jawab,
                           reg_periksa.status_lanjut, reg_periksa.status_bayar,
                           reg_periksa.kd_poli, poliklinik.nm_poli,
                           IFNULL(pegawai.nama, reg_periksa.kd_dokter) AS nm_dokter,
                           IFNULL(pegawai.no_ktp, '') AS ktp_dokter,
                           IFNULL(satu_sehat_encounter.id_encounter, '') AS id_encounter
                    {$baseFrom} {$whereSql}
                    ORDER BY reg_periksa.tgl_registrasi DESC, reg_periksa.jam_reg DESC, reg_periksa.no_rawat DESC
                    LIMIT ? OFFSET ?";
        $dataTypes = $types . 'ii';
        $dataParams = array_merge($params, [$perPage, $offset]);
        $visits = $this->queryAll($sqlData, $dataTypes, $dataParams);

        if (empty($visits)) {
            return [
                'summary'    => [
                    'total'             => $total,
                    'with_encounter'    => $withEnc,
                    'without_encounter' => max(0, $total - $withEnc),
                    'with_error'        => $withErrorCount,
                ],
                'pagination' => [
                    'page'        => $page,
                    'per_page'    => $perPage,
                    'total'       => $total,
                    'total_pages' => max(1, (int)ceil($total / $perPage)),
                ],
                'rows'       => [],
            ];
        }

        // 3. Batch count per no_rawat (hanya untuk 25-50 baris yang tampil!)
        $noRawats = array_column($visits, 'no_rawat');
        $counts = $this->batchResourceCounts($noRawats);
        $errMap = $this->store->getPatientErrorSummary($noRawats);

        $rows = [];
        foreach ($visits as $v) {
            $nr = $v['no_rawat'];
            $c = $counts[$nr] ?? [];
            $err = $errMap[$nr] ?? ['failed' => 0, 'skipped' => 0, 'last_module' => '', 'last_message' => '', 'last_time' => ''];

            $rows[] = [
                'no_rawat'       => $nr,
                'tgl_registrasi' => $v['tgl_registrasi'],
                'jam_reg'        => $v['jam_reg'],
                'no_rkm_medis'   => $v['no_rkm_medis'],
                'nm_pasien'      => trim((string)$v['nm_pasien']),
                'no_ktp'         => trim((string)$v['no_ktp']),
                'kd_pj'          => $v['kd_pj'],
                'png_jawab'      => $v['png_jawab'],
                'status_lanjut'  => $v['status_lanjut'],
                'status_bayar'   => $v['status_bayar'],
                'nm_poli'        => $v['nm_poli'],
                'nm_dokter'      => $v['nm_dokter'],
                'ktp_dokter'     => trim((string)$v['ktp_dokter']),
                'id_encounter'   => $v['id_encounter'],
                'modules'        => [
                    'encounter' => ['sent' => $v['id_encounter'] !== '' ? 1 : 0, 'src' => 1],
                    'ttv'       => ['sent' => $c['ttv_sent'] ?? 0, 'src' => $c['ttv_src'] ?? 0],
                    'condition' => ['sent' => $c['cond_sent'] ?? 0, 'src' => $c['cond_src'] ?? 0],
                    'procedure' => ['sent' => $c['proc_sent'] ?? 0, 'src' => $c['proc_src'] ?? 0],
                    'clinical'  => ['sent' => $c['clin_sent'] ?? 0, 'src' => $c['clin_src'] ?? 0],
                    'farmasi'   => ['sent' => $c['farm_sent'] ?? 0, 'src' => $c['farm_src'] ?? 0],
                    'radiologi' => ['sent' => $c['rad_sent'] ?? 0, 'src' => $c['rad_src'] ?? 0],
                    'lab'       => ['sent' => $c['lab_sent'] ?? 0, 'src' => $c['lab_src'] ?? 0],
                ],
                'errors'         => $err,
            ];
        }

        return [
            'summary'    => [
                'total'             => $total,
                'with_encounter'    => $withEnc,
                'without_encounter' => max(0, $total - $withEnc),
                'with_error'        => count($failedNoRawats),
            ],
            'pagination' => [
                'page'        => $page,
                'per_page'    => $perPage,
                'total'       => $total,
                'total_pages' => max(1, (int)ceil($total / $perPage)),
            ],
            'rows'       => $rows,
        ];
    }

    public function getPatientDetail(string $noRawat): ?array
    {
        $visit = $this->queryOne(
            "SELECT reg_periksa.no_rawat, reg_periksa.tgl_registrasi, reg_periksa.jam_reg,
                    reg_periksa.no_rkm_medis, pasien.nm_pasien, pasien.no_ktp,
                    reg_periksa.kd_pj, penjab.png_jawab,
                    reg_periksa.status_lanjut, reg_periksa.status_bayar,
                    reg_periksa.kd_poli, poliklinik.nm_poli,
                    IFNULL(pegawai.nama, reg_periksa.kd_dokter) AS nm_dokter,
                    IFNULL(pegawai.no_ktp, '') AS ktp_dokter,
                    IFNULL(satu_sehat_encounter.id_encounter, '') AS id_encounter,
                    COALESCE(
                        NULLIF(ml.id_lokasi_satusehat, ''),
                        (SELECT mlr.id_lokasi_satusehat
                         FROM kamar_inap ki
                         INNER JOIN satu_sehat_mapping_lokasi_ranap mlr ON mlr.kd_kamar = ki.kd_kamar
                         WHERE ki.no_rawat = reg_periksa.no_rawat
                           AND mlr.id_lokasi_satusehat <> ''
                         ORDER BY ki.tgl_masuk DESC, ki.jam_masuk DESC
                         LIMIT 1),
                        ''
                    ) AS id_lokasi_satusehat
             FROM reg_periksa
             INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
             INNER JOIN poliklinik ON reg_periksa.kd_poli = poliklinik.kd_poli
             INNER JOIN penjab ON reg_periksa.kd_pj = penjab.kd_pj
             LEFT JOIN pegawai ON pegawai.nik = reg_periksa.kd_dokter
             LEFT JOIN satu_sehat_mapping_lokasi_ralan ml ON ml.kd_poli = reg_periksa.kd_poli
             LEFT JOIN satu_sehat_encounter ON satu_sehat_encounter.no_rawat = reg_periksa.no_rawat
             WHERE reg_periksa.no_rawat = ?
             LIMIT 1",
            's',
            [$noRawat]
        );

        if (!$visit) {
            return null;
        }

        $cnt1 = fn(string $sql): int => (int)(($this->queryOne($sql, 's', [$noRawat])['c']) ?? 0);

        $resources = [
            ['group' => 'Encounter', 'name' => 'Encounter', 'sent' => $visit['id_encounter'] !== '' ? 1 : 0, 'detail' => $visit['id_encounter'] ?: 'Belum terkirim'],
            ['group' => 'Klinis', 'name' => 'TTV Suhu', 'sent' => $cnt1("SELECT COUNT(*) c FROM satu_sehat_observationttvsuhu WHERE no_rawat=?")],
            ['group' => 'Klinis', 'name' => 'TTV Nadi', 'sent' => $cnt1("SELECT COUNT(*) c FROM satu_sehat_observationttvnadi WHERE no_rawat=?")],
            ['group' => 'Klinis', 'name' => 'TTV Respirasi', 'sent' => $cnt1("SELECT COUNT(*) c FROM satu_sehat_observationttvrespirasi WHERE no_rawat=?")],
            ['group' => 'Klinis', 'name' => 'TTV Tensi', 'sent' => $cnt1("SELECT COUNT(*) c FROM satu_sehat_observationttvtensi WHERE no_rawat=?")],
            ['group' => 'Klinis', 'name' => 'TTV SpO2', 'sent' => $cnt1("SELECT COUNT(*) c FROM satu_sehat_observationttvspo2 WHERE no_rawat=?")],
            ['group' => 'Klinis', 'name' => 'TTV GCS', 'sent' => $cnt1("SELECT COUNT(*) c FROM satu_sehat_observationttvgcs WHERE no_rawat=?")],
            ['group' => 'Klinis', 'name' => 'TTV Kesadaran', 'sent' => $cnt1("SELECT COUNT(*) c FROM satu_sehat_observationttvkesadaran WHERE no_rawat=?")],
            ['group' => 'Klinis', 'name' => 'TTV TB / BB / LP', 'sent' => $cnt1("SELECT (SELECT COUNT(*) FROM satu_sehat_observationttvtb WHERE no_rawat=?) + (SELECT COUNT(*) FROM satu_sehat_observationttvbb WHERE no_rawat=?) + (SELECT COUNT(*) FROM satu_sehat_observationttvlp WHERE no_rawat=?) AS c")],
            ['group' => 'Klinis', 'name' => 'Diagnosa (Condition)', 'sent' => $cnt1("SELECT COUNT(*) c FROM satu_sehat_condition WHERE no_rawat=?"), 'src' => $cnt1("SELECT COUNT(*) c FROM diagnosa_pasien WHERE no_rawat=?")],
            ['group' => 'Klinis', 'name' => 'Prosedur (ICD-9)', 'sent' => $cnt1("SELECT COUNT(*) c FROM satu_sehat_procedure WHERE no_rawat=?"), 'src' => $cnt1("SELECT COUNT(*) c FROM prosedur_pasien WHERE no_rawat=?")],
            ['group' => 'Klinis', 'name' => 'Clinical Impression', 'sent' => $cnt1("SELECT COUNT(*) c FROM satu_sehat_clinicalimpression WHERE no_rawat=?")],
            ['group' => 'Klinis', 'name' => 'CarePlan (RTL)', 'sent' => $cnt1("SELECT COUNT(*) c FROM satu_sehat_careplan WHERE no_rawat=?")],
            ['group' => 'Klinis', 'name' => 'Alergi', 'sent' => $cnt1("SELECT COUNT(*) c FROM satu_sehat_allergy_intolerance WHERE no_rawat=?")],
            ['group' => 'Klinis', 'name' => 'Diet / Gizi (Composition)', 'sent' => $cnt1("SELECT COUNT(*) c FROM satu_sehat_diet WHERE no_rawat=?")],
            ['group' => 'Klinis', 'name' => 'Instruksi Gizi (NutritionOrder)', 'sent' => $cnt1("SELECT COUNT(*) c FROM satu_sehat_nutritionorder WHERE no_rawat=?")],
            ['group' => 'Klinis', 'name' => 'Imunisasi / Vaksin', 'sent' => $cnt1("SELECT COUNT(*) c FROM satu_sehat_immunization WHERE no_rawat=?")],
            ['group' => 'Klinis', 'name' => 'EpisodeOfCare (ANC/TBC)', 'sent' => $cnt1("SELECT COUNT(*) c FROM satu_sehat_episodeofcare WHERE no_rawat=?")],
            ['group' => 'Farmasi', 'name' => 'MedicationRequest', 'sent' => $cnt1("SELECT COUNT(*) c FROM satu_sehat_medicationrequest mr INNER JOIN resep_obat ro ON ro.no_resep=mr.no_resep WHERE ro.no_rawat=?") + $cnt1("SELECT COUNT(*) c FROM satu_sehat_medicationrequest_racikan mr INNER JOIN resep_obat ro ON ro.no_resep=mr.no_resep WHERE ro.no_rawat=?")],
            ['group' => 'Farmasi', 'name' => 'MedicationDispense', 'sent' => $cnt1("SELECT COUNT(*) c FROM satu_sehat_medicationdispense WHERE no_rawat=?")],
            ['group' => 'Farmasi', 'name' => 'MedicationStatement', 'sent' => $cnt1("SELECT COUNT(*) c FROM satu_sehat_medicationstatement ms INNER JOIN resep_obat ro ON ro.no_resep=ms.no_resep WHERE ro.no_rawat=?") + $cnt1("SELECT COUNT(*) c FROM satu_sehat_medicationstatement_racikan ms INNER JOIN resep_obat ro ON ro.no_resep=ms.no_resep WHERE ro.no_rawat=?")],
            ['group' => 'Farmasi', 'name' => 'Telaah Resep (QR)', 'sent' => $cnt1("SELECT COUNT(*) c FROM satu_sehat_questionresponse_telaah_farmasi qr INNER JOIN resep_obat ro ON ro.no_resep=qr.no_resep WHERE ro.no_rawat=?")],
            ['group' => 'Radiologi', 'name' => 'Radiologi (SR / Sp / Obs / DR)', 'sent' => $cnt1("SELECT COUNT(*) c FROM satu_sehat_servicerequest_radiologi sr INNER JOIN permintaan_radiologi pr ON pr.noorder=sr.noorder WHERE pr.no_rawat=?") + $cnt1("SELECT COUNT(*) c FROM satu_sehat_diagnosticreport_radiologi dr INNER JOIN permintaan_radiologi pr ON pr.noorder=dr.noorder WHERE pr.no_rawat=?"), 'src' => $cnt1("SELECT COUNT(*) c FROM permintaan_radiologi WHERE no_rawat=?")],
            ['group' => 'Laboratorium', 'name' => 'Lab PK/MB (SR / Sp / Obs / DR)', 'sent' => $cnt1("SELECT COUNT(*) c FROM satu_sehat_servicerequest_lab sr INNER JOIN permintaan_lab pl ON pl.noorder=sr.noorder WHERE pl.no_rawat=?") + $cnt1("SELECT COUNT(*) c FROM satu_sehat_observation_lab ob INNER JOIN permintaan_lab pl ON pl.noorder=ob.noorder WHERE pl.no_rawat=?") + $cnt1("SELECT COUNT(*) c FROM satu_sehat_servicerequest_lab_mb sr INNER JOIN permintaan_labmb pl ON pl.noorder=sr.noorder WHERE pl.no_rawat=?"), 'src' => $cnt1("SELECT COUNT(*) c FROM permintaan_lab WHERE no_rawat=?") + $cnt1("SELECT COUNT(*) c FROM permintaan_labmb WHERE no_rawat=?")],
        ];

        $patientIhs = $this->store->getCachedIhs('patient', trim((string)$visit['no_ktp']));
        $dokterIhs = $this->store->getCachedIhs('practitioner', trim((string)$visit['ktp_dokter']));
        $preview = $this->buildPreSendPreview($visit, $patientIhs, $dokterIhs);

        return [
            'visit'        => $visit,
            'ihs_patient'  => $patientIhs,
            'ihs_dokter'   => $dokterIhs,
            'resources'    => $resources,
            'preview'      => $preview,
            'logs'         => $this->store->getPatientLogs($noRawat, 80),
        ];
    }

    /**
     * Susun preview data aktual yang akan dikirim ke SATUSEHAT untuk verifikasi kualitas sebelum kirim.
     * Modul opsional (Farmasi, Lab, Radiologi, Prosedur, Gizi) hanya dievaluasi bila pasien memang memiliki datanya.
     */
    private function buildPreSendPreview(array $visit, ?string $patientIhs, ?string $dokterIhs): array
    {
        $noRawat = (string)$visit['no_rawat'];

        // 1. Pemeriksaan TTV & SOAP (Ralan & Ranap)
        $examinations = [];
        $examSources = [
            ['src' => 'pemeriksaan_ralan', 'status' => 'Ralan', 'lp' => 'p.lingkar_perut'],
            ['src' => 'pemeriksaan_ranap', 'status' => 'Ranap', 'lp' => "''"],
        ];
        foreach ($examSources as $es) {
            $src = $es['src'];
            $st = $es['status'];
            $rows = $this->queryAll(
                "SELECT p.tgl_perawatan, p.jam_rawat, p.suhu_tubuh, p.tensi, p.nadi, p.respirasi,
                        p.tinggi, p.berat, p.spo2, p.gcs, p.kesadaran, {$es['lp']} AS lingkar_perut,
                        p.keluhan, p.pemeriksaan, p.penilaian, p.rtl, p.alergi,
                        IFNULL(peg.nama, p.nip) AS nm_petugas,
                        IFNULL(peg.no_ktp, '') AS ktp_petugas,
                        IFNULL(ci.id_clinicalimpression, '') AS id_ci,
                        IFNULL(cp.id_careplan, '') AS id_cp,
                        IFNULL(ai.id_allergy_intolerance, '') AS id_ai
                 FROM {$src} p
                 LEFT JOIN pegawai peg ON peg.nik = p.nip
                 LEFT JOIN satu_sehat_clinicalimpression ci
                        ON ci.no_rawat = p.no_rawat AND ci.tgl_perawatan = p.tgl_perawatan AND ci.jam_rawat = p.jam_rawat AND ci.status = '{$st}'
                 LEFT JOIN satu_sehat_careplan cp
                        ON cp.no_rawat = p.no_rawat AND cp.tgl_perawatan = p.tgl_perawatan AND cp.jam_rawat = p.jam_rawat AND cp.status = '{$st}'
                 LEFT JOIN satu_sehat_allergy_intolerance ai
                        ON ai.no_rawat = p.no_rawat AND ai.tgl_perawatan = p.tgl_perawatan AND ai.jam_rawat = p.jam_rawat AND ai.status = '{$st}'
                 WHERE p.no_rawat = ?
                 ORDER BY p.tgl_perawatan DESC, p.jam_rawat DESC
                 LIMIT 20",
                's',
                [$noRawat]
            );
            foreach ($rows as $r) {
                $issues = [];
                $ktpPet = trim((string)$r['ktp_petugas']);
                if (!preg_match('/^\d{16}$/', $ktpPet)) {
                    $issues[] = 'NIK petugas input belum 16 digit';
                }
                $tensi = trim((string)$r['tensi']);
                if ($tensi !== '' && $tensi !== '-' && !preg_match('/^\d{2,3}\s*\/\s*\d{2,3}$/', $tensi)) {
                    $issues[] = "Format tensi tidak standar ('{$tensi}', seharusnya mis. 120/80)";
                }
                foreach ([
                    'suhu_tubuh' => 'Suhu',
                    'nadi'       => 'Nadi',
                    'respirasi'  => 'Respirasi',
                    'spo2'       => 'SpO2',
                    'tinggi'     => 'TB',
                    'berat'      => 'BB',
                ] as $col => $lbl) {
                    $val = trim((string)$r[$col]);
                    if ($val !== '' && $val !== '-') {
                        $norm = str_replace(',', '.', $val);
                        if (!is_numeric($norm) || (float)$norm <= 0) {
                            $issues[] = "{$lbl} bukan angka positif ('{$val}')";
                        }
                    }
                }
                $r['status'] = $st;
                $r['issues'] = $issues;
                $examinations[] = $r;
            }
        }

        // 2. Diagnosa (ICD-10)
        $diagnoses = $this->queryAll(
            "SELECT dp.kd_penyakit, p.nm_penyakit, dp.status, dp.prioritas,
                    IFNULL(sc.id_condition, '') AS id_condition
             FROM diagnosa_pasien dp
             INNER JOIN penyakit p ON p.kd_penyakit = dp.kd_penyakit
             LEFT JOIN satu_sehat_condition sc
                    ON sc.no_rawat = dp.no_rawat AND sc.kd_penyakit = dp.kd_penyakit AND sc.status = dp.status
             WHERE dp.no_rawat = ?
             ORDER BY dp.prioritas ASC, dp.kd_penyakit ASC",
            's',
            [$noRawat]
        );

        // 3. Prosedur (ICD-9-CM)
        $procedures = $this->queryAll(
            "SELECT pp.kode, i.deskripsi_panjang, pp.status, pp.prioritas,
                    IFNULL(sp.id_procedure, '') AS id_procedure
             FROM prosedur_pasien pp
             INNER JOIN icd9 i ON i.kode = pp.kode
             LEFT JOIN satu_sehat_procedure sp
                    ON sp.no_rawat = pp.no_rawat AND sp.kode = pp.kode AND sp.status = pp.status
             WHERE pp.no_rawat = ?
             ORDER BY pp.prioritas ASC, pp.kode ASC",
            's',
            [$noRawat]
        );

        // 4. Diet / Asuhan Gizi (opsional)
        $gizi = [];
        $adimeRows = $this->queryAll(
            "SELECT g.tanggal, g.instruksi AS isi, IFNULL(g.diagnosis, '') AS diagnosis,
                    IFNULL(peg.nama, g.nip) AS nm_petugas,
                    IFNULL(sd.id_diet, '') AS id_diet,
                    IFNULL(no2.id_nutritionorder, '') AS id_nutritionorder
             FROM catatan_adime_gizi g
             LEFT JOIN pegawai peg ON peg.nik = g.nip
             LEFT JOIN satu_sehat_diet sd ON sd.no_rawat = g.no_rawat AND sd.tanggal = g.tanggal
             LEFT JOIN satu_sehat_nutritionorder no2 ON no2.no_rawat = g.no_rawat AND no2.tanggal = g.tanggal
             WHERE g.no_rawat = ?
             ORDER BY g.tanggal DESC",
            's',
            [$noRawat]
        );
        foreach ($adimeRows as $g) {
            $g['sumber'] = 'ADIME Gizi';
            $gizi[] = $g;
        }
        $asuhanRows = $this->queryAll(
            "SELECT CONCAT(g.tanggal, ' 00:00:00') AS tanggal, g.intervensi_gizi AS isi, IFNULL(g.diagnosis, '') AS diagnosis,
                    IFNULL(peg.nama, g.nip) AS nm_petugas,
                    IFNULL(sd.id_diet, '') AS id_diet,
                    IFNULL(no2.id_nutritionorder, '') AS id_nutritionorder
             FROM asuhan_gizi g
             LEFT JOIN pegawai peg ON peg.nik = g.nip
             LEFT JOIN satu_sehat_diet sd ON sd.no_rawat = g.no_rawat AND sd.tanggal = CONCAT(g.tanggal, ' 00:00:00')
             LEFT JOIN satu_sehat_nutritionorder no2 ON no2.no_rawat = g.no_rawat AND no2.tanggal = CONCAT(g.tanggal, ' 00:00:00')
             WHERE g.no_rawat = ?
             ORDER BY g.tanggal DESC",
            's',
            [$noRawat]
        );
        foreach ($asuhanRows as $g) {
            $g['sumber'] = 'Asuhan Gizi';
            $gizi[] = $g;
        }

        // 5. Farmasi (Non-Racikan & Racikan — opsional)
        $pharmacyItems = [];
        $nonRacik = $this->queryAll(
            "SELECT ro.no_resep, ro.tgl_peresepan, ro.jam_peresepan,
                    rd.kode_brng, db.nama_brng, rd.jml, rd.aturan_pakai,
                    IFNULL(mo.obat_code, '') AS kfa_code,
                    IFNULL(mo.obat_display, '') AS obat_display,
                    IFNULL(mo.route_display, '') AS route_display,
                    IFNULL(med.id_medication, '') AS id_medication,
                    IFNULL(mr.id_medicationrequest, '') AS id_medicationrequest,
                    IFNULL(ms.id_medicationstatement, '') AS id_medicationstatement
             FROM resep_obat ro
             INNER JOIN resep_dokter rd ON rd.no_resep = ro.no_resep
             INNER JOIN databarang db ON db.kode_brng = rd.kode_brng
             LEFT JOIN satu_sehat_mapping_obat mo ON mo.kode_brng = rd.kode_brng
             LEFT JOIN satu_sehat_medication med ON med.kode_brng = rd.kode_brng
             LEFT JOIN satu_sehat_medicationrequest mr ON mr.no_resep = rd.no_resep AND mr.kode_brng = rd.kode_brng
             LEFT JOIN satu_sehat_medicationstatement ms ON ms.no_resep = rd.no_resep AND ms.kode_brng = rd.kode_brng
             WHERE ro.no_rawat = ?
             ORDER BY ro.tgl_peresepan DESC, ro.no_resep DESC, db.nama_brng ASC",
            's',
            [$noRawat]
        );
        foreach ($nonRacik as $it) {
            $it['jenis'] = 'Non-Racikan';
            $it['nama_racik'] = '';
            $it['mapping_ok'] = (trim((string)$it['kfa_code']) !== '' && trim((string)$it['id_medication']) !== '');
            $pharmacyItems[] = $it;
        }
        $racik = $this->queryAll(
            "SELECT ro.no_resep, ro.tgl_peresepan, ro.jam_peresepan,
                    rdr.nama_racik, rdr.aturan_pakai,
                    rdrd.kode_brng, db.nama_brng, rdrd.jml,
                    IFNULL(mo.obat_code, '') AS kfa_code,
                    IFNULL(mo.obat_display, '') AS obat_display,
                    IFNULL(mo.route_display, '') AS route_display,
                    IFNULL(med.id_medication, '') AS id_medication,
                    IFNULL(mr.id_medicationrequest, '') AS id_medicationrequest,
                    IFNULL(ms.id_medicationstatement, '') AS id_medicationstatement
             FROM resep_obat ro
             INNER JOIN resep_dokter_racikan rdr ON rdr.no_resep = ro.no_resep
             INNER JOIN resep_dokter_racikan_detail rdrd ON rdrd.no_resep = rdr.no_resep AND rdrd.no_racik = rdr.no_racik
             INNER JOIN databarang db ON db.kode_brng = rdrd.kode_brng
             LEFT JOIN satu_sehat_mapping_obat mo ON mo.kode_brng = rdrd.kode_brng
             LEFT JOIN satu_sehat_medication med ON med.kode_brng = rdrd.kode_brng
             LEFT JOIN satu_sehat_medicationrequest_racikan mr ON mr.no_resep = rdrd.no_resep AND mr.kode_brng = rdrd.kode_brng AND mr.no_racik = rdrd.no_racik
             LEFT JOIN satu_sehat_medicationstatement_racikan ms ON ms.no_resep = rdrd.no_resep AND ms.kode_brng = rdrd.kode_brng AND ms.no_racik = rdrd.no_racik
             WHERE ro.no_rawat = ?
             ORDER BY ro.tgl_peresepan DESC, ro.no_resep DESC, rdr.no_racik ASC, db.nama_brng ASC",
            's',
            [$noRawat]
        );
        foreach ($racik as $it) {
            $it['jenis'] = 'Racikan';
            $it['mapping_ok'] = (trim((string)$it['kfa_code']) !== '' && trim((string)$it['id_medication']) !== '');
            $pharmacyItems[] = $it;
        }

        // 6. Laboratorium PK & MB (opsional)
        $labItems = [];
        foreach ([
            ['jenis' => 'Lab PK', 'p' => 'permintaan_lab', 'd' => 'permintaan_detail_permintaan_lab', 'sr' => 'satu_sehat_servicerequest_lab', 'ob' => 'satu_sehat_observation_lab'],
            ['jenis' => 'Lab MB', 'p' => 'permintaan_labmb', 'd' => 'permintaan_detail_permintaan_labmb', 'sr' => 'satu_sehat_servicerequest_lab_mb', 'ob' => 'satu_sehat_observation_lab_mb'],
        ] as $lt) {
            $rows = $this->queryAll(
                "SELECT pl.noorder, pl.tgl_permintaan, pl.jam_permintaan, pl.tgl_hasil, pl.jam_hasil,
                        pl.diagnosa_klinis, d.id_template, d.kd_jenis_prw,
                        tl.Pemeriksaan AS pemeriksaan, tl.satuan,
                        IFNULL(ml.code, '') AS loinc_code,
                        IFNULL(ml.display, '') AS loinc_display,
                        IFNULL(dpl.nilai, '') AS nilai,
                        IFNULL(dpl.nilai_rujukan, '') AS nilai_rujukan,
                        IFNULL(sr.id_servicerequest, '') AS id_servicerequest,
                        IFNULL(ob.id_observation, '') AS id_observation
                 FROM {$lt['p']} pl
                 INNER JOIN {$lt['d']} d ON d.noorder = pl.noorder
                 INNER JOIN template_laboratorium tl ON tl.id_template = d.id_template
                 LEFT JOIN satu_sehat_mapping_lab ml ON ml.id_template = d.id_template
                 LEFT JOIN detail_periksa_lab dpl
                        ON dpl.no_rawat = pl.no_rawat
                       AND dpl.tgl_periksa = pl.tgl_hasil
                       AND dpl.jam = pl.jam_hasil
                       AND dpl.id_template = d.id_template
                 LEFT JOIN {$lt['sr']} sr
                        ON sr.noorder = d.noorder AND sr.id_template = d.id_template AND sr.kd_jenis_prw = d.kd_jenis_prw
                 LEFT JOIN {$lt['ob']} ob
                        ON ob.noorder = d.noorder AND ob.id_template = d.id_template AND ob.kd_jenis_prw = d.kd_jenis_prw
                 WHERE pl.no_rawat = ?
                 ORDER BY pl.tgl_permintaan DESC, pl.noorder DESC, tl.Pemeriksaan ASC",
                's',
                [$noRawat]
            );
            foreach ($rows as $r) {
                $r['jenis'] = $lt['jenis'];
                $r['mapping_ok'] = (trim((string)$r['loinc_code']) !== '');
                $labItems[] = $r;
            }
        }

        // 7. Radiologi (opsional)
        $radItems = $this->queryAll(
            "SELECT pr.noorder, pr.tgl_permintaan, pr.jam_permintaan, pr.tgl_hasil, pr.jam_hasil,
                    pr.diagnosa_klinis, ppr.kd_jenis_prw, jpr.nm_perawatan,
                    IFNULL(mr.code, '') AS loinc_code,
                    IFNULL(mr.display, '') AS loinc_display,
                    IFNULL(hr.hasil, '') AS hasil,
                    IFNULL(sr.id_servicerequest, '') AS id_servicerequest,
                    IFNULL(dr.id_diagnosticreport, '') AS id_diagnosticreport
             FROM permintaan_radiologi pr
             INNER JOIN permintaan_pemeriksaan_radiologi ppr ON ppr.noorder = pr.noorder
             INNER JOIN jns_perawatan_radiologi jpr ON jpr.kd_jenis_prw = ppr.kd_jenis_prw
             LEFT JOIN satu_sehat_mapping_radiologi mr ON mr.kd_jenis_prw = ppr.kd_jenis_prw
             LEFT JOIN hasil_radiologi hr
                    ON hr.no_rawat = pr.no_rawat AND hr.tgl_periksa = pr.tgl_hasil AND hr.jam = pr.jam_hasil
             LEFT JOIN satu_sehat_servicerequest_radiologi sr
                    ON sr.noorder = ppr.noorder AND sr.kd_jenis_prw = ppr.kd_jenis_prw
             LEFT JOIN satu_sehat_diagnosticreport_radiologi dr
                    ON dr.noorder = ppr.noorder AND dr.kd_jenis_prw = ppr.kd_jenis_prw
             WHERE pr.no_rawat = ?
             ORDER BY pr.tgl_permintaan DESC, pr.noorder DESC, jpr.nm_perawatan ASC",
            's',
            [$noRawat]
        );
        foreach ($radItems as &$ri) {
            $ri['mapping_ok'] = (trim((string)$ri['loinc_code']) !== '');
        }
        unset($ri);

        // 8. Checklist Kesiapan Kirim (hanya menilai data wajib + data opsional yang benar-benar ada)
        $checks = [];
        $nikPas = trim((string)($visit['no_ktp'] ?? ''));
        $nikDok = trim((string)($visit['ktp_dokter'] ?? ''));
        $locId = trim((string)($visit['id_lokasi_satusehat'] ?? ''));

        $checks[] = [
            'key'    => 'nik_pasien',
            'label'  => 'NIK Pasien',
            'status' => preg_match('/^\d{16}$/', $nikPas) ? 'ok' : 'error',
            'detail' => preg_match('/^\d{16}$/', $nikPas)
                ? ($patientIhs ? "Valid 16 digit (IHS: {$patientIhs})" : 'Valid 16 digit (IHS akan dicek saat kirim)')
                : "NIK pasien tidak valid ('" . ($nikPas ?: 'Kosong') . "')",
        ];
        $checks[] = [
            'key'    => 'nik_dokter',
            'label'  => 'NIK Dokter (DPJP)',
            'status' => preg_match('/^\d{16}$/', $nikDok) ? 'ok' : 'error',
            'detail' => preg_match('/^\d{16}$/', $nikDok)
                ? ($dokterIhs ? "Valid 16 digit (IHS: {$dokterIhs})" : 'Valid 16 digit (IHS akan dicek saat kirim)')
                : "NIK dokter belum 16 digit ('" . ($nikDok ?: 'Kosong') . "')",
        ];
        $checks[] = [
            'key'    => 'lokasi',
            'label'  => 'Mapping Lokasi Poli/Kamar',
            'status' => $locId !== '' ? 'ok' : 'error',
            'detail' => $locId !== ''
                ? "Ter-mapping ({$locId})"
                : "Poli '{$visit['nm_poli']}' belum memiliki ID Lokasi SATUSEHAT",
        ];
        $isPaid = ($visit['status_bayar'] === 'Sudah Bayar');
        $checks[] = [
            'key'    => 'status_bayar',
            'label'  => 'Status Bayar',
            'status' => $isPaid ? 'ok' : 'warn',
            'detail' => $isPaid
                ? 'Sudah Bayar (memenuhi syarat Encounter reguler)'
                : 'Belum Bayar (Encounter reguler menunggu status Sudah Bayar)',
        ];
        $checks[] = [
            'key'    => 'diagnosa',
            'label'  => 'Diagnosa (ICD-10)',
            'status' => count($diagnoses) > 0 ? 'ok' : 'warn',
            'detail' => count($diagnoses) > 0
                ? count($diagnoses) . ' diagnosa tercatat (' . $diagnoses[0]['kd_penyakit'] . ')'
                : 'Belum ada diagnosa ICD-10 (Condition & ClinicalImpression belum bisa dikirim)',
        ];

        // Pemeriksaan TTV / SOAP
        $examIssueCount = 0;
        foreach ($examinations as $ex) {
            if (!empty($ex['issues'])) {
                $examIssueCount++;
            }
        }
        if (count($examinations) === 0) {
            $checks[] = [
                'key'    => 'ttv_soap',
                'label'  => 'TTV & SOAP',
                'status' => 'warn',
                'detail' => 'Belum ada input pemeriksaan TTV / SOAP pada kunjungan ini',
            ];
        } elseif ($examIssueCount > 0) {
            $checks[] = [
                'key'    => 'ttv_soap',
                'label'  => 'TTV & SOAP',
                'status' => 'warn',
                'detail' => "{$examIssueCount} dari " . count($examinations) . " pemeriksaan memiliki catatan format TTV / NIK petugas",
            ];
        } else {
            $checks[] = [
                'key'    => 'ttv_soap',
                'label'  => 'TTV & SOAP',
                'status' => 'ok',
                'detail' => count($examinations) . ' pemeriksaan tercatat & format valid',
            ];
        }

        // Opsional: Farmasi (hanya dinilai jika pasien punya resep)
        if (count($pharmacyItems) === 0) {
            $checks[] = [
                'key'    => 'farmasi',
                'label'  => 'Resep Obat (KFA)',
                'status' => 'na',
                'detail' => 'Tidak ada resep obat (opsional)',
            ];
        } else {
            $unmappedDrug = count(array_filter($pharmacyItems, fn($i) => !$i['mapping_ok']));
            $checks[] = [
                'key'    => 'farmasi',
                'label'  => 'Resep Obat (KFA)',
                'status' => $unmappedDrug === 0 ? 'ok' : 'warn',
                'detail' => $unmappedDrug === 0
                    ? count($pharmacyItems) . ' item obat sudah ter-mapping KFA & Medication'
                    : "{$unmappedDrug} dari " . count($pharmacyItems) . " item obat belum lengkap mapping KFA / Medication ID",
            ];
        }

        // Opsional: Laboratorium (hanya dinilai jika pasien punya permintaan lab)
        if (count($labItems) === 0) {
            $checks[] = [
                'key'    => 'lab',
                'label'  => 'Laboratorium (LOINC)',
                'status' => 'na',
                'detail' => 'Tidak ada pemeriksaan lab (opsional)',
            ];
        } else {
            $unmappedLab = count(array_filter($labItems, fn($i) => !$i['mapping_ok']));
            $checks[] = [
                'key'    => 'lab',
                'label'  => 'Laboratorium (LOINC)',
                'status' => $unmappedLab === 0 ? 'ok' : 'warn',
                'detail' => $unmappedLab === 0
                    ? count($labItems) . ' parameter lab sudah ter-mapping LOINC'
                    : "{$unmappedLab} dari " . count($labItems) . " parameter lab belum ter-mapping LOINC",
            ];
        }

        // Opsional: Radiologi (hanya dinilai jika pasien punya permintaan radiologi)
        if (count($radItems) === 0) {
            $checks[] = [
                'key'    => 'radiologi',
                'label'  => 'Radiologi (LOINC)',
                'status' => 'na',
                'detail' => 'Tidak ada pemeriksaan radiologi (opsional)',
            ];
        } else {
            $unmappedRad = count(array_filter($radItems, fn($i) => !$i['mapping_ok']));
            $checks[] = [
                'key'    => 'radiologi',
                'label'  => 'Radiologi (LOINC)',
                'status' => $unmappedRad === 0 ? 'ok' : 'warn',
                'detail' => $unmappedRad === 0
                    ? count($radItems) . ' pemeriksaan radiologi sudah ter-mapping LOINC'
                    : "{$unmappedRad} dari " . count($radItems) . " pemeriksaan radiologi belum ter-mapping LOINC",
            ];
        }

        $errCount = count(array_filter($checks, fn($c) => $c['status'] === 'error'));
        $warnCount = count(array_filter($checks, fn($c) => $c['status'] === 'warn'));
        $overall = $errCount > 0 ? 'blocked' : ($warnCount > 0 ? 'ready_with_notes' : 'ready');

        return [
            'readiness'    => [
                'overall'     => $overall,
                'error_count' => $errCount,
                'warn_count'  => $warnCount,
                'checks'      => $checks,
            ],
            'examinations' => $examinations,
            'diagnoses'    => $diagnoses,
            'procedures'   => $procedures,
            'gizi'         => $gizi,
            'pharmacy'     => $pharmacyItems,
            'lab'          => $labItems,
            'radiologi'    => $radItems,
        ];
    }

    private function batchResourceCounts(array $noRawats): array
    {
        $map = [];
        foreach ($noRawats as $nr) {
            $map[$nr] = [
                'ttv_src' => 0, 'ttv_sent' => 0,
                'cond_src' => 0, 'cond_sent' => 0,
                'proc_src' => 0, 'proc_sent' => 0,
                'clin_src' => 0, 'clin_sent' => 0,
                'farm_src' => 0, 'farm_sent' => 0,
                'rad_src' => 0, 'rad_sent' => 0,
                'lab_src' => 0, 'lab_sent' => 0,
            ];
        }
        $ph = implode(',', array_fill(0, count($noRawats), '?'));
        $t = str_repeat('s', count($noRawats));

        $addCounts = function (string $sql, string $field) use (&$map, $t, $noRawats) {
            foreach ($this->queryAll($sql, $t, $noRawats) as $r) {
                $nr = $r['no_rawat'] ?? '';
                if (isset($map[$nr])) {
                    $map[$nr][$field] += (int)($r['c'] ?? 0);
                }
            }
        };

        // TTV source (jumlah pemeriksaan ralan/ranap) & sent (gabungan 10 tabel TTV)
        $addCounts("SELECT no_rawat, COUNT(*) c FROM pemeriksaan_ralan WHERE no_rawat IN ({$ph}) GROUP BY no_rawat", 'ttv_src');
        $addCounts("SELECT no_rawat, COUNT(*) c FROM pemeriksaan_ranap WHERE no_rawat IN ({$ph}) GROUP BY no_rawat", 'ttv_src');
        foreach ([
            'satu_sehat_observationttvsuhu', 'satu_sehat_observationttvnadi', 'satu_sehat_observationttvrespirasi',
            'satu_sehat_observationttvtensi', 'satu_sehat_observationttvspo2', 'satu_sehat_observationttvgcs',
            'satu_sehat_observationttvkesadaran', 'satu_sehat_observationttvtb', 'satu_sehat_observationttvbb',
            'satu_sehat_observationttvlp',
        ] as $tbl) {
            $addCounts("SELECT no_rawat, COUNT(*) c FROM {$tbl} WHERE no_rawat IN ({$ph}) GROUP BY no_rawat", 'ttv_sent');
        }

        // Diagnosa & Prosedur
        $addCounts("SELECT no_rawat, COUNT(*) c FROM diagnosa_pasien WHERE no_rawat IN ({$ph}) GROUP BY no_rawat", 'cond_src');
        $addCounts("SELECT no_rawat, COUNT(*) c FROM satu_sehat_condition WHERE no_rawat IN ({$ph}) GROUP BY no_rawat", 'cond_sent');
        $addCounts("SELECT no_rawat, COUNT(*) c FROM prosedur_pasien WHERE no_rawat IN ({$ph}) GROUP BY no_rawat", 'proc_src');
        $addCounts("SELECT no_rawat, COUNT(*) c FROM satu_sehat_procedure WHERE no_rawat IN ({$ph}) GROUP BY no_rawat", 'proc_sent');

        // Clinical (ClinicalImpression, CarePlan, Alergi, Diet)
        $addCounts("SELECT no_rawat, COUNT(*) c FROM pemeriksaan_ralan WHERE no_rawat IN ({$ph}) AND (penilaian<>'' OR rtl<>'') GROUP BY no_rawat", 'clin_src');
        $addCounts("SELECT no_rawat, COUNT(*) c FROM pemeriksaan_ranap WHERE no_rawat IN ({$ph}) AND (penilaian<>'' OR rtl<>'') GROUP BY no_rawat", 'clin_src');
        $addCounts("SELECT no_rawat, COUNT(*) c FROM satu_sehat_clinicalimpression WHERE no_rawat IN ({$ph}) GROUP BY no_rawat", 'clin_sent');
        $addCounts("SELECT no_rawat, COUNT(*) c FROM satu_sehat_careplan WHERE no_rawat IN ({$ph}) GROUP BY no_rawat", 'clin_sent');
        $addCounts("SELECT no_rawat, COUNT(*) c FROM satu_sehat_allergy_intolerance WHERE no_rawat IN ({$ph}) GROUP BY no_rawat", 'clin_sent');
        $addCounts("SELECT no_rawat, COUNT(*) c FROM satu_sehat_diet WHERE no_rawat IN ({$ph}) GROUP BY no_rawat", 'clin_sent');
        $addCounts("SELECT no_rawat, COUNT(*) c FROM satu_sehat_nutritionorder WHERE no_rawat IN ({$ph}) GROUP BY no_rawat", 'clin_sent');

        // Farmasi
        $addCounts("SELECT no_rawat, COUNT(*) c FROM resep_obat WHERE no_rawat IN ({$ph}) GROUP BY no_rawat", 'farm_src');
        $addCounts("SELECT ro.no_rawat, COUNT(*) c FROM satu_sehat_medicationrequest mr INNER JOIN resep_obat ro ON ro.no_resep=mr.no_resep WHERE ro.no_rawat IN ({$ph}) GROUP BY ro.no_rawat", 'farm_sent');
        $addCounts("SELECT ro.no_rawat, COUNT(*) c FROM satu_sehat_medicationrequest_racikan mr INNER JOIN resep_obat ro ON ro.no_resep=mr.no_resep WHERE ro.no_rawat IN ({$ph}) GROUP BY ro.no_rawat", 'farm_sent');
        $addCounts("SELECT no_rawat, COUNT(*) c FROM satu_sehat_medicationdispense WHERE no_rawat IN ({$ph}) GROUP BY no_rawat", 'farm_sent');
        $addCounts("SELECT ro.no_rawat, COUNT(*) c FROM satu_sehat_medicationstatement ms INNER JOIN resep_obat ro ON ro.no_resep=ms.no_resep WHERE ro.no_rawat IN ({$ph}) GROUP BY ro.no_rawat", 'farm_sent');
        $addCounts("SELECT ro.no_rawat, COUNT(*) c FROM satu_sehat_questionresponse_telaah_farmasi qr INNER JOIN resep_obat ro ON ro.no_resep=qr.no_resep WHERE ro.no_rawat IN ({$ph}) GROUP BY ro.no_rawat", 'farm_sent');

        // Radiologi
        $addCounts("SELECT no_rawat, COUNT(*) c FROM permintaan_radiologi WHERE no_rawat IN ({$ph}) GROUP BY no_rawat", 'rad_src');
        $addCounts("SELECT pr.no_rawat, COUNT(*) c FROM satu_sehat_servicerequest_radiologi sr INNER JOIN permintaan_radiologi pr ON pr.noorder=sr.noorder WHERE pr.no_rawat IN ({$ph}) GROUP BY pr.no_rawat", 'rad_sent');
        $addCounts("SELECT pr.no_rawat, COUNT(*) c FROM satu_sehat_diagnosticreport_radiologi dr INNER JOIN permintaan_radiologi pr ON pr.noorder=dr.noorder WHERE pr.no_rawat IN ({$ph}) GROUP BY pr.no_rawat", 'rad_sent');

        // Lab PK & MB
        $addCounts("SELECT no_rawat, COUNT(*) c FROM permintaan_lab WHERE no_rawat IN ({$ph}) GROUP BY no_rawat", 'lab_src');
        $addCounts("SELECT no_rawat, COUNT(*) c FROM permintaan_labmb WHERE no_rawat IN ({$ph}) GROUP BY no_rawat", 'lab_src');
        $addCounts("SELECT pl.no_rawat, COUNT(*) c FROM satu_sehat_servicerequest_lab sr INNER JOIN permintaan_lab pl ON pl.noorder=sr.noorder WHERE pl.no_rawat IN ({$ph}) GROUP BY pl.no_rawat", 'lab_sent');
        $addCounts("SELECT pl.no_rawat, COUNT(*) c FROM satu_sehat_observation_lab ob INNER JOIN permintaan_lab pl ON pl.noorder=ob.noorder WHERE pl.no_rawat IN ({$ph}) GROUP BY pl.no_rawat", 'lab_sent');
        $addCounts("SELECT pl.no_rawat, COUNT(*) c FROM satu_sehat_servicerequest_lab_mb sr INNER JOIN permintaan_labmb pl ON pl.noorder=sr.noorder WHERE pl.no_rawat IN ({$ph}) GROUP BY pl.no_rawat", 'lab_sent');

        return $map;
    }

    private function queryAll(string $sql, string $types = '', array $params = []): array
    {
        $stmt = $this->db->prepare($sql);
        if (!$stmt) {
            return [];
        }
        if ($types !== '' && !empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        if (!$stmt->execute()) {
            $stmt->close();
            return [];
        }
        $res = $stmt->get_result();
        $rows = [];
        while ($r = $res->fetch_assoc()) {
            $rows[] = $r;
        }
        $stmt->close();
        return $rows;
    }

    private function queryOne(string $sql, string $types = '', array $params = []): ?array
    {
        // Untuk query dengan beberapa ? yang semuanya sama (misal TTV TB/BB/LP)
        $qMarks = substr_count($sql, '?');
        if ($qMarks > count($params) && count($params) === 1) {
            $params = array_fill(0, $qMarks, $params[0]);
            $types = str_repeat($types[0], $qMarks);
        }
        $rows = $this->queryAll($sql, $types, $params);
        return $rows[0] ?? null;
    }
}
