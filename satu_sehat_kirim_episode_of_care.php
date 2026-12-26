<?php
session_start();
require_once 'koneksi.php';

// Ambil Informasi Rumah Sakit (Instansi) dari Database
$query_instansi = "SELECT nama_instansi, logo FROM setting LIMIT 1";
$result_instansi = mysqli_query($koneksi, $query_instansi);
$nama_instansi = "RSUD PRINGSEWU";
$logo_src = "images/logo.png";

if ($result_instansi && ($row_instansi = mysqli_fetch_assoc($result_instansi))) {
    $nama_instansi = $row_instansi['nama_instansi'];
    if (!empty($row_instansi['logo'])) {
        $logo_src = "data:image/png;base64," . base64_encode($row_instansi['logo']);
    }
}

// Handle AJAX Request untuk SATUSEHAT EpisodeOfCare
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');

    // 1. Muat daftar kandidat EpisodeOfCare (ANC & TBC) per pasien unik dari SIMRS
    if ($_POST['action'] === 'load_eoc_list') {
        $tgl1 = trim($_POST['tgl1'] ?? date('Y-m-d', strtotime('-30 days')));
        $tgl2 = trim($_POST['tgl2'] ?? date('Y-m-d'));
        $program = trim($_POST['program'] ?? 'all'); // all | ANC | TB-SO
        $status_kirim = trim($_POST['status_kirim'] ?? 'all'); // all | belum | terkirim
        $search = trim($_POST['search'] ?? '');

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl1)) {
            $tgl1 = date('Y-m-d', strtotime('-30 days'));
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl2)) {
            $tgl2 = date('Y-m-d');
        }

        $ancCond = "(dp.kd_penyakit LIKE 'Z34%' OR dp.kd_penyakit LIKE 'Z35%' OR dp.kd_penyakit LIKE 'Z36%' OR dp.kd_penyakit LIKE 'O%')";
        $tbcCond = "(dp.kd_penyakit LIKE 'A15%' OR dp.kd_penyakit LIKE 'A16%' OR dp.kd_penyakit LIKE 'A17%' OR dp.kd_penyakit LIKE 'A18%' OR dp.kd_penyakit LIKE 'A19%')";

        if ($program === 'ANC') {
            $progFilter = $ancCond;
        } elseif ($program === 'TB-SO' || $program === 'TBC') {
            $progFilter = $tbcCond;
        } else {
            $progFilter = "($ancCond OR $tbcCond)";
        }

        $sql = "SELECT rp.no_rawat, rp.no_rkm_medis, rp.tgl_registrasi, rp.jam_reg,
                       rp.kd_poli, rp.status_lanjut, rp.status_bayar,
                       pas.nm_pasien, IFNULL(pas.no_ktp, '') AS no_ktp,
                       IFNULL(peg.nama, '') AS nm_dokter, IFNULL(peg.no_ktp, '') AS ktp_dokter,
                       IFNULL(pol.nm_poli, rp.kd_poli) AS nm_poli,
                       dp.kd_penyakit, IFNULL(peny.nm_penyakit, dp.kd_penyakit) AS nm_penyakit,
                       CASE WHEN $ancCond THEN 'ANC' ELSE 'TB-SO' END AS program_code,
                       IFNULL(se.id_encounter, '') AS id_encounter,
                       IFNULL(sc.id_condition, '') AS id_condition,
                       IFNULL(eoc.id_encounter, '') AS id_episodeofcare
                FROM reg_periksa rp
                INNER JOIN pasien pas ON pas.no_rkm_medis = rp.no_rkm_medis
                INNER JOIN diagnosa_pasien dp ON dp.no_rawat = rp.no_rawat
                LEFT JOIN penyakit peny ON peny.kd_penyakit = dp.kd_penyakit
                LEFT JOIN pegawai peg ON peg.nik = rp.kd_dokter
                LEFT JOIN poliklinik pol ON pol.kd_poli = rp.kd_poli
                LEFT JOIN satu_sehat_encounter se ON se.no_rawat = rp.no_rawat
                LEFT JOIN satu_sehat_condition sc ON sc.no_rawat = dp.no_rawat AND sc.kd_penyakit = dp.kd_penyakit AND sc.status = dp.status
                LEFT JOIN satu_sehat_episodeofcare eoc ON eoc.no_rawat = rp.no_rawat
                WHERE rp.tgl_registrasi BETWEEN ? AND ?
                  AND $progFilter";

        $types = 'ss';
        $params = [$tgl1, $tgl2];

        if ($search !== '') {
            $like = '%' . $search . '%';
            $sql .= " AND (rp.no_rawat LIKE ? OR rp.no_rkm_medis LIKE ? OR pas.nm_pasien LIKE ? OR dp.kd_penyakit LIKE ? OR peny.nm_penyakit LIKE ?)";
            $types .= 'sssss';
            array_push($params, $like, $like, $like, $like, $like);
        }

        $sql .= " ORDER BY rp.tgl_registrasi ASC, rp.jam_reg ASC, dp.prioritas ASC";

        $stmt = $koneksi->prepare($sql);
        if (!$stmt) {
            echo json_encode(['success' => false, 'message' => 'Query gagal: ' . $koneksi->error]);
            exit();
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();

        // Kelompokkan 1 EpisodeOfCare per (no_rkm_medis, program_code) agar tidak dobel per kunjungan
        $grouped = [];
        $rmList = [];
        while ($r = $res->fetch_assoc()) {
            $key = $r['no_rkm_medis'] . '|' . $r['program_code'];
            $rmList[$r['no_rkm_medis']] = true;

            if (!isset($grouped[$key])) {
                $grouped[$key] = [
                    'no_rawat'         => $r['no_rawat'],
                    'no_rkm_medis'     => $r['no_rkm_medis'],
                    'tgl_registrasi'   => $r['tgl_registrasi'],
                    'jam_reg'          => $r['jam_reg'],
                    'last_tgl'         => $r['tgl_registrasi'],
                    'kd_poli'          => $r['kd_poli'],
                    'nm_poli'          => $r['nm_poli'],
                    'status_lanjut'    => $r['status_lanjut'],
                    'nm_pasien'        => $r['nm_pasien'],
                    'no_ktp'           => trim((string)$r['no_ktp']),
                    'nm_dokter'        => $r['nm_dokter'],
                    'ktp_dokter'       => trim((string)$r['ktp_dokter']),
                    'kd_penyakit'      => $r['kd_penyakit'],
                    'nm_penyakit'      => $r['nm_penyakit'],
                    'program_code'     => $r['program_code'],
                    'program_display'  => ($r['program_code'] === 'ANC') ? 'Antenatal Care' : 'Tuberkulosis Sensitif Obat',
                    'id_encounter'     => trim((string)$r['id_encounter']),
                    'id_condition'     => trim((string)$r['id_condition']),
                    'id_episodeofcare' => trim((string)$r['id_episodeofcare']),
                    'visits'           => [$r['no_rawat'] => true],
                    'icds'             => [$r['kd_penyakit'] => true],
                ];
            } else {
                $grouped[$key]['visits'][$r['no_rawat']] = true;
                $grouped[$key]['icds'][$r['kd_penyakit']] = true;
                if ($r['tgl_registrasi'] > $grouped[$key]['last_tgl']) {
                    $grouped[$key]['last_tgl'] = $r['tgl_registrasi'];
                }
                // Jika kunjungan lain milik pasien ini sudah punya id_episodeofcare, pakai sebagai status terkirim
                if ($grouped[$key]['id_episodeofcare'] === '' && trim((string)$r['id_episodeofcare']) !== '') {
                    $grouped[$key]['id_episodeofcare'] = trim((string)$r['id_episodeofcare']);
                    $grouped[$key]['no_rawat'] = $r['no_rawat'];
                }
                if ($grouped[$key]['id_condition'] === '' && trim((string)$r['id_condition']) !== '') {
                    $grouped[$key]['id_condition'] = trim((string)$r['id_condition']);
                    $grouped[$key]['kd_penyakit'] = $r['kd_penyakit'];
                    $grouped[$key]['nm_penyakit'] = $r['nm_penyakit'];
                }
                if ($grouped[$key]['id_encounter'] === '' && trim((string)$r['id_encounter']) !== '') {
                    $grouped[$key]['id_encounter'] = trim((string)$r['id_encounter']);
                }
            }
        }
        $stmt->close();

        // Cek juga riwayat satu_sehat_episodeofcare di luar rentang tanggal (1 tahun terakhir) per no_rkm_medis
        $existingByRm = [];
        if (!empty($rmList)) {
            $rms = array_keys($rmList);
            $placeholders = implode(',', array_fill(0, count($rms), '?'));
            $eocSql = "SELECT rp.no_rkm_medis, eoc.no_rawat, eoc.id_encounter AS id_eoc
                       FROM satu_sehat_episodeofcare eoc
                       INNER JOIN reg_periksa rp ON rp.no_rawat = eoc.no_rawat
                       WHERE rp.no_rkm_medis IN ($placeholders)
                         AND rp.tgl_registrasi >= DATE_SUB(CURDATE(), INTERVAL 365 DAY)
                         AND eoc.id_encounter IS NOT NULL AND eoc.id_encounter <> ''";
            $eStmt = $koneksi->prepare($eocSql);
            if ($eStmt) {
                $eStmt->bind_param(str_repeat('s', count($rms)), ...$rms);
                $eStmt->execute();
                $eRes = $eStmt->get_result();
                while ($er = $eRes->fetch_assoc()) {
                    $existingByRm[$er['no_rkm_medis']] = $er['id_eoc'];
                }
                $eStmt->close();
            }
        }

        $rows = [];
        $summary = ['total' => 0, 'anc' => 0, 'tbc' => 0, 'terkirim' => 0, 'siap_kirim' => 0, 'kurang_syarat' => 0];

        foreach ($grouped as $g) {
            if ($g['id_episodeofcare'] === '' && isset($existingByRm[$g['no_rkm_medis']])) {
                $g['id_episodeofcare'] = $existingByRm[$g['no_rkm_medis']];
            }

            $isSent = ($g['id_episodeofcare'] !== '');
            if ($status_kirim === 'terkirim' && !$isSent) continue;
            if ($status_kirim === 'belum' && $isSent) continue;

            $hasNikPasien = (bool)preg_match('/^\d{16}$/', $g['no_ktp']);
            $hasCond = ($g['id_condition'] !== '');
            $hasEnc = ($g['id_encounter'] !== '');
            $ready = (!$isSent && $hasNikPasien);

            $missing = [];
            if (!$hasNikPasien) $missing[] = 'NIK Pasien != 16 digit';

            $summary['total']++;
            if ($g['program_code'] === 'ANC') $summary['anc']++; else $summary['tbc']++;
            if ($isSent) {
                $summary['terkirim']++;
            } elseif ($ready) {
                $summary['siap_kirim']++;
            } else {
                $summary['kurang_syarat']++;
            }

            $rows[] = [
                'no_rawat'         => $g['no_rawat'],
                'no_rkm_medis'     => $g['no_rkm_medis'],
                'tgl_registrasi'   => $g['tgl_registrasi'],
                'jam_reg'          => $g['jam_reg'],
                'last_tgl'         => $g['last_tgl'],
                'jml_kunjungan'    => count($g['visits']),
                'kd_poli'          => $g['kd_poli'],
                'nm_poli'          => $g['nm_poli'],
                'status_lanjut'    => $g['status_lanjut'],
                'nm_pasien'        => $g['nm_pasien'],
                'no_ktp'           => $g['no_ktp'],
                'nm_dokter'        => $g['nm_dokter'],
                'ktp_dokter'       => $g['ktp_dokter'],
                'kd_penyakit'      => $g['kd_penyakit'],
                'nm_penyakit'      => $g['nm_penyakit'],
                'icd_list'         => implode(', ', array_keys($g['icds'])),
                'program_code'     => $g['program_code'],
                'program_display'  => $g['program_display'],
                'id_encounter'     => $g['id_encounter'],
                'id_condition'     => $g['id_condition'],
                'id_episodeofcare' => $g['id_episodeofcare'],
                'is_sent'          => $isSent,
                'has_nik_pasien'   => $hasNikPasien,
                'has_encounter'    => $hasEnc,
                'has_condition'    => $hasCond,
                'ready'            => $ready,
                'missing_reasons'  => $missing,
            ];
        }

        // Urutkan terbaru dulu
        usort($rows, fn($a, $b) => strcmp($b['last_tgl'] . $b['jam_reg'], $a['last_tgl'] . $a['jam_reg']));
        if (count($rows) > 300) {
            $rows = array_slice($rows, 0, 300);
        }

        echo json_encode([
            'success' => true,
            'summary' => $summary,
            'rows'    => $rows,
        ], JSON_UNESCAPED_UNICODE);
        exit();
    }

    // 2. Kirim 1 EpisodeOfCare (ANC / TB-SO / TB-RO) langsung dari data SIMRS
    if ($_POST['action'] === 'kirim_eoc_otomatis') {
        $no_rawat = trim($_POST['no_rawat'] ?? '');
        $program_code = trim($_POST['program_code'] ?? 'ANC');
        $status = trim($_POST['status'] ?? 'active');
        if (!in_array($program_code, ['ANC', 'TB-SO', 'TB-RO'], true)) {
            $program_code = 'ANC';
        }
        if (!in_array($status, ['active', 'waitlist', 'planned', 'onhold', 'finished'], true)) {
            $status = 'active';
        }
        $program_display_map = [
            'ANC'   => 'Antenatal Care',
            'TB-SO' => 'Tuberkulosis Sensitif Obat',
            'TB-RO' => 'Tuberkulosis Resisten Obat',
        ];
        $program_display = $program_display_map[$program_code];

        if ($no_rawat === '') {
            echo json_encode(['success' => false, 'message' => 'Nomor Rawat wajib diisi.']);
            exit();
        }

        $sql = "SELECT rp.no_rawat, rp.no_rkm_medis, rp.tgl_registrasi, rp.jam_reg,
                       pas.nm_pasien, IFNULL(pas.no_ktp, '') AS no_ktp,
                       IFNULL(peg.nama, '') AS nm_dokter, IFNULL(peg.no_ktp, '') AS ktp_dokter,
                       IFNULL(eoc.id_encounter, '') AS existing_eoc,
                       IFNULL((SELECT sc.id_condition FROM satu_sehat_condition sc
                               WHERE sc.no_rawat = rp.no_rawat AND sc.id_condition <> ''
                               LIMIT 1), '') AS id_condition,
                       IFNULL((SELECT peny.nm_penyakit FROM satu_sehat_condition sc
                               LEFT JOIN penyakit peny ON peny.kd_penyakit = sc.kd_penyakit
                               WHERE sc.no_rawat = rp.no_rawat AND sc.id_condition <> ''
                               LIMIT 1), '') AS nm_penyakit
                FROM reg_periksa rp
                INNER JOIN pasien pas ON pas.no_rkm_medis = rp.no_rkm_medis
                LEFT JOIN pegawai peg ON peg.nik = rp.kd_dokter
                LEFT JOIN satu_sehat_episodeofcare eoc ON eoc.no_rawat = rp.no_rawat
                WHERE rp.no_rawat = ?
                LIMIT 1";
        $stmt = $koneksi->prepare($sql);
        $stmt->bind_param("s", $no_rawat);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) {
            echo json_encode(['success' => false, 'message' => 'Data kunjungan tidak ditemukan untuk No. Rawat ' . $no_rawat]);
            exit();
        }

        $nikPasien = trim((string)$row['no_ktp']);
        if (!preg_match('/^\d{16}$/', $nikPasien)) {
            echo json_encode(['success' => false, 'message' => 'NIK Pasien tidak valid (harus 16 digit): "' . $nikPasien . '"']);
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
            echo json_encode(['success' => false, 'step' => 'lookup_patient', 'message' => $patRes['message'] ?? 'IHS Pasien tidak ditemukan di SATUSEHAT.']);
            exit();
        }

        $jamReg = trim((string)$row['jam_reg']) ?: '00:00:00';
        $startIso = $row['tgl_registrasi'] . 'T' . $jamReg . '+07:00';
        $identifierVal = $program_code . '-' . str_replace('/', '-', $row['no_rawat']);

        $payload = [
            'resourceType' => 'EpisodeOfCare',
            'identifier'   => [[
                'system' => 'http://sys-ids.kemkes.go.id/episode-of-care/' . $ORGANIZATIONID,
                'use'    => 'official',
                'value'  => $identifierVal,
            ]],
            'status'        => $status,
            'statusHistory' => [[
                'status' => $status,
                'period' => ['start' => $startIso],
            ]],
            'type' => [[
                'coding' => [[
                    'system'  => 'http://terminology.kemkes.go.id/CodeSystem/episodeofcare-type',
                    'code'    => $program_code,
                    'display' => $program_display,
                ]],
            ]],
            'patient' => [
                'reference' => 'Patient/' . $patRes['id'],
                'display'   => $patRes['name'] ?: $row['nm_pasien'],
            ],
            'managingOrganization' => [
                'reference' => 'Organization/' . $ORGANIZATIONID,
            ],
            'period' => [
                'start' => $startIso,
            ],
        ];

        // Sertakan diagnosis jika Condition sudah terkirim untuk kunjungan ini
        if (trim((string)$row['id_condition']) !== '') {
            $payload['diagnosis'] = [[
                'condition' => [
                    'reference' => 'Condition/' . trim((string)$row['id_condition']),
                    'display'   => trim((string)$row['nm_penyakit']) ?: $program_display,
                ],
                'role' => [
                    'coding' => [[
                        'system'  => 'http://terminology.hl7.org/CodeSystem/diagnosis-role',
                        'code'    => 'DD',
                        'display' => 'Discharge diagnosis',
                    ]],
                ],
                'rank' => 1,
            ]];
        }

        // Opsional careManager jika NIK dokter valid dan ditemukan di SATUSEHAT
        $nikDokter = trim((string)$row['ktp_dokter']);
        if (preg_match('/^\d{16}$/', $nikDokter)) {
            $pracRes = searchPractitionerByNIK($token, $nikDokter);
            if ($pracRes['success'] && !empty($pracRes['id'])) {
                $payload['careManager'] = [
                    'reference' => 'Practitioner/' . $pracRes['id'],
                    'display'   => $pracRes['name'] ?: $row['nm_dokter'],
                ];
            }
        }

        $send_res = sendEpisodeOfCare($token, $payload);
        $db_saved = false;
        $db_error = '';
        $id_eoc = $send_res['response']['id'] ?? '';

        if ($send_res['success'] && $id_eoc !== '') {
            $save_stmt = $koneksi->prepare(
                "INSERT INTO satu_sehat_episodeofcare (no_rawat, id_encounter) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE id_encounter = VALUES(id_encounter)"
            );
            if ($save_stmt) {
                $save_stmt->bind_param("ss", $no_rawat, $id_eoc);
                if ($save_stmt->execute()) {
                    $db_saved = true;
                } else {
                    $db_error = $save_stmt->error;
                }
                $save_stmt->close();
            } else {
                $db_error = $koneksi->error;
            }
        }

        echo json_encode([
            'success'          => $send_res['success'],
            'step'             => 'send',
            'http_code'        => $send_res['http_code'] ?? null,
            'id_episodeofcare' => $id_eoc,
            'message'          => $send_res['message'],
            'response'         => $send_res['response'] ?? null,
            'payload_sent'     => $payload,
            'db_saved'         => $db_saved,
            'db_error'         => $db_error,
        ], JSON_UNESCAPED_UNICODE);
        exit();
    }

    // 3. Kirim manual dari Form / JSON Editor
    if ($_POST['action'] === 'kirim_episodeofcare') {
        $payload_raw = $_POST['payload'] ?? '';
        $no_rawat = trim($_POST['no_rawat'] ?? '');

        $payload_decoded = json_decode($payload_raw, true);
        if ($payload_decoded === null) {
            echo json_encode(['success' => false, 'message' => 'Payload JSON tidak valid: ' . json_last_error_msg()]);
            exit();
        }

        $token_res = getSatuSehatToken();
        if (!$token_res['success']) {
            echo json_encode([
                'success' => false,
                'step' => 'token',
                'message' => $token_res['message'],
                'response' => $token_res['response'] ?? null
            ]);
            exit();
        }

        $token = $token_res['token'];
        $token_cached = $token_res['cached'] ?? false;
        $send_res = sendEpisodeOfCare($token, $payload_decoded);

        $db_saved = false;
        $db_error = '';
        if ($send_res['success'] && $no_rawat !== '') {
            $id_episodeofcare = $send_res['response']['id'] ?? '';
            if ($id_episodeofcare !== '') {
                $save_stmt = $koneksi->prepare(
                    "INSERT INTO satu_sehat_episodeofcare (no_rawat, id_encounter) VALUES (?, ?)
                     ON DUPLICATE KEY UPDATE id_encounter = VALUES(id_encounter)"
                );
                if ($save_stmt) {
                    $save_stmt->bind_param("ss", $no_rawat, $id_episodeofcare);
                    if ($save_stmt->execute()) {
                        $db_saved = true;
                    } else {
                        $db_error = $save_stmt->error;
                    }
                    $save_stmt->close();
                } else {
                    $db_error = $koneksi->error;
                }
            }
        }

        echo json_encode([
            'success'      => $send_res['success'],
            'step'         => 'send',
            'token_cached' => $token_cached,
            'http_code'    => $send_res['http_code'] ?? null,
            'message'      => $send_res['message'],
            'response'     => $send_res['response'] ?? null,
            'payload_sent' => $payload_decoded,
            'db_saved'     => $db_saved,
            'db_error'     => $db_error
        ], JSON_UNESCAPED_UNICODE);
        exit();
    }

    if ($_POST['action'] === 'cari_pasien_nik') {
        $nik = trim($_POST['nik'] ?? '');
        if (empty($nik) || !preg_match('/^\d{16}$/', $nik)) {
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

    if ($response === false) {
        return ['success' => false, 'message' => 'Curl Error: ' . $curl_error];
    }

    $data = json_decode($response, true);
    if (isset($data['access_token'])) {
        $_SESSION['satu_sehat_token'] = $data['access_token'];
        $expires_in = isset($data['expires_in']) ? intval($data['expires_in']) : 3600;
        $_SESSION['satu_sehat_token_expires'] = time() + $expires_in;
        return ['success' => true, 'token' => $data['access_token'], 'cached' => false, 'response' => $data];
    }

    return ['success' => false, 'message' => 'Gagal mendapatkan token. Respons server: ' . $response, 'response' => $data];
}

function sendEpisodeOfCare($token, $payload) {
    global $URLFHIRSATUSEHAT;

    $url = $URLFHIRSATUSEHAT . "/EpisodeOfCare";
    $payload_string = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload_string);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $token,
        'Content-Type: application/json'
    ]);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);

    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    curl_close($ch);

    if ($response === false) {
        return ['success' => false, 'http_code' => 0, 'message' => 'Curl Error: ' . $curl_error];
    }

    $data = json_decode($response, true);
    if ($http_code == 201 || $http_code == 200) {
        return [
            'success' => true,
            'http_code' => $http_code,
            'message' => 'Resource EpisodeOfCare berhasil terkirim dan disimpan di SATUSEHAT.',
            'response' => $data
        ];
    }

    $err_msg = 'Gagal mengirim data EpisodeOfCare. Kode HTTP: ' . $http_code;
    if (isset($data['issue'][0]['diagnostics'])) {
        $err_msg .= ' | Detail: ' . $data['issue'][0]['diagnostics'];
    } elseif (isset($data['issue'][0]['details']['text'])) {
        $err_msg .= ' | Detail: ' . $data['issue'][0]['details']['text'];
    }
    return ['success' => false, 'http_code' => $http_code, 'message' => $err_msg, 'response' => $data];
}

function searchPatientByNIK($token, $nik) {
    global $URLFHIRSATUSEHAT;

    if (isset($_SESSION['ss_ihs_patient'][$nik])) {
        return $_SESSION['ss_ihs_patient'][$nik];
    }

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

    if ($response === false) {
        return ['success' => false, 'message' => 'Curl Error searching patient: ' . $curl_error];
    }

    $data = json_decode($response, true);
    if ($http_code == 200 && isset($data['resourceType']) && $data['resourceType'] === 'Bundle') {
        if (isset($data['total']) && $data['total'] > 0 && isset($data['entry'][0]['resource'])) {
            $patient = $data['entry'][0]['resource'];
            $id = $patient['id'] ?? '';
            $name = '';
            if (isset($patient['name'][0]['text'])) {
                $name = $patient['name'][0]['text'];
            } elseif (isset($patient['name'][0]['given'])) {
                $name = implode(' ', $patient['name'][0]['given']);
                if (isset($patient['name'][0]['family'])) {
                    $name .= ' ' . $patient['name'][0]['family'];
                }
            }
            $found = ['success' => true, 'id' => $id, 'name' => $name, 'response' => $data];
            $_SESSION['ss_ihs_patient'][$nik] = $found;
            return $found;
        }
        return ['success' => false, 'message' => 'Pasien dengan NIK ' . $nik . ' tidak ditemukan di SATUSEHAT.'];
    }

    $err_msg = 'Gagal mencari data pasien. Kode HTTP: ' . $http_code;
    if (isset($data['issue'][0]['diagnostics'])) {
        $err_msg .= ' | Detail: ' . $data['issue'][0]['diagnostics'];
    }
    return ['success' => false, 'message' => $err_msg, 'response' => $data];
}

function searchPractitionerByNIK($token, $nik) {
    global $URLFHIRSATUSEHAT;

    if (isset($_SESSION['ss_ihs_practitioner'][$nik])) {
        return $_SESSION['ss_ihs_practitioner'][$nik];
    }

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

    if ($response === false) {
        return ['success' => false, 'message' => 'Curl Error searching practitioner: ' . $curl_error];
    }

    $data = json_decode($response, true);
    if ($http_code == 200 && isset($data['resourceType']) && $data['resourceType'] === 'Bundle') {
        if (isset($data['total']) && $data['total'] > 0 && isset($data['entry'][0]['resource'])) {
            $prac = $data['entry'][0]['resource'];
            $id = $prac['id'] ?? '';
            $name = $prac['name'][0]['text'] ?? '';
            if ($name === '' && isset($prac['name'][0]['given'])) {
                $name = implode(' ', $prac['name'][0]['given']);
                if (isset($prac['name'][0]['family'])) $name .= ' ' . $prac['name'][0]['family'];
            }
            $found = ['success' => true, 'id' => $id, 'name' => $name, 'response' => $data];
            $_SESSION['ss_ihs_practitioner'][$nik] = $found;
            return $found;
        }
        return ['success' => false, 'message' => 'Nakes tidak ditemukan di SATUSEHAT.'];
    }
    return ['success' => false, 'message' => 'Gagal mencari data nakes. HTTP ' . $http_code];
}

$default_datetime = date('Y-m-d\TH:i');
$default_tgl1 = date('Y-m-d', strtotime('-30 days'));
$default_tgl2 = date('Y-m-d');
?>
<?php
$page_title = "Kirim EpisodeOfCare SATUSEHAT";
$current_page = "episode";
include 'layout/header.php';
?>
<style>
        :root {
            --primary: #0d9488;
            --primary-hover: #0f766e;
            --primary-light: #f0fdfa;
            --bg-main: #f8fafc;
            --bg-card: #ffffff;
            --border: #e2e8f0;
            --text-main: #0f172a;
            --text-muted: #64748b;
            --accent: #f59e0b;
            --success: #10b981;
            --error: #ef4444;
            --radius: 12px;
            --transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
        }

        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--bg-main);
            color: var(--text-main);
            line-height: 1.5;
            padding-bottom: 60px;
        }

        .btn-outline {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 16px;
            border: 1px solid var(--border);
            border-radius: 8px;
            background: transparent;
            color: var(--text-muted);
            font-size: 14px;
            font-weight: 500;
            text-decoration: none;
            cursor: pointer;
            transition: var(--transition);
        }

        .btn-outline:hover {
            border-color: var(--text-muted);
            color: var(--text-main);
            background: var(--bg-main);
        }

        .main-container {
            max-width: 1400px;
            margin: 30px auto;
            padding: 0 20px;
        }

        .page-title-section {
            margin-bottom: 22px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }

        .page-title-section h1 {
            font-size: 24px;
            font-weight: 700;
            color: var(--text-main);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .page-title-section h1 i { color: var(--primary); }

        .connection-status-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 12px;
            background: #dcfce7;
            color: #15803d;
            border-radius: 30px;
            font-size: 13px;
            font-weight: 600;
        }

        /* SIMRS Candidate List Card */
        .simrs-card {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.05);
            margin-bottom: 25px;
            overflow: hidden;
        }

        .simrs-card-header {
            background: #f8fafc;
            border-bottom: 1px solid var(--border);
            padding: 16px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
        }

        .simrs-card-title {
            font-size: 16px;
            font-weight: 700;
            color: var(--text-main);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .simrs-card-title i { color: var(--primary); }

        .stat-pills { display: flex; flex-wrap: wrap; gap: 8px; }

        .stat-pill {
            font-size: 12px;
            font-weight: 600;
            padding: 4px 10px;
            border-radius: 999px;
            background: #f1f5f9;
            color: #334155;
        }

        .stat-pill.pink  { background: #fce7f3; color: #be185d; }
        .stat-pill.blue  { background: #dbeafe; color: #1d4ed8; }
        .stat-pill.teal  { background: #ccfbf1; color: #0f766e; }
        .stat-pill.green { background: #dcfce7; color: #15803d; }
        .stat-pill.amber { background: #fef3c7; color: #b45309; }

        .filter-bar {
            padding: 14px 20px;
            border-bottom: 1px solid var(--border);
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            gap: 12px;
            background: #ffffff;
        }

        .filter-field { display: flex; flex-direction: column; gap: 4px; }

        .filter-field label {
            font-size: 11px;
            font-weight: 600;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }

        .filter-field input,
        .filter-field select {
            padding: 8px 10px;
            border: 1px solid var(--border);
            border-radius: 8px;
            font-size: 13px;
            background: #fafafa;
            color: var(--text-main);
            outline: none;
        }

        .filter-field input:focus,
        .filter-field select:focus {
            border-color: var(--primary);
            background: #fff;
        }

        .table-wrap { max-height: 420px; overflow: auto; }

        .eoc-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
        }

        .eoc-table th {
            position: sticky;
            top: 0;
            background: #f8fafc;
            color: #475569;
            font-weight: 600;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            text-align: left;
            padding: 10px 12px;
            border-bottom: 1px solid var(--border);
            z-index: 2;
        }

        .eoc-table td {
            padding: 10px 12px;
            border-bottom: 1px solid #f1f5f9;
            vertical-align: top;
        }

        .eoc-table tr:hover { background: #f8fafc; }

        .badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 2px 7px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 600;
            white-space: nowrap;
        }

        .badge-anc   { background: #fce7f3; color: #be185d; }
        .badge-tbc   { background: #dbeafe; color: #1d4ed8; }
        .badge-ok    { background: #dcfce7; color: #166534; }
        .badge-warn  { background: #fef3c7; color: #92400e; }
        .badge-err   { background: #fee2e2; color: #991b1b; }
        .badge-info  { background: #e0f2fe; color: #075985; }
        .badge-muted { background: #f1f5f9; color: #475569; }

        .btn-sm {
            padding: 5px 10px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            border: 1px solid var(--border);
            background: #fff;
            color: var(--text-main);
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: var(--transition);
        }

        .btn-sm:hover { background: #f1f5f9; }
        .btn-sm.primary { background: var(--primary); border-color: var(--primary); color: #fff; }
        .btn-sm.primary:hover { background: var(--primary-hover); }
        .btn-sm:disabled { opacity: 0.45; cursor: not-allowed; }

        .batch-banner {
            display: none;
            padding: 10px 20px;
            background: #f0fdfa;
            border-bottom: 1px solid #99f6e4;
            color: #115e59;
            font-size: 13px;
            font-weight: 500;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }

        /* Split-screen Layout */
        .workspace-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 25px;
            align-items: start;
        }

        @media (max-width: 1024px) {
            .workspace-grid { grid-template-columns: 1fr; }
        }

        .workspace-card {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.05);
            overflow: hidden;
            height: calc(100vh - 180px);
            min-height: 600px;
            display: flex;
            flex-direction: column;
        }

        @media (max-width: 1024px) {
            .workspace-card { height: auto; }
        }

        .card-header-tabs {
            background: #f8fafc;
            border-bottom: 1px solid var(--border);
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0 15px;
        }

        .tabs-list { display: flex; gap: 5px; }

        .tab-btn {
            padding: 15px 20px;
            background: transparent;
            border: none;
            border-bottom: 2px solid transparent;
            color: var(--text-muted);
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .tab-btn:hover { color: var(--text-main); }
        .tab-btn.active { color: var(--primary); border-bottom-color: var(--primary); }

        .header-actions { display: flex; align-items: center; gap: 8px; }

        .card-body-scrollable { flex: 1; overflow-y: auto; padding: 25px; }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
            margin-bottom: 12px;
        }

        @media (max-width: 600px) {
            .form-row { grid-template-columns: 1fr; }
        }

        .form-group { margin-bottom: 14px; }
        .form-group.full-width { grid-column: span 2; }

        .form-label {
            display: block;
            font-size: 12px;
            font-weight: 600;
            color: var(--text-main);
            margin-bottom: 6px;
        }

        .form-input {
            width: 100%;
            padding: 9px 12px;
            border: 1px solid var(--border);
            border-radius: 8px;
            font-size: 13px;
            color: var(--text-main);
            outline: none;
            transition: var(--transition);
            background-color: #fafafa;
        }

        .form-input:focus {
            border-color: var(--primary);
            background-color: #fff;
            box-shadow: 0 0 0 3px rgba(13, 148, 136, 0.15);
        }

        .section-divider {
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--primary);
            margin: 20px 0 12px 0;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .section-divider:first-child { margin-top: 0; }
        .section-divider::after { content: ''; flex: 1; height: 1px; background: var(--border); }

        .json-editor-container { display: flex; flex-direction: column; height: 100%; }

        .json-textarea {
            width: 100%;
            height: 100%;
            min-height: 460px;
            border: none;
            padding: 20px;
            font-family: 'Fira Code', monospace;
            font-size: 13px;
            line-height: 1.6;
            color: #d1d5db;
            background-color: #0f172a;
            resize: none;
            outline: none;
        }

        .preview-actions-bar {
            padding: 15px;
            background: #f8fafc;
            border-top: 1px solid var(--border);
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }

        .btn-primary {
            background: var(--primary);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 600;
            font-size: 13px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: var(--transition);
            box-shadow: 0 4px 10px rgba(13, 148, 136, 0.2);
        }

        .btn-primary:hover { background: var(--primary-hover); transform: translateY(-1px); }
        .btn-primary:disabled { opacity: 0.55; cursor: not-allowed; transform: none; }

        .console-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            border-bottom: 1px solid #334155;
            padding-bottom: 10px;
        }

        .console-title {
            color: #cbd5e1;
            font-size: 14px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .console-body { font-family: 'Fira Code', monospace; font-size: 13px; }
        .stepper { margin-bottom: 15px; }

        .step-item {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 10px;
            font-size: 13px;
            color: #94a3b8;
        }

        .step-item.active  { color: #38bdf8; font-weight: 500; }
        .step-item.success { color: #34d399; }
        .step-item.failed  { color: #f87171; }

        .step-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 22px;
            height: 22px;
            border-radius: 50%;
            background: #334155;
            color: #fff;
            font-size: 10px;
        }

        .step-item.active .step-icon  { background: #0284c7; }
        .step-item.success .step-icon { background: #059669; }
        .step-item.failed .step-icon  { background: #dc2626; }

        .response-code-badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 4px;
            font-weight: 700;
            font-size: 11px;
            margin-left: 8px;
        }

        .response-code-badge.s2xx { background: #065f46; color: #a7f3d0; }
        .response-code-badge.s4xx,
        .response-code-badge.s5xx { background: #7f1d1d; color: #fecaca; }

        .pretty-json-box {
            background: #0f172a;
            color: #f8fafc;
            padding: 15px;
            border-radius: 6px;
            max-height: 250px;
            overflow-y: auto;
            border: 1px solid #334155;
            white-space: pre-wrap;
            word-break: break-all;
            margin-top: 10px;
        }
</style>

<!-- Main Workspace -->
<div class="main-container">

    <!-- Page Title & Status -->
    <div class="page-title-section">
        <div>
            <h1><i class="fa-solid fa-folder-open"></i> Kirim EpisodeOfCare (ANC &amp; TBC)</h1>
            <p style="color: var(--text-muted); margin-top: 4px; font-size: 14px;">
                Mengelompokkan pasien program <b>ANC (Kehamilan: ICD Z34/Z35/Z36/O*)</b> dan <b>TBC (ICD A15–A19)</b> — otomatis 1 EpisodeOfCare per pasien unik.
            </p>
        </div>

        <div class="header-actions">
            <span class="connection-status-pill" id="status-pill">
                <i class="fa-solid fa-circle-check"></i> SATUSEHAT Connected
            </span>
            <button type="button" class="btn-outline" onclick="clearTokenCache()" title="Reset Session Token & IHS Cache">
                <i class="fa-solid fa-arrows-rotate"></i> Reset Token
            </button>
        </div>
    </div>

    <!-- SIMRS Candidate List Card -->
    <div class="simrs-card">
        <div class="simrs-card-header">
            <div class="simrs-card-title">
                <i class="fa-solid fa-table-list"></i>
                Daftar Pasien Kandidat EpisodeOfCare (ANC &amp; TBC)
            </div>
            <div class="stat-pills">
                <span class="stat-pill" id="stat-total">Total Pasien: 0</span>
                <span class="stat-pill pink" id="stat-anc">ANC: 0</span>
                <span class="stat-pill blue" id="stat-tbc">TBC: 0</span>
                <span class="stat-pill teal" id="stat-siap">Siap Kirim: 0</span>
                <span class="stat-pill green" id="stat-terkirim">Terkirim: 0</span>
                <span class="stat-pill amber" id="stat-kurang">Syarat Kurang: 0</span>
            </div>
        </div>

        <div class="filter-bar">
            <div class="filter-field">
                <label for="f_program">Program</label>
                <select id="f_program">
                    <option value="all">Semua (ANC &amp; TBC)</option>
                    <option value="ANC">ANC (Kehamilan: Z34/Z35/Z36/O*)</option>
                    <option value="TB-SO">TBC (Tuberkulosis: A15–A19)</option>
                </select>
            </div>
            <div class="filter-field">
                <label for="f_tgl1">Tgl Kunjungan Dari</label>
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
            <div class="filter-field" style="flex: 1; min-width: 180px;">
                <label for="f_search">Cari Pasien / No.RM / No.Rawat / ICD</label>
                <input type="text" id="f_search" placeholder="Nama, RM, No.Rawat, Z34, A15...">
            </div>
            <button type="button" class="btn-primary" id="btn-load-list" onclick="loadEocList()">
                <i class="fa-solid fa-magnifying-glass"></i> Muat Data
            </button>
            <button type="button" class="btn-outline" id="btn-send-batch" onclick="sendAllReady()" disabled>
                <i class="fa-solid fa-bolt"></i> Kirim Semua Siap Kirim (<span id="ready-count-btn">0</span>)
            </button>
        </div>

        <div class="batch-banner" id="batch-banner">
            <span id="batch-progress-text">Memproses pengiriman...</span>
        </div>

        <div class="table-wrap">
            <table class="eoc-table">
                <thead>
                    <tr>
                        <th>Program &amp; Periode</th>
                        <th>Pasien (Unik) &amp; Unit</th>
                        <th>Diagnosa ICD-10</th>
                        <th>Kelengkapan</th>
                        <th>Status SATUSEHAT</th>
                        <th style="width: 155px;">Aksi</th>
                    </tr>
                </thead>
                <tbody id="eoc-table-body">
                    <tr>
                        <td colspan="6" style="text-align:center; padding:24px; color: var(--text-muted);">
                            <i class="fa-solid fa-spinner fa-spin"></i> Memuat kandidat ANC &amp; TBC dari SIMRS...
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Split-Screen Form / JSON Manual & Live Preview -->
    <div class="workspace-grid" id="editor-workspace">

        <!-- Left Workspace -->
        <div class="workspace-card">
            <div class="card-header-tabs">
                <div class="tabs-list">
                    <button class="tab-btn active" id="tab-form-btn" onclick="switchTab('form')">
                        <i class="fa-solid fa-pen-to-square"></i> Input Form
                    </button>
                    <button class="tab-btn" id="tab-json-btn" onclick="switchTab('json')">
                        <i class="fa-solid fa-code"></i> JSON Manual
                    </button>
                </div>
                <div class="header-actions">
                    <span style="font-size: 12px; color: var(--text-muted); font-weight: 500;">
                        Org ID: <code style="background: #e2e8f0; padding: 2px 5px; border-radius: 4px;"><?php echo htmlspecialchars($ORGANIZATIONID); ?></code>
                    </span>
                </div>
            </div>

            <!-- Tab content Form -->
            <div class="card-body-scrollable" id="tab-form-content">
                <form id="episodeofcare-form">

                    <div class="section-divider">Data Pasien</div>

                    <div class="form-group full-width">
                        <label class="form-label">Cari ID Pasien via NIK Kemenkes (Lookup)</label>
                        <div style="display: flex; gap: 10px;">
                            <input type="text" id="nik_lookup" class="form-input" placeholder="Masukkan 16 digit NIK Pasien" maxlength="16" style="flex: 1;">
                            <button type="button" class="btn-primary" id="btn-nik-lookup" onclick="lookupPatientByNIK()" style="padding: 9px 16px; box-shadow: none; white-space: nowrap;">
                                <i class="fa-solid fa-magnifying-glass"></i> Cari IHS
                            </button>
                        </div>
                        <div id="nik-lookup-feedback" style="font-size: 12px; margin-top: 5px; font-weight: 500;"></div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="patient_id">ID Pasien (IHS Number)</label>
                            <input type="text" id="patient_id" class="form-input" placeholder="Contoh: P00154318282" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="patient_name">Nama Pasien</label>
                            <input type="text" id="patient_name" class="form-input" placeholder="Nama Pasien" required>
                        </div>
                    </div>

                    <div class="section-divider">Detail Episode Perawatan</div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="type_code">Jenis Program (EpisodeOfCare.type)</label>
                            <select id="type_code" class="form-input">
                                <option value="ANC" data-display="Antenatal Care">ANC — Antenatal Care (Kehamilan)</option>
                                <option value="TB-SO" data-display="Tuberkulosis Sensitif Obat">TB-SO — Tuberkulosis Sensitif Obat</option>
                                <option value="TB-RO" data-display="Tuberkulosis Resisten Obat">TB-RO — Tuberkulosis Resisten Obat</option>
                                <option value="" data-display="">(Tanpa Type)</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="status">Status Episode</label>
                            <select id="status" class="form-input">
                                <option value="active" selected>active (Sedang Berjalan)</option>
                                <option value="waitlist">waitlist (Daftar Tunggu / Terduga)</option>
                                <option value="planned">planned (Direncanakan)</option>
                                <option value="onhold">onhold (Ditangguhkan)</option>
                                <option value="finished">finished (Selesai)</option>
                                <option value="cancelled">cancelled (Dibatalkan)</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="identifier_value">ID Episode SIMRS (Identifier)</label>
                            <input type="text" id="identifier_value" class="form-input" placeholder="Contoh: ANC-2026-12-26-000001" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="no_rawat">Nomor Rawat (Simpan ke DB)</label>
                            <input type="text" id="no_rawat" class="form-input" placeholder="Contoh: 2026/12/26/000001">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="start_time">Waktu Mulai Episode (period.start)</label>
                            <input type="datetime-local" id="start_time" class="form-input" value="<?php echo $default_datetime; ?>" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="end_time">Waktu Selesai (Opsional / jika finished)</label>
                            <input type="datetime-local" id="end_time" class="form-input">
                        </div>
                    </div>

                    <div class="section-divider">Referensi Diagnosis (Opsional — jika Condition sudah terkirim)</div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="condition_id">ID Condition SATUSEHAT (Opsional)</label>
                            <input type="text" id="condition_id" class="form-input" placeholder="UUID Condition dari satu_sehat_condition">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="condition_display">Nama Diagnosis</label>
                            <input type="text" id="condition_display" class="form-input" placeholder="Deskripsi diagnosa ICD-10">
                        </div>
                    </div>

                </form>
            </div>

            <!-- Tab content JSON Manual -->
            <div class="json-editor-container" id="tab-json-content" style="display: none;">
                <textarea id="raw_json_textarea" class="json-textarea" spellcheck="false"></textarea>
            </div>
        </div>

        <!-- Right Workspace: Preview & Console -->
        <div class="workspace-card">
            <div class="card-header-tabs" style="border-bottom: 1px solid var(--border);">
                <div class="tab-btn active">
                    <i class="fa-solid fa-code-compare"></i> Preview FHIR Resource
                </div>
                <div class="header-actions" style="padding-right: 10px;">
                    <button class="btn-outline" style="padding: 4px 8px; font-size: 12px;" onclick="copyJSONToClipboard()" title="Salin Payload">
                        <i class="fa-regular fa-copy"></i> Salin JSON
                    </button>
                </div>
            </div>

            <div class="card-body-scrollable" style="background: #0b0f19; padding: 0;">
                <pre style="margin: 0; padding: 20px; font-family: 'Fira Code', monospace; font-size: 13px; line-height: 1.6; color: #a9b2c3; overflow-x: auto;" id="live-json-preview"></pre>
            </div>

            <div class="preview-actions-bar">
                <button type="button" class="btn-primary" id="btn-submit-fhir" onclick="submitToSatuSehat()">
                    <i class="fa-solid fa-paper-plane"></i> Kirim ke SATUSEHAT
                </button>
            </div>

            <!-- Console Output Log -->
            <div class="card-body-scrollable" id="console-output" style="display: none; background: #0f172a; border-top: 2px solid var(--border); max-height: 350px;">
                <div class="console-body">
                    <div class="stepper">
                        <div class="step-item" id="step-auth">
                            <span class="step-icon"><i class="fa-solid fa-key"></i></span>
                            <span>Langkah 1: Otorisasi &amp; Pertukaran Token...</span>
                        </div>
                        <div class="step-item" id="step-validate">
                            <span class="step-icon"><i class="fa-solid fa-check-double"></i></span>
                            <span>Langkah 2: Validasi Format FHIR Resource...</span>
                        </div>
                        <div class="step-item" id="step-send">
                            <span class="step-icon"><i class="fa-solid fa-cloud-arrow-up"></i></span>
                            <span>Langkah 3: Transmisi Data ke Endpoint EpisodeOfCare...</span>
                        </div>
                        <div class="step-item" id="step-db">
                            <span class="step-icon"><i class="fa-solid fa-database"></i></span>
                            <span id="step-db-text">Langkah 4: Sinkronisasi Database SIMRS Lokal...</span>
                        </div>
                    </div>

                    <div class="console-header" style="margin-top: 15px;">
                        <div class="console-title">
                            <i class="fa-solid fa-terminal"></i>
                            <span>Respons Server</span>
                            <span id="status-code-badge" class="response-code-badge"></span>
                        </div>
                        <span id="response-time" style="font-size: 11px; color: #64748b;"></span>
                    </div>

                    <div id="response-message" style="margin: 5px 0 10px 0; font-size: 13px; color: #e2e8f0; font-weight: 500;"></div>

                    <div style="font-size: 12px; color: #94a3b8; margin-bottom: 5px;">Response JSON Payload:</div>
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
    const rawJsonTextarea = document.getElementById('raw_json_textarea');
    const liveJsonPreview = document.getElementById('live-json-preview');

    function escHtml(str) {
        return String(str ?? '').replace(/[&<>"']/g, s => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[s]));
    }

    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('#episodeofcare-form input, #episodeofcare-form select').forEach(el => {
            el.addEventListener('input', updateJSONFromForm);
            el.addEventListener('change', updateJSONFromForm);
        });

        rawJsonTextarea.addEventListener('input', function() {
            if (currentTab === 'json') {
                liveJsonPreview.textContent = rawJsonTextarea.value;
            }
        });

        document.getElementById('f_search').addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                loadEocList();
            }
        });

        updateJSONFromForm();
        loadEocList();
    });

    // === 1. SIMRS Candidate List (ANC & TBC) ===
    function loadEocList() {
        const tbody = document.getElementById('eoc-table-body');
        tbody.innerHTML = '<tr><td colspan="6" style="text-align:center; padding:24px; color: var(--text-muted);"><i class="fa-solid fa-spinner fa-spin"></i> Memuat kandidat ANC &amp; TBC dari SIMRS...</td></tr>';

        const fd = new FormData();
        fd.append('action', 'load_eoc_list');
        fd.append('program', document.getElementById('f_program').value);
        fd.append('tgl1', document.getElementById('f_tgl1').value);
        fd.append('tgl2', document.getElementById('f_tgl2').value);
        fd.append('status_kirim', document.getElementById('f_status').value);
        fd.append('search', document.getElementById('f_search').value.trim());

        fetch('satu_sehat_kirim_episode_of_care.php', {
            method: 'POST',
            body: fd,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(r => r.json())
        .then(data => {
            if (!data.success) {
                tbody.innerHTML = `<tr><td colspan="6" style="text-align:center; padding:20px; color: var(--error);">❌ ${escHtml(data.message)}</td></tr>`;
                return;
            }
            loadedRows = data.rows || [];
            const s = data.summary || { total: 0, anc: 0, tbc: 0, siap_kirim: 0, terkirim: 0, kurang_syarat: 0 };

            document.getElementById('stat-total').textContent = `Total Pasien: ${s.total}`;
            document.getElementById('stat-anc').textContent = `ANC: ${s.anc}`;
            document.getElementById('stat-tbc').textContent = `TBC: ${s.tbc}`;
            document.getElementById('stat-siap').textContent = `Siap Kirim: ${s.siap_kirim}`;
            document.getElementById('stat-terkirim').textContent = `Terkirim: ${s.terkirim}`;
            document.getElementById('stat-kurang').textContent = `Syarat Kurang: ${s.kurang_syarat}`;

            document.getElementById('ready-count-btn').textContent = s.siap_kirim;
            document.getElementById('btn-send-batch').disabled = (s.siap_kirim <= 0);

            if (loadedRows.length === 0) {
                tbody.innerHTML = '<tr><td colspan="6" style="text-align:center; padding:24px; color: var(--text-muted);">Tidak ada data pasien ANC / TBC pada rentang tanggal &amp; filter ini.</td></tr>';
                return;
            }

            tbody.innerHTML = loadedRows.map((row, idx) => {
                const progBadge = row.program_code === 'ANC'
                    ? `<span class="badge badge-anc"><i class="fa-solid fa-person-pregnant"></i> ANC</span>`
                    : `<span class="badge badge-tbc"><i class="fa-solid fa-lungs"></i> TB-SO</span>`;

                const nikBadge = row.has_nik_pasien
                    ? `<span class="badge badge-ok" title="${escHtml(row.no_ktp)}"><i class="fa-solid fa-check"></i> NIK Pasien</span>`
                    : `<span class="badge badge-err"><i class="fa-solid fa-xmark"></i> NIK Pasien</span>`;

                const condBadge = row.has_condition
                    ? `<span class="badge badge-ok" title="Condition/${escHtml(row.id_condition)}"><i class="fa-solid fa-check"></i> Condition</span>`
                    : `<span class="badge badge-muted" title="Opsional — EpisodeOfCare tetap bisa dikirim tanpa Condition">Condition (opsional)</span>`;

                const encBadge = row.has_encounter
                    ? `<span class="badge badge-ok"><i class="fa-solid fa-check"></i> Encounter</span>`
                    : `<span class="badge badge-muted">Belum Encounter</span>`;

                let statusHtml = '';
                if (row.is_sent) {
                    statusHtml = `<span class="badge badge-ok"><i class="fa-solid fa-circle-check"></i> Terkirim</span>
                                  <div style="font-size:11px; color:var(--text-muted); margin-top:4px; word-break:break-all;"><code>${escHtml(row.id_episodeofcare)}</code></div>`;
                } else if (row.ready) {
                    statusHtml = `<span class="badge badge-info"><i class="fa-solid fa-paper-plane"></i> Siap Kirim</span>`;
                } else {
                    statusHtml = `<span class="badge badge-warn"><i class="fa-solid fa-clock"></i> Syarat Kurang</span>
                                  <div style="font-size:11px; color:#b45309; margin-top:3px;">${escHtml((row.missing_reasons || []).join(', '))}</div>`;
                }

                return `
                    <tr id="eoc-row-${idx}">
                        <td>
                            <div style="margin-bottom:4px;">${progBadge} <span class="badge badge-muted">${row.jml_kunjungan} kunjungan</span></div>
                            <div style="font-weight:600;">Mulai: ${escHtml(row.tgl_registrasi)}</div>
                            <div style="font-size:11px; color:var(--text-muted);"><code>${escHtml(row.no_rawat)}</code></div>
                        </td>
                        <td>
                            <div style="font-weight:600;">${escHtml(row.nm_pasien)}</div>
                            <div style="font-size:12px; color:var(--text-muted);">RM: ${escHtml(row.no_rkm_medis)} | NIK: ${escHtml(row.no_ktp || '-')}</div>
                            <div style="font-size:12px; color:#475569; margin-top:2px;">${escHtml(row.nm_poli)} (${escHtml(row.kd_poli)}) &bull; ${escHtml(row.nm_dokter)}</div>
                        </td>
                        <td>
                            <div style="font-weight:600; color:var(--primary);">${escHtml(row.kd_penyakit)}</div>
                            <div style="font-size:12px; color:#334155;">${escHtml(row.nm_penyakit)}</div>
                            ${row.icd_list && row.icd_list !== row.kd_penyakit ? `<div style="font-size:11px; color:var(--text-muted); margin-top:2px;">Semua ICD: ${escHtml(row.icd_list)}</div>` : ''}
                        </td>
                        <td>
                            <div style="display:flex; flex-wrap:wrap; gap:4px;">
                                ${nikBadge} ${condBadge} ${encBadge}
                            </div>
                        </td>
                        <td id="eoc-status-${idx}">${statusHtml}</td>
                        <td>
                            <div style="display:flex; flex-direction:column; gap:5px;">
                                <button type="button" class="btn-sm" onclick="loadRowToForm(${idx})" title="Muat data ini ke form editor">
                                    <i class="fa-solid fa-arrow-down-to-bracket"></i> Muat ke Form
                                </button>
                                ${!row.is_sent ? `
                                <button type="button" class="btn-sm primary" id="btn-kirim-row-${idx}" onclick="sendSingleRow(${idx})" ${row.ready ? '' : 'disabled'} title="${row.ready ? 'Kirim langsung ke SATUSEHAT' : 'NIK Pasien harus 16 digit'}">
                                    <i class="fa-solid fa-paper-plane"></i> Kirim
                                </button>` : ''}
                            </div>
                        </td>
                    </tr>`;
            }).join('');
        })
        .catch(err => {
            tbody.innerHTML = `<tr><td colspan="6" style="text-align:center; padding:20px; color: var(--error);">❌ Gagal memuat data: ${escHtml(err.message)}</td></tr>`;
        });
    }

    function loadRowToForm(idx) {
        const row = loadedRows[idx];
        if (!row) return;

        switchTab('form');

        document.getElementById('nik_lookup').value = row.no_ktp || '';
        document.getElementById('patient_id').value = '';
        document.getElementById('patient_name').value = row.nm_pasien || '';

        document.getElementById('type_code').value = row.program_code || 'ANC';
        document.getElementById('status').value = 'active';
        document.getElementById('identifier_value').value = `${row.program_code}-${String(row.no_rawat).replace(/\//g, '-')}`;
        document.getElementById('no_rawat').value = row.no_rawat || '';

        const dtVal = `${row.tgl_registrasi}T${(row.jam_reg || '00:00:00').substring(0, 5)}`;
        document.getElementById('start_time').value = dtVal;
        document.getElementById('end_time').value = '';

        document.getElementById('condition_id').value = row.id_condition || '';
        document.getElementById('condition_display').value = row.nm_penyakit || '';

        updateJSONFromForm();
        document.getElementById('editor-workspace').scrollIntoView({ behavior: 'smooth', block: 'start' });

        if (row.has_nik_pasien) {
            lookupPatientByNIK();
        } else {
            const fb = document.getElementById('nik-lookup-feedback');
            fb.style.color = '#b45309';
            fb.textContent = '⚠️ NIK Pasien di SIMRS belum 16 digit.';
        }
    }

    async function sendSingleRow(idx, silent = false) {
        const row = loadedRows[idx];
        if (!row) return false;

        const btn = document.getElementById(`btn-kirim-row-${idx}`);
        const statusCell = document.getElementById(`eoc-status-${idx}`);
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Mengirim...';
        }

        const fd = new FormData();
        fd.append('action', 'kirim_eoc_otomatis');
        fd.append('no_rawat', row.no_rawat);
        fd.append('program_code', row.program_code);
        fd.append('status', 'active');

        try {
            const res = await fetch('satu_sehat_kirim_episode_of_care.php', {
                method: 'POST',
                body: fd,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const data = await res.json();

            if (!silent) {
                document.getElementById('console-output').style.display = 'block';
                resetSteps();
                setStepStatus('step-validate', 'success');
                setStepStatus('step-auth', data.step === 'token' && !data.success ? 'failed' : 'success');
                setStepStatus('step-send', data.success ? 'success' : 'failed');
                setStepStatus('step-db', data.db_saved ? 'success' : 'failed');
                if (data.payload_sent) {
                    liveJsonPreview.textContent = JSON.stringify(data.payload_sent, null, 2);
                }
                if (data.success) {
                    showConsoleSuccess(data.message + (data.db_saved ? ' & Tersimpan di satu_sehat_episodeofcare.' : ''), data.http_code, data.response);
                } else {
                    showConsoleError(data.message, data.http_code, data.response);
                }
            }

            if (data.success) {
                row.is_sent = true;
                row.ready = false;
                row.id_episodeofcare = data.id_episodeofcare || '';
                if (statusCell) {
                    statusCell.innerHTML = `<span class="badge badge-ok"><i class="fa-solid fa-circle-check"></i> Terkirim</span>
                                            <div style="font-size:11px; color:var(--text-muted); margin-top:4px; word-break:break-all;"><code>${escHtml(row.id_episodeofcare)}</code></div>`;
                }
                if (btn) btn.remove();
                if (!silent) loadEocList();
                return true;
            } else {
                if (statusCell) {
                    statusCell.innerHTML = `<span class="badge badge-err"><i class="fa-solid fa-xmark"></i> Gagal</span>
                                            <div style="font-size:11px; color:#991b1b; margin-top:3px;">${escHtml(data.message)}</div>`;
                }
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fa-solid fa-paper-plane"></i> Kirim';
                }
                return false;
            }
        } catch (err) {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = '<i class="fa-solid fa-paper-plane"></i> Kirim';
            }
            if (!silent) alert('Gagal mengirim: ' + err.message);
            return false;
        }
    }

    async function sendAllReady() {
        const readyIndices = loadedRows.map((r, i) => r.ready ? i : -1).filter(i => i >= 0);
        if (readyIndices.length === 0) return;
        if (!confirm(`Kirim ${readyIndices.length} EpisodeOfCare (ANC / TBC) yang siap kirim ke SATUSEHAT sekarang?`)) return;

        const btnBatch = document.getElementById('btn-send-batch');
        const banner = document.getElementById('batch-banner');
        const progressText = document.getElementById('batch-progress-text');

        btnBatch.disabled = true;
        banner.style.display = 'flex';

        let ok = 0, fail = 0;
        for (let k = 0; k < readyIndices.length; k++) {
            const idx = readyIndices[k];
            progressText.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> Mengirim ${k + 1} / ${readyIndices.length} (${escHtml(loadedRows[idx].program_code)} — ${escHtml(loadedRows[idx].nm_pasien)})... Berhasil: ${ok}, Gagal: ${fail}`;
            const success = await sendSingleRow(idx, true);
            if (success) ok++; else fail++;
        }

        progressText.innerHTML = `<i class="fa-solid fa-circle-check"></i> Selesai batch kirim EpisodeOfCare — Berhasil: <b>${ok}</b>, Gagal: <b>${fail}</b>.`;
        loadEocList();
    }

    // === 2. Form & Live JSON ===
    function switchTab(tab) {
        currentTab = tab;
        document.getElementById('tab-form-btn').classList.toggle('active', tab === 'form');
        document.getElementById('tab-json-btn').classList.toggle('active', tab === 'json');
        document.getElementById('tab-form-content').style.display = tab === 'form' ? 'block' : 'none';
        document.getElementById('tab-json-content').style.display = tab === 'json' ? 'block' : 'none';

        if (tab === 'json') {
            rawJsonTextarea.value = generateJSONFromFields();
            liveJsonPreview.textContent = rawJsonTextarea.value;
        } else {
            updateJSONFromForm();
        }
    }

    function updateJSONFromForm() {
        if (currentTab === 'form') {
            liveJsonPreview.textContent = generateJSONFromFields();
        }
    }

    function generateJSONFromFields() {
        const patientId = document.getElementById('patient_id').value.trim();
        const patientName = document.getElementById('patient_name').value.trim();
        const status = document.getElementById('status').value;
        const typeSel = document.getElementById('type_code');
        const typeCode = typeSel.value;
        const typeDisplay = typeSel.options[typeSel.selectedIndex]?.getAttribute('data-display') || '';
        const startTime = document.getElementById('start_time').value;
        const endTime = document.getElementById('end_time').value;
        const identifierValue = document.getElementById('identifier_value').value.trim();
        const conditionId = document.getElementById('condition_id').value.trim().replace(/^Condition\//i, '');
        const conditionDisplay = document.getElementById('condition_display').value.trim();

        let startFormatted = startTime;
        if (startFormatted && startFormatted.length === 16) startFormatted += ':00+07:00';
        let endFormatted = endTime;
        if (endFormatted && endFormatted.length === 16) endFormatted += ':00+07:00';

        const jsonObject = {
            resourceType: 'EpisodeOfCare',
            identifier: [{
                system: 'http://sys-ids.kemkes.go.id/episode-of-care/' + organizationId,
                use: 'official',
                value: identifierValue
            }],
            status: status,
            statusHistory: [{
                status: status,
                period: { start: startFormatted }
            }],
            patient: {
                reference: 'Patient/' + patientId,
                display: patientName
            },
            managingOrganization: {
                reference: 'Organization/' + organizationId
            },
            period: {
                start: startFormatted
            }
        };

        if (typeCode) {
            jsonObject.type = [{
                coding: [{
                    system: 'http://terminology.kemkes.go.id/CodeSystem/episodeofcare-type',
                    code: typeCode,
                    display: typeDisplay || typeCode
                }]
            }];
        }

        if (conditionId) {
            jsonObject.diagnosis = [{
                condition: {
                    reference: 'Condition/' + conditionId,
                    display: conditionDisplay || typeDisplay || 'Diagnosis'
                },
                role: {
                    coding: [{
                        system: 'http://terminology.hl7.org/CodeSystem/diagnosis-role',
                        code: 'DD',
                        display: 'Discharge diagnosis'
                    }]
                },
                rank: 1
            }];
        }

        if (endFormatted) {
            jsonObject.period.end = endFormatted;
            jsonObject.statusHistory[0].period.end = endFormatted;
        }

        return JSON.stringify(jsonObject, null, 2);
    }

    function submitToSatuSehat() {
        const consoleArea = document.getElementById('console-output');
        consoleArea.style.display = 'block';
        resetSteps();

        const btnSubmit = document.getElementById('btn-submit-fhir');
        const originalBtnHtml = btnSubmit.innerHTML;
        btnSubmit.disabled = true;
        btnSubmit.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i> Memproses...';

        const payloadToSend = (currentTab === 'form') ? generateJSONFromFields() : rawJsonTextarea.value;

        try {
            JSON.parse(payloadToSend);
            setStepStatus('step-validate', 'success');
        } catch (e) {
            setStepStatus('step-validate', 'failed');
            showConsoleError('JSON Validation Error: ' + e.message, 400);
            btnSubmit.disabled = false;
            btnSubmit.innerHTML = originalBtnHtml;
            return;
        }

        setStepStatus('step-auth', 'active');

        const formData = new FormData();
        formData.append('action', 'kirim_episodeofcare');
        formData.append('payload', payloadToSend);
        formData.append('no_rawat', document.getElementById('no_rawat').value.trim());

        const startTime = performance.now();

        fetch('satu_sehat_kirim_episode_of_care.php', {
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(response => {
            if (!response.ok) throw new Error('Respons jaringan bermasalah (HTTP ' + response.status + ')');
            return response.json();
        })
        .then(data => {
            document.getElementById('response-time').textContent = 'Latency: ' + Math.round(performance.now() - startTime) + 'ms';

            if (data.step === 'token' && !data.success) {
                setStepStatus('step-auth', 'failed');
                setStepStatus('step-send', 'failed');
                setStepStatus('step-db', 'failed');
                showConsoleError(data.message, data.http_code || 401, data.response);
                return;
            }
            setStepStatus('step-auth', 'success');

            if (data.success) {
                setStepStatus('step-send', 'success');
                if (data.db_saved) {
                    setStepStatus('step-db', 'success');
                    showConsoleSuccess(data.message + ' & Berhasil sinkronisasi ke tabel satu_sehat_episodeofcare.', data.http_code, data.response);
                    loadEocList();
                } else if (data.db_error) {
                    setStepStatus('step-db', 'failed');
                    showConsoleError(data.message + ' | Database Error: ' + data.db_error, data.http_code, data.response);
                } else {
                    setStepStatus('step-db', 'success');
                    document.getElementById('step-db-text').textContent = 'Langkah 4: Sinkronisasi DB SIMRS Lokal (Dilewati - Nomor Rawat Kosong)';
                    showConsoleSuccess(data.message + ' (Sinkronisasi DB dilewati)', data.http_code, data.response);
                }
            } else {
                setStepStatus('step-send', 'failed');
                setStepStatus('step-db', 'failed');
                showConsoleError(data.message, data.http_code, data.response);
            }
        })
        .catch(error => {
            setStepStatus('step-auth', 'failed');
            setStepStatus('step-send', 'failed');
            setStepStatus('step-db', 'failed');
            showConsoleError(error.message, 500);
        })
        .finally(() => {
            btnSubmit.disabled = false;
            btnSubmit.innerHTML = originalBtnHtml;
        });
    }

    function resetSteps() {
        ['step-auth', 'step-validate', 'step-send', 'step-db'].forEach(stepId => {
            const el = document.getElementById(stepId);
            el.className = 'step-item';
            el.querySelector('.step-icon').innerHTML = getStepDefaultIcon(stepId);
        });
        document.getElementById('step-db-text').textContent = 'Langkah 4: Sinkronisasi Database SIMRS Lokal...';
        document.getElementById('status-code-badge').className = 'response-code-badge';
        document.getElementById('status-code-badge').textContent = '';
        document.getElementById('response-message').textContent = '';
        document.getElementById('response-json-box').textContent = '';
        document.getElementById('response-time').textContent = '';
    }

    function getStepDefaultIcon(stepId) {
        if (stepId === 'step-auth') return '<i class="fa-solid fa-key"></i>';
        if (stepId === 'step-validate') return '<i class="fa-solid fa-check-double"></i>';
        if (stepId === 'step-send') return '<i class="fa-solid fa-cloud-arrow-up"></i>';
        if (stepId === 'step-db') return '<i class="fa-solid fa-database"></i>';
        return '';
    }

    function setStepStatus(stepId, status) {
        const el = document.getElementById(stepId);
        el.className = `step-item ${status}`;
        const iconContainer = el.querySelector('.step-icon');
        if (status === 'active') iconContainer.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';
        else if (status === 'success') iconContainer.innerHTML = '<i class="fa-solid fa-check"></i>';
        else if (status === 'failed') iconContainer.innerHTML = '<i class="fa-solid fa-xmark"></i>';
    }

    function showConsoleError(message, httpCode, fullResponse = null) {
        const badge = document.getElementById('status-code-badge');
        badge.className = 'response-code-badge s5xx';
        badge.textContent = httpCode ? `HTTP ${httpCode}` : 'ERROR';
        const msgBox = document.getElementById('response-message');
        msgBox.style.color = 'var(--error)';
        msgBox.textContent = message;
        document.getElementById('response-json-box').textContent = fullResponse
            ? JSON.stringify(fullResponse, null, 2)
            : JSON.stringify({ error: message, timestamp: new Date().toISOString() }, null, 2);
    }

    function showConsoleSuccess(message, httpCode, fullResponse) {
        const badge = document.getElementById('status-code-badge');
        badge.className = 'response-code-badge s2xx';
        badge.textContent = `HTTP ${httpCode || 201}`;
        const msgBox = document.getElementById('response-message');
        msgBox.style.color = 'var(--success)';
        msgBox.textContent = message;
        document.getElementById('response-json-box').textContent = JSON.stringify(fullResponse, null, 2);
    }

    function copyJSONToClipboard() {
        const jsonText = (currentTab === 'form') ? generateJSONFromFields() : rawJsonTextarea.value;
        navigator.clipboard.writeText(jsonText)
            .then(() => alert('✅ Payload JSON berhasil disalin ke clipboard!'))
            .catch(err => alert('❌ Gagal menyalin JSON: ' + err));
    }

    function clearTokenCache() {
        if (!confirm('Apakah Anda yakin ingin menghapus cache token & IHS SATUSEHAT di sesi ini?')) return;
        const fd = new FormData();
        fd.append('action', 'clear_token');
        fetch('satu_sehat_kirim_episode_of_care.php', {
            method: 'POST',
            body: fd,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(res => res.json())
        .then(data => alert(data.message))
        .catch(err => alert('Gagal membersihkan cache token: ' + err));
    }

    document.getElementById('nik_lookup').addEventListener('keypress', function(e) {
        if (e.key === 'Enter') { e.preventDefault(); lookupPatientByNIK(); }
    });

    function lookupPatientByNIK() {
        const nik = document.getElementById('nik_lookup').value.trim();
        const feedback = document.getElementById('nik-lookup-feedback');
        const btn = document.getElementById('btn-nik-lookup');
        if (!/^\d{16}$/.test(nik)) {
            feedback.style.color = 'var(--error)';
            feedback.textContent = '⚠️ NIK harus berisi tepat 16 digit angka.';
            return;
        }
        feedback.style.color = 'var(--text-muted)';
        feedback.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Mencari IHS Pasien di SATUSEHAT...';
        btn.disabled = true;

        const fd = new FormData();
        fd.append('action', 'cari_pasien_nik');
        fd.append('nik', nik);
        fetch('satu_sehat_kirim_episode_of_care.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(res => res.json())
            .then(data => {
                btn.disabled = false;
                if (data.success) {
                    feedback.style.color = 'var(--success)';
                    feedback.innerHTML = '✅ Pasien ditemukan: ' + escHtml(data.id);
                    document.getElementById('patient_id').value = data.id;
                    if (data.name) document.getElementById('patient_name').value = data.name;
                    updateJSONFromForm();
                } else {
                    feedback.style.color = 'var(--error)';
                    feedback.textContent = '❌ ' + data.message;
                }
            })
            .catch(err => {
                btn.disabled = false;
                feedback.style.color = 'var(--error)';
                feedback.textContent = '❌ Terjadi kesalahan: ' + err.message;
            });
    }
</script>
<?php include 'layout/footer.php'; ?>
