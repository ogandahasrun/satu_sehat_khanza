<?php
session_start();
require_once 'koneksi.php';

$query_instansi = "SELECT nama_instansi FROM setting LIMIT 1";
$result_instansi = mysqli_query($koneksi, $query_instansi);
$nama_instansi = "RSUD PRINGSEWU";
if ($result_instansi && ($row_instansi = mysqli_fetch_assoc($result_instansi))) {
    $nama_instansi = $row_instansi['nama_instansi'];
}

/**
 * Deteksi otomatis kode SNOMED-CT oralDiet.type dari teks intervensi/instruksi gizi SIMRS
 */
function detectSnomedDiet(string $text): array {
    $t = mb_strtolower($text);
    if (preg_match('/\b(cair|ngt|nephrisol|enteral|sonde)\b/i', $t)) {
        return ['code' => '437401000124100', 'display' => 'Liquid diet'];
    }
    if (preg_match('/\b(rprg|rendah protein|rp\b|ginjal|ckd)\b/i', $t)) {
        return ['code' => '437051000124101', 'display' => 'Low protein diet'];
    }
    if (preg_match('/\b(dm|dmdjrg|diabetes|diabetik|rendah gula)\b/i', $t)) {
        return ['code' => '160670007', 'display' => 'Diabetic diet'];
    }
    if (preg_match('/\b(djrg|rg\b|rendah garam|hipertensi|stroke|jantung)\b/i', $t)) {
        return ['code' => '438131005', 'display' => 'Low sodium diet'];
    }
    if (preg_match('/\b(lunak|bubur|bbrg|bb\b|dl\b|etpt)\b/i', $t)) {
        return ['code' => '437421000124105', 'display' => 'Soft diet'];
    }
    return ['code' => '435801000124108', 'display' => 'General healthful diet'];
}

// Handle AJAX Requests
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');

    // 1. Muat daftar kandidat NutritionOrder dari catatan_adime_gizi & asuhan_gizi
    // Status terkirim disimpan di tabel MySQL satu_sehat_nutritionorder (independen dari satu_sehat_diet)
    if ($_POST['action'] === 'load_no_list') {
        $tgl1 = trim($_POST['tgl1'] ?? date('Y-m-d', strtotime('-30 days')));
        $tgl2 = trim($_POST['tgl2'] ?? date('Y-m-d'));
        $sumber = trim($_POST['sumber'] ?? 'all'); // all | ADIME | AsuhanGizi
        $status_kirim = trim($_POST['status_kirim'] ?? 'all'); // all | belum | terkirim
        $search = trim($_POST['search'] ?? '');

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl1)) $tgl1 = date('Y-m-d', strtotime('-30 days'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl2)) $tgl2 = date('Y-m-d');

        $queries = [];
        if ($sumber === 'all' || $sumber === 'ADIME') {
            $queries['ADIME'] = [
                'sql' => "SELECT 'ADIME' AS sumber, rp.no_rawat, rp.no_rkm_medis, rp.tgl_registrasi, rp.jam_reg,
                                 rp.kd_poli, rp.status_lanjut, rp.status_bayar,
                                 pas.nm_pasien, IFNULL(pas.no_ktp, '') AS no_ktp,
                                 IFNULL(pol.nm_poli, rp.kd_poli) AS nm_poli,
                                 ca.tanggal AS tgl_simpan,
                                 ca.instruksi AS isi_diet,
                                 IFNULL(ca.intervensi, '') AS intervensi_extra,
                                 IFNULL(ca.diagnosis, '') AS diagnosis_gizi,
                                 IFNULL(peg_nip.nama, '') AS nm_petugas, IFNULL(peg_nip.no_ktp, '') AS ktp_petugas,
                                 IFNULL(peg_dok.nama, '') AS nm_dokter, IFNULL(peg_dok.no_ktp, '') AS ktp_dokter,
                                 IFNULL(se.id_encounter, '') AS id_encounter,
                                 IFNULL(sd.id_diet, '') AS id_composition,
                                 IFNULL(sno.id_nutritionorder, '') AS id_nutritionorder
                          FROM catatan_adime_gizi ca
                          INNER JOIN reg_periksa rp ON rp.no_rawat = ca.no_rawat
                          INNER JOIN pasien pas ON pas.no_rkm_medis = rp.no_rkm_medis
                          LEFT JOIN poliklinik pol ON pol.kd_poli = rp.kd_poli
                          LEFT JOIN pegawai peg_nip ON peg_nip.nik = ca.nip
                          LEFT JOIN pegawai peg_dok ON peg_dok.nik = rp.kd_dokter
                          LEFT JOIN satu_sehat_encounter se ON se.no_rawat = rp.no_rawat
                          LEFT JOIN satu_sehat_diet sd ON sd.no_rawat = ca.no_rawat AND sd.tanggal = ca.tanggal
                          LEFT JOIN satu_sehat_nutritionorder sno ON sno.no_rawat = ca.no_rawat AND sno.tanggal = ca.tanggal
                          WHERE DATE(ca.tanggal) BETWEEN ? AND ?
                            AND ca.instruksi IS NOT NULL AND TRIM(ca.instruksi) <> ''",
                'search_col' => 'ca.instruksi',
            ];
        }
        if ($sumber === 'all' || $sumber === 'AsuhanGizi') {
            $queries['AsuhanGizi'] = [
                'sql' => "SELECT 'AsuhanGizi' AS sumber, rp.no_rawat, rp.no_rkm_medis, rp.tgl_registrasi, rp.jam_reg,
                                 rp.kd_poli, rp.status_lanjut, rp.status_bayar,
                                 pas.nm_pasien, IFNULL(pas.no_ktp, '') AS no_ktp,
                                 IFNULL(pol.nm_poli, rp.kd_poli) AS nm_poli,
                                 CONCAT(ag.tanggal, ' 00:00:00') AS tgl_simpan,
                                 ag.intervensi_gizi AS isi_diet,
                                 IFNULL(ag.monitoring_evaluasi, '') AS intervensi_extra,
                                 IFNULL(ag.diagnosis, '') AS diagnosis_gizi,
                                 IFNULL(peg_nip.nama, '') AS nm_petugas, IFNULL(peg_nip.no_ktp, '') AS ktp_petugas,
                                 IFNULL(peg_dok.nama, '') AS nm_dokter, IFNULL(peg_dok.no_ktp, '') AS ktp_dokter,
                                 IFNULL(se.id_encounter, '') AS id_encounter,
                                 IFNULL(sd.id_diet, '') AS id_composition,
                                 IFNULL(sno.id_nutritionorder, '') AS id_nutritionorder
                          FROM asuhan_gizi ag
                          INNER JOIN reg_periksa rp ON rp.no_rawat = ag.no_rawat
                          INNER JOIN pasien pas ON pas.no_rkm_medis = rp.no_rkm_medis
                          LEFT JOIN poliklinik pol ON pol.kd_poli = rp.kd_poli
                          LEFT JOIN pegawai peg_nip ON peg_nip.nik = ag.nip
                          LEFT JOIN pegawai peg_dok ON peg_dok.nik = rp.kd_dokter
                          LEFT JOIN satu_sehat_encounter se ON se.no_rawat = rp.no_rawat
                          LEFT JOIN satu_sehat_diet sd ON sd.no_rawat = ag.no_rawat AND sd.tanggal = CONCAT(ag.tanggal, ' 00:00:00')
                          LEFT JOIN satu_sehat_nutritionorder sno ON sno.no_rawat = ag.no_rawat AND sno.tanggal = CONCAT(ag.tanggal, ' 00:00:00')
                          WHERE ag.tanggal BETWEEN ? AND ?
                            AND ag.intervensi_gizi IS NOT NULL AND TRIM(ag.intervensi_gizi) <> ''",
                'search_col' => 'ag.intervensi_gizi',
            ];
        }

        $rawRows = [];
        foreach ($queries as $qCfg) {
            $sql = $qCfg['sql'];
            $types = 'ss';
            $params = [$tgl1, $tgl2];
            if ($status_kirim === 'terkirim') {
                $sql .= " AND sno.id_nutritionorder IS NOT NULL AND sno.id_nutritionorder <> ''";
            } elseif ($status_kirim === 'belum') {
                $sql .= " AND (sno.id_nutritionorder IS NULL OR sno.id_nutritionorder = '')";
            }
            if ($search !== '') {
                $like = '%' . $search . '%';
                $sql .= " AND (rp.no_rawat LIKE ? OR rp.no_rkm_medis LIKE ? OR pas.nm_pasien LIKE ? OR {$qCfg['search_col']} LIKE ?)";
                $types .= 'ssss';
                array_push($params, $like, $like, $like, $like);
            }
            $sql .= " ORDER BY tgl_simpan DESC LIMIT 300";

            $stmt = $koneksi->prepare($sql);
            if (!$stmt) continue;
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($r = $res->fetch_assoc()) {
                $rawRows[] = $r;
            }
            $stmt->close();
        }

        $rows = [];
        $summary = ['total' => 0, 'adime' => 0, 'asuhan' => 0, 'siap_kirim' => 0, 'terkirim' => 0, 'kurang_syarat' => 0];

        foreach ($rawRows as $r) {
            $idNo = trim((string)$r['id_nutritionorder']);
            $isSent = ($idNo !== '');

            $hasEnc = trim((string)$r['id_encounter']) !== '';
            $nikPasien = trim((string)$r['no_ktp']);
            $hasNikPasien = (bool)preg_match('/^\d{16}$/', $nikPasien);

            $ktpNip = trim((string)$r['ktp_petugas']);
            $ktpDok = trim((string)$r['ktp_dokter']);
            if (preg_match('/^\d{16}$/', $ktpNip)) {
                $ktpOrd = $ktpNip; $nmOrd = (string)$r['nm_petugas']; $ordSrc = 'Ahli Gizi'; $hasOrd = true;
            } elseif (preg_match('/^\d{16}$/', $ktpDok)) {
                $ktpOrd = $ktpDok; $nmOrd = (string)$r['nm_dokter']; $ordSrc = 'DPJP (fallback)'; $hasOrd = true;
            } else {
                $ktpOrd = ''; $nmOrd = (string)($r['nm_petugas'] ?: $r['nm_dokter']); $ordSrc = ''; $hasOrd = false;
            }

            $missing = [];
            if (!$hasEnc) $missing[] = 'Belum Encounter';
            if (!$hasNikPasien) $missing[] = 'NIK Pasien != 16 digit';
            if (!$hasOrd) $missing[] = 'NIK Ahli Gizi/DPJP != 16 digit';

            $ready = (!$isSent && $hasEnc && $hasNikPasien && $hasOrd);
            $snomed = detectSnomedDiet((string)$r['isi_diet'] . ' ' . (string)$r['intervensi_extra']);

            $summary['total']++;
            if ($r['sumber'] === 'ADIME') $summary['adime']++; else $summary['asuhan']++;
            if ($isSent) $summary['terkirim']++;
            elseif ($ready) $summary['siap_kirim']++;
            else $summary['kurang_syarat']++;

            $rows[] = [
                'sumber'             => $r['sumber'],
                'no_rawat'           => $r['no_rawat'],
                'no_rkm_medis'       => $r['no_rkm_medis'],
                'tgl_registrasi'     => $r['tgl_registrasi'],
                'tgl_simpan'         => $r['tgl_simpan'],
                'kd_poli'            => $r['kd_poli'],
                'nm_poli'            => $r['nm_poli'],
                'status_lanjut'      => $r['status_lanjut'],
                'nm_pasien'          => $r['nm_pasien'],
                'no_ktp'             => $nikPasien,
                'isi_diet'           => trim((string)$r['isi_diet']),
                'diagnosis_gizi'     => trim((string)$r['diagnosis_gizi']),
                'snomed_code'        => $snomed['code'],
                'snomed_display'     => $snomed['display'],
                'nm_orderer'         => $nmOrd,
                'ktp_orderer'        => $ktpOrd,
                'orderer_source'     => $ordSrc,
                'id_encounter'       => trim((string)$r['id_encounter']),
                'id_composition'     => trim((string)$r['id_composition']),
                'id_nutrition_order' => $idNo,
                'is_sent'            => $isSent,
                'has_encounter'      => $hasEnc,
                'has_nik_pasien'     => $hasNikPasien,
                'has_orderer'        => $hasOrd,
                'ready'              => $ready,
                'missing_reasons'    => $missing,
            ];
        }

        usort($rows, fn($a, $b) => strcmp($b['tgl_simpan'], $a['tgl_simpan']));
        if (count($rows) > 300) $rows = array_slice($rows, 0, 300);

        echo json_encode(['success' => true, 'summary' => $summary, 'rows' => $rows], JSON_UNESCAPED_UNICODE);
        exit();
    }

    // 2. Kirim 1 NutritionOrder langsung dari SIMRS
    if ($_POST['action'] === 'kirim_no_otomatis') {
        $no_rawat = trim($_POST['no_rawat'] ?? '');
        $tgl_simpan = trim($_POST['tgl_simpan'] ?? '');
        $sumber = trim($_POST['sumber'] ?? 'ADIME');
        if (!in_array($sumber, ['ADIME', 'AsuhanGizi'], true)) $sumber = 'ADIME';

        if ($no_rawat === '' || $tgl_simpan === '') {
            echo json_encode(['success' => false, 'message' => 'Parameter kunci data gizi tidak lengkap.']);
            exit();
        }

        if ($sumber === 'AsuhanGizi') {
            $tglDate = substr($tgl_simpan, 0, 10);
            $sql = "SELECT rp.no_rawat, pas.nm_pasien, IFNULL(pas.no_ktp, '') AS no_ktp,
                           ag.intervensi_gizi AS isi_diet, IFNULL(ag.diagnosis, '') AS diagnosis_gizi,
                           CONCAT(ag.tanggal, ' 00:00:00') AS tgl_simpan,
                           IFNULL(peg_nip.nama, '') AS nm_petugas, IFNULL(peg_nip.no_ktp, '') AS ktp_petugas,
                           IFNULL(peg_dok.nama, '') AS nm_dokter, IFNULL(peg_dok.no_ktp, '') AS ktp_dokter,
                           IFNULL(se.id_encounter, '') AS id_encounter
                    FROM asuhan_gizi ag
                    INNER JOIN reg_periksa rp ON rp.no_rawat = ag.no_rawat
                    INNER JOIN pasien pas ON pas.no_rkm_medis = rp.no_rkm_medis
                    LEFT JOIN pegawai peg_nip ON peg_nip.nik = ag.nip
                    LEFT JOIN pegawai peg_dok ON peg_dok.nik = rp.kd_dokter
                    LEFT JOIN satu_sehat_encounter se ON se.no_rawat = rp.no_rawat
                    WHERE ag.no_rawat = ? AND ag.tanggal = ?
                    LIMIT 1";
            $stmt = $koneksi->prepare($sql);
            $stmt->bind_param("ss", $no_rawat, $tglDate);
        } else {
            $sql = "SELECT rp.no_rawat, pas.nm_pasien, IFNULL(pas.no_ktp, '') AS no_ktp,
                           ca.instruksi AS isi_diet, IFNULL(ca.intervensi, '') AS diagnosis_gizi,
                           ca.tanggal AS tgl_simpan,
                           IFNULL(peg_nip.nama, '') AS nm_petugas, IFNULL(peg_nip.no_ktp, '') AS ktp_petugas,
                           IFNULL(peg_dok.nama, '') AS nm_dokter, IFNULL(peg_dok.no_ktp, '') AS ktp_dokter,
                           IFNULL(se.id_encounter, '') AS id_encounter
                    FROM catatan_adime_gizi ca
                    INNER JOIN reg_periksa rp ON rp.no_rawat = ca.no_rawat
                    INNER JOIN pasien pas ON pas.no_rkm_medis = rp.no_rkm_medis
                    LEFT JOIN pegawai peg_nip ON peg_nip.nik = ca.nip
                    LEFT JOIN pegawai peg_dok ON peg_dok.nik = rp.kd_dokter
                    LEFT JOIN satu_sehat_encounter se ON se.no_rawat = rp.no_rawat
                    WHERE ca.no_rawat = ? AND ca.tanggal = ?
                    LIMIT 1";
            $stmt = $koneksi->prepare($sql);
            $stmt->bind_param("ss", $no_rawat, $tgl_simpan);
        }
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) {
            echo json_encode(['success' => false, 'message' => 'Data gizi tidak ditemukan di SIMRS.']);
            exit();
        }
        if (trim((string)$row['id_encounter']) === '') {
            echo json_encode(['success' => false, 'message' => 'Encounter belum terkirim untuk No. Rawat ' . $no_rawat]);
            exit();
        }
        $nikPasien = trim((string)$row['no_ktp']);
        if (!preg_match('/^\d{16}$/', $nikPasien)) {
            echo json_encode(['success' => false, 'message' => 'NIK Pasien tidak valid (harus 16 digit).']);
            exit();
        }
        $ktpNip = trim((string)$row['ktp_petugas']);
        $ktpDok = trim((string)$row['ktp_dokter']);
        if (preg_match('/^\d{16}$/', $ktpNip)) {
            $ktpOrd = $ktpNip; $nmOrd = (string)$row['nm_petugas'];
        } elseif (preg_match('/^\d{16}$/', $ktpDok)) {
            $ktpOrd = $ktpDok; $nmOrd = (string)$row['nm_dokter'];
        } else {
            echo json_encode(['success' => false, 'message' => 'NIK Ahli Gizi maupun DPJP belum 16 digit.']);
            exit();
        }

        $token_res = getSatuSehatToken();
        if (!$token_res['success']) {
            echo json_encode(['success' => false, 'step' => 'token', 'message' => $token_res['message'], 'response' => $token_res['response'] ?? null]);
            exit();
        }
        $token = $token_res['token'];

        $patRes = searchPatientByNIK($token, $nikPasien);
        if (!$patRes['success'] || empty($patRes['id'])) {
            echo json_encode(['success' => false, 'step' => 'lookup_patient', 'message' => $patRes['message'] ?? 'IHS Pasien tidak ditemukan.']);
            exit();
        }
        $pracRes = searchPractitionerByNIK($token, $ktpOrd);
        if (!$pracRes['success'] || empty($pracRes['id'])) {
            echo json_encode(['success' => false, 'step' => 'lookup_practitioner', 'message' => $pracRes['message'] ?? 'IHS Ahli Gizi/DPJP tidak ditemukan.']);
            exit();
        }

        $isoTgl = str_replace(' ', 'T', trim((string)$row['tgl_simpan'])) . '+07:00';
        $instruction = trim(preg_replace('/\s+/', ' ', (string)$row['isi_diet']));
        $snomed = detectSnomedDiet((string)$row['isi_diet'] . ' ' . (string)$row['diagnosis_gizi']);

        $payload = [
            'resourceType' => 'NutritionOrder',
            'status'       => 'active',
            'intent'       => 'order',
            'patient'      => [
                'reference' => 'Patient/' . $patRes['id'],
                'display'   => $patRes['name'] ?: $row['nm_pasien'],
            ],
            'encounter'    => ['reference' => 'Encounter/' . $row['id_encounter']],
            'dateTime'     => $isoTgl,
            'orderer'      => [
                'reference' => 'Practitioner/' . $pracRes['id'],
                'display'   => $pracRes['name'] ?: $nmOrd,
            ],
            'oralDiet'     => [
                'type' => [[
                    'coding' => [[
                        'system'  => 'http://snomed.info/sct',
                        'code'    => $snomed['code'],
                        'display' => $snomed['display'],
                    ]],
                ]],
                'instruction' => $instruction,
            ],
        ];

        $send_res = sendNutritionOrder($token, $payload);
        $db_saved = false;
        $db_error = '';
        $id_no = $send_res['response']['id'] ?? '';

        if ($send_res['success'] && $id_no !== '') {
            $save_stmt = $koneksi->prepare(
                "INSERT INTO satu_sehat_nutritionorder (no_rawat, tanggal, id_nutritionorder)
                 VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE id_nutritionorder = VALUES(id_nutritionorder)"
            );
            if ($save_stmt) {
                $save_stmt->bind_param("sss", $row['no_rawat'], $row['tgl_simpan'], $id_no);
                if ($save_stmt->execute()) $db_saved = true;
                else $db_error = $save_stmt->error;
                $save_stmt->close();
            } else {
                $db_error = $koneksi->error;
            }
        }

        echo json_encode([
            'success'            => $send_res['success'],
            'step'               => 'send',
            'http_code'          => $send_res['http_code'] ?? null,
            'id_nutrition_order' => $id_no,
            'message'            => $send_res['message'],
            'response'           => $send_res['response'] ?? null,
            'payload_sent'       => $payload,
            'db_saved'           => $db_saved,
            'db_error'           => $db_error,
        ], JSON_UNESCAPED_UNICODE);
        exit();
    }

    // 3. Kirim manual dari Form / JSON Editor
    if ($_POST['action'] === 'kirim_manual') {
        $payload_raw = $_POST['payload'] ?? '';
        $no_rawat = trim($_POST['no_rawat'] ?? '');
        $tgl_simpan = trim($_POST['tgl_simpan'] ?? '');
        $sumber = trim($_POST['sumber'] ?? 'Manual');

        $payload_decoded = json_decode($payload_raw, true);
        if ($payload_decoded === null) {
            echo json_encode(['success' => false, 'message' => 'Payload JSON tidak valid: ' . json_last_error_msg()]);
            exit();
        }
        $token_res = getSatuSehatToken();
        if (!$token_res['success']) {
            echo json_encode(['success' => false, 'step' => 'token', 'message' => $token_res['message'], 'response' => $token_res['response'] ?? null]);
            exit();
        }

        $send_res = sendNutritionOrder($token_res['token'], $payload_decoded);
        $db_saved = false;
        $db_error = '';
        $id_no = $send_res['response']['id'] ?? '';

        if ($send_res['success'] && $id_no !== '' && $no_rawat !== '') {
            if ($tgl_simpan === '') {
                $tgl_simpan = date('Y-m-d H:i:s');
                if (!empty($payload_decoded['dateTime'])) {
                    try { $tgl_simpan = (new DateTime($payload_decoded['dateTime']))->format('Y-m-d H:i:s'); } catch (Exception $e) {}
                }
            }
            $save_stmt = $koneksi->prepare(
                "INSERT INTO satu_sehat_nutritionorder (no_rawat, tanggal, id_nutritionorder)
                 VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE id_nutritionorder = VALUES(id_nutritionorder)"
            );
            if ($save_stmt) {
                $save_stmt->bind_param("sss", $no_rawat, $tgl_simpan, $id_no);
                if ($save_stmt->execute()) $db_saved = true;
                else $db_error = $save_stmt->error;
                $save_stmt->close();
            } else {
                $db_error = $koneksi->error;
            }
        }

        echo json_encode([
            'success'            => $send_res['success'],
            'step'               => 'send',
            'http_code'          => $send_res['http_code'] ?? null,
            'id_nutrition_order' => $id_no,
            'message'            => $send_res['message'],
            'response'           => $send_res['response'] ?? null,
            'payload_sent'       => $payload_decoded,
            'db_saved'           => $db_saved,
            'db_error'           => $db_error,
        ], JSON_UNESCAPED_UNICODE);
        exit();
    }

    if ($_POST['action'] === 'cari_pasien_nik') {
        $nik = trim($_POST['nik'] ?? '');
        if (!preg_match('/^\d{16}$/', $nik)) { echo json_encode(['success' => false, 'message' => 'NIK harus 16 digit.']); exit(); }
        $t = getSatuSehatToken();
        if (!$t['success']) { echo json_encode(['success' => false, 'message' => $t['message']]); exit(); }
        echo json_encode(searchPatientByNIK($t['token'], $nik), JSON_UNESCAPED_UNICODE);
        exit();
    }

    if ($_POST['action'] === 'cari_nakes_nik') {
        $nik = trim($_POST['nik'] ?? '');
        if (!preg_match('/^\d{16}$/', $nik)) { echo json_encode(['success' => false, 'message' => 'NIK harus 16 digit.']); exit(); }
        $t = getSatuSehatToken();
        if (!$t['success']) { echo json_encode(['success' => false, 'message' => $t['message']]); exit(); }
        echo json_encode(searchPractitionerByNIK($t['token'], $nik), JSON_UNESCAPED_UNICODE);
        exit();
    }

    if ($_POST['action'] === 'clear_token') {
        unset($_SESSION['satu_sehat_token'], $_SESSION['satu_sehat_token_expires'], $_SESSION['ss_ihs_patient'], $_SESSION['ss_ihs_practitioner']);
        echo json_encode(['success' => true, 'message' => 'Cache token & IHS berhasil dibersihkan.']);
        exit();
    }

    echo json_encode(['success' => false, 'message' => 'Aksi tidak dikenal']);
    exit();
}

function getSatuSehatToken() {
    global $URLAUTHSATUSEHAT, $CLIENTID, $CLIENTSECRET;
    if (isset($_SESSION['satu_sehat_token']) && isset($_SESSION['satu_sehat_token_expires']) && $_SESSION['satu_sehat_token_expires'] > time() + 60) {
        return ['success' => true, 'token' => $_SESSION['satu_sehat_token'], 'cached' => true];
    }
    $ch = curl_init($URLAUTHSATUSEHAT . "/accesstoken?grant_type=client_credentials");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query(['client_id' => $CLIENTID, 'client_secret' => $CLIENTSECRET]),
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => false, CURLOPT_TIMEOUT => 30,
    ]);
    $response = curl_exec($ch); $err = curl_error($ch); curl_close($ch);
    if ($response === false) return ['success' => false, 'message' => 'Curl Error: ' . $err];
    $data = json_decode($response, true);
    if (isset($data['access_token'])) {
        $_SESSION['satu_sehat_token'] = $data['access_token'];
        $_SESSION['satu_sehat_token_expires'] = time() + (isset($data['expires_in']) ? intval($data['expires_in']) : 3600);
        return ['success' => true, 'token' => $data['access_token'], 'cached' => false];
    }
    return ['success' => false, 'message' => 'Gagal mendapatkan token: ' . $response, 'response' => $data];
}

function sendNutritionOrder($token, $payload) {
    global $URLFHIRSATUSEHAT;
    $ch = curl_init($URLFHIRSATUSEHAT . "/NutritionOrder");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Content-Type: application/json'],
        CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => false, CURLOPT_TIMEOUT => 30,
    ]);
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($response === false) return ['success' => false, 'http_code' => 0, 'message' => 'Curl Error: ' . $err];
    $data = json_decode($response, true);
    if ($http_code == 201 || $http_code == 200) {
        return ['success' => true, 'http_code' => $http_code, 'message' => 'Resource NutritionOrder berhasil terkirim ke SATUSEHAT.', 'response' => $data];
    }
    $msg = 'Gagal mengirim NutritionOrder. HTTP ' . $http_code;
    if (isset($data['issue'][0]['diagnostics'])) $msg .= ' | Detail: ' . $data['issue'][0]['diagnostics'];
    elseif (isset($data['issue'][0]['details']['text'])) $msg .= ' | Detail: ' . $data['issue'][0]['details']['text'];
    return ['success' => false, 'http_code' => $http_code, 'message' => $msg, 'response' => $data];
}

function searchPatientByNIK($token, $nik) {
    global $URLFHIRSATUSEHAT;
    if (isset($_SESSION['ss_ihs_patient'][$nik])) return $_SESSION['ss_ihs_patient'][$nik];
    $ch = curl_init($URLFHIRSATUSEHAT . "/Patient?identifier=https://fhir.kemkes.go.id/id/nik|" . urlencode($nik));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token], CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => false, CURLOPT_TIMEOUT => 30]);
    $response = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
    if ($response === false) return ['success' => false, 'message' => 'Curl Error: ' . $err];
    $data = json_decode($response, true);
    if ($code == 200 && isset($data['entry'][0]['resource'])) {
        $p = $data['entry'][0]['resource'];
        $name = $p['name'][0]['text'] ?? (isset($p['name'][0]['given']) ? trim(implode(' ', $p['name'][0]['given']) . ' ' . ($p['name'][0]['family'] ?? '')) : '');
        $found = ['success' => true, 'id' => $p['id'] ?? '', 'name' => $name];
        $_SESSION['ss_ihs_patient'][$nik] = $found;
        return $found;
    }
    return ['success' => false, 'message' => 'Pasien NIK ' . $nik . ' tidak ditemukan di SATUSEHAT.'];
}

function searchPractitionerByNIK($token, $nik) {
    global $URLFHIRSATUSEHAT;
    if (isset($_SESSION['ss_ihs_practitioner'][$nik])) return $_SESSION['ss_ihs_practitioner'][$nik];
    $ch = curl_init($URLFHIRSATUSEHAT . "/Practitioner?identifier=https://fhir.kemkes.go.id/id/nik|" . urlencode($nik));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token], CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => false, CURLOPT_TIMEOUT => 30]);
    $response = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
    if ($response === false) return ['success' => false, 'message' => 'Curl Error: ' . $err];
    $data = json_decode($response, true);
    if ($code == 200 && isset($data['entry'][0]['resource'])) {
        $p = $data['entry'][0]['resource'];
        $name = $p['name'][0]['text'] ?? (isset($p['name'][0]['given']) ? trim(implode(' ', $p['name'][0]['given']) . ' ' . ($p['name'][0]['family'] ?? '')) : '');
        $found = ['success' => true, 'id' => $p['id'] ?? '', 'name' => $name];
        $_SESSION['ss_ihs_practitioner'][$nik] = $found;
        return $found;
    }
    return ['success' => false, 'message' => 'Nakes NIK ' . $nik . ' tidak ditemukan di SATUSEHAT.'];
}

$default_datetime = date('Y-m-d\TH:i');
$default_tgl1 = date('Y-m-d', strtotime('-30 days'));
$default_tgl2 = date('Y-m-d');
?>
<?php
$page_title = "Kirim Instruksi Gizi (NutritionOrder) SATUSEHAT";
$current_page = "nutrition_order";
include 'layout/header.php';
?>
<style>
        :root { --primary: #0d9488; --primary-hover: #0f766e; --bg-main: #f8fafc; --bg-card: #fff; --border: #e2e8f0; --text-main: #0f172a; --text-muted: #64748b; --success: #10b981; --error: #ef4444; --radius: 12px; --transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1); }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Inter', sans-serif; background-color: var(--bg-main); color: var(--text-main); line-height: 1.5; padding-bottom: 60px; }
        .btn-outline { display: inline-flex; align-items: center; gap: 8px; padding: 8px 16px; border: 1px solid var(--border); border-radius: 8px; background: transparent; color: var(--text-muted); font-size: 14px; font-weight: 500; cursor: pointer; transition: var(--transition); }
        .btn-outline:hover { border-color: var(--text-muted); color: var(--text-main); background: var(--bg-main); }
        .main-container { max-width: 1400px; margin: 30px auto; padding: 0 20px; }
        .page-title-section { margin-bottom: 22px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px; }
        .page-title-section h1 { font-size: 24px; font-weight: 700; display: flex; align-items: center; gap: 10px; }
        .page-title-section h1 i { color: var(--primary); }
        .connection-status-pill { display: inline-flex; align-items: center; gap: 8px; padding: 6px 12px; background: #dcfce7; color: #15803d; border-radius: 30px; font-size: 13px; font-weight: 600; }

        .simrs-card { background: var(--bg-card); border: 1px solid var(--border); border-radius: var(--radius); box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.05); margin-bottom: 25px; overflow: hidden; }
        .simrs-card-header { background: #f8fafc; border-bottom: 1px solid var(--border); padding: 16px 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; }
        .simrs-card-title { font-size: 16px; font-weight: 700; display: flex; align-items: center; gap: 8px; }
        .simrs-card-title i { color: var(--primary); }
        .stat-pills { display: flex; flex-wrap: wrap; gap: 8px; }
        .stat-pill { font-size: 12px; font-weight: 600; padding: 4px 10px; border-radius: 999px; background: #f1f5f9; color: #334155; }
        .stat-pill.blue { background: #dbeafe; color: #1d4ed8; } .stat-pill.purple { background: #ede9fe; color: #6d28d9; }
        .stat-pill.teal { background: #ccfbf1; color: #0f766e; } .stat-pill.green { background: #dcfce7; color: #15803d; } .stat-pill.amber { background: #fef3c7; color: #b45309; }

        .filter-bar { padding: 14px 20px; border-bottom: 1px solid var(--border); display: flex; flex-wrap: wrap; align-items: flex-end; gap: 12px; background: #fff; }
        .filter-field { display: flex; flex-direction: column; gap: 4px; }
        .filter-field label { font-size: 11px; font-weight: 600; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.03em; }
        .filter-field input, .filter-field select { padding: 8px 10px; border: 1px solid var(--border); border-radius: 8px; font-size: 13px; background: #fafafa; color: var(--text-main); outline: none; }
        .filter-field input:focus, .filter-field select:focus { border-color: var(--primary); background: #fff; }

        .table-wrap { max-height: 420px; overflow: auto; }
        .no-table { width: 100%; border-collapse: collapse; font-size: 13px; }
        .no-table th { position: sticky; top: 0; background: #f8fafc; color: #475569; font-weight: 600; font-size: 11px; text-transform: uppercase; text-align: left; padding: 10px 12px; border-bottom: 1px solid var(--border); z-index: 2; }
        .no-table td { padding: 10px 12px; border-bottom: 1px solid #f1f5f9; vertical-align: top; }
        .no-table tr:hover { background: #f8fafc; }

        .badge { display: inline-flex; align-items: center; gap: 4px; padding: 2px 7px; border-radius: 6px; font-size: 11px; font-weight: 600; white-space: nowrap; }
        .badge-adime  { background: #dbeafe; color: #1d4ed8; }
        .badge-asuhan { background: #ede9fe; color: #6d28d9; }
        .badge-ok     { background: #dcfce7; color: #166534; }
        .badge-warn   { background: #fef3c7; color: #92400e; }
        .badge-err    { background: #fee2e2; color: #991b1b; }
        .badge-info   { background: #e0f2fe; color: #075985; }
        .badge-muted  { background: #f1f5f9; color: #475569; }

        .btn-sm { padding: 5px 10px; border-radius: 6px; font-size: 12px; font-weight: 600; border: 1px solid var(--border); background: #fff; color: var(--text-main); cursor: pointer; display: inline-flex; align-items: center; gap: 5px; }
        .btn-sm:hover { background: #f1f5f9; }
        .btn-sm.primary { background: var(--primary); border-color: var(--primary); color: #fff; }
        .btn-sm.primary:hover { background: var(--primary-hover); }
        .btn-sm:disabled { opacity: 0.45; cursor: not-allowed; }
        .batch-banner { display: none; padding: 10px 20px; background: #f0fdfa; border-bottom: 1px solid #99f6e4; color: #115e59; font-size: 13px; font-weight: 500; align-items: center; }

        .workspace-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 25px; align-items: start; }
        @media (max-width: 1024px) { .workspace-grid { grid-template-columns: 1fr; } }
        .workspace-card { background: var(--bg-card); border: 1px solid var(--border); border-radius: var(--radius); box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.05); overflow: hidden; height: calc(100vh - 180px); min-height: 620px; display: flex; flex-direction: column; }
        @media (max-width: 1024px) { .workspace-card { height: auto; } }
        .card-header-tabs { background: #f8fafc; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; padding: 0 15px; }
        .tabs-list { display: flex; gap: 5px; }
        .tab-btn { padding: 15px 20px; background: transparent; border: none; border-bottom: 2px solid transparent; color: var(--text-muted); font-size: 14px; font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 8px; }
        .tab-btn.active { color: var(--primary); border-bottom-color: var(--primary); }
        .header-actions { display: flex; align-items: center; gap: 8px; }
        .card-body-scrollable { flex: 1; overflow-y: auto; padding: 25px; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 12px; }
        @media (max-width: 600px) { .form-row { grid-template-columns: 1fr; } }
        .form-group { margin-bottom: 14px; }
        .form-group.full-width { grid-column: span 2; }
        .form-label { display: block; font-size: 12px; font-weight: 600; color: var(--text-main); margin-bottom: 6px; }
        .form-input { width: 100%; padding: 9px 12px; border: 1px solid var(--border); border-radius: 8px; font-size: 13px; color: var(--text-main); outline: none; background: #fafafa; }
        .form-input:focus { border-color: var(--primary); background: #fff; box-shadow: 0 0 0 3px rgba(13, 148, 136, 0.15); }
        .section-divider { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: var(--primary); margin: 20px 0 12px 0; display: flex; align-items: center; gap: 10px; }
        .section-divider:first-child { margin-top: 0; }
        .section-divider::after { content: ''; flex: 1; height: 1px; background: var(--border); }
        .json-editor-container { display: flex; flex-direction: column; height: 100%; }
        .json-textarea { width: 100%; height: 100%; min-height: 460px; border: none; padding: 20px; font-family: 'Fira Code', monospace; font-size: 13px; line-height: 1.6; color: #d1d5db; background: #0f172a; resize: none; outline: none; }
        .preview-actions-bar { padding: 15px; background: #f8fafc; border-top: 1px solid var(--border); display: flex; justify-content: flex-end; gap: 10px; }
        .btn-primary { background: var(--primary); color: #fff; border: none; padding: 10px 20px; border-radius: 8px; font-weight: 600; font-size: 13px; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; box-shadow: 0 4px 10px rgba(13, 148, 136, 0.2); }
        .btn-primary:hover { background: var(--primary-hover); }
        .btn-primary:disabled { opacity: 0.55; cursor: not-allowed; }

        .console-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; border-bottom: 1px solid #334155; padding-bottom: 10px; }
        .console-title { color: #cbd5e1; font-size: 14px; font-weight: 600; display: flex; align-items: center; gap: 8px; }
        .console-body { font-family: 'Fira Code', monospace; font-size: 13px; }
        .stepper { margin-bottom: 15px; }
        .step-item { display: flex; align-items: center; gap: 12px; margin-bottom: 10px; font-size: 13px; color: #94a3b8; }
        .step-item.active { color: #38bdf8; } .step-item.success { color: #34d399; } .step-item.failed { color: #f87171; }
        .step-icon { display: inline-flex; align-items: center; justify-content: center; width: 22px; height: 22px; border-radius: 50%; background: #334155; color: #fff; font-size: 10px; }
        .step-item.active .step-icon { background: #0284c7; } .step-item.success .step-icon { background: #059669; } .step-item.failed .step-icon { background: #dc2626; }
        .response-code-badge { display: inline-block; padding: 3px 8px; border-radius: 4px; font-weight: 700; font-size: 11px; margin-left: 8px; }
        .response-code-badge.s2xx { background: #065f46; color: #a7f3d0; }
        .response-code-badge.s4xx, .response-code-badge.s5xx { background: #7f1d1d; color: #fecaca; }
        .pretty-json-box { background: #0f172a; color: #f8fafc; padding: 15px; border-radius: 6px; max-height: 250px; overflow-y: auto; border: 1px solid #334155; white-space: pre-wrap; word-break: break-all; margin-top: 10px; }
</style>

<div class="main-container">
    <div class="page-title-section">
        <div>
            <h1><i class="fa-solid fa-bowl-food"></i> Kirim Instruksi Gizi (NutritionOrder)</h1>
            <p style="color: var(--text-muted); margin-top: 4px; font-size: 14px;">
                Terpisah dari <b>Diet (Composition)</b> — mengirim resource <code>POST /NutritionOrder</code> dari <code>catatan_adime_gizi</code> &amp; <code>asuhan_gizi</code> dan menyimpan UUID ke tabel <code>satu_sehat_nutritionorder</code>.
            </p>
        </div>
        <div class="header-actions">
            <span class="connection-status-pill"><i class="fa-solid fa-circle-check"></i> SATUSEHAT Connected</span>
            <button type="button" class="btn-outline" onclick="clearTokenCache()"><i class="fa-solid fa-arrows-rotate"></i> Reset Token</button>
        </div>
    </div>

    <div class="simrs-card">
        <div class="simrs-card-header">
            <div class="simrs-card-title">
                <i class="fa-solid fa-table-list"></i>
                Daftar Instruksi Gizi (NutritionOrder) — Independen dari Diet Composition
            </div>
            <div class="stat-pills">
                <span class="stat-pill" id="stat-total">Total: 0</span>
                <span class="stat-pill blue" id="stat-adime">ADIME Gizi: 0</span>
                <span class="stat-pill purple" id="stat-asuhan">Asuhan Gizi: 0</span>
                <span class="stat-pill teal" id="stat-siap">Siap Kirim: 0</span>
                <span class="stat-pill green" id="stat-terkirim">Terkirim: 0</span>
                <span class="stat-pill amber" id="stat-kurang">Syarat Kurang: 0</span>
            </div>
        </div>

        <div class="filter-bar">
            <div class="filter-field">
                <label for="f_sumber">Sumber Tabel</label>
                <select id="f_sumber">
                    <option value="all">Semua (ADIME + Asuhan Gizi)</option>
                    <option value="ADIME">catatan_adime_gizi</option>
                    <option value="AsuhanGizi">asuhan_gizi</option>
                </select>
            </div>
            <div class="filter-field">
                <label for="f_tgl1">Tgl Input Gizi Dari</label>
                <input type="date" id="f_tgl1" value="<?php echo $default_tgl1; ?>">
            </div>
            <div class="filter-field">
                <label for="f_tgl2">Sampai</label>
                <input type="date" id="f_tgl2" value="<?php echo $default_tgl2; ?>">
            </div>
            <div class="filter-field">
                <label for="f_status">Status NutritionOrder</label>
                <select id="f_status">
                    <option value="all">Semua</option>
                    <option value="belum">Belum Terkirim</option>
                    <option value="terkirim">Sudah Terkirim</option>
                </select>
            </div>
            <div class="filter-field" style="flex: 1; min-width: 160px;">
                <label for="f_search">Cari Pasien / No.Rawat / Instruksi</label>
                <input type="text" id="f_search" placeholder="Nama, RM, No.Rawat, diet rprg...">
            </div>
            <button type="button" class="btn-primary" onclick="loadNoList()"><i class="fa-solid fa-magnifying-glass"></i> Muat Data</button>
            <button type="button" class="btn-outline" id="btn-send-batch" onclick="sendAllReady()" disabled>
                <i class="fa-solid fa-bolt"></i> Kirim Semua Siap Kirim (<span id="ready-count-btn">0</span>)
            </button>
        </div>

        <div class="batch-banner" id="batch-banner">
            <span id="batch-progress-text">Memproses...</span>
        </div>

        <div class="table-wrap">
            <table class="no-table">
                <thead>
                    <tr>
                        <th>Sumber &amp; Tgl Input</th>
                        <th>Pasien &amp; Orderer</th>
                        <th>Instruksi &amp; Tipe Diet (SNOMED)</th>
                        <th>Kelengkapan Syarat</th>
                        <th>Status NutritionOrder</th>
                        <th style="width: 165px;">Aksi</th>
                    </tr>
                </thead>
                <tbody id="no-table-body">
                    <tr><td colspan="6" style="text-align:center; padding:24px; color: var(--text-muted);"><i class="fa-solid fa-spinner fa-spin"></i> Memuat data gizi dari SIMRS...</td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Split-Screen Form / JSON Manual & Preview -->
    <div class="workspace-grid" id="editor-workspace">
        <div class="workspace-card">
            <div class="card-header-tabs">
                <div class="tabs-list">
                    <button class="tab-btn active" id="tab-form-btn" onclick="switchTab('form')"><i class="fa-solid fa-pen-to-square"></i> Input Form</button>
                    <button class="tab-btn" id="tab-json-btn" onclick="switchTab('json')"><i class="fa-solid fa-code"></i> JSON Manual</button>
                </div>
                <div class="header-actions">
                    <span style="font-size: 12px; color: var(--text-muted); font-weight: 500;">Endpoint: <code>POST /NutritionOrder</code></span>
                </div>
            </div>

            <div class="card-body-scrollable" id="tab-form-content">
                <form id="no-form">
                    <div class="section-divider">Data Pasien</div>
                    <div class="form-group full-width">
                        <label class="form-label">Cari IHS Pasien via NIK</label>
                        <div style="display: flex; gap: 10px;">
                            <input type="text" id="nik_lookup" class="form-input" placeholder="16 digit NIK Pasien" maxlength="16" style="flex: 1;">
                            <button type="button" class="btn-primary" onclick="lookupPatientByNIK()" style="padding: 9px 16px; box-shadow: none;"><i class="fa-solid fa-magnifying-glass"></i> Cari IHS</button>
                        </div>
                        <div id="nik-lookup-feedback" style="font-size: 12px; margin-top: 5px; font-weight: 500;"></div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="patient_id">ID Pasien (IHS Number)</label>
                            <input type="text" id="patient_id" class="form-input" placeholder="Patient IHS">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="patient_name">Nama Pasien</label>
                            <input type="text" id="patient_name" class="form-input" placeholder="Nama Pasien">
                        </div>
                    </div>

                    <div class="section-divider">Detail NutritionOrder</div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="snomed_diet">Tipe Diet Oral (SNOMED-CT)</label>
                            <select id="snomed_diet" class="form-input">
                                <option value="435801000124108|General healthful diet">435801000124108 — General healthful diet</option>
                                <option value="438131005|Low sodium diet">438131005 — Low sodium diet (Rendah Garam)</option>
                                <option value="437051000124101|Low protein diet">437051000124101 — Low protein diet (Rendah Protein)</option>
                                <option value="160670007|Diabetic diet">160670007 — Diabetic diet (Diabetes)</option>
                                <option value="437421000124105|Soft diet">437421000124105 — Soft diet (Lunak / Bubur)</option>
                                <option value="437401000124100|Liquid diet">437401000124100 — Liquid diet (Cair / NGT)</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="order_date">Waktu Order (dateTime)</label>
                            <input type="datetime-local" id="order_date" class="form-input" value="<?php echo $default_datetime; ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="diet_instruction">Instruksi Gizi (oralDiet.instruction)</label>
                        <textarea id="diet_instruction" class="form-input" rows="3" placeholder="Contoh: Diet Rendah Protein DS BM cair nephrisol 4x200cc route NGT"></textarea>
                    </div>

                    <div class="section-divider">Encounter &amp; Orderer (Ahli Gizi / DPJP)</div>
                    <div class="form-group">
                        <label class="form-label" for="encounter_id">ID Encounter SATUSEHAT</label>
                        <input type="text" id="encounter_id" class="form-input" placeholder="Encounter UUID">
                    </div>
                    <div class="form-group full-width">
                        <label class="form-label">Cari IHS Ahli Gizi / Dokter via NIK</label>
                        <div style="display: flex; gap: 10px;">
                            <input type="text" id="nik_nakes_lookup" class="form-input" placeholder="16 digit NIK Ahli Gizi / DPJP" maxlength="16" style="flex: 1;">
                            <button type="button" class="btn-primary" onclick="lookupPractitionerByNIK()" style="padding: 9px 16px; box-shadow: none;"><i class="fa-solid fa-magnifying-glass"></i> Cari Nakes</button>
                        </div>
                        <div id="nik-nakes-lookup-feedback" style="font-size: 12px; margin-top: 5px; font-weight: 500;"></div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="orderer_id">ID Praktisi (Orderer IHS)</label>
                            <input type="text" id="orderer_id" class="form-input" placeholder="Practitioner IHS">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="orderer_name">Nama Ahli Gizi / Dokter</label>
                            <input type="text" id="orderer_name" class="form-input" placeholder="Nama Praktisi">
                        </div>
                    </div>

                    <div class="section-divider">Bridging SIMRS Lokal (satu_sehat_nutritionorder)</div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="no_rawat">Nomor Rawat</label>
                            <input type="text" id="no_rawat" class="form-input" placeholder="2026/12/23/000001">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="tgl_simpan_db">Tanggal Kunci (YYYY-MM-DD HH:MM:SS)</label>
                            <input type="text" id="tgl_simpan_db" class="form-input" placeholder="Otomatis saat Muat ke Form">
                        </div>
                    </div>
                    <input type="hidden" id="sumber_db" value="Manual">
                </form>
            </div>

            <div class="json-editor-container" id="tab-json-content" style="display: none;">
                <textarea id="raw_json_textarea" class="json-textarea" spellcheck="false"></textarea>
            </div>
        </div>

        <div class="workspace-card">
            <div class="card-header-tabs">
                <div class="tab-btn active"><i class="fa-solid fa-code-compare"></i> Preview FHIR NutritionOrder</div>
                <div class="header-actions" style="padding-right: 10px;">
                    <button class="btn-outline" style="padding: 4px 8px; font-size: 12px;" onclick="copyJSONToClipboard()"><i class="fa-regular fa-copy"></i> Salin JSON</button>
                </div>
            </div>
            <div class="card-body-scrollable" style="background: #0b0f19; padding: 0;">
                <pre style="margin: 0; padding: 20px; font-family: 'Fira Code', monospace; font-size: 13px; line-height: 1.6; color: #a9b2c3; overflow-x: auto;" id="live-json-preview"></pre>
            </div>
            <div class="preview-actions-bar">
                <button type="button" class="btn-primary" id="btn-submit-fhir" onclick="submitToSatuSehat()"><i class="fa-solid fa-paper-plane"></i> Kirim NutritionOrder</button>
            </div>
            <div class="card-body-scrollable" id="console-output" style="display: none; background: #0f172a; border-top: 2px solid var(--border); max-height: 350px;">
                <div class="console-body">
                    <div class="stepper">
                        <div class="step-item" id="step-auth"><span class="step-icon"><i class="fa-solid fa-key"></i></span><span>Langkah 1: Otorisasi &amp; Token...</span></div>
                        <div class="step-item" id="step-validate"><span class="step-icon"><i class="fa-solid fa-check-double"></i></span><span>Langkah 2: Validasi Format FHIR...</span></div>
                        <div class="step-item" id="step-send"><span class="step-icon"><i class="fa-solid fa-cloud-arrow-up"></i></span><span>Langkah 3: Kirim ke POST /NutritionOrder...</span></div>
                        <div class="step-item" id="step-db"><span class="step-icon"><i class="fa-solid fa-database"></i></span><span id="step-db-text">Langkah 4: Simpan ke tabel satu_sehat_nutritionorder...</span></div>
                    </div>
                    <div class="console-header" style="margin-top: 15px;">
                        <div class="console-title"><i class="fa-solid fa-terminal"></i><span>Respons Server</span><span id="status-code-badge" class="response-code-badge"></span></div>
                        <span id="response-time" style="font-size: 11px; color: #64748b;"></span>
                    </div>
                    <div id="response-message" style="margin: 5px 0 10px 0; font-size: 13px; color: #e2e8f0; font-weight: 500;"></div>
                    <div class="pretty-json-box" id="response-json-box"></div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    let currentTab = 'form';
    let loadedRows = [];
    const rawJsonTextarea = document.getElementById('raw_json_textarea');
    const liveJsonPreview = document.getElementById('live-json-preview');

    function escHtml(s) {
        return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }

    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('#no-form input, #no-form select, #no-form textarea').forEach(el => {
            el.addEventListener('input', updateJSONFromForm);
            el.addEventListener('change', updateJSONFromForm);
        });
        rawJsonTextarea.addEventListener('input', () => { if (currentTab === 'json') liveJsonPreview.textContent = rawJsonTextarea.value; });
        document.getElementById('f_search').addEventListener('keypress', e => { if (e.key === 'Enter') { e.preventDefault(); loadNoList(); } });
        updateJSONFromForm();
        loadNoList();
    });

    function loadNoList() {
        const tbody = document.getElementById('no-table-body');
        tbody.innerHTML = '<tr><td colspan="6" style="text-align:center; padding:24px; color: var(--text-muted);"><i class="fa-solid fa-spinner fa-spin"></i> Memuat data gizi dari SIMRS...</td></tr>';

        const fd = new FormData();
        fd.append('action', 'load_no_list');
        fd.append('sumber', document.getElementById('f_sumber').value);
        fd.append('tgl1', document.getElementById('f_tgl1').value);
        fd.append('tgl2', document.getElementById('f_tgl2').value);
        fd.append('status_kirim', document.getElementById('f_status').value);
        fd.append('search', document.getElementById('f_search').value.trim());

        fetch('satu_sehat_kirim_nutrition_order.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(r => r.json())
        .then(data => {
            if (!data.success) {
                tbody.innerHTML = `<tr><td colspan="6" style="text-align:center; padding:20px; color: var(--error);">❌ ${escHtml(data.message)}</td></tr>`;
                return;
            }
            loadedRows = data.rows || [];
            const s = data.summary || {};
            document.getElementById('stat-total').textContent = `Total: ${s.total ?? 0}`;
            document.getElementById('stat-adime').textContent = `ADIME Gizi: ${s.adime ?? 0}`;
            document.getElementById('stat-asuhan').textContent = `Asuhan Gizi: ${s.asuhan ?? 0}`;
            document.getElementById('stat-siap').textContent = `Siap Kirim: ${s.siap_kirim ?? 0}`;
            document.getElementById('stat-terkirim').textContent = `Terkirim: ${s.terkirim ?? 0}`;
            document.getElementById('stat-kurang').textContent = `Syarat Kurang: ${s.kurang_syarat ?? 0}`;
            document.getElementById('ready-count-btn').textContent = s.siap_kirim ?? 0;
            document.getElementById('btn-send-batch').disabled = ((s.siap_kirim ?? 0) <= 0);

            if (loadedRows.length === 0) {
                tbody.innerHTML = '<tr><td colspan="6" style="text-align:center; padding:24px; color: var(--text-muted);">Tidak ada data gizi pada rentang tanggal ini.</td></tr>';
                return;
            }

            tbody.innerHTML = loadedRows.map((row, idx) => {
                const srcBadge = row.sumber === 'ADIME' ? `<span class="badge badge-adime">ADIME Gizi</span>` : `<span class="badge badge-asuhan">Asuhan Gizi</span>`;
                const encBadge = row.has_encounter ? `<span class="badge badge-ok"><i class="fa-solid fa-check"></i> Encounter</span>` : `<span class="badge badge-err"><i class="fa-solid fa-xmark"></i> Encounter</span>`;
                const nikBadge = row.has_nik_pasien ? `<span class="badge badge-ok"><i class="fa-solid fa-check"></i> NIK Pasien</span>` : `<span class="badge badge-err"><i class="fa-solid fa-xmark"></i> NIK Pasien</span>`;
                const ordBadge = row.has_orderer ? `<span class="badge badge-ok" title="${escHtml(row.nm_orderer)}"><i class="fa-solid fa-check"></i> ${escHtml(row.orderer_source)}</span>` : `<span class="badge badge-err"><i class="fa-solid fa-xmark"></i> NIK Orderer</span>`;
                const compBadge = row.id_composition ? `<span class="badge badge-muted" title="Diet Composition sudah terkirim">Diet Comp: ✓</span>` : '';

                let statusHtml = '';
                if (row.is_sent) {
                    statusHtml = `<span class="badge badge-ok"><i class="fa-solid fa-circle-check"></i> Terkirim</span>
                                  <div style="font-size:11px; color:var(--text-muted); margin-top:4px; word-break:break-all;"><code>${escHtml(row.id_nutrition_order)}</code></div>`;
                } else if (row.ready) {
                    statusHtml = `<span class="badge badge-info"><i class="fa-solid fa-paper-plane"></i> Siap Kirim</span>`;
                } else {
                    statusHtml = `<span class="badge badge-warn"><i class="fa-solid fa-clock"></i> Syarat Kurang</span>
                                  <div style="font-size:11px; color:#b45309; margin-top:3px;">${escHtml((row.missing_reasons || []).join(', '))}</div>`;
                }

                const previewText = (row.isi_diet || '').length > 140 ? row.isi_diet.substring(0, 140) + '...' : (row.isi_diet || '');

                return `
                    <tr>
                        <td>
                            <div style="margin-bottom:4px;">${srcBadge} <span class="badge badge-muted">${escHtml(row.status_lanjut)}</span></div>
                            <div style="font-weight:600;">${escHtml(row.tgl_simpan)}</div>
                            <div style="font-size:12px;"><code>${escHtml(row.no_rawat)}</code></div>
                        </td>
                        <td>
                            <div style="font-weight:600;">${escHtml(row.nm_pasien)}</div>
                            <div style="font-size:12px; color:var(--text-muted);">RM: ${escHtml(row.no_rkm_medis)} | NIK: ${escHtml(row.no_ktp || '-')}</div>
                            <div style="font-size:12px; color:#475569; margin-top:2px;">${escHtml(row.nm_poli)} &bull; ${escHtml(row.nm_orderer || '-')}</div>
                        </td>
                        <td>
                            <div style="font-weight:500; white-space:pre-line;">${escHtml(previewText)}</div>
                            <div style="font-size:11px; color:var(--primary); font-weight:600; margin-top:4px;">SNOMED ${escHtml(row.snomed_code)} — ${escHtml(row.snomed_display)}</div>
                        </td>
                        <td><div style="display:flex; flex-wrap:wrap; gap:4px;">${encBadge} ${nikBadge} ${ordBadge} ${compBadge}</div></td>
                        <td id="no-status-${idx}">${statusHtml}</td>
                        <td>
                            <div style="display:flex; flex-direction:column; gap:5px;">
                                <button type="button" class="btn-sm" onclick="loadRowToForm(${idx})"><i class="fa-solid fa-arrow-down-to-bracket"></i> Muat ke Form</button>
                                ${(!row.is_sent && !row.has_encounter && row.has_nik_pasien && row.has_orderer) ? `
                                <button type="button" class="btn-sm" id="btn-enc-row-${idx}" onclick="sendEncounterForRow(${idx})" style="border-color:#0284c7; color:#0369a1;"><i class="fa-solid fa-user-nurse"></i> Kirim Encounter</button>` : ''}
                                ${!row.is_sent ? `
                                <button type="button" class="btn-sm primary" id="btn-kirim-row-${idx}" onclick="sendSingleRow(${idx})" ${row.ready ? '' : 'disabled'}><i class="fa-solid fa-paper-plane"></i> Kirim NutritionOrder</button>` : ''}
                            </div>
                        </td>
                    </tr>`;
            }).join('');
        })
        .catch(err => {
            tbody.innerHTML = `<tr><td colspan="6" style="text-align:center; padding:20px; color: var(--error);">❌ ${escHtml(err.message)}</td></tr>`;
        });
    }

    function loadRowToForm(idx) {
        const row = loadedRows[idx];
        if (!row) return;
        switchTab('form');

        document.getElementById('nik_lookup').value = row.no_ktp || '';
        document.getElementById('patient_id').value = '';
        document.getElementById('patient_name').value = row.nm_pasien || '';

        const snomedVal = `${row.snomed_code}|${row.snomed_display}`;
        const sel = document.getElementById('snomed_diet');
        if ([...sel.options].some(o => o.value === snomedVal)) sel.value = snomedVal;

        document.getElementById('diet_instruction').value = (row.isi_diet || '').replace(/\s+/g, ' ').trim();
        document.getElementById('order_date').value = (row.tgl_simpan || '').replace(' ', 'T').substring(0, 16);
        document.getElementById('encounter_id').value = row.id_encounter || '';

        document.getElementById('nik_nakes_lookup').value = row.ktp_orderer || '';
        document.getElementById('orderer_id').value = '';
        document.getElementById('orderer_name').value = row.nm_orderer || '';

        document.getElementById('no_rawat').value = row.no_rawat || '';
        document.getElementById('tgl_simpan_db').value = row.tgl_simpan || '';
        document.getElementById('sumber_db').value = row.sumber || 'Manual';

        updateJSONFromForm();
        document.getElementById('editor-workspace').scrollIntoView({ behavior: 'smooth', block: 'start' });
        if (row.has_nik_pasien) lookupPatientByNIK();
        if (row.has_orderer) lookupPractitionerByNIK();
    }

    async function sendEncounterForRow(idx) {
        const row = loadedRows[idx];
        if (!row) return;
        const btn = document.getElementById(`btn-enc-row-${idx}`);
        if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Encounter...'; }
        const fd = new FormData();
        fd.append('action', 'kirim_encounter_norawat');
        fd.append('no_rawat', row.no_rawat);
        fd.append('status', 'arrived');
        try {
            const res = await fetch('satu_sehat_kirim_encounter.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const data = await res.json();
            document.getElementById('console-output').style.display = 'block';
            resetSteps();
            setStepStatus('step-validate', 'success'); setStepStatus('step-auth', 'success');
            setStepStatus('step-send', data.success ? 'success' : 'failed');
            setStepStatus('step-db', (data.db_saved || data.already_exists) ? 'success' : 'failed');
            if (data.success) {
                showConsoleSuccess('Encounter terkirim (ID: ' + (data.id_encounter || '-') + ').', data.http_code || 201, data.response || { id_encounter: data.id_encounter });
                loadNoList();
            } else {
                showConsoleError(data.message || 'Gagal kirim Encounter', data.http_code, data.response);
                if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fa-solid fa-user-nurse"></i> Kirim Encounter'; }
            }
        } catch (err) {
            if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fa-solid fa-user-nurse"></i> Kirim Encounter'; }
            alert('Gagal mengirim Encounter: ' + err.message);
        }
    }

    async function sendSingleRow(idx, silent = false) {
        const row = loadedRows[idx];
        if (!row) return false;
        const btn = document.getElementById(`btn-kirim-row-${idx}`);
        const statusCell = document.getElementById(`no-status-${idx}`);
        if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Mengirim...'; }

        const fd = new FormData();
        fd.append('action', 'kirim_no_otomatis');
        fd.append('no_rawat', row.no_rawat);
        fd.append('tgl_simpan', row.tgl_simpan);
        fd.append('sumber', row.sumber);

        try {
            const res = await fetch('satu_sehat_kirim_nutrition_order.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const data = await res.json();
            if (!silent) {
                document.getElementById('console-output').style.display = 'block';
                resetSteps();
                setStepStatus('step-validate', 'success');
                setStepStatus('step-auth', data.step === 'token' && !data.success ? 'failed' : 'success');
                setStepStatus('step-send', data.success ? 'success' : 'failed');
                setStepStatus('step-db', data.db_saved ? 'success' : 'failed');
                if (data.payload_sent) liveJsonPreview.textContent = JSON.stringify(data.payload_sent, null, 2);
                if (data.success) showConsoleSuccess(data.message + (data.db_saved ? ' & Tersimpan di satu_sehat_nutritionorder.' : ''), data.http_code, data.response);
                else showConsoleError(data.message, data.http_code, data.response);
            }
            if (data.success) {
                row.is_sent = true; row.ready = false; row.id_nutrition_order = data.id_nutrition_order || '';
                if (statusCell) statusCell.innerHTML = `<span class="badge badge-ok"><i class="fa-solid fa-circle-check"></i> Terkirim</span><div style="font-size:11px; color:var(--text-muted); margin-top:4px; word-break:break-all;"><code>${escHtml(row.id_nutrition_order)}</code></div>`;
                if (btn) btn.remove();
                if (!silent) loadNoList();
                return true;
            } else {
                if (statusCell) statusCell.innerHTML = `<span class="badge badge-err"><i class="fa-solid fa-xmark"></i> Gagal</span><div style="font-size:11px; color:#991b1b; margin-top:3px;">${escHtml(data.message)}</div>`;
                if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fa-solid fa-paper-plane"></i> Kirim NutritionOrder'; }
                return false;
            }
        } catch (err) {
            if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fa-solid fa-paper-plane"></i> Kirim NutritionOrder'; }
            return false;
        }
    }

    async function sendAllReady() {
        const readyIndices = loadedRows.map((r, i) => r.ready ? i : -1).filter(i => i >= 0);
        if (readyIndices.length === 0) return;
        if (!confirm(`Kirim ${readyIndices.length} NutritionOrder (Instruksi Gizi) yang siap kirim ke SATUSEHAT sekarang?`)) return;
        const btnBatch = document.getElementById('btn-send-batch');
        const banner = document.getElementById('batch-banner');
        const progressText = document.getElementById('batch-progress-text');
        btnBatch.disabled = true; banner.style.display = 'flex';
        let ok = 0, fail = 0;
        for (let k = 0; k < readyIndices.length; k++) {
            const idx = readyIndices[k];
            progressText.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> Mengirim ${k + 1} / ${readyIndices.length} (${escHtml(loadedRows[idx].nm_pasien)})... Berhasil: ${ok}, Gagal: ${fail}`;
            const success = await sendSingleRow(idx, true);
            if (success) ok++; else fail++;
        }
        progressText.innerHTML = `<i class="fa-solid fa-circle-check"></i> Selesai batch kirim NutritionOrder — Berhasil: <b>${ok}</b>, Gagal: <b>${fail}</b>.`;
        loadNoList();
    }

    function switchTab(tab) {
        currentTab = tab;
        document.getElementById('tab-form-btn').classList.toggle('active', tab === 'form');
        document.getElementById('tab-json-btn').classList.toggle('active', tab === 'json');
        document.getElementById('tab-form-content').style.display = tab === 'form' ? 'block' : 'none';
        document.getElementById('tab-json-content').style.display = tab === 'json' ? 'block' : 'none';
        if (tab === 'json') { rawJsonTextarea.value = generateJSONFromFields(); liveJsonPreview.textContent = rawJsonTextarea.value; }
        else updateJSONFromForm();
    }

    function updateJSONFromForm() {
        if (currentTab === 'form') liveJsonPreview.textContent = generateJSONFromFields();
    }

    function generateJSONFromFields() {
        const [sCode, sDisp] = (document.getElementById('snomed_diet').value || '435801000124108|General healthful diet').split('|');
        let dt = document.getElementById('order_date').value;
        if (dt && dt.length === 16) dt += ':00+07:00';
        return JSON.stringify({
            resourceType: 'NutritionOrder',
            status: 'active',
            intent: 'order',
            patient: { reference: 'Patient/' + document.getElementById('patient_id').value.trim(), display: document.getElementById('patient_name').value.trim() },
            encounter: { reference: 'Encounter/' + document.getElementById('encounter_id').value.trim() },
            dateTime: dt,
            orderer: { reference: 'Practitioner/' + document.getElementById('orderer_id').value.trim(), display: document.getElementById('orderer_name').value.trim() },
            oralDiet: {
                type: [{ coding: [{ system: 'http://snomed.info/sct', code: sCode, display: sDisp }] }],
                instruction: document.getElementById('diet_instruction').value.trim()
            }
        }, null, 2);
    }

    function submitToSatuSehat() {
        document.getElementById('console-output').style.display = 'block';
        resetSteps();
        const btn = document.getElementById('btn-submit-fhir');
        const orig = btn.innerHTML;
        btn.disabled = true; btn.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i> Memproses...';
        const payload = (currentTab === 'form') ? generateJSONFromFields() : rawJsonTextarea.value;
        try { JSON.parse(payload); setStepStatus('step-validate', 'success'); }
        catch (e) { setStepStatus('step-validate', 'failed'); showConsoleError('JSON Error: ' + e.message, 400); btn.disabled = false; btn.innerHTML = orig; return; }
        setStepStatus('step-auth', 'active');

        const fd = new FormData();
        fd.append('action', 'kirim_manual');
        fd.append('payload', payload);
        fd.append('no_rawat', document.getElementById('no_rawat').value.trim());
        fd.append('tgl_simpan', document.getElementById('tgl_simpan_db').value.trim());
        fd.append('sumber', document.getElementById('sumber_db').value.trim() || 'Manual');

        const t0 = performance.now();
        fetch('satu_sehat_kirim_nutrition_order.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(r => r.json())
        .then(data => {
            document.getElementById('response-time').textContent = 'Latency: ' + Math.round(performance.now() - t0) + 'ms';
            if (data.step === 'token' && !data.success) { setStepStatus('step-auth', 'failed'); setStepStatus('step-send', 'failed'); setStepStatus('step-db', 'failed'); showConsoleError(data.message, data.http_code || 401, data.response); return; }
            setStepStatus('step-auth', 'success');
            if (data.success) {
                setStepStatus('step-send', 'success');
                setStepStatus('step-db', data.db_saved ? 'success' : 'failed');
                showConsoleSuccess(data.message + (data.db_saved ? ' & Tersimpan di satu_sehat_nutritionorder.' : ''), data.http_code, data.response);
                if (data.db_saved) loadNoList();
            } else {
                setStepStatus('step-send', 'failed'); setStepStatus('step-db', 'failed');
                showConsoleError(data.message, data.http_code, data.response);
            }
        })
        .catch(err => showConsoleError(err.message, 500))
        .finally(() => { btn.disabled = false; btn.innerHTML = orig; });
    }

    function resetSteps() {
        ['step-auth', 'step-validate', 'step-send', 'step-db'].forEach(id => {
            const el = document.getElementById(id);
            el.className = 'step-item';
            el.querySelector('.step-icon').innerHTML = id === 'step-auth' ? '<i class="fa-solid fa-key"></i>' : (id === 'step-validate' ? '<i class="fa-solid fa-check-double"></i>' : (id === 'step-send' ? '<i class="fa-solid fa-cloud-arrow-up"></i>' : '<i class="fa-solid fa-database"></i>'));
        });
        document.getElementById('status-code-badge').className = 'response-code-badge';
        document.getElementById('status-code-badge').textContent = '';
        document.getElementById('response-message').textContent = '';
        document.getElementById('response-json-box').textContent = '';
    }
    function setStepStatus(id, st) {
        const el = document.getElementById(id);
        el.className = `step-item ${st}`;
        el.querySelector('.step-icon').innerHTML = st === 'active' ? '<i class="fa-solid fa-spinner fa-spin"></i>' : (st === 'success' ? '<i class="fa-solid fa-check"></i>' : '<i class="fa-solid fa-xmark"></i>');
    }
    function showConsoleError(msg, code, resp) {
        const b = document.getElementById('status-code-badge'); b.className = 'response-code-badge s5xx'; b.textContent = code ? `HTTP ${code}` : 'ERROR';
        const m = document.getElementById('response-message'); m.style.color = 'var(--error)'; m.textContent = msg;
        document.getElementById('response-json-box').textContent = JSON.stringify(resp || { error: msg }, null, 2);
    }
    function showConsoleSuccess(msg, code, resp) {
        const b = document.getElementById('status-code-badge'); b.className = 'response-code-badge s2xx'; b.textContent = `HTTP ${code || 201}`;
        const m = document.getElementById('response-message'); m.style.color = 'var(--success)'; m.textContent = msg;
        document.getElementById('response-json-box').textContent = JSON.stringify(resp, null, 2);
    }
    function copyJSONToClipboard() {
        navigator.clipboard.writeText(currentTab === 'form' ? generateJSONFromFields() : rawJsonTextarea.value).then(() => alert('✅ JSON disalin!'));
    }
    function clearTokenCache() {
        if (!confirm('Hapus cache token & IHS?')) return;
        const fd = new FormData(); fd.append('action', 'clear_token');
        fetch('satu_sehat_kirim_nutrition_order.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(r => r.json()).then(d => alert(d.message));
    }
    function lookupPatientByNIK() {
        const nik = document.getElementById('nik_lookup').value.trim();
        const fb = document.getElementById('nik-lookup-feedback');
        if (!/^\d{16}$/.test(nik)) { fb.style.color = 'var(--error)'; fb.textContent = '⚠️ NIK harus 16 digit.'; return; }
        fb.style.color = 'var(--text-muted)'; fb.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Mencari IHS Pasien...';
        const fd = new FormData(); fd.append('action', 'cari_pasien_nik'); fd.append('nik', nik);
        fetch('satu_sehat_kirim_nutrition_order.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(r => r.json()).then(d => {
            if (d.success) { fb.style.color = 'var(--success)'; fb.textContent = '✅ Ditemukan: ' + d.id; document.getElementById('patient_id').value = d.id; if (d.name) document.getElementById('patient_name').value = d.name; updateJSONFromForm(); }
            else { fb.style.color = 'var(--error)'; fb.textContent = '❌ ' + d.message; }
        });
    }
    function lookupPractitionerByNIK() {
        const nik = document.getElementById('nik_nakes_lookup').value.trim();
        const fb = document.getElementById('nik-nakes-lookup-feedback');
        if (!/^\d{16}$/.test(nik)) { fb.style.color = 'var(--error)'; fb.textContent = '⚠️ NIK harus 16 digit.'; return; }
        fb.style.color = 'var(--text-muted)'; fb.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Mencari IHS Nakes...';
        const fd = new FormData(); fd.append('action', 'cari_nakes_nik'); fd.append('nik', nik);
        fetch('satu_sehat_kirim_nutrition_order.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(r => r.json()).then(d => {
            if (d.success) { fb.style.color = 'var(--success)'; fb.textContent = '✅ Ditemukan: ' + d.id; document.getElementById('orderer_id').value = d.id; if (d.name) document.getElementById('orderer_name').value = d.name; updateJSONFromForm(); }
            else { fb.style.color = 'var(--error)'; fb.textContent = '❌ ' + d.message; }
        });
    }
</script>
<?php include 'layout/footer.php'; ?>
