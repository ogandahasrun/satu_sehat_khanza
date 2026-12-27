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

    public function listPatients(array $q): array
    {
        $today = date('Y-m-d');
        $tgl1 = !empty($q['tgl1']) ? trim((string)$q['tgl1']) : $today;
        $tgl2 = !empty($q['tgl2']) ? trim((string)$q['tgl2']) : $today;
        $kdPj = trim((string)($q['kd_pj'] ?? ''));
        $statusLanjut = trim((string)($q['status_lanjut'] ?? ''));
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
                    'with_error'        => count($failedNoRawats),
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
                    IFNULL(satu_sehat_encounter.id_encounter, '') AS id_encounter
             FROM reg_periksa
             INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
             INNER JOIN poliklinik ON reg_periksa.kd_poli = poliklinik.kd_poli
             INNER JOIN penjab ON reg_periksa.kd_pj = penjab.kd_pj
             LEFT JOIN pegawai ON pegawai.nik = reg_periksa.kd_dokter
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

        return [
            'visit'        => $visit,
            'ihs_patient'  => $patientIhs,
            'ihs_dokter'   => $dokterIhs,
            'resources'    => $resources,
            'logs'         => $this->store->getPatientLogs($noRawat, 80),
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
