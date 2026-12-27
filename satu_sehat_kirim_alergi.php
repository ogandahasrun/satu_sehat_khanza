<?php
session_start();
require_once 'koneksi.php';

$query_instansi = "SELECT nama_instansi, logo FROM setting LIMIT 1";
$result_instansi = mysqli_query($koneksi, $query_instansi);
$nama_instansi = "RSUD PRINGSEWU";
if ($result_instansi && ($row_instansi = mysqli_fetch_assoc($result_instansi))) {
    $nama_instansi = $row_instansi['nama_instansi'];
}

function loadAlergiMappings(): array {
    $path = __DIR__ . '/service/cache/alergisatusehat.json';
    if (!is_file($path)) {
        return [];
    }
    $decoded = json_decode((string)file_get_contents($path), true);
    return is_array($decoded) ? $decoded : [];
}

function isNegatedAlergiText(string $text): bool {
    $t = mb_strtolower(trim($text));
    if ($t === '' || preg_match('/^[\-\*\(\)\.\,\s0-9\/_+]+$/', $t)) {
        return true;
    }
    return (bool)preg_match('/\b(tidak|tdk|tidk|tidka|tida|titdak|tidakl|tidakj|t6idak|tidakada|tak|bukan|tanpa|nihil|none|no|belum|negatif|neg)\b/i', $t);
}

function matchAlergiMapping(string $alergiText, array $mappings): ?array {
    $lower = mb_strtolower(trim($alergiText));
    foreach ($mappings as $m) {
        $kw = mb_strtolower(trim((string)($m['keyword'] ?? '')));
        if ($kw !== '' && str_contains($lower, $kw)) {
            return $m;
        }
    }
    return null;
}

// Handle AJAX Requests
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');

    // 1. Muat daftar data alergi dari pemeriksaan_ralan & pemeriksaan_ranap
    if ($_POST['action'] === 'load_alergi_list') {
        $tgl1 = trim($_POST['tgl1'] ?? date('Y-m-d', strtotime('-30 days')));
        $tgl2 = trim($_POST['tgl2'] ?? date('Y-m-d'));
        $jenis = trim($_POST['jenis'] ?? 'all'); // all | Ralan | Ranap
        $status_kirim = trim($_POST['status_kirim'] ?? 'all'); // all | belum | terkirim
        $filter_map = trim($_POST['filter_map'] ?? 'all'); // all | matched | unmatched
        $search = trim($_POST['search'] ?? '');

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl1)) $tgl1 = date('Y-m-d', strtotime('-30 days'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl2)) $tgl2 = date('Y-m-d');

        $mappings = loadAlergiMappings();
        $sources = [];
        if ($jenis === 'all' || $jenis === 'Ralan') $sources[] = ['src' => 'pemeriksaan_ralan', 'status' => 'Ralan'];
        if ($jenis === 'all' || $jenis === 'Ranap') $sources[] = ['src' => 'pemeriksaan_ranap', 'status' => 'Ranap'];

        $rows = [];
        $summary = ['total' => 0, 'matched' => 0, 'unmatched' => 0, 'siap_kirim' => 0, 'terkirim' => 0, 'kurang_syarat' => 0];

        foreach ($sources as $s) {
            $src = $s['src'];
            $st = $s['status'];
            $sql = "SELECT rp.no_rawat, rp.no_rkm_medis, rp.tgl_registrasi, rp.jam_reg,
                           rp.kd_poli, rp.status_lanjut, rp.status_bayar,
                           pas.nm_pasien, IFNULL(pas.no_ktp, '') AS no_ktp,
                           IFNULL(pol.nm_poli, rp.kd_poli) AS nm_poli,
                           {$src}.tgl_perawatan, {$src}.jam_rawat, {$src}.alergi, {$src}.nip,
                           IFNULL(peg_nip.nama, '') AS nm_petugas, IFNULL(peg_nip.no_ktp, '') AS ktp_petugas,
                           IFNULL(peg_dok.nama, '') AS nm_dokter, IFNULL(peg_dok.no_ktp, '') AS ktp_dokter,
                           IFNULL(se.id_encounter, '') AS id_encounter,
                           IFNULL(ai.id_allergy_intolerance, '') AS id_allergy_intolerance
                    FROM {$src}
                    INNER JOIN reg_periksa rp ON rp.no_rawat = {$src}.no_rawat
                    INNER JOIN pasien pas ON pas.no_rkm_medis = rp.no_rkm_medis
                    LEFT JOIN poliklinik pol ON pol.kd_poli = rp.kd_poli
                    LEFT JOIN pegawai peg_nip ON peg_nip.nik = {$src}.nip
                    LEFT JOIN pegawai peg_dok ON peg_dok.nik = rp.kd_dokter
                    LEFT JOIN satu_sehat_encounter se ON se.no_rawat = rp.no_rawat
                    LEFT JOIN satu_sehat_allergy_intolerance ai ON ai.no_rawat = {$src}.no_rawat
                                    AND ai.tgl_perawatan = {$src}.tgl_perawatan
                                    AND ai.jam_rawat = {$src}.jam_rawat
                                    AND ai.status = '{$st}'
                    WHERE {$src}.tgl_perawatan BETWEEN ? AND ?
                      AND {$src}.alergi IS NOT NULL AND TRIM({$src}.alergi) <> ''
                      AND LOWER(TRIM({$src}.alergi)) NOT IN ('-', '--', 'tidak', 'tidak ada', 'tdk ada', 'tidak ada alergi', 'tidak ada elergi', 'tidak ada alergi obat', 'nihil', 'none', '0', '(-)')";

            $types = 'ss';
            $params = [$tgl1, $tgl2];
            if ($search !== '') {
                $like = '%' . $search . '%';
                $sql .= " AND (rp.no_rawat LIKE ? OR rp.no_rkm_medis LIKE ? OR pas.nm_pasien LIKE ? OR {$src}.alergi LIKE ?)";
                $types .= 'ssss';
                array_push($params, $like, $like, $like, $like);
            }
            $sql .= " ORDER BY {$src}.tgl_perawatan DESC, {$src}.jam_rawat DESC";

            $stmt = $koneksi->prepare($sql);
            if (!$stmt) continue;
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $res = $stmt->get_result();

            while ($r = $res->fetch_assoc()) {
                $alergiRaw = trim((string)$r['alergi']);
                if (isNegatedAlergiText($alergiRaw)) {
                    continue; // Lewati kalimat negasi ("tidak ada alergi obat", "-", dll.)
                }

                $matched = matchAlergiMapping($alergiRaw, $mappings);
                $isMatched = ($matched !== null);
                $isSent = trim((string)$r['id_allergy_intolerance']) !== '';

                if ($status_kirim === 'terkirim' && !$isSent) continue;
                if ($status_kirim === 'belum' && $isSent) continue;
                if ($filter_map === 'matched' && !$isMatched) continue;
                if ($filter_map === 'unmatched' && $isMatched) continue;

                $hasEnc = trim((string)$r['id_encounter']) !== '';
                $nikPasien = trim((string)$r['no_ktp']);
                $hasNikPasien = (bool)preg_match('/^\d{16}$/', $nikPasien);

                $ktpNip = trim((string)$r['ktp_petugas']);
                $ktpDok = trim((string)$r['ktp_dokter']);
                if (preg_match('/^\d{16}$/', $ktpNip)) {
                    $ktpRecorder = $ktpNip;
                    $nmRecorder = (string)$r['nm_petugas'];
                    $recorderSource = 'Petugas';
                    $hasRecorder = true;
                } elseif (preg_match('/^\d{16}$/', $ktpDok)) {
                    $ktpRecorder = $ktpDok;
                    $nmRecorder = (string)$r['nm_dokter'];
                    $recorderSource = 'DPJP (fallback)';
                    $hasRecorder = true;
                } else {
                    $ktpRecorder = '';
                    $nmRecorder = (string)($r['nm_petugas'] ?: $r['nm_dokter']);
                    $recorderSource = '';
                    $hasRecorder = false;
                }

                $missing = [];
                if (!$isMatched) $missing[] = 'Belum ada di kamus';
                if (!$hasEnc) $missing[] = 'Belum Encounter';
                if (!$hasNikPasien) $missing[] = 'NIK Pasien != 16 digit';
                if (!$hasRecorder) $missing[] = 'NIK Petugas/DPJP != 16 digit';

                $ready = (!$isSent && $isMatched && $hasEnc && $hasNikPasien && $hasRecorder);

                $summary['total']++;
                if ($isMatched) $summary['matched']++; else $summary['unmatched']++;
                if ($isSent) {
                    $summary['terkirim']++;
                } elseif ($ready) {
                    $summary['siap_kirim']++;
                } else {
                    $summary['kurang_syarat']++;
                }

                $rows[] = [
                    'no_rawat'               => $r['no_rawat'],
                    'no_rkm_medis'           => $r['no_rkm_medis'],
                    'tgl_registrasi'         => $r['tgl_registrasi'],
                    'jam_reg'                => $r['jam_reg'],
                    'tgl_perawatan'          => $r['tgl_perawatan'],
                    'jam_rawat'              => $r['jam_rawat'],
                    'status_rawat'           => $st,
                    'kd_poli'                => $r['kd_poli'],
                    'nm_poli'                => $r['nm_poli'],
                    'nm_pasien'              => $r['nm_pasien'],
                    'no_ktp'                 => $nikPasien,
                    'alergi'                 => $alergiRaw,
                    'nm_recorder'            => $nmRecorder,
                    'ktp_recorder'           => $ktpRecorder,
                    'recorder_source'        => $recorderSource,
                    'id_encounter'           => trim((string)$r['id_encounter']),
                    'id_allergy_intolerance' => trim((string)$r['id_allergy_intolerance']),
                    'is_matched'             => $isMatched,
                    'map_keyword'            => $matched['keyword'] ?? '',
                    'map_category'           => $matched['category'] ?? '',
                    'map_system'             => $matched['coding_system'] ?? '',
                    'map_code'               => $matched['coding_code'] ?? '',
                    'map_display'            => $matched['coding_display'] ?? '',
                    'is_sent'                => $isSent,
                    'has_encounter'          => $hasEnc,
                    'has_nik_pasien'         => $hasNikPasien,
                    'has_recorder'           => $hasRecorder,
                    'ready'                  => $ready,
                    'missing_reasons'        => $missing,
                ];
            }
            $stmt->close();
        }

        usort($rows, fn($a, $b) => strcmp($b['tgl_perawatan'] . $b['jam_rawat'], $a['tgl_perawatan'] . $a['jam_rawat']));
        if (count($rows) > 300) {
            $rows = array_slice($rows, 0, 300);
        }

        echo json_encode([
            'success'       => true,
            'mapping_count' => count($mappings),
            'summary'       => $summary,
            'rows'          => $rows,
        ], JSON_UNESCAPED_UNICODE);
        exit();
    }

    // 2. Kirim 1 baris alergi langsung dari pemeriksaan_ralan / pemeriksaan_ranap
    if ($_POST['action'] === 'kirim_alergi_otomatis') {
        $no_rawat = trim($_POST['no_rawat'] ?? '');
        $tgl_perawatan = trim($_POST['tgl_perawatan'] ?? '');
        $jam_rawat = trim($_POST['jam_rawat'] ?? '');
        $status_rawat = trim($_POST['status_rawat'] ?? 'Ralan');
        if (!in_array($status_rawat, ['Ralan', 'Ranap'], true)) {
            $status_rawat = 'Ralan';
        }
        $src = ($status_rawat === 'Ranap') ? 'pemeriksaan_ranap' : 'pemeriksaan_ralan';

        if ($no_rawat === '' || $tgl_perawatan === '' || $jam_rawat === '') {
            echo json_encode(['success' => false, 'message' => 'Parameter kunci data alergi tidak lengkap.']);
            exit();
        }

        $sql = "SELECT rp.no_rawat, rp.tgl_registrasi, rp.jam_reg,
                       pas.nm_pasien, IFNULL(pas.no_ktp, '') AS no_ktp,
                       {$src}.tgl_perawatan, {$src}.jam_rawat, {$src}.alergi,
                       IFNULL(peg_nip.nama, '') AS nm_petugas, IFNULL(peg_nip.no_ktp, '') AS ktp_petugas,
                       IFNULL(peg_dok.nama, '') AS nm_dokter, IFNULL(peg_dok.no_ktp, '') AS ktp_dokter,
                       IFNULL(se.id_encounter, '') AS id_encounter
                FROM {$src}
                INNER JOIN reg_periksa rp ON rp.no_rawat = {$src}.no_rawat
                INNER JOIN pasien pas ON pas.no_rkm_medis = rp.no_rkm_medis
                LEFT JOIN pegawai peg_nip ON peg_nip.nik = {$src}.nip
                LEFT JOIN pegawai peg_dok ON peg_dok.nik = rp.kd_dokter
                LEFT JOIN satu_sehat_encounter se ON se.no_rawat = rp.no_rawat
                WHERE {$src}.no_rawat = ? AND {$src}.tgl_perawatan = ? AND {$src}.jam_rawat = ?
                LIMIT 1";
        $stmt = $koneksi->prepare($sql);
        $stmt->bind_param("sss", $no_rawat, $tgl_perawatan, $jam_rawat);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) {
            echo json_encode(['success' => false, 'message' => 'Data pemeriksaan tidak ditemukan.']);
            exit();
        }

        $alergiRaw = trim((string)$row['alergi']);
        if (isNegatedAlergiText($alergiRaw)) {
            echo json_encode(['success' => false, 'message' => 'Teks alergi terdeteksi sebagai negasi ("' . $alergiRaw . '"), tidak dikirim.']);
            exit();
        }

        $mappings = loadAlergiMappings();
        $matched = matchAlergiMapping($alergiRaw, $mappings);
        if ($matched === null) {
            echo json_encode(['success' => false, 'message' => 'Teks alergi "' . $alergiRaw . '" belum ada di kamus alergisatusehat.json. Gunakan "Muat ke Form" untuk kirim manual.']);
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
            $ktpRec = $ktpNip;
            $nmRec = (string)$row['nm_petugas'];
        } elseif (preg_match('/^\d{16}$/', $ktpDok)) {
            $ktpRec = $ktpDok;
            $nmRec = (string)$row['nm_dokter'];
        } else {
            echo json_encode(['success' => false, 'message' => 'NIK Petugas maupun DPJP belum 16 digit.']);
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

        $pracRes = searchPractitionerByNIK($token, $ktpRec);
        if (!$pracRes['success'] || empty($pracRes['id'])) {
            echo json_encode(['success' => false, 'step' => 'lookup_practitioner', 'message' => $pracRes['message'] ?? 'IHS Petugas/DPJP tidak ditemukan.']);
            exit();
        }

        $recordedIso = $row['tgl_perawatan'] . 'T' . $row['jam_rawat'] . '+07:00';
        $payload = [
            'resourceType' => 'AllergyIntolerance',
            'identifier'   => [[
                'system' => 'http://sys-ids.kemkes.go.id/allergy/' . $ORGANIZATIONID,
                'value'  => $row['no_rawat'],
            ]],
            'clinicalStatus' => [
                'coding' => [[
                    'system'  => 'http://terminology.hl7.org/CodeSystem/allergyintolerance-clinical',
                    'code'    => 'active',
                    'display' => 'Active',
                ]],
            ],
            'verificationStatus' => [
                'coding' => [[
                    'system'  => 'http://terminology.hl7.org/CodeSystem/allergyintolerance-verification',
                    'code'    => 'confirmed',
                    'display' => 'Confirmed',
                ]],
            ],
            'category' => [$matched['category']],
            'code'     => [
                'coding' => [[
                    'system'  => $matched['coding_system'],
                    'code'    => $matched['coding_code'],
                    'display' => $matched['coding_display'],
                ]],
                'text' => $alergiRaw,
            ],
            'patient' => [
                'reference' => 'Patient/' . $patRes['id'],
                'display'   => $patRes['name'] ?: $row['nm_pasien'],
            ],
            'encounter' => [
                'reference' => 'Encounter/' . $row['id_encounter'],
                'display'   => "Kunjungan {$row['nm_pasien']} pada tanggal {$row['tgl_registrasi']} {$row['jam_reg']} dengan nomor kunjungan {$row['no_rawat']}",
            ],
            'recordedDate' => $recordedIso,
            'recorder'     => [
                'reference' => 'Practitioner/' . $pracRes['id'],
                'display'   => $pracRes['name'] ?: $nmRec,
            ],
        ];

        $send_res = sendAllergyIntolerance($token, $payload);
        $db_saved = false;
        $db_error = '';
        $id_ai = $send_res['response']['id'] ?? '';

        if ($send_res['success'] && $id_ai !== '') {
            $save_stmt = $koneksi->prepare(
                "INSERT INTO satu_sehat_allergy_intolerance (no_rawat, tgl_perawatan, jam_rawat, status, id_allergy_intolerance)
                 VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE id_allergy_intolerance = VALUES(id_allergy_intolerance)"
            );
            $save_stmt->bind_param("sssss", $row['no_rawat'], $row['tgl_perawatan'], $row['jam_rawat'], $status_rawat, $id_ai);
            if ($save_stmt->execute()) {
                $db_saved = true;
            } else {
                $db_error = $save_stmt->error;
            }
            $save_stmt->close();
        }

        echo json_encode([
            'success'                => $send_res['success'],
            'step'                   => 'send',
            'http_code'              => $send_res['http_code'] ?? null,
            'id_allergy_intolerance' => $id_ai,
            'message'                => $send_res['message'],
            'response'               => $send_res['response'] ?? null,
            'payload_sent'           => $payload,
            'db_saved'               => $db_saved,
            'db_error'               => $db_error,
        ], JSON_UNESCAPED_UNICODE);
        exit();
    }

    // 3. Kirim manual dari Form / JSON Editor
    if ($_POST['action'] === 'kirim_alergi') {
        $payload_raw = $_POST['payload'] ?? '';
        $no_rawat = trim($_POST['no_rawat'] ?? '');
        $tgl_perawatan = trim($_POST['tgl_perawatan'] ?? '');
        $jam_rawat = trim($_POST['jam_rawat'] ?? '');
        $status_rawat = trim($_POST['status_rawat'] ?? 'Ralan');
        if (!in_array($status_rawat, ['Ralan', 'Ranap'], true)) $status_rawat = 'Ralan';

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

        $send_res = sendAllergyIntolerance($token_res['token'], $payload_decoded);
        $db_saved = false;
        $db_error = '';
        $id_ai = $send_res['response']['id'] ?? '';

        if ($send_res['success'] && $id_ai !== '' && $no_rawat !== '') {
            if ($tgl_perawatan === '' || $jam_rawat === '') {
                $recDt = $payload_decoded['recordedDate'] ?? '';
                $tgl_perawatan = date('Y-m-d');
                $jam_rawat = date('H:i:s');
                if ($recDt !== '') {
                    try {
                        $dt = new DateTime($recDt);
                        $tgl_perawatan = $dt->format('Y-m-d');
                        $jam_rawat = $dt->format('H:i:s');
                    } catch (Exception $e) {}
                }
            }
            $save_stmt = $koneksi->prepare(
                "INSERT INTO satu_sehat_allergy_intolerance (no_rawat, tgl_perawatan, jam_rawat, status, id_allergy_intolerance)
                 VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE id_allergy_intolerance = VALUES(id_allergy_intolerance)"
            );
            $save_stmt->bind_param("sssss", $no_rawat, $tgl_perawatan, $jam_rawat, $status_rawat, $id_ai);
            if ($save_stmt->execute()) {
                $db_saved = true;
            } else {
                $db_error = $save_stmt->error;
            }
            $save_stmt->close();
        }

        echo json_encode([
            'success'      => $send_res['success'],
            'step'         => 'send',
            'http_code'    => $send_res['http_code'] ?? null,
            'message'      => $send_res['message'],
            'response'     => $send_res['response'] ?? null,
            'payload_sent' => $payload_decoded,
            'db_saved'     => $db_saved,
            'db_error'     => $db_error,
        ], JSON_UNESCAPED_UNICODE);
        exit();
    }

    if ($_POST['action'] === 'cari_pasien_nik') {
        $nik = trim($_POST['nik'] ?? '');
        if (!preg_match('/^\d{16}$/', $nik)) {
            echo json_encode(['success' => false, 'message' => 'NIK harus 16 digit angka.']);
            exit();
        }
        $token_res = getSatuSehatToken();
        if (!$token_res['success']) {
            echo json_encode(['success' => false, 'message' => 'Gagal mendapatkan token: ' . $token_res['message']]);
            exit();
        }
        echo json_encode(searchPatientByNIK($token_res['token'], $nik), JSON_UNESCAPED_UNICODE);
        exit();
    }

    if ($_POST['action'] === 'cari_nakes_nik') {
        $nik = trim($_POST['nik'] ?? '');
        if (!preg_match('/^\d{16}$/', $nik)) {
            echo json_encode(['success' => false, 'message' => 'NIK harus 16 digit angka.']);
            exit();
        }
        $token_res = getSatuSehatToken();
        if (!$token_res['success']) {
            echo json_encode(['success' => false, 'message' => 'Gagal mendapatkan token: ' . $token_res['message']]);
            exit();
        }
        echo json_encode(searchPractitionerByNIK($token_res['token'], $nik), JSON_UNESCAPED_UNICODE);
        exit();
    }

    if ($_POST['action'] === 'clear_token') {
        unset($_SESSION['satu_sehat_token'], $_SESSION['satu_sehat_token_expires'], $_SESSION['ss_ihs_patient'], $_SESSION['ss_ihs_practitioner']);
        echo json_encode(['success' => true, 'message' => 'Cache access token & IHS SATUSEHAT berhasil dibersihkan.']);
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
    $url = $URLAUTHSATUSEHAT . "/accesstoken?grant_type=client_credentials";
    $postData = http_build_query(['client_id' => $CLIENTID, 'client_secret' => $CLIENTSECRET]);
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/x-www-form-urlencoded']);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    $response = curl_exec($ch);
    $curl_error = curl_error($ch);
    curl_close($ch);
    if ($response === false) return ['success' => false, 'message' => 'Curl Error: ' . $curl_error];
    $data = json_decode($response, true);
    if (isset($data['access_token'])) {
        $_SESSION['satu_sehat_token'] = $data['access_token'];
        $_SESSION['satu_sehat_token_expires'] = time() + (isset($data['expires_in']) ? intval($data['expires_in']) : 3600);
        return ['success' => true, 'token' => $data['access_token'], 'cached' => false, 'response' => $data];
    }
    return ['success' => false, 'message' => 'Gagal mendapatkan token. Respons: ' . $response, 'response' => $data];
}

function sendAllergyIntolerance($token, $payload) {
    global $URLFHIRSATUSEHAT;
    $url = $URLFHIRSATUSEHAT . "/AllergyIntolerance";
    $payload_string = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload_string);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Authorization: Bearer ' . $token, 'Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    curl_close($ch);
    if ($response === false) return ['success' => false, 'http_code' => 0, 'message' => 'Curl Error: ' . $curl_error];
    $data = json_decode($response, true);
    if ($http_code == 201 || $http_code == 200) {
        return ['success' => true, 'http_code' => $http_code, 'message' => 'Resource AllergyIntolerance berhasil terkirim ke SATUSEHAT.', 'response' => $data];
    }
    $err_msg = 'Gagal mengirim data AllergyIntolerance. Kode HTTP: ' . $http_code;
    if (isset($data['issue'][0]['diagnostics'])) $err_msg .= ' | Detail: ' . $data['issue'][0]['diagnostics'];
    elseif (isset($data['issue'][0]['details']['text'])) $err_msg .= ' | Detail: ' . $data['issue'][0]['details']['text'];
    return ['success' => false, 'http_code' => $http_code, 'message' => $err_msg, 'response' => $data];
}

function searchPatientByNIK($token, $nik) {
    global $URLFHIRSATUSEHAT;
    if (isset($_SESSION['ss_ihs_patient'][$nik])) return $_SESSION['ss_ihs_patient'][$nik];
    $url = $URLFHIRSATUSEHAT . "/Patient?identifier=https://fhir.kemkes.go.id/id/nik|" . urlencode($nik);
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Authorization: Bearer ' . $token]);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    curl_close($ch);
    if ($response === false) return ['success' => false, 'message' => 'Curl Error: ' . $curl_error];
    $data = json_decode($response, true);
    if ($http_code == 200 && isset($data['entry'][0]['resource'])) {
        $p = $data['entry'][0]['resource'];
        $name = $p['name'][0]['text'] ?? (isset($p['name'][0]['given']) ? trim(implode(' ', $p['name'][0]['given']) . ' ' . ($p['name'][0]['family'] ?? '')) : '');
        $found = ['success' => true, 'id' => $p['id'] ?? '', 'name' => $name, 'response' => $data];
        $_SESSION['ss_ihs_patient'][$nik] = $found;
        return $found;
    }
    return ['success' => false, 'message' => 'Pasien NIK ' . $nik . ' tidak ditemukan di SATUSEHAT.'];
}

function searchPractitionerByNIK($token, $nik) {
    global $URLFHIRSATUSEHAT;
    if (isset($_SESSION['ss_ihs_practitioner'][$nik])) return $_SESSION['ss_ihs_practitioner'][$nik];
    $url = $URLFHIRSATUSEHAT . "/Practitioner?identifier=https://fhir.kemkes.go.id/id/nik|" . urlencode($nik);
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Authorization: Bearer ' . $token]);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    curl_close($ch);
    if ($response === false) return ['success' => false, 'message' => 'Curl Error: ' . $curl_error];
    $data = json_decode($response, true);
    if ($http_code == 200 && isset($data['entry'][0]['resource'])) {
        $p = $data['entry'][0]['resource'];
        $name = $p['name'][0]['text'] ?? (isset($p['name'][0]['given']) ? trim(implode(' ', $p['name'][0]['given']) . ' ' . ($p['name'][0]['family'] ?? '')) : '');
        $found = ['success' => true, 'id' => $p['id'] ?? '', 'name' => $name, 'response' => $data];
        $_SESSION['ss_ihs_practitioner'][$nik] = $found;
        return $found;
    }
    return ['success' => false, 'message' => 'Nakes NIK ' . $nik . ' tidak ditemukan di SATUSEHAT.'];
}

$default_datetime = date('Y-m-d\TH:i');
$default_tgl1 = date('Y-m-d', strtotime('-30 days'));
$default_tgl2 = date('Y-m-d');
$alergi_presets = loadAlergiMappings();
?>
<?php
$page_title = "Kirim Alergi (AllergyIntolerance) SATUSEHAT";
$current_page = "alergi";
include 'layout/header.php';
?>
<style>
        :root {
            --primary: #0d9488;
            --primary-hover: #0f766e;
            --bg-main: #f8fafc;
            --bg-card: #ffffff;
            --border: #e2e8f0;
            --text-main: #0f172a;
            --text-muted: #64748b;
            --success: #10b981;
            --error: #ef4444;
            --radius: 12px;
            --transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Inter', sans-serif; background-color: var(--bg-main); color: var(--text-main); line-height: 1.5; padding-bottom: 60px; }
        .btn-outline { display: inline-flex; align-items: center; gap: 8px; padding: 8px 16px; border: 1px solid var(--border); border-radius: 8px; background: transparent; color: var(--text-muted); font-size: 14px; font-weight: 500; cursor: pointer; transition: var(--transition); }
        .btn-outline:hover { border-color: var(--text-muted); color: var(--text-main); background: var(--bg-main); }
        .main-container { max-width: 1400px; margin: 30px auto; padding: 0 20px; }
        .page-title-section { margin-bottom: 22px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px; }
        .page-title-section h1 { font-size: 24px; font-weight: 700; color: var(--text-main); display: flex; align-items: center; gap: 10px; }
        .page-title-section h1 i { color: var(--primary); }
        .connection-status-pill { display: inline-flex; align-items: center; gap: 8px; padding: 6px 12px; background: #dcfce7; color: #15803d; border-radius: 30px; font-size: 13px; font-weight: 600; }

        .simrs-card { background: var(--bg-card); border: 1px solid var(--border); border-radius: var(--radius); box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.05); margin-bottom: 25px; overflow: hidden; }
        .simrs-card-header { background: #f8fafc; border-bottom: 1px solid var(--border); padding: 16px 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; }
        .simrs-card-title { font-size: 16px; font-weight: 700; display: flex; align-items: center; gap: 8px; }
        .simrs-card-title i { color: var(--primary); }
        .stat-pills { display: flex; flex-wrap: wrap; gap: 8px; }
        .stat-pill { font-size: 12px; font-weight: 600; padding: 4px 10px; border-radius: 999px; background: #f1f5f9; color: #334155; }
        .stat-pill.blue  { background: #dbeafe; color: #1d4ed8; }
        .stat-pill.teal  { background: #ccfbf1; color: #0f766e; }
        .stat-pill.green { background: #dcfce7; color: #15803d; }
        .stat-pill.amber { background: #fef3c7; color: #b45309; }
        .stat-pill.red   { background: #fee2e2; color: #b91c1c; }

        .filter-bar { padding: 14px 20px; border-bottom: 1px solid var(--border); display: flex; flex-wrap: wrap; align-items: flex-end; gap: 12px; background: #fff; }
        .filter-field { display: flex; flex-direction: column; gap: 4px; }
        .filter-field label { font-size: 11px; font-weight: 600; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.03em; }
        .filter-field input, .filter-field select { padding: 8px 10px; border: 1px solid var(--border); border-radius: 8px; font-size: 13px; background: #fafafa; color: var(--text-main); outline: none; }
        .filter-field input:focus, .filter-field select:focus { border-color: var(--primary); background: #fff; }

        .table-wrap { max-height: 420px; overflow: auto; }
        .alergi-table { width: 100%; border-collapse: collapse; font-size: 13px; }
        .alergi-table th { position: sticky; top: 0; background: #f8fafc; color: #475569; font-weight: 600; font-size: 11px; text-transform: uppercase; letter-spacing: 0.03em; text-align: left; padding: 10px 12px; border-bottom: 1px solid var(--border); z-index: 2; }
        .alergi-table td { padding: 10px 12px; border-bottom: 1px solid #f1f5f9; vertical-align: top; }
        .alergi-table tr:hover { background: #f8fafc; }

        .badge { display: inline-flex; align-items: center; gap: 4px; padding: 2px 7px; border-radius: 6px; font-size: 11px; font-weight: 600; white-space: nowrap; }
        .badge-ok    { background: #dcfce7; color: #166534; }
        .badge-warn  { background: #fef3c7; color: #92400e; }
        .badge-err   { background: #fee2e2; color: #991b1b; }
        .badge-info  { background: #e0f2fe; color: #075985; }
        .badge-med   { background: #ede9fe; color: #6d28d9; }
        .badge-food  { background: #ffedd5; color: #c2410c; }
        .badge-env   { background: #cffafe; color: #0e7490; }
        .badge-muted { background: #f1f5f9; color: #475569; }

        .btn-sm { padding: 5px 10px; border-radius: 6px; font-size: 12px; font-weight: 600; border: 1px solid var(--border); background: #fff; color: var(--text-main); cursor: pointer; display: inline-flex; align-items: center; gap: 5px; transition: var(--transition); }
        .btn-sm:hover { background: #f1f5f9; }
        .btn-sm.primary { background: var(--primary); border-color: var(--primary); color: #fff; }
        .btn-sm.primary:hover { background: var(--primary-hover); }
        .btn-sm:disabled { opacity: 0.45; cursor: not-allowed; }
        .batch-banner { display: none; padding: 10px 20px; background: #f0fdfa; border-bottom: 1px solid #99f6e4; color: #115e59; font-size: 13px; font-weight: 500; align-items: center; justify-content: space-between; }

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
        .btn-primary { background: var(--primary); color: #fff; border: none; padding: 10px 20px; border-radius: 8px; font-weight: 600; font-size: 13px; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; box-shadow: 0 4px 10px rgba(13, 148, 136, 0.2); transition: var(--transition); }
        .btn-primary:hover { background: var(--primary-hover); transform: translateY(-1px); }
        .btn-primary:disabled { opacity: 0.55; cursor: not-allowed; transform: none; }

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
            <h1><i class="fa-solid fa-hand-dots"></i> Kirim Alergi (AllergyIntolerance)</h1>
            <p style="color: var(--text-muted); margin-top: 4px; font-size: 14px;">
                Memantau &amp; mengirim riwayat alergi pasien dari <code>pemeriksaan_ralan</code> &amp; <code>pemeriksaan_ranap</code> (otomatis filter kalimat negasi &amp; fallback recorder DPJP).
            </p>
        </div>
        <div class="header-actions">
            <span class="connection-status-pill"><i class="fa-solid fa-circle-check"></i> SATUSEHAT Connected</span>
            <button type="button" class="btn-outline" onclick="clearTokenCache()"><i class="fa-solid fa-arrows-rotate"></i> Reset Token</button>
        </div>
    </div>

    <!-- SIMRS Allergy List Card -->
    <div class="simrs-card">
        <div class="simrs-card-header">
            <div class="simrs-card-title">
                <i class="fa-solid fa-table-list"></i>
                Daftar Alergi Pasien SIMRS (Ralan &amp; Ranap)
            </div>
            <div class="stat-pills">
                <span class="stat-pill blue" id="stat-mapping">Kamus Keyword: -</span>
                <span class="stat-pill" id="stat-total">Total Alergi: 0</span>
                <span class="stat-pill teal" id="stat-siap">Siap Kirim: 0</span>
                <span class="stat-pill green" id="stat-terkirim">Terkirim: 0</span>
                <span class="stat-pill amber" id="stat-unmatched">Belum Masuk Kamus: 0</span>
            </div>
        </div>

        <div class="filter-bar">
            <div class="filter-field">
                <label for="f_jenis">Jenis Layanan</label>
                <select id="f_jenis">
                    <option value="all">Semua (Ralan &amp; Ranap)</option>
                    <option value="Ralan">Ralan</option>
                    <option value="Ranap">Ranap</option>
                </select>
            </div>
            <div class="filter-field">
                <label for="f_tgl1">Tgl Pemeriksaan Dari</label>
                <input type="date" id="f_tgl1" value="<?php echo $default_tgl1; ?>">
            </div>
            <div class="filter-field">
                <label for="f_tgl2">Sampai</label>
                <input type="date" id="f_tgl2" value="<?php echo $default_tgl2; ?>">
            </div>
            <div class="filter-field">
                <label for="f_status">Status Kirim</label>
                <select id="f_status">
                    <option value="all">Semua</option>
                    <option value="belum">Belum Terkirim</option>
                    <option value="terkirim">Sudah Terkirim</option>
                </select>
            </div>
            <div class="filter-field">
                <label for="f_map">Kecocokan Kamus</label>
                <select id="f_map">
                    <option value="all">Semua Alergi Nyata</option>
                    <option value="matched">Cocok Kamus</option>
                    <option value="unmatched">Belum Cocok Kamus</option>
                </select>
            </div>
            <div class="filter-field" style="flex: 1; min-width: 160px;">
                <label for="f_search">Cari Pasien / No.Rawat / Teks Alergi</label>
                <input type="text" id="f_search" placeholder="Nama, RM, No.Rawat, ceftriaxone...">
            </div>
            <button type="button" class="btn-primary" onclick="loadAlergiList()"><i class="fa-solid fa-magnifying-glass"></i> Muat Data</button>
            <button type="button" class="btn-outline" id="btn-send-batch" onclick="sendAllReady()" disabled>
                <i class="fa-solid fa-bolt"></i> Kirim Semua Siap Kirim (<span id="ready-count-btn">0</span>)
            </button>
        </div>

        <div class="batch-banner" id="batch-banner">
            <span id="batch-progress-text">Memproses...</span>
        </div>

        <div class="table-wrap">
            <table class="alergi-table">
                <thead>
                    <tr>
                        <th>Tgl &amp; No. Rawat</th>
                        <th>Pasien &amp; Unit</th>
                        <th>Teks Alergi SIMRS &amp; Mapping</th>
                        <th>Kelengkapan Syarat</th>
                        <th>Status SATUSEHAT</th>
                        <th style="width: 155px;">Aksi</th>
                    </tr>
                </thead>
                <tbody id="alergi-table-body">
                    <tr><td colspan="6" style="text-align:center; padding:24px; color: var(--text-muted);"><i class="fa-solid fa-spinner fa-spin"></i> Memuat data alergi...</td></tr>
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
                    <span style="font-size: 12px; color: var(--text-muted); font-weight: 500;">Org ID: <code style="background: #e2e8f0; padding: 2px 5px; border-radius: 4px;"><?php echo htmlspecialchars($ORGANIZATIONID); ?></code></span>
                </div>
            </div>

            <div class="card-body-scrollable" id="tab-form-content">
                <form id="alergi-form">
                    <div class="section-divider">Data Pasien</div>
                    <div class="form-group full-width">
                        <label class="form-label">Cari IHS Pasien via NIK</label>
                        <div style="display: flex; gap: 10px;">
                            <input type="text" id="nik_lookup" class="form-input" placeholder="16 digit NIK Pasien" maxlength="16" style="flex: 1;">
                            <button type="button" class="btn-primary" id="btn-nik-lookup" onclick="lookupPatientByNIK()" style="padding: 9px 16px; box-shadow: none;"><i class="fa-solid fa-magnifying-glass"></i> Cari IHS</button>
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

                    <div class="section-divider">Detail Alergi (AllergyIntolerance)</div>
                    <div class="form-group">
                        <label class="form-label" for="preset_alergi">Pilih Cepat dari Kamus Alergi (Opsional)</label>
                        <select id="preset_alergi" class="form-input" onchange="applyPreset()">
                            <option value="">-- Pilih preset untuk isi kode otomatis --</option>
                            <?php foreach ($alergi_presets as $idx => $p): ?>
                                <option value="<?php echo $idx; ?>">[<?php echo htmlspecialchars($p['category']); ?>] <?php echo htmlspecialchars($p['keyword'] . ' -> ' . $p['coding_code'] . ' (' . $p['coding_display'] . ')'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="category">Kategori</label>
                            <select id="category" class="form-input">
                                <option value="medication">medication (Obat)</option>
                                <option value="food">food (Makanan)</option>
                                <option value="environment">environment (Lingkungan)</option>
                                <option value="biologic">biologic (Biologis)</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="alergi_text">Teks Keterangan Alergi (code.text)</label>
                            <input type="text" id="alergi_text" class="form-input" placeholder="Contoh: ceftriaxone / udang">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="code_system">Coding System (SNOMED / KFA)</label>
                            <input type="text" id="code_system" class="form-input" value="http://snomed.info/sct">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="code_value">Kode Alergen</label>
                            <input type="text" id="code_value" class="form-input" placeholder="Contoh: 372670001">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="code_display">Display Alergen</label>
                            <input type="text" id="code_display" class="form-input" placeholder="Contoh: Ceftriaxone">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="recorded_date">Waktu Pencatatan (recordedDate)</label>
                            <input type="datetime-local" id="recorded_date" class="form-input" value="<?php echo $default_datetime; ?>">
                        </div>
                    </div>

                    <div class="section-divider">Referensi Encounter &amp; Pencatat (Recorder)</div>
                    <div class="form-group">
                        <label class="form-label" for="encounter_id">ID Encounter SATUSEHAT</label>
                        <input type="text" id="encounter_id" class="form-input" placeholder="Encounter UUID">
                    </div>
                    <div class="form-group full-width">
                        <label class="form-label">Cari IHS Petugas / Dokter via NIK</label>
                        <div style="display: flex; gap: 10px;">
                            <input type="text" id="nik_nakes_lookup" class="form-input" placeholder="16 digit NIK Petugas/DPJP" maxlength="16" style="flex: 1;">
                            <button type="button" class="btn-primary" id="btn-nik-nakes-lookup" onclick="lookupPractitionerByNIK()" style="padding: 9px 16px; box-shadow: none;"><i class="fa-solid fa-magnifying-glass"></i> Cari Nakes</button>
                        </div>
                        <div id="nik-nakes-lookup-feedback" style="font-size: 12px; margin-top: 5px; font-weight: 500;"></div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="recorder_id">ID Praktisi (Recorder IHS)</label>
                            <input type="text" id="recorder_id" class="form-input" placeholder="Practitioner IHS">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="recorder_name">Nama Petugas / Dokter</label>
                            <input type="text" id="recorder_name" class="form-input" placeholder="Nama Petugas/Dokter">
                        </div>
                    </div>

                    <div class="section-divider">Bridging SIMRS Lokal (satu_sehat_allergy_intolerance)</div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="no_rawat">Nomor Rawat</label>
                            <input type="text" id="no_rawat" class="form-input" placeholder="2026/12/26/000001">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="status_rawat">Status Rawat</label>
                            <select id="status_rawat" class="form-input">
                                <option value="Ralan">Ralan</option>
                                <option value="Ranap">Ranap</option>
                            </select>
                        </div>
                    </div>
                    <input type="hidden" id="tgl_perawatan_db" value="">
                    <input type="hidden" id="jam_rawat_db" value="">
                </form>
            </div>

            <div class="json-editor-container" id="tab-json-content" style="display: none;">
                <textarea id="raw_json_textarea" class="json-textarea" spellcheck="false"></textarea>
            </div>
        </div>

        <div class="workspace-card">
            <div class="card-header-tabs">
                <div class="tab-btn active"><i class="fa-solid fa-code-compare"></i> Preview FHIR Resource</div>
                <div class="header-actions" style="padding-right: 10px;">
                    <button class="btn-outline" style="padding: 4px 8px; font-size: 12px;" onclick="copyJSONToClipboard()"><i class="fa-regular fa-copy"></i> Salin JSON</button>
                </div>
            </div>
            <div class="card-body-scrollable" style="background: #0b0f19; padding: 0;">
                <pre style="margin: 0; padding: 20px; font-family: 'Fira Code', monospace; font-size: 13px; line-height: 1.6; color: #a9b2c3; overflow-x: auto;" id="live-json-preview"></pre>
            </div>
            <div class="preview-actions-bar">
                <button type="button" class="btn-primary" id="btn-submit-fhir" onclick="submitToSatuSehat()"><i class="fa-solid fa-paper-plane"></i> Kirim ke SATUSEHAT</button>
            </div>
            <div class="card-body-scrollable" id="console-output" style="display: none; background: #0f172a; border-top: 2px solid var(--border); max-height: 350px;">
                <div class="console-body">
                    <div class="stepper">
                        <div class="step-item" id="step-auth"><span class="step-icon"><i class="fa-solid fa-key"></i></span><span>Langkah 1: Otorisasi &amp; Token...</span></div>
                        <div class="step-item" id="step-validate"><span class="step-icon"><i class="fa-solid fa-check-double"></i></span><span>Langkah 2: Validasi Format FHIR...</span></div>
                        <div class="step-item" id="step-send"><span class="step-icon"><i class="fa-solid fa-cloud-arrow-up"></i></span><span>Langkah 3: Kirim ke Endpoint AllergyIntolerance...</span></div>
                        <div class="step-item" id="step-db"><span class="step-icon"><i class="fa-solid fa-database"></i></span><span id="step-db-text">Langkah 4: Simpan ke satu_sehat_allergy_intolerance...</span></div>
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
    const organizationId = <?php echo json_encode($ORGANIZATIONID); ?>;
    const alergiPresets = <?php echo json_encode($alergi_presets, JSON_UNESCAPED_UNICODE); ?>;
    const rawJsonTextarea = document.getElementById('raw_json_textarea');
    const liveJsonPreview = document.getElementById('live-json-preview');

    function escHtml(s) {
        return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }

    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('#alergi-form input, #alergi-form select').forEach(el => {
            el.addEventListener('input', updateJSONFromForm);
            el.addEventListener('change', updateJSONFromForm);
        });
        rawJsonTextarea.addEventListener('input', () => { if (currentTab === 'json') liveJsonPreview.textContent = rawJsonTextarea.value; });
        document.getElementById('f_search').addEventListener('keypress', e => { if (e.key === 'Enter') { e.preventDefault(); loadAlergiList(); } });
        updateJSONFromForm();
        loadAlergiList();
    });

    function applyPreset() {
        const idx = document.getElementById('preset_alergi').value;
        if (idx === '' || !alergiPresets[idx]) return;
        const p = alergiPresets[idx];
        document.getElementById('category').value = p.category || 'medication';
        document.getElementById('code_system').value = p.coding_system || 'http://snomed.info/sct';
        document.getElementById('code_value').value = p.coding_code || '';
        document.getElementById('code_display').value = p.coding_display || '';
        if (!document.getElementById('alergi_text').value.trim()) {
            document.getElementById('alergi_text').value = p.text || p.keyword;
        }
        updateJSONFromForm();
    }

    function loadAlergiList() {
        const tbody = document.getElementById('alergi-table-body');
        tbody.innerHTML = '<tr><td colspan="6" style="text-align:center; padding:24px; color: var(--text-muted);"><i class="fa-solid fa-spinner fa-spin"></i> Memuat data alergi...</td></tr>';

        const fd = new FormData();
        fd.append('action', 'load_alergi_list');
        fd.append('jenis', document.getElementById('f_jenis').value);
        fd.append('tgl1', document.getElementById('f_tgl1').value);
        fd.append('tgl2', document.getElementById('f_tgl2').value);
        fd.append('status_kirim', document.getElementById('f_status').value);
        fd.append('filter_map', document.getElementById('f_map').value);
        fd.append('search', document.getElementById('f_search').value.trim());

        fetch('satu_sehat_kirim_alergi.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(r => r.json())
        .then(data => {
            if (!data.success) {
                tbody.innerHTML = `<tr><td colspan="6" style="text-align:center; padding:20px; color: var(--error);">❌ ${escHtml(data.message)}</td></tr>`;
                return;
            }
            loadedRows = data.rows || [];
            const s = data.summary || {};
            document.getElementById('stat-mapping').textContent = `Kamus Keyword: ${data.mapping_count ?? 0}`;
            document.getElementById('stat-total').textContent = `Total Alergi: ${s.total ?? 0}`;
            document.getElementById('stat-siap').textContent = `Siap Kirim: ${s.siap_kirim ?? 0}`;
            document.getElementById('stat-terkirim').textContent = `Terkirim: ${s.terkirim ?? 0}`;
            document.getElementById('stat-unmatched').textContent = `Belum Masuk Kamus: ${s.unmatched ?? 0}`;
            document.getElementById('ready-count-btn').textContent = s.siap_kirim ?? 0;
            document.getElementById('btn-send-batch').disabled = ((s.siap_kirim ?? 0) <= 0);

            if (loadedRows.length === 0) {
                tbody.innerHTML = '<tr><td colspan="6" style="text-align:center; padding:24px; color: var(--text-muted);">Tidak ada data alergi nyata pada filter ini.</td></tr>';
                return;
            }

            tbody.innerHTML = loadedRows.map((row, idx) => {
                const catClass = row.map_category === 'food' ? 'badge-food' : (row.map_category === 'environment' ? 'badge-env' : 'badge-med');
                const mapHtml = row.is_matched
                    ? `<span class="badge ${catClass}">${escHtml(row.map_category)}</span> <span style="font-size:11px; color:var(--primary); font-weight:600;">${escHtml(row.map_code)} — ${escHtml(row.map_display)}</span>`
                    : `<span class="badge badge-warn"><i class="fa-solid fa-triangle-exclamation"></i> Belum cocok kamus (bisa Muat ke Form)</span>`;

                const encBadge = row.has_encounter
                    ? `<span class="badge badge-ok"><i class="fa-solid fa-check"></i> Encounter</span>`
                    : `<span class="badge badge-err"><i class="fa-solid fa-xmark"></i> Encounter</span>`;
                const nikBadge = row.has_nik_pasien
                    ? `<span class="badge badge-ok"><i class="fa-solid fa-check"></i> NIK Pasien</span>`
                    : `<span class="badge badge-err"><i class="fa-solid fa-xmark"></i> NIK Pasien</span>`;
                const recBadge = row.has_recorder
                    ? `<span class="badge badge-ok" title="${escHtml(row.nm_recorder)}"><i class="fa-solid fa-check"></i> ${escHtml(row.recorder_source)}</span>`
                    : `<span class="badge badge-err"><i class="fa-solid fa-xmark"></i> NIK Petugas/DPJP</span>`;

                let statusHtml = '';
                if (row.is_sent) {
                    statusHtml = `<span class="badge badge-ok"><i class="fa-solid fa-circle-check"></i> Terkirim</span>
                                  <div style="font-size:11px; color:var(--text-muted); margin-top:4px; word-break:break-all;"><code>${escHtml(row.id_allergy_intolerance)}</code></div>`;
                } else if (row.ready) {
                    statusHtml = `<span class="badge badge-info"><i class="fa-solid fa-paper-plane"></i> Siap Kirim</span>`;
                } else {
                    statusHtml = `<span class="badge badge-warn"><i class="fa-solid fa-clock"></i> Syarat Kurang</span>
                                  <div style="font-size:11px; color:#b45309; margin-top:3px;">${escHtml((row.missing_reasons || []).join(', '))}</div>`;
                }

                return `
                    <tr>
                        <td>
                            <div style="font-weight:600;">${escHtml(row.tgl_perawatan)} <span style="color:var(--text-muted); font-weight:400;">${escHtml(row.jam_rawat)}</span></div>
                            <div style="font-size:12px;"><code>${escHtml(row.no_rawat)}</code></div>
                            <div style="margin-top:3px;"><span class="badge badge-muted">${escHtml(row.status_rawat)}</span></div>
                        </td>
                        <td>
                            <div style="font-weight:600;">${escHtml(row.nm_pasien)}</div>
                            <div style="font-size:12px; color:var(--text-muted);">RM: ${escHtml(row.no_rkm_medis)} | NIK: ${escHtml(row.no_ktp || '-')}</div>
                            <div style="font-size:12px; color:#475569; margin-top:2px;">${escHtml(row.nm_poli)} &bull; ${escHtml(row.nm_recorder || '-')}</div>
                        </td>
                        <td>
                            <div style="font-weight:600; margin-bottom:4px;">"${escHtml(row.alergi)}"</div>
                            <div>${mapHtml}</div>
                        </td>
                        <td><div style="display:flex; flex-wrap:wrap; gap:4px;">${encBadge} ${nikBadge} ${recBadge}</div></td>
                        <td id="alergi-status-${idx}">${statusHtml}</td>
                        <td>
                            <div style="display:flex; flex-direction:column; gap:5px;">
                                <button type="button" class="btn-sm" onclick="loadRowToForm(${idx})"><i class="fa-solid fa-arrow-down-to-bracket"></i> Muat ke Form</button>
                                ${(!row.is_sent && !row.has_encounter && row.has_nik_pasien && row.has_recorder) ? `
                                <button type="button" class="btn-sm" id="btn-enc-row-${idx}" onclick="sendEncounterForRow(${idx})" style="border-color:#0284c7; color:#0369a1;"><i class="fa-solid fa-user-nurse"></i> Kirim Encounter</button>` : ''}
                                ${!row.is_sent ? `
                                <button type="button" class="btn-sm primary" id="btn-kirim-row-${idx}" onclick="sendSingleRow(${idx})" ${row.ready ? '' : 'disabled'}><i class="fa-solid fa-paper-plane"></i> Kirim</button>` : ''}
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

        document.getElementById('category').value = row.map_category || 'medication';
        document.getElementById('alergi_text').value = row.alergi || '';
        document.getElementById('code_system').value = row.map_system || 'http://snomed.info/sct';
        document.getElementById('code_value').value = row.map_code || '';
        document.getElementById('code_display').value = row.map_display || '';
        document.getElementById('recorded_date').value = `${row.tgl_perawatan}T${(row.jam_rawat || '00:00:00').substring(0, 5)}`;

        document.getElementById('encounter_id').value = row.id_encounter || '';
        document.getElementById('nik_nakes_lookup').value = row.ktp_recorder || '';
        document.getElementById('recorder_id').value = '';
        document.getElementById('recorder_name').value = row.nm_recorder || '';

        document.getElementById('no_rawat').value = row.no_rawat || '';
        document.getElementById('status_rawat').value = row.status_rawat || 'Ralan';
        document.getElementById('tgl_perawatan_db').value = row.tgl_perawatan || '';
        document.getElementById('jam_rawat_db').value = row.jam_rawat || '';

        updateJSONFromForm();
        document.getElementById('editor-workspace').scrollIntoView({ behavior: 'smooth', block: 'start' });

        if (row.has_nik_pasien) lookupPatientByNIK();
        if (row.has_recorder) lookupPractitionerByNIK();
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
            setStepStatus('step-validate', 'success');
            setStepStatus('step-auth', 'success');
            setStepStatus('step-send', data.success ? 'success' : 'failed');
            setStepStatus('step-db', (data.db_saved || data.already_exists) ? 'success' : 'failed');
            if (data.success) {
                showConsoleSuccess('Encounter terkirim (ID: ' + (data.id_encounter || '-') + ').', data.http_code || 201, data.response || { id_encounter: data.id_encounter });
                loadAlergiList();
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
        const statusCell = document.getElementById(`alergi-status-${idx}`);
        if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Mengirim...'; }

        const fd = new FormData();
        fd.append('action', 'kirim_alergi_otomatis');
        fd.append('no_rawat', row.no_rawat);
        fd.append('tgl_perawatan', row.tgl_perawatan);
        fd.append('jam_rawat', row.jam_rawat);
        fd.append('status_rawat', row.status_rawat);

        try {
            const res = await fetch('satu_sehat_kirim_alergi.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const data = await res.json();
            if (!silent) {
                document.getElementById('console-output').style.display = 'block';
                resetSteps();
                setStepStatus('step-validate', 'success');
                setStepStatus('step-auth', data.step === 'token' && !data.success ? 'failed' : 'success');
                setStepStatus('step-send', data.success ? 'success' : 'failed');
                setStepStatus('step-db', data.db_saved ? 'success' : 'failed');
                if (data.payload_sent) liveJsonPreview.textContent = JSON.stringify(data.payload_sent, null, 2);
                if (data.success) showConsoleSuccess(data.message + (data.db_saved ? ' & Tersimpan di satu_sehat_allergy_intolerance.' : ''), data.http_code, data.response);
                else showConsoleError(data.message, data.http_code, data.response);
            }
            if (data.success) {
                row.is_sent = true; row.ready = false; row.id_allergy_intolerance = data.id_allergy_intolerance || '';
                if (statusCell) statusCell.innerHTML = `<span class="badge badge-ok"><i class="fa-solid fa-circle-check"></i> Terkirim</span><div style="font-size:11px; color:var(--text-muted); margin-top:4px; word-break:break-all;"><code>${escHtml(row.id_allergy_intolerance)}</code></div>`;
                if (btn) btn.remove();
                if (!silent) loadAlergiList();
                return true;
            } else {
                if (statusCell) statusCell.innerHTML = `<span class="badge badge-err"><i class="fa-solid fa-xmark"></i> Gagal</span><div style="font-size:11px; color:#991b1b; margin-top:3px;">${escHtml(data.message)}</div>`;
                if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fa-solid fa-paper-plane"></i> Kirim'; }
                return false;
            }
        } catch (err) {
            if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fa-solid fa-paper-plane"></i> Kirim'; }
            return false;
        }
    }

    async function sendAllReady() {
        const readyIndices = loadedRows.map((r, i) => r.ready ? i : -1).filter(i => i >= 0);
        if (readyIndices.length === 0) return;
        if (!confirm(`Kirim ${readyIndices.length} data Alergi yang siap kirim ke SATUSEHAT sekarang?`)) return;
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
        progressText.innerHTML = `<i class="fa-solid fa-circle-check"></i> Selesai batch kirim Alergi — Berhasil: <b>${ok}</b>, Gagal: <b>${fail}</b>.`;
        loadAlergiList();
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
        const noRawat = document.getElementById('no_rawat').value.trim();
        const jamDb = document.getElementById('jam_rawat_db').value.trim();
        let recDt = document.getElementById('recorded_date').value;
        if (recDt && recDt.length === 16) recDt += ':' + (jamDb && jamDb.length === 8 ? jamDb.substring(6, 8) : '00') + '+07:00';

        return JSON.stringify({
            resourceType: 'AllergyIntolerance',
            identifier: [{
                system: 'http://sys-ids.kemkes.go.id/allergy/' + organizationId,
                value: noRawat || 'ALLERGY-001'
            }],
            clinicalStatus: { coding: [{ system: 'http://terminology.hl7.org/CodeSystem/allergyintolerance-clinical', code: 'active', display: 'Active' }] },
            verificationStatus: { coding: [{ system: 'http://terminology.hl7.org/CodeSystem/allergyintolerance-verification', code: 'confirmed', display: 'Confirmed' }] },
            category: [document.getElementById('category').value || 'medication'],
            code: {
                coding: [{
                    system: document.getElementById('code_system').value.trim() || 'http://snomed.info/sct',
                    code: document.getElementById('code_value').value.trim(),
                    display: document.getElementById('code_display').value.trim()
                }],
                text: document.getElementById('alergi_text').value.trim()
            },
            patient: {
                reference: 'Patient/' + document.getElementById('patient_id').value.trim(),
                display: document.getElementById('patient_name').value.trim()
            },
            encounter: {
                reference: 'Encounter/' + document.getElementById('encounter_id').value.trim()
            },
            recordedDate: recDt,
            recorder: {
                reference: 'Practitioner/' + document.getElementById('recorder_id').value.trim(),
                display: document.getElementById('recorder_name').value.trim()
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
        fd.append('action', 'kirim_alergi');
        fd.append('payload', payload);
        fd.append('no_rawat', document.getElementById('no_rawat').value.trim());
        fd.append('tgl_perawatan', document.getElementById('tgl_perawatan_db').value.trim());
        fd.append('jam_rawat', document.getElementById('jam_rawat_db').value.trim());
        fd.append('status_rawat', document.getElementById('status_rawat').value);

        const t0 = performance.now();
        fetch('satu_sehat_kirim_alergi.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(r => r.json())
        .then(data => {
            document.getElementById('response-time').textContent = 'Latency: ' + Math.round(performance.now() - t0) + 'ms';
            if (data.step === 'token' && !data.success) { setStepStatus('step-auth', 'failed'); setStepStatus('step-send', 'failed'); setStepStatus('step-db', 'failed'); showConsoleError(data.message, data.http_code || 401, data.response); return; }
            setStepStatus('step-auth', 'success');
            if (data.success) {
                setStepStatus('step-send', 'success');
                setStepStatus('step-db', data.db_saved ? 'success' : 'failed');
                showConsoleSuccess(data.message + (data.db_saved ? ' & Tersimpan di satu_sehat_allergy_intolerance.' : ''), data.http_code, data.response);
                if (data.db_saved) loadAlergiList();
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
        fetch('satu_sehat_kirim_alergi.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(r => r.json()).then(d => alert(d.message));
    }
    function lookupPatientByNIK() {
        const nik = document.getElementById('nik_lookup').value.trim();
        const fb = document.getElementById('nik-lookup-feedback');
        if (!/^\d{16}$/.test(nik)) { fb.style.color = 'var(--error)'; fb.textContent = '⚠️ NIK harus 16 digit.'; return; }
        fb.style.color = 'var(--text-muted)'; fb.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Mencari IHS Pasien...';
        const fd = new FormData(); fd.append('action', 'cari_pasien_nik'); fd.append('nik', nik);
        fetch('satu_sehat_kirim_alergi.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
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
        fetch('satu_sehat_kirim_alergi.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(r => r.json()).then(d => {
            if (d.success) { fb.style.color = 'var(--success)'; fb.textContent = '✅ Ditemukan: ' + d.id; document.getElementById('recorder_id').value = d.id; if (d.name) document.getElementById('recorder_name').value = d.name; updateJSONFromForm(); }
            else { fb.style.color = 'var(--error)'; fb.textContent = '❌ ' + d.message; }
        });
    }
</script>
<?php include 'layout/footer.php'; ?>
