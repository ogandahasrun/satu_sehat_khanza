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

// Handle AJAX Request untuk data SIMRS & pengiriman ke SATUSEHAT
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');

    // 1. Muat daftar pemberian vaksin dari detail_pemberian_obat x satu_sehat_mapping_vaksin
    if ($_POST['action'] === 'load_vaksin_list') {
        $tgl1 = trim($_POST['tgl1'] ?? date('Y-m-d', strtotime('-30 days')));
        $tgl2 = trim($_POST['tgl2'] ?? date('Y-m-d'));
        $status_kirim = trim($_POST['status_kirim'] ?? 'all');
        $search = trim($_POST['search'] ?? '');

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl1)) {
            $tgl1 = date('Y-m-d', strtotime('-30 days'));
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl2)) {
            $tgl2 = date('Y-m-d');
        }

        $sql = "SELECT dpo.no_rawat, dpo.tgl_perawatan, dpo.jam, dpo.kode_brng,
                       dpo.jml, dpo.no_batch, dpo.no_faktur,
                       rp.tgl_registrasi, rp.no_rkm_medis, rp.kd_poli, rp.status_lanjut, rp.status_bayar,
                       pas.nm_pasien, pas.no_ktp,
                       peg.nama AS nm_dokter, peg.no_ktp AS ktp_dokter,
                       IFNULL(pol.nm_poli, rp.kd_poli) AS nm_poli,
                       IFNULL(db.nama_brng, dpo.kode_brng) AS nama_brng,
                       mv.vaksin_code, mv.vaksin_system, mv.vaksin_display,
                       mv.route_code, mv.route_system, mv.route_display,
                       mv.dose_quantity_code, mv.dose_quantity_system, mv.dose_quantity_unit,
                       IFNULL(ap.aturan, '') AS aturan,
                       IFNULL(se.id_encounter, '') AS id_encounter,
                       COALESCE(
                           NULLIF(ml.id_lokasi_satusehat, ''),
                           (SELECT mlr.id_lokasi_satusehat
                            FROM kamar_inap ki
                            INNER JOIN satu_sehat_mapping_lokasi_ranap mlr ON mlr.kd_kamar = ki.kd_kamar
                            WHERE ki.no_rawat = rp.no_rawat
                            ORDER BY ki.tgl_masuk DESC, ki.jam_masuk DESC
                            LIMIT 1),
                           ''
                       ) AS id_lokasi_satusehat,
                       IFNULL((SELECT tgl_kadaluarsa FROM data_batch
                               WHERE no_batch = dpo.no_batch AND kode_brng = dpo.kode_brng AND no_faktur = dpo.no_faktur
                               LIMIT 1), '') AS tgl_kadaluarsa,
                       IFNULL(im.id_immunization, '') AS id_immunization
                FROM detail_pemberian_obat dpo
                INNER JOIN satu_sehat_mapping_vaksin mv ON mv.kode_brng = dpo.kode_brng
                INNER JOIN reg_periksa rp ON rp.no_rawat = dpo.no_rawat
                INNER JOIN pasien pas ON pas.no_rkm_medis = rp.no_rkm_medis
                INNER JOIN pegawai peg ON peg.nik = rp.kd_dokter
                LEFT JOIN databarang db ON db.kode_brng = dpo.kode_brng
                LEFT JOIN poliklinik pol ON pol.kd_poli = rp.kd_poli
                LEFT JOIN aturan_pakai ap ON ap.tgl_perawatan = dpo.tgl_perawatan
                                         AND ap.jam = dpo.jam
                                         AND ap.no_rawat = dpo.no_rawat
                                         AND ap.kode_brng = dpo.kode_brng
                LEFT JOIN satu_sehat_encounter se ON se.no_rawat = rp.no_rawat
                LEFT JOIN satu_sehat_mapping_lokasi_ralan ml ON ml.kd_poli = rp.kd_poli
                LEFT JOIN satu_sehat_immunization im ON im.no_rawat = dpo.no_rawat
                                                    AND im.tgl_perawatan = dpo.tgl_perawatan
                                                    AND im.jam = dpo.jam
                                                    AND im.kode_brng = dpo.kode_brng
                                                    AND im.no_batch = dpo.no_batch
                                                    AND im.no_faktur = dpo.no_faktur
                WHERE dpo.tgl_perawatan BETWEEN ? AND ?";

        $types = 'ss';
        $params = [$tgl1, $tgl2];

        if ($status_kirim === 'terkirim') {
            $sql .= " AND im.id_immunization IS NOT NULL AND im.id_immunization <> ''";
        } elseif ($status_kirim === 'belum') {
            $sql .= " AND (im.id_immunization IS NULL OR im.id_immunization = '')";
        }

        if ($search !== '') {
            $like = '%' . $search . '%';
            $sql .= " AND (dpo.no_rawat LIKE ? OR rp.no_rkm_medis LIKE ? OR pas.nm_pasien LIKE ? OR db.nama_brng LIKE ? OR mv.vaksin_display LIKE ? OR mv.vaksin_code LIKE ?)";
            $types .= 'ssssss';
            array_push($params, $like, $like, $like, $like, $like, $like);
        }

        $sql .= " ORDER BY dpo.tgl_perawatan DESC, dpo.jam DESC LIMIT 300";

        $stmt = $koneksi->prepare($sql);
        if (!$stmt) {
            echo json_encode(['success' => false, 'message' => 'Query gagal: ' . $koneksi->error]);
            exit();
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();

        $rows = [];
        $summary = ['total' => 0, 'terkirim' => 0, 'belum' => 0, 'siap_kirim' => 0, 'kurang_syarat' => 0];

        while ($r = $res->fetch_assoc()) {
            $isSent = trim((string)$r['id_immunization']) !== '';
            $hasEnc = trim((string)$r['id_encounter']) !== '';
            $nikPasien = trim((string)$r['no_ktp']);
            $nikDokter = trim((string)$r['ktp_dokter']);
            $hasNikPasien = (bool)preg_match('/^\d{16}$/', $nikPasien);
            $hasNikDokter = (bool)preg_match('/^\d{16}$/', $nikDokter);
            $hasLokasi = trim((string)$r['id_lokasi_satusehat']) !== '';

            $missing = [];
            if (!$hasEnc) $missing[] = 'Belum Encounter';
            if (!$hasNikPasien) $missing[] = 'NIK Pasien != 16 digit';
            if (!$hasNikDokter) $missing[] = 'NIK Dokter != 16 digit';

            $ready = (!$isSent && $hasEnc && $hasNikPasien && $hasNikDokter);

            $summary['total']++;
            if ($isSent) {
                $summary['terkirim']++;
            } else {
                $summary['belum']++;
                if ($ready) {
                    $summary['siap_kirim']++;
                } else {
                    $summary['kurang_syarat']++;
                }
            }

            $r['is_sent'] = $isSent;
            $r['has_encounter'] = $hasEnc;
            $r['has_nik_pasien'] = $hasNikPasien;
            $r['has_nik_dokter'] = $hasNikDokter;
            $r['has_lokasi'] = $hasLokasi;
            $r['ready'] = $ready;
            $r['missing_reasons'] = $missing;
            $rows[] = $r;
        }
        $stmt->close();

        $mapCount = 0;
        $mcRes = mysqli_query($koneksi, "SELECT COUNT(*) AS c FROM satu_sehat_mapping_vaksin");
        if ($mcRes && ($mcRow = mysqli_fetch_assoc($mcRes))) {
            $mapCount = (int)$mcRow['c'];
        }

        echo json_encode([
            'success' => true,
            'mapping_count' => $mapCount,
            'summary' => $summary,
            'rows' => $rows,
        ], JSON_UNESCAPED_UNICODE);
        exit();
    }

    // 2. Kirim 1 baris langsung dari detail_pemberian_obat x satu_sehat_mapping_vaksin
    if ($_POST['action'] === 'kirim_vaksin_otomatis') {
        $no_rawat = trim($_POST['no_rawat'] ?? '');
        $tgl_perawatan = trim($_POST['tgl_perawatan'] ?? '');
        $jam = trim($_POST['jam'] ?? '');
        $kode_brng = trim($_POST['kode_brng'] ?? '');
        $no_batch = (string)($_POST['no_batch'] ?? '');
        $no_faktur = (string)($_POST['no_faktur'] ?? '');
        $default_batch = trim($_POST['default_batch'] ?? '');
        $default_exp = trim($_POST['default_exp'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $default_exp)) {
            $default_exp = '';
        }
        $reason_code = trim($_POST['reason_code'] ?? 'IM-Program');
        if (!in_array($reason_code, ['IM-Program', 'IM-Pilihan'], true)) {
            $reason_code = 'IM-Program';
        }
        $reason_display = ($reason_code === 'IM-Pilihan') ? 'Imunisasi Pilihan' : 'Imunisasi Program';

        if ($no_rawat === '' || $tgl_perawatan === '' || $jam === '' || $kode_brng === '') {
            echo json_encode(['success' => false, 'message' => 'Parameter kunci data pemberian obat tidak lengkap.']);
            exit();
        }

        $sql = "SELECT dpo.no_rawat, dpo.tgl_perawatan, dpo.jam, dpo.kode_brng,
                       dpo.jml, dpo.no_batch, dpo.no_faktur,
                       pas.nm_pasien, pas.no_ktp,
                       peg.nama AS nm_dokter, peg.no_ktp AS ktp_dokter,
                       IFNULL(pol.nm_poli, rp.kd_poli) AS nm_poli,
                       mv.vaksin_code, mv.vaksin_system, mv.vaksin_display,
                       mv.route_code, mv.route_system, mv.route_display,
                       mv.dose_quantity_code, mv.dose_quantity_system, mv.dose_quantity_unit,
                       IFNULL(ap.aturan, '') AS aturan,
                       IFNULL(se.id_encounter, '') AS id_encounter,
                       COALESCE(
                           NULLIF(ml.id_lokasi_satusehat, ''),
                           (SELECT mlr.id_lokasi_satusehat
                            FROM kamar_inap ki
                            INNER JOIN satu_sehat_mapping_lokasi_ranap mlr ON mlr.kd_kamar = ki.kd_kamar
                            WHERE ki.no_rawat = rp.no_rawat
                            ORDER BY ki.tgl_masuk DESC, ki.jam_masuk DESC
                            LIMIT 1),
                           ''
                       ) AS id_lokasi_satusehat,
                       IFNULL((SELECT tgl_kadaluarsa FROM data_batch
                               WHERE no_batch = dpo.no_batch AND kode_brng = dpo.kode_brng AND no_faktur = dpo.no_faktur
                               LIMIT 1), '') AS tgl_kadaluarsa
                FROM detail_pemberian_obat dpo
                INNER JOIN satu_sehat_mapping_vaksin mv ON mv.kode_brng = dpo.kode_brng
                INNER JOIN reg_periksa rp ON rp.no_rawat = dpo.no_rawat
                INNER JOIN pasien pas ON pas.no_rkm_medis = rp.no_rkm_medis
                INNER JOIN pegawai peg ON peg.nik = rp.kd_dokter
                LEFT JOIN poliklinik pol ON pol.kd_poli = rp.kd_poli
                LEFT JOIN aturan_pakai ap ON ap.tgl_perawatan = dpo.tgl_perawatan
                                         AND ap.jam = dpo.jam
                                         AND ap.no_rawat = dpo.no_rawat
                                         AND ap.kode_brng = dpo.kode_brng
                LEFT JOIN satu_sehat_encounter se ON se.no_rawat = rp.no_rawat
                LEFT JOIN satu_sehat_mapping_lokasi_ralan ml ON ml.kd_poli = rp.kd_poli
                WHERE dpo.no_rawat = ? AND dpo.tgl_perawatan = ? AND dpo.jam = ?
                  AND dpo.kode_brng = ? AND dpo.no_batch = ? AND dpo.no_faktur = ?
                LIMIT 1";
        $stmt = $koneksi->prepare($sql);
        $stmt->bind_param("ssssss", $no_rawat, $tgl_perawatan, $jam, $kode_brng, $no_batch, $no_faktur);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) {
            echo json_encode(['success' => false, 'message' => 'Data pemberian vaksin tidak ditemukan di detail_pemberian_obat / satu_sehat_mapping_vaksin.']);
            exit();
        }

        if (trim((string)$row['id_encounter']) === '') {
            echo json_encode(['success' => false, 'message' => 'Encounter belum terkirim untuk No. Rawat ' . $no_rawat . '. Kirim Encounter terlebih dahulu.']);
            exit();
        }

        $nikPasien = trim((string)$row['no_ktp']);
        $nikDokter = trim((string)$row['ktp_dokter']);
        if (!preg_match('/^\d{16}$/', $nikPasien)) {
            echo json_encode(['success' => false, 'message' => 'NIK Pasien tidak valid (harus 16 digit): "' . $nikPasien . '"']);
            exit();
        }
        if (!preg_match('/^\d{16}$/', $nikDokter)) {
            echo json_encode(['success' => false, 'message' => 'NIK Dokter tidak valid (harus 16 digit): "' . $nikDokter . '"']);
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

        $pracRes = searchPractitionerByNIK($token, $nikDokter);
        if (!$pracRes['success'] || empty($pracRes['id'])) {
            echo json_encode(['success' => false, 'step' => 'lookup_practitioner', 'message' => $pracRes['message'] ?? 'IHS Dokter tidak ditemukan.']);
            exit();
        }

        $dt = $row['tgl_perawatan'] . 'T' . $row['jam'] . '+07:00';
        $doseNum = (int)preg_replace('/[^0-9]/', '', (string)$row['aturan']);
        if ($doseNum <= 0) {
            $doseNum = 1;
        }

        $locId = trim((string)$row['id_lokasi_satusehat']);
        $locDisplay = trim((string)$row['nm_poli']) ?: $nama_instansi;
        $locationObj = ['display' => $locDisplay];
        if ($locId !== '') {
            $locationObj = ['reference' => 'Location/' . $locId, 'display' => $locDisplay];
        }

        $payload = [
            'resourceType'       => 'Immunization',
            'status'             => 'completed',
            'vaccineCode'        => [
                'coding' => [[
                    'system'  => $row['vaksin_system'] ?: 'http://sys-ids.kemkes.go.id/kfa',
                    'code'    => $row['vaksin_code'],
                    'display' => $row['vaksin_display'],
                ]],
            ],
            'patient'            => [
                'reference' => 'Patient/' . $patRes['id'],
                'display'   => $patRes['name'] ?: $row['nm_pasien'],
            ],
            'encounter'          => ['reference' => 'Encounter/' . $row['id_encounter']],
            'occurrenceDateTime' => $dt,
            'recorded'           => $dt,
            'primarySource'      => true,
            'location'           => $locationObj,
            'performer'          => [[
                'function' => [
                    'coding' => [[
                        'system'  => 'http://terminology.hl7.org/CodeSystem/v2-0443',
                        'code'    => 'AP',
                        'display' => 'Administering Provider',
                    ]],
                ],
                'actor' => [
                    'reference' => 'Practitioner/' . $pracRes['id'],
                    'display'   => $pracRes['name'] ?: $row['nm_dokter'],
                ],
            ]],
            'reasonCode'         => [[
                'coding' => [[
                    'system'  => 'http://terminology.kemkes.go.id/CodeSystem/immunization-reason',
                    'code'    => $reason_code,
                    'display' => $reason_display,
                ]],
            ]],
            'protocolApplied'    => [['doseNumberPositiveInt' => $doseNum]],
        ];

        if (trim((string)$row['route_code']) !== '') {
            $payload['route'] = [
                'coding' => [[
                    'system'  => $row['route_system'] ?: 'http://www.whocc.no/atc',
                    'code'    => $row['route_code'],
                    'display' => $row['route_display'],
                ]],
            ];
        }

        if (trim((string)$row['dose_quantity_code']) !== '' && (float)$row['jml'] > 0) {
            $payload['doseQuantity'] = [
                'value'  => (float)$row['jml'],
                'unit'   => $row['dose_quantity_unit'] ?: $row['dose_quantity_code'],
                'system' => $row['dose_quantity_system'] ?: 'http://unitsofmeasure.org',
                'code'   => $row['dose_quantity_code'],
            ];
        }

        $batchClean = trim((string)$row['no_batch']);
        $exp = '';
        $tglPemberian = (string)$row['tgl_perawatan'];
        if ($batchClean !== '' && $batchClean !== '-' && strtolower($batchClean) !== 'null') {
            $payload['lotNumber'] = $batchClean;
            $exp = trim((string)$row['tgl_kadaluarsa']);
        } elseif ($default_batch !== '' && $default_batch !== '-') {
            $payload['lotNumber'] = $default_batch;
        } else {
            // Fallback: cek batch terbaru di data_batch untuk kode_brng ini
            $fbStmt = $koneksi->prepare("SELECT no_batch, tgl_kadaluarsa FROM data_batch WHERE kode_brng = ? AND no_batch <> '' AND no_batch <> '-' ORDER BY tgl_beli DESC LIMIT 1");
            $fbRow = null;
            if ($fbStmt) {
                $fbStmt->bind_param("s", $row['kode_brng']);
                $fbStmt->execute();
                $fbRow = $fbStmt->get_result()->fetch_assoc();
                $fbStmt->close();
            }
            if ($fbRow && trim((string)$fbRow['no_batch']) !== '') {
                $payload['lotNumber'] = trim((string)$fbRow['no_batch']);
                $exp = trim((string)($fbRow['tgl_kadaluarsa'] ?? ''));
            } else {
                // SATUSEHAT Rule 10306 mewajibkan elemen Immunization.lotNumber saat primarySource=true
                $payload['lotNumber'] = ($default_batch !== '') ? $default_batch : '-';
            }
        }

        // SATUSEHAT Rule 10307 mewajibkan Immunization.expirationDate saat primarySource=true
        if ($exp === '' || $exp === '0000-00-00' || $exp < $tglPemberian) {
            if ($default_exp !== '' && $default_exp >= $tglPemberian) {
                $exp = $default_exp;
            } else {
                $mStmt = $koneksi->prepare("SELECT expire FROM databarang WHERE kode_brng = ? LIMIT 1");
                $mExp = '';
                if ($mStmt) {
                    $mStmt->bind_param("s", $row['kode_brng']);
                    $mStmt->execute();
                    $mRow = $mStmt->get_result()->fetch_assoc();
                    $mExp = trim((string)($mRow['expire'] ?? ''));
                    $mStmt->close();
                }
                if ($mExp !== '' && $mExp !== '0000-00-00' && $mExp >= $tglPemberian) {
                    $exp = $mExp;
                } else {
                    $exp = date('Y-m-d', strtotime($tglPemberian . ' +1 year'));
                }
            }
        }
        $payload['expirationDate'] = $exp;

        $send_res = sendImmunization($token, $payload);
        $db_saved = false;
        $db_error = '';
        $id_immunization = $send_res['response']['id'] ?? '';

        if ($send_res['success'] && $id_immunization !== '') {
            $save_stmt = $koneksi->prepare(
                "INSERT INTO satu_sehat_immunization (no_rawat, tgl_perawatan, jam, kode_brng, no_batch, no_faktur, id_immunization)
                 VALUES (?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE id_immunization = VALUES(id_immunization)"
            );
            $save_stmt->bind_param("sssssss", $row['no_rawat'], $row['tgl_perawatan'], $row['jam'], $row['kode_brng'], $row['no_batch'], $row['no_faktur'], $id_immunization);
            if ($save_stmt->execute()) {
                $db_saved = true;
            } else {
                $db_error = $save_stmt->error;
            }
            $save_stmt->close();
        }

        echo json_encode([
            'success'         => $send_res['success'],
            'step'            => 'send',
            'http_code'       => $send_res['http_code'] ?? null,
            'id_immunization' => $id_immunization,
            'message'         => $send_res['message'],
            'response'        => $send_res['response'] ?? null,
            'payload_sent'    => $payload,
            'db_saved'        => $db_saved,
            'db_error'        => $db_error,
        ], JSON_UNESCAPED_UNICODE);
        exit();
    }

    // 3. Kirim manual dari Form / JSON Editor
    if ($_POST['action'] === 'kirim_vaksin') {
        $payload_raw = $_POST['payload'] ?? '';
        $no_rawat = trim($_POST['no_rawat'] ?? '');
        $kode_brng = trim($_POST['kode_brng'] ?? '');
        $no_batch = (string)($_POST['no_batch'] ?? '');
        $no_faktur = (string)($_POST['no_faktur'] ?? '');
        $tgl_perawatan_post = trim($_POST['tgl_perawatan'] ?? '');
        $jam_post = trim($_POST['jam'] ?? '');

        $payload_decoded = json_decode($payload_raw, true);
        if ($payload_decoded === null) {
            echo json_encode([
                'success' => false,
                'message' => 'Payload JSON tidak valid: ' . json_last_error_msg()
            ]);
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

        $send_res = sendImmunization($token, $payload_decoded);

        $db_saved = false;
        $db_error = '';
        if ($send_res['success'] && !empty($no_rawat) && !empty($kode_brng)) {
            $id_immunization = $send_res['response']['id'] ?? '';
            if (!empty($id_immunization)) {
                $tgl_perawatan = $tgl_perawatan_post;
                $jam = $jam_post;
                if ($tgl_perawatan === '' || $jam === '') {
                    $occurrenceDateTime = $payload_decoded['occurrenceDateTime'] ?? '';
                    $tgl_perawatan = date('Y-m-d');
                    $jam = date('H:i:s');
                    if (!empty($occurrenceDateTime)) {
                        try {
                            $dt = new DateTime($occurrenceDateTime);
                            $tgl_perawatan = $dt->format('Y-m-d');
                            $jam = $dt->format('H:i:s');
                        } catch (Exception $e) {
                            // abaikan jika parsing gagal
                        }
                    }
                }

                $save_stmt = $koneksi->prepare(
                    "INSERT INTO satu_sehat_immunization (no_rawat, tgl_perawatan, jam, kode_brng, no_batch, no_faktur, id_immunization)
                     VALUES (?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE id_immunization = VALUES(id_immunization)"
                );
                $save_stmt->bind_param("sssssss", $no_rawat, $tgl_perawatan, $jam, $kode_brng, $no_batch, $no_faktur, $id_immunization);

                if ($save_stmt->execute()) {
                    $db_saved = true;
                } else {
                    $db_error = $save_stmt->error;
                }
                $save_stmt->close();
            }
        }

        echo json_encode([
            'success' => $send_res['success'],
            'step' => 'send',
            'token_cached' => $token_cached,
            'http_code' => $send_res['http_code'] ?? null,
            'message' => $send_res['message'],
            'response' => $send_res['response'] ?? null,
            'payload_sent' => $payload_decoded,
            'db_saved' => $db_saved,
            'db_error' => $db_error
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

    if ($_POST['action'] === 'cari_nakes_nik') {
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

/**
 * Mendapatkan Access Token dari SATUSEHAT (dengan caching session)
 */
function getSatuSehatToken() {
    global $URLAUTHSATUSEHAT, $CLIENTID, $CLIENTSECRET;

    if (isset($_SESSION['satu_sehat_token']) && isset($_SESSION['satu_sehat_token_expires']) && $_SESSION['satu_sehat_token_expires'] > time() + 60) {
        return [
            'success' => true,
            'token' => $_SESSION['satu_sehat_token'],
            'cached' => true
        ];
    }

    $url = $URLAUTHSATUSEHAT . "/accesstoken?grant_type=client_credentials";
    $postData = http_build_query([
        'client_id' => $CLIENTID,
        'client_secret' => $CLIENTSECRET
    ]);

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

        return [
            'success' => true,
            'token' => $data['access_token'],
            'cached' => false,
            'response' => $data
        ];
    }

    return [
        'success' => false,
        'message' => 'Gagal mendapatkan token. Respons server: ' . $response,
        'response' => $data
    ];
}

/**
 * Mengirim data Immunization ke FHIR server SATUSEHAT
 */
function sendImmunization($token, $payload) {
    global $URLFHIRSATUSEHAT;

    $url = $URLFHIRSATUSEHAT . "/Immunization";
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
            'message' => 'Data Imunisasi berhasil terkirim dan disimpan di SATUSEHAT.',
            'response' => $data
        ];
    }

    $err_msg = 'Gagal mengirim data. Kode HTTP: ' . $http_code;
    if (isset($data['issue'][0]['diagnostics'])) {
        $err_msg .= ' | Detail: ' . $data['issue'][0]['diagnostics'];
    } elseif (isset($data['issue'][0]['details']['text'])) {
        $err_msg .= ' | Detail: ' . $data['issue'][0]['details']['text'];
    }
    return [
        'success' => false,
        'http_code' => $http_code,
        'message' => $err_msg,
        'response' => $data
    ];
}

/**
 * Mencari data pasien di SATUSEHAT berdasarkan NIK (dengan cache session)
 */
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
        return ['success' => false, 'message' => 'Pasien dengan NIK ' . $nik . ' tidak ditemukan di basis data SATUSEHAT.'];
    }

    $err_msg = 'Gagal mencari data pasien. Kode HTTP: ' . $http_code;
    if (isset($data['issue'][0]['diagnostics'])) {
        $err_msg .= ' | Detail: ' . $data['issue'][0]['diagnostics'];
    }
    return ['success' => false, 'message' => $err_msg, 'response' => $data];
}

/**
 * Mencari data praktisi (nakes) di SATUSEHAT berdasarkan NIK (dengan cache session)
 */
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
            $practitioner = $data['entry'][0]['resource'];
            $id = $practitioner['id'] ?? '';
            $name = '';
            if (isset($practitioner['name'][0]['text'])) {
                $name = $practitioner['name'][0]['text'];
            } elseif (isset($practitioner['name'][0]['given'])) {
                $name = implode(' ', $practitioner['name'][0]['given']);
                if (isset($practitioner['name'][0]['family'])) {
                    $name .= ' ' . $practitioner['name'][0]['family'];
                }
            }
            $found = ['success' => true, 'id' => $id, 'name' => $name, 'response' => $data];
            $_SESSION['ss_ihs_practitioner'][$nik] = $found;
            return $found;
        }
        return ['success' => false, 'message' => 'Nakes dengan NIK ' . $nik . ' tidak ditemukan di basis data SATUSEHAT.'];
    }

    $err_msg = 'Gagal mencari data nakes. Kode HTTP: ' . $http_code;
    if (isset($data['issue'][0]['diagnostics'])) {
        $err_msg .= ' | Detail: ' . $data['issue'][0]['diagnostics'];
    }
    return ['success' => false, 'message' => $err_msg, 'response' => $data];
}

$default_datetime = date('Y-m-d\TH:i');
$default_tgl1 = date('Y-m-d', strtotime('-30 days'));
$default_tgl2 = date('Y-m-d');
?>
<?php
$page_title = "Kirim Vaksin SATUSEHAT";
$current_page = "vaksin";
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

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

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

        .page-title-section h1 i {
            color: var(--primary);
        }

        .connection-status-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 12px;
            background: #e0f2fe;
            color: #0369a1;
            border-radius: 30px;
            font-size: 13px;
            font-weight: 600;
        }

        .connection-status-pill.online {
            background: #dcfce7;
            color: #15803d;
        }

        /* SIMRS Data List Card */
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

        .simrs-card-title i {
            color: var(--primary);
        }

        .stat-pills {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .stat-pill {
            font-size: 12px;
            font-weight: 600;
            padding: 4px 10px;
            border-radius: 999px;
            background: #f1f5f9;
            color: #334155;
        }

        .stat-pill.green { background: #dcfce7; color: #15803d; }
        .stat-pill.teal  { background: #ccfbf1; color: #0f766e; }
        .stat-pill.amber { background: #fef3c7; color: #b45309; }
        .stat-pill.blue  { background: #dbeafe; color: #1d4ed8; }

        .filter-bar {
            padding: 14px 20px;
            border-bottom: 1px solid var(--border);
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            gap: 12px;
            background: #ffffff;
        }

        .filter-field {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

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

        .table-wrap {
            max-height: 400px;
            overflow: auto;
        }

        .vaksin-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
        }

        .vaksin-table th {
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

        .vaksin-table td {
            padding: 10px 12px;
            border-bottom: 1px solid #f1f5f9;
            vertical-align: top;
        }

        .vaksin-table tr:hover {
            background: #f8fafc;
        }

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
        .btn-sm.primary {
            background: var(--primary);
            border-color: var(--primary);
            color: #fff;
        }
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
            .workspace-grid {
                grid-template-columns: 1fr;
            }
        }

        .workspace-card {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.05);
            overflow: hidden;
            height: calc(100vh - 180px);
            min-height: 620px;
            display: flex;
            flex-direction: column;
        }

        @media (max-width: 1024px) {
            .workspace-card {
                height: auto;
            }
        }

        .card-header-tabs {
            background: #f8fafc;
            border-bottom: 1px solid var(--border);
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0 15px;
        }

        .tabs-list {
            display: flex;
            gap: 5px;
        }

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
        .tab-btn.active {
            color: var(--primary);
            border-bottom-color: var(--primary);
        }

        .header-actions {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .card-body-scrollable {
            flex: 1;
            overflow-y: auto;
            padding: 25px;
        }

        /* Form Styling */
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
        .section-divider::after {
            content: '';
            flex: 1;
            height: 1px;
            background: var(--border);
        }

        /* Code/JSON Editor Style */
        .json-editor-container {
            display: flex;
            flex-direction: column;
            height: 100%;
            position: relative;
        }

        .json-textarea {
            width: 100%;
            height: 100%;
            min-height: 480px;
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

        .btn-primary:hover {
            background: var(--primary-hover);
            transform: translateY(-1px);
        }

        .btn-primary:disabled {
            opacity: 0.55;
            cursor: not-allowed;
            transform: none;
        }

        /* Output Logs Console */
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

        .console-body {
            font-family: 'Fira Code', monospace;
            font-size: 13px;
        }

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
            <h1><i class="fa-solid fa-syringe"></i> Kirim Data Imunisasi (Vaksin)</h1>
            <p style="color: var(--text-muted); margin-top: 4px; font-size: 14px;">
                Mengambil data pemberian vaksin dari <code>detail_pemberian_obat</code> &amp; <code>satu_sehat_mapping_vaksin</code> untuk dikirim ke SATUSEHAT.
            </p>
        </div>

        <div class="header-actions">
            <span class="connection-status-pill online" id="status-pill">
                <i class="fa-solid fa-circle-check"></i> SATUSEHAT Connected
            </span>
            <button type="button" class="btn-outline" onclick="clearTokenCache()" title="Reset Session Token & IHS Cache">
                <i class="fa-solid fa-arrows-rotate"></i> Reset Token
            </button>
        </div>
    </div>

    <!-- SIMRS Vaccine List Card -->
    <div class="simrs-card">
        <div class="simrs-card-header">
            <div class="simrs-card-title">
                <i class="fa-solid fa-table-list"></i>
                Daftar Pemberian Vaksin SIMRS
            </div>
            <div class="stat-pills" id="vaksin-summary-pills">
                <span class="stat-pill blue" id="stat-mapping">Mapping: -</span>
                <span class="stat-pill" id="stat-total">Total: 0</span>
                <span class="stat-pill teal" id="stat-siap">Siap Kirim: 0</span>
                <span class="stat-pill green" id="stat-terkirim">Terkirim: 0</span>
                <span class="stat-pill amber" id="stat-kurang">Syarat Kurang: 0</span>
            </div>
        </div>

        <div class="filter-bar">
            <div class="filter-field">
                <label for="f_tgl1">Tgl Pemberian Dari</label>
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
                <label for="f_reason">Kategori Imunisasi</label>
                <select id="f_reason">
                    <option value="IM-Program">IM-Program (Imunisasi Program)</option>
                    <option value="IM-Pilihan">IM-Pilihan (Imunisasi Pilihan)</option>
                </select>
            </div>
            <div class="filter-field" style="width: 145px;">
                <label for="f_default_batch" title="Digunakan jika no_batch di detail_pemberian_obat kosong (wajib oleh SATUSEHAT Rule 10306)">Batch Default</label>
                <input type="text" id="f_default_batch" value="-" placeholder="Misal: B202601 / -">
            </div>
            <div class="filter-field" style="width: 150px;">
                <label for="f_default_exp" title="Digunakan jika tgl_kadaluarsa di data_batch kosong (wajib oleh SATUSEHAT Rule 10307); kosongkan untuk otomatis +1 tahun">Exp Default</label>
                <input type="date" id="f_default_exp" value="">
            </div>
            <div class="filter-field" style="flex: 1; min-width: 180px;">
                <label for="f_search">Cari Pasien / No.Rawat / Vaksin</label>
                <input type="text" id="f_search" placeholder="Nama, No.RM, No.Rawat, KFA...">
            </div>
            <button type="button" class="btn-primary" id="btn-load-list" onclick="loadVaksinList()">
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
            <table class="vaksin-table">
                <thead>
                    <tr>
                        <th>Tgl &amp; No. Rawat</th>
                        <th>Pasien &amp; Unit</th>
                        <th>Vaksin (Mapping KFA)</th>
                        <th>Kelengkapan Syarat</th>
                        <th>Status SATUSEHAT</th>
                        <th style="width: 155px;">Aksi</th>
                    </tr>
                </thead>
                <tbody id="vaksin-table-body">
                    <tr>
                        <td colspan="6" style="text-align:center; padding:24px; color: var(--text-muted);">
                            <i class="fa-solid fa-spinner fa-spin"></i> Memuat data pemberian vaksin dari SIMRS...
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Split-Screen Form / JSON Manual & Live Preview -->
    <div class="workspace-grid" id="editor-workspace">

        <!-- Left Workspace: Form Input or JSON Manual -->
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
                <form id="immunization-form">

                    <!-- Pasien Section -->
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

                    <!-- Vaksin Section -->
                    <div class="section-divider">Data Vaksinasi</div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="vaccine_code">Kode Vaksin (KFA)</label>
                            <input type="text" id="vaccine_code" class="form-input" placeholder="Contoh: 93026075" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="vaccine_system">System Vaksin</label>
                            <input type="text" id="vaccine_system" class="form-input" value="http://sys-ids.kemkes.go.id/kfa">
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="vaccine_display">Nama Vaksin (Display)</label>
                        <input type="text" id="vaccine_display" class="form-input" placeholder="Nama display vaksin sesuai KFA" required>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="route_code">Kode Rute (Opsional)</label>
                            <input type="text" id="route_code" class="form-input" placeholder="Contoh: inj.intramuscular">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="route_display">Display Rute</label>
                            <input type="text" id="route_display" class="form-input" placeholder="Contoh: Injection, intramuscular">
                        </div>
                    </div>
                    <input type="hidden" id="route_system" value="http://www.whocc.no/atc">

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="dose_value">Jumlah Dosis (doseQuantity)</label>
                            <input type="number" step="any" id="dose_value" class="form-input" value="1" min="0">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="dose_unit">Satuan Dosis (UCUM)</label>
                            <input type="text" id="dose_unit" class="form-input" value="mL" placeholder="Contoh: mL">
                        </div>
                    </div>
                    <input type="hidden" id="dose_code" value="mL">
                    <input type="hidden" id="dose_system" value="http://unitsofmeasure.org">

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="dose_number">Dosis Ke- (protocolApplied)</label>
                            <input type="number" id="dose_number" class="form-input" value="1" min="1" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="reason_code">Alasan / Jenis Imunisasi</label>
                            <select id="reason_code" class="form-input">
                                <option value="IM-Program">IM-Program (Imunisasi Program)</option>
                                <option value="IM-Pilihan">IM-Pilihan (Imunisasi Pilihan)</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="primary_source">Sumber Pencatatan</label>
                            <select id="primary_source" class="form-input">
                                <option value="true">Pelaksana RS (primarySource = true)</option>
                                <option value="false">Riwayat / Recall (primarySource = false)</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="expiration_date">Tanggal Kedaluwarsa (Opsional)</label>
                            <input type="date" id="expiration_date" class="form-input">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="occurrence_date_time">Waktu Pemberian Vaksin</label>
                            <input type="datetime-local" id="occurrence_date_time" class="form-input" value="<?php echo $default_datetime; ?>" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="recorded_date_time">Waktu Pencatatan Sistem</label>
                            <input type="datetime-local" id="recorded_date_time" class="form-input" value="<?php echo $default_datetime; ?>" required>
                        </div>
                    </div>

                    <!-- Kunjungan & Nakes Section -->
                    <div class="section-divider">Referensi Layanan, Lokasi &amp; Nakes</div>

                    <div class="form-group">
                        <label class="form-label" for="encounter_id">ID Kunjungan (Encounter UUID)</label>
                        <input type="text" id="encounter_id" class="form-input" placeholder="Encounter UUID dari satu_sehat_encounter" required>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="location_id">ID Lokasi SATUSEHAT (Opsional)</label>
                            <input type="text" id="location_id" class="form-input" placeholder="Location UUID">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="location_display">Nama Lokasi / Unit Pelaksana</label>
                            <input type="text" id="location_display" class="form-input" value="<?php echo htmlspecialchars($nama_instansi); ?>" placeholder="Nama Poli / Rumah Sakit" required>
                        </div>
                    </div>

                    <div class="form-group full-width">
                        <label class="form-label">Cari ID Praktisi via NIK Kemenkes (Lookup)</label>
                        <div style="display: flex; gap: 10px;">
                            <input type="text" id="nik_nakes_lookup" class="form-input" placeholder="Masukkan 16 digit NIK Dokter/Nakes" maxlength="16" style="flex: 1;">
                            <button type="button" class="btn-primary" id="btn-nik-nakes-lookup" onclick="lookupPractitionerByNIK()" style="padding: 9px 16px; box-shadow: none; white-space: nowrap;">
                                <i class="fa-solid fa-magnifying-glass"></i> Cari Nakes
                            </button>
                        </div>
                        <div id="nik-nakes-lookup-feedback" style="font-size: 12px; margin-top: 5px; font-weight: 500;"></div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="practitioner_id">ID Praktisi (IHS Nakes)</label>
                            <input type="text" id="practitioner_id" class="form-input" placeholder="Practitioner IHS" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="practitioner_name">Nama Dokter / Pemeriksa</label>
                            <input type="text" id="practitioner_name" class="form-input" placeholder="Nama Lengkap & Gelar" required>
                        </div>
                    </div>

                    <!-- Bridging SIMRS Section -->
                    <div class="section-divider">Bridging SIMRS Lokal (Simpan ke satu_sehat_immunization)</div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="no_rawat">Nomor Rawat (no_rawat)</label>
                            <input type="text" id="no_rawat" class="form-input" placeholder="Contoh: 2026/12/26/000001">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="kode_brng">Kode Barang / Vaksin (kode_brng)</label>
                            <input type="text" id="kode_brng" class="form-input" placeholder="Contoh: B000002547">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="no_batch">Nomor Batch (no_batch / lotNumber)</label>
                            <input type="text" id="no_batch" class="form-input" placeholder="Kosongkan jika tidak ada batch">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="no_faktur">Nomor Faktur (no_faktur)</label>
                            <input type="text" id="no_faktur" class="form-input" placeholder="Nomor faktur DB">
                        </div>
                    </div>
                    <input type="hidden" id="tgl_perawatan_db" value="">
                    <input type="hidden" id="jam_db" value="">

                </form>
            </div>

            <!-- Tab content JSON Manual -->
            <div class="json-editor-container" id="tab-json-content" style="display: none;">
                <textarea id="raw_json_textarea" class="json-textarea" spellcheck="false"></textarea>
            </div>
        </div>

        <!-- Right Workspace: Preview & Send Console -->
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
                            <span>Langkah 3: Transmisi Data ke Endpoint Imunisasi...</span>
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
    const rawJsonTextarea = document.getElementById('raw_json_textarea');
    const liveJsonPreview = document.getElementById('live-json-preview');

    function escHtml(str) {
        return String(str ?? '').replace(/[&<>"']/g, s => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[s]));
    }

    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('#immunization-form input, #immunization-form select').forEach(el => {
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
                loadVaksinList();
            }
        });

        updateJSONFromForm();
        loadVaksinList();
    });

    // === 1. SIMRS Data List ===
    function loadVaksinList() {
        const tbody = document.getElementById('vaksin-table-body');
        tbody.innerHTML = '<tr><td colspan="6" style="text-align:center; padding:24px; color: var(--text-muted);"><i class="fa-solid fa-spinner fa-spin"></i> Memuat data pemberian vaksin dari SIMRS...</td></tr>';

        const fd = new FormData();
        fd.append('action', 'load_vaksin_list');
        fd.append('tgl1', document.getElementById('f_tgl1').value);
        fd.append('tgl2', document.getElementById('f_tgl2').value);
        fd.append('status_kirim', document.getElementById('f_status').value);
        fd.append('search', document.getElementById('f_search').value.trim());

        fetch('satu_sehat_kirim_vaksin.php', {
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
            const s = data.summary || { total: 0, siap_kirim: 0, terkirim: 0, kurang_syarat: 0 };
            document.getElementById('stat-mapping').textContent = `Mapping Vaksin: ${data.mapping_count ?? 0}`;
            document.getElementById('stat-total').textContent = `Total: ${s.total}`;
            document.getElementById('stat-siap').textContent = `Siap Kirim: ${s.siap_kirim}`;
            document.getElementById('stat-terkirim').textContent = `Terkirim: ${s.terkirim}`;
            document.getElementById('stat-kurang').textContent = `Syarat Kurang: ${s.kurang_syarat}`;

            document.getElementById('ready-count-btn').textContent = s.siap_kirim;
            document.getElementById('btn-send-batch').disabled = (s.siap_kirim <= 0);

            if (loadedRows.length === 0) {
                tbody.innerHTML = '<tr><td colspan="6" style="text-align:center; padding:24px; color: var(--text-muted);">Tidak ada data pemberian obat yang cocok dengan <code>satu_sehat_mapping_vaksin</code> pada rentang tanggal ini.</td></tr>';
                return;
            }

            tbody.innerHTML = loadedRows.map((row, idx) => {
                const encBadge = row.has_encounter
                    ? `<span class="badge badge-ok" title="${escHtml(row.id_encounter)}"><i class="fa-solid fa-check"></i> Encounter</span>`
                    : `<span class="badge badge-err"><i class="fa-solid fa-xmark"></i> Encounter</span>`;
                const nikPBadge = row.has_nik_pasien
                    ? `<span class="badge badge-ok" title="${escHtml(row.no_ktp)}"><i class="fa-solid fa-check"></i> NIK Pasien</span>`
                    : `<span class="badge badge-err" title="NIK: ${escHtml(row.no_ktp || 'kosong')}"><i class="fa-solid fa-xmark"></i> NIK Pasien</span>`;
                const nikDBadge = row.has_nik_dokter
                    ? `<span class="badge badge-ok" title="${escHtml(row.ktp_dokter)}"><i class="fa-solid fa-check"></i> NIK Dokter</span>`
                    : `<span class="badge badge-err"><i class="fa-solid fa-xmark"></i> NIK Dokter</span>`;
                const locBadge = row.has_lokasi
                    ? `<span class="badge badge-ok"><i class="fa-solid fa-location-dot"></i> Lokasi</span>`
                    : `<span class="badge badge-warn" title="Lokasi belum termapping (tetap bisa pakai display unit)"><i class="fa-solid fa-triangle-exclamation"></i> Display Only</span>`;

                let statusHtml = '';
                if (row.is_sent) {
                    statusHtml = `<span class="badge badge-ok"><i class="fa-solid fa-circle-check"></i> Terkirim</span>
                                  <div style="font-size:11px; color:var(--text-muted); margin-top:4px; word-break:break-all;"><code>${escHtml(row.id_immunization)}</code></div>`;
                } else if (row.ready) {
                    statusHtml = `<span class="badge badge-info"><i class="fa-solid fa-paper-plane"></i> Siap Kirim</span>`;
                } else {
                    statusHtml = `<span class="badge badge-warn"><i class="fa-solid fa-clock"></i> Syarat Kurang</span>
                                  <div style="font-size:11px; color:#b45309; margin-top:3px;">${escHtml((row.missing_reasons || []).join(', '))}</div>`;
                }

                const batchClean = (row.no_batch || '').trim();
                const batchTxt = (batchClean && batchClean !== '-') ? `Batch: ${escHtml(batchClean)}` : '<span style="color:#94a3b8;">Tanpa batch</span>';

                return `
                    <tr id="vaksin-row-${idx}">
                        <td>
                            <div style="font-weight:600;">${escHtml(row.tgl_perawatan)} <span style="color:var(--text-muted); font-weight:400;">${escHtml(row.jam)}</span></div>
                            <div style="font-size:12px; color:#334155;"><code>${escHtml(row.no_rawat)}</code></div>
                            <div style="margin-top:3px;">
                                <span class="badge badge-muted">${escHtml(row.status_lanjut)}</span>
                                <span class="badge badge-muted">${escHtml(row.status_bayar)}</span>
                            </div>
                        </td>
                        <td>
                            <div style="font-weight:600;">${escHtml(row.nm_pasien)}</div>
                            <div style="font-size:12px; color:var(--text-muted);">RM: ${escHtml(row.no_rkm_medis)} | NIK: ${escHtml(row.no_ktp || '-')}</div>
                            <div style="font-size:12px; color:#475569; margin-top:2px;">${escHtml(row.nm_poli)} (${escHtml(row.kd_poli)}) &bull; ${escHtml(row.nm_dokter)}</div>
                        </td>
                        <td>
                            <div style="font-weight:600;">${escHtml(row.nama_brng)}</div>
                            <div style="font-size:11px; color:var(--primary); font-weight:600;">KFA ${escHtml(row.vaksin_code)} — ${escHtml(row.vaksin_display)}</div>
                            <div style="font-size:11px; color:var(--text-muted); margin-top:2px;">
                                Jml: ${escHtml(row.jml)} ${escHtml(row.dose_quantity_unit || '')} | Aturan: ${escHtml(row.aturan || '-')} | ${batchTxt}
                            </div>
                        </td>
                        <td>
                            <div style="display:flex; flex-wrap:wrap; gap:4px;">
                                ${encBadge} ${nikPBadge} ${nikDBadge} ${locBadge}
                            </div>
                        </td>
                        <td id="vaksin-status-${idx}">${statusHtml}</td>
                        <td>
                            <div style="display:flex; flex-direction:column; gap:5px;">
                                <button type="button" class="btn-sm" onclick="loadRowToForm(${idx})" title="Isi form di bawah dari data ini">
                                    <i class="fa-solid fa-arrow-down-to-bracket"></i> Muat ke Form
                                </button>
                                ${(!row.is_sent && !row.has_encounter && row.has_nik_pasien && row.has_nik_dokter && row.has_lokasi) ? `
                                <button type="button" class="btn-sm" id="btn-enc-row-${idx}" onclick="sendEncounterForRow(${idx})" style="border-color:#0284c7; color:#0369a1;" title="Kirim Encounter dulu untuk No. Rawat ini">
                                    <i class="fa-solid fa-user-nurse"></i> Kirim Encounter
                                </button>` : ''}
                                ${!row.is_sent ? `
                                <button type="button" class="btn-sm primary" id="btn-kirim-row-${idx}" onclick="sendSingleRow(${idx})" ${row.ready ? '' : 'disabled'} title="${row.ready ? 'Kirim langsung ke SATUSEHAT' : 'Lengkapi Encounter & NIK 16 digit terlebih dahulu'}">
                                    <i class="fa-solid fa-paper-plane"></i> Kirim Vaksin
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

        document.getElementById('nik_lookup').value = (row.no_ktp || '').trim();
        document.getElementById('patient_id').value = '';
        document.getElementById('patient_name').value = row.nm_pasien || '';

        document.getElementById('vaccine_code').value = row.vaksin_code || '';
        document.getElementById('vaccine_system').value = row.vaksin_system || 'http://sys-ids.kemkes.go.id/kfa';
        document.getElementById('vaccine_display').value = row.vaksin_display || '';

        document.getElementById('route_code').value = row.route_code || '';
        document.getElementById('route_system').value = row.route_system || 'http://www.whocc.no/atc';
        document.getElementById('route_display').value = row.route_display || '';

        document.getElementById('dose_value').value = row.jml || '1';
        document.getElementById('dose_unit').value = row.dose_quantity_unit || row.dose_quantity_code || 'mL';
        document.getElementById('dose_code').value = row.dose_quantity_code || row.dose_quantity_unit || 'mL';
        document.getElementById('dose_system').value = row.dose_quantity_system || 'http://unitsofmeasure.org';

        const aturanDigits = String(row.aturan || '').replace(/[^0-9]/g, '');
        document.getElementById('dose_number').value = (parseInt(aturanDigits, 10) > 0) ? parseInt(aturanDigits, 10) : 1;
        document.getElementById('reason_code').value = document.getElementById('f_reason').value || 'IM-Program';
        document.getElementById('primary_source').value = 'true';

        const dtVal = `${row.tgl_perawatan}T${(row.jam || '00:00:00').substring(0, 5)}`;
        document.getElementById('occurrence_date_time').value = dtVal;
        document.getElementById('recorded_date_time').value = dtVal;

        document.getElementById('encounter_id').value = row.id_encounter || '';
        document.getElementById('location_id').value = row.id_lokasi_satusehat || '';
        document.getElementById('location_display').value = row.nm_poli || <?php echo json_encode($nama_instansi); ?>;

        document.getElementById('nik_nakes_lookup').value = (row.ktp_dokter || '').trim();
        document.getElementById('practitioner_id').value = '';
        document.getElementById('practitioner_name').value = row.nm_dokter || '';

        document.getElementById('no_rawat').value = row.no_rawat || '';
        document.getElementById('kode_brng').value = row.kode_brng || '';
        document.getElementById('no_batch').value = row.no_batch || '';
        document.getElementById('no_faktur').value = row.no_faktur || '';
        document.getElementById('expiration_date').value = (row.tgl_kadaluarsa && row.tgl_kadaluarsa !== '0000-00-00') ? row.tgl_kadaluarsa : '';
        document.getElementById('tgl_perawatan_db').value = row.tgl_perawatan || '';
        document.getElementById('jam_db').value = row.jam || '';

        updateJSONFromForm();
        document.getElementById('editor-workspace').scrollIntoView({ behavior: 'smooth', block: 'start' });

        // Otomatis lookup IHS jika NIK 16 digit tersedia
        if (/^\d{16}$/.test((row.no_ktp || '').trim())) {
            lookupPatientByNIK();
        } else {
            document.getElementById('nik-lookup-feedback').style.color = '#b45309';
            document.getElementById('nik-lookup-feedback').textContent = '⚠️ NIK Pasien di SIMRS belum 16 digit. Masukkan NIK manual atau isi IHS Pasien.';
        }
        if (/^\d{16}$/.test((row.ktp_dokter || '').trim())) {
            lookupPractitionerByNIK();
        } else {
            document.getElementById('nik-nakes-lookup-feedback').style.color = '#b45309';
            document.getElementById('nik-nakes-lookup-feedback').textContent = '⚠️ NIK Dokter di SIMRS belum 16 digit.';
        }
    }

    async function sendEncounterForRow(idx) {
        const row = loadedRows[idx];
        if (!row) return;
        const btn = document.getElementById(`btn-enc-row-${idx}`);
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Encounter...';
        }
        const fd = new FormData();
        fd.append('action', 'kirim_encounter_norawat');
        fd.append('no_rawat', row.no_rawat);
        fd.append('status', 'arrived');

        try {
            const res = await fetch('satu_sehat_kirim_encounter.php', {
                method: 'POST',
                body: fd,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const data = await res.json();
            document.getElementById('console-output').style.display = 'block';
            resetSteps();
            setStepStatus('step-validate', 'success');
            setStepStatus('step-auth', data.step === 'token' && !data.success ? 'failed' : 'success');
            setStepStatus('step-send', data.success ? 'success' : 'failed');
            setStepStatus('step-db', (data.db_saved || data.already_exists) ? 'success' : 'failed');
            if (data.payload_sent) {
                liveJsonPreview.textContent = JSON.stringify(data.payload_sent, null, 2);
            }
            if (data.success) {
                showConsoleSuccess('Encounter berhasil dikirim (ID: ' + (data.id_encounter || '-') + '). Data vaksin kini siap dikirim.', data.http_code || 201, data.response || { id_encounter: data.id_encounter });
                loadVaksinList();
            } else {
                showConsoleError(data.message || 'Gagal kirim Encounter', data.http_code, data.response);
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fa-solid fa-user-nurse"></i> Kirim Encounter';
                }
            }
        } catch (err) {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = '<i class="fa-solid fa-user-nurse"></i> Kirim Encounter';
            }
            alert('Gagal mengirim Encounter: ' + err.message);
        }
    }

    async function sendSingleRow(idx, silent = false) {
        const row = loadedRows[idx];
        if (!row) return false;

        const btn = document.getElementById(`btn-kirim-row-${idx}`);
        const statusCell = document.getElementById(`vaksin-status-${idx}`);
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Mengirim...';
        }

        const fd = new FormData();
        fd.append('action', 'kirim_vaksin_otomatis');
        fd.append('no_rawat', row.no_rawat);
        fd.append('tgl_perawatan', row.tgl_perawatan);
        fd.append('jam', row.jam);
        fd.append('kode_brng', row.kode_brng);
        fd.append('no_batch', row.no_batch ?? '');
        fd.append('no_faktur', row.no_faktur ?? '');
        fd.append('default_batch', document.getElementById('f_default_batch') ? document.getElementById('f_default_batch').value.trim() : '-');
        fd.append('default_exp', document.getElementById('f_default_exp') ? document.getElementById('f_default_exp').value.trim() : '');
        fd.append('reason_code', document.getElementById('f_reason').value || 'IM-Program');

        try {
            const res = await fetch('satu_sehat_kirim_vaksin.php', {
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
                setStepStatus('step-db', data.db_saved ? 'success' : (data.success ? 'failed' : 'failed'));
                if (data.payload_sent) {
                    liveJsonPreview.textContent = JSON.stringify(data.payload_sent, null, 2);
                }
                if (data.success) {
                    showConsoleSuccess(data.message + (data.db_saved ? ' & Tersimpan di satu_sehat_immunization.' : ''), data.http_code, data.response);
                } else {
                    showConsoleError(data.message, data.http_code, data.response);
                }
            }

            if (data.success) {
                row.is_sent = true;
                row.ready = false;
                row.id_immunization = data.id_immunization || '';
                if (statusCell) {
                    statusCell.innerHTML = `<span class="badge badge-ok"><i class="fa-solid fa-circle-check"></i> Terkirim</span>
                                            <div style="font-size:11px; color:var(--text-muted); margin-top:4px; word-break:break-all;"><code>${escHtml(row.id_immunization)}</code></div>`;
                }
                if (btn) btn.remove();
                if (!silent) loadVaksinList();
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
        if (!confirm(`Kirim ${readyIndices.length} data vaksin yang sudah siap kirim ke SATUSEHAT sekarang?`)) return;

        const btnBatch = document.getElementById('btn-send-batch');
        const banner = document.getElementById('batch-banner');
        const progressText = document.getElementById('batch-progress-text');

        btnBatch.disabled = true;
        banner.style.display = 'flex';

        let ok = 0, fail = 0;
        for (let k = 0; k < readyIndices.length; k++) {
            const idx = readyIndices[k];
            progressText.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> Mengirim ${k + 1} / ${readyIndices.length} (${escHtml(loadedRows[idx].nm_pasien)})... Berhasil: ${ok}, Gagal: ${fail}`;
            const success = await sendSingleRow(idx, true);
            if (success) ok++; else fail++;
        }

        progressText.innerHTML = `<i class="fa-solid fa-circle-check"></i> Selesai batch kirim vaksin — Berhasil: <b>${ok}</b>, Gagal: <b>${fail}</b>.`;
        loadVaksinList();
    }

    // === 2. Form & JSON Preview ===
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

    function formatIsoLocal(dtVal, jamDb) {
        if (!dtVal) return '';
        if (dtVal.length === 16) {
            const sec = (jamDb && jamDb.length === 8) ? jamDb.substring(6, 8) : '00';
            return `${dtVal}:${sec}+07:00`;
        }
        return dtVal;
    }

    function generateJSONFromFields() {
        const patientId = document.getElementById('patient_id').value.trim();
        const patientName = document.getElementById('patient_name').value.trim();
        const vaccineCode = document.getElementById('vaccine_code').value.trim();
        const vaccineSystem = document.getElementById('vaccine_system').value.trim() || 'http://sys-ids.kemkes.go.id/kfa';
        const vaccineDisplay = document.getElementById('vaccine_display').value.trim();
        const routeCode = document.getElementById('route_code').value.trim();
        const routeSystem = document.getElementById('route_system').value.trim() || 'http://www.whocc.no/atc';
        const routeDisplay = document.getElementById('route_display').value.trim();
        const doseVal = parseFloat(document.getElementById('dose_value').value);
        const doseUnit = document.getElementById('dose_unit').value.trim();
        const doseCode = document.getElementById('dose_code').value.trim() || doseUnit;
        const doseSystem = document.getElementById('dose_system').value.trim() || 'http://unitsofmeasure.org';
        const doseNumber = parseInt(document.getElementById('dose_number').value, 10) || 1;
        const reasonCode = document.getElementById('reason_code').value || 'IM-Program';
        const reasonDisplay = reasonCode === 'IM-Pilihan' ? 'Imunisasi Pilihan' : 'Imunisasi Program';
        const primarySource = document.getElementById('primary_source').value === 'true';
        const jamDb = document.getElementById('jam_db').value.trim();
        const occurrenceFormatted = formatIsoLocal(document.getElementById('occurrence_date_time').value, jamDb);
        const recordedFormatted = formatIsoLocal(document.getElementById('recorded_date_time').value, jamDb);
        const encounterId = document.getElementById('encounter_id').value.trim();
        const locationId = document.getElementById('location_id').value.trim();
        const locationDisplay = document.getElementById('location_display').value.trim();
        const practitionerId = document.getElementById('practitioner_id').value.trim();
        const practitionerName = document.getElementById('practitioner_name').value.trim();
        const batchRaw = document.getElementById('no_batch').value.trim();
        const expDate = document.getElementById('expiration_date').value.trim();

        const locationObj = locationId
            ? { reference: 'Location/' + locationId, display: locationDisplay }
            : { display: locationDisplay };

        const jsonObject = {
            resourceType: 'Immunization',
            status: 'completed',
            vaccineCode: {
                coding: [{
                    system: vaccineSystem,
                    code: vaccineCode,
                    display: vaccineDisplay
                }]
            },
            patient: {
                reference: 'Patient/' + patientId,
                display: patientName
            },
            encounter: {
                reference: 'Encounter/' + encounterId
            },
            occurrenceDateTime: occurrenceFormatted,
            recorded: recordedFormatted,
            primarySource: primarySource,
            location: locationObj
        };

        if (!primarySource) {
            jsonObject.reportOrigin = {
                coding: [{
                    system: 'http://terminology.hl7.org/CodeSystem/immunization-origin',
                    code: 'recall',
                    display: 'Parent/Guardian/Patient Recall'
                }]
            };
        }

        if (batchRaw && batchRaw !== '-' && batchRaw.toLowerCase() !== 'null') {
            jsonObject.lotNumber = batchRaw;
        } else if (primarySource) {
            const defBatch = (document.getElementById('f_default_batch')?.value || '').trim();
            jsonObject.lotNumber = defBatch || '-';
        }

        if (expDate) {
            jsonObject.expirationDate = expDate;
        } else if (primarySource) {
            const defExp = (document.getElementById('f_default_exp')?.value || '').trim();
            if (defExp) {
                jsonObject.expirationDate = defExp;
            } else if (occurrenceFormatted && occurrenceFormatted.length >= 10) {
                const baseYr = parseInt(occurrenceFormatted.substring(0, 4), 10);
                jsonObject.expirationDate = (!isNaN(baseYr) ? (baseYr + 1) : (new Date().getFullYear() + 1)) + occurrenceFormatted.substring(4, 10);
            }
        }

        if (routeCode) {
            jsonObject.route = {
                coding: [{
                    system: routeSystem,
                    code: routeCode,
                    display: routeDisplay || routeCode
                }]
            };
        }

        if (doseUnit && !isNaN(doseVal) && doseVal > 0) {
            jsonObject.doseQuantity = {
                value: doseVal,
                unit: doseUnit,
                system: doseSystem,
                code: doseCode
            };
        }

        jsonObject.performer = [{
            function: {
                coding: [{
                    system: 'http://terminology.hl7.org/CodeSystem/v2-0443',
                    code: primarySource ? 'AP' : 'EP',
                    display: primarySource ? 'Administering Provider' : 'Entering Provider'
                }]
            },
            actor: {
                reference: 'Practitioner/' + practitionerId,
                display: practitionerName
            }
        }];

        jsonObject.reasonCode = [{
            coding: [{
                system: 'http://terminology.kemkes.go.id/CodeSystem/immunization-reason',
                code: reasonCode,
                display: reasonDisplay
            }]
        }];

        jsonObject.protocolApplied = [{
            doseNumberPositiveInt: doseNumber
        }];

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
        formData.append('action', 'kirim_vaksin');
        formData.append('payload', payloadToSend);
        formData.append('no_rawat', document.getElementById('no_rawat').value.trim());
        formData.append('kode_brng', document.getElementById('kode_brng').value.trim());
        formData.append('no_batch', document.getElementById('no_batch').value);
        formData.append('no_faktur', document.getElementById('no_faktur').value);
        formData.append('tgl_perawatan', document.getElementById('tgl_perawatan_db').value.trim());
        formData.append('jam', document.getElementById('jam_db').value.trim());

        const startTime = performance.now();

        fetch('satu_sehat_kirim_vaksin.php', {
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(response => {
            if (!response.ok) throw new Error('Respons jaringan bermasalah (HTTP ' + response.status + ')');
            return response.json();
        })
        .then(data => {
            const latency = Math.round(performance.now() - startTime) + 'ms';
            document.getElementById('response-time').textContent = 'Latency: ' + latency;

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
                    showConsoleSuccess(data.message + ' & Berhasil sinkronisasi ke tabel satu_sehat_immunization.', data.http_code, data.response);
                    loadVaksinList();
                } else if (data.db_error) {
                    setStepStatus('step-db', 'failed');
                    showConsoleError(data.message + ' | Database Error: ' + data.db_error, data.http_code, data.response);
                } else {
                    setStepStatus('step-db', 'success');
                    document.getElementById('step-db-text').textContent = 'Langkah 4: Sinkronisasi DB SIMRS Lokal (Dilewati - Nomor Rawat/Kode Barang Kosong)';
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
        fetch('satu_sehat_kirim_vaksin.php', {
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
        fetch('satu_sehat_kirim_vaksin.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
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

    document.getElementById('nik_nakes_lookup').addEventListener('keypress', function(e) {
        if (e.key === 'Enter') { e.preventDefault(); lookupPractitionerByNIK(); }
    });

    function lookupPractitionerByNIK() {
        const nik = document.getElementById('nik_nakes_lookup').value.trim();
        const feedback = document.getElementById('nik-nakes-lookup-feedback');
        const btn = document.getElementById('btn-nik-nakes-lookup');
        if (!/^\d{16}$/.test(nik)) {
            feedback.style.color = 'var(--error)';
            feedback.textContent = '⚠️ NIK harus berisi tepat 16 digit angka.';
            return;
        }
        feedback.style.color = 'var(--text-muted)';
        feedback.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Mencari IHS Nakes di SATUSEHAT...';
        btn.disabled = true;

        const fd = new FormData();
        fd.append('action', 'cari_nakes_nik');
        fd.append('nik', nik);
        fetch('satu_sehat_kirim_vaksin.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(res => res.json())
            .then(data => {
                btn.disabled = false;
                if (data.success) {
                    feedback.style.color = 'var(--success)';
                    feedback.innerHTML = '✅ Nakes ditemukan: ' + escHtml(data.id);
                    document.getElementById('practitioner_id').value = data.id;
                    if (data.name) document.getElementById('practitioner_name').value = data.name;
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
