<?php
/**
 * AJAX API Backend untuk Halaman Master & Sync Medication SATUSEHAT
 * Endpoint digunakan oleh satu_sehat_medication.php
 */
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/service/bootstrap.php';

$action = trim((string)($_REQUEST['action'] ?? 'list'));

function med_safe_str($v, int $maxLen): string
{
    $s = trim((string)$v);
    if (mb_strlen($s, 'UTF-8') > $maxLen) {
        $s = mb_substr($s, 0, $maxLen, 'UTF-8');
    }
    return $s;
}

function med_build_fhir_payload(array $row, string $orgId, string $existingId = ''): array
{
    $statusStr = ((string)$row['status'] === '0') ? 'inactive' : 'active';
    $payload = [
        'resourceType' => 'Medication',
    ];
    if ($existingId !== '') {
        $payload['id'] = $existingId;
    }
    $payload += [
        'meta'       => ['profile' => ['https://fhir.kemkes.go.id/r4/StructureDefinition/Medication']],
        'identifier' => [[
            'system' => 'http://sys-ids.kemkes.go.id/medication/' . $orgId,
            'use'    => 'official',
            'value'  => $row['kode_brng'],
        ]],
        'code'       => [
            'coding' => [[
                'system'  => $row['obat_system'],
                'code'    => $row['obat_code'],
                'display' => $row['obat_display'],
            ]],
        ],
        'status'     => $statusStr,
        'form'       => [
            'coding' => [[
                'system'  => $row['form_system'],
                'code'    => $row['form_code'],
                'display' => $row['form_display'],
            ]],
        ],
        'extension'  => [[
            'url'                  => 'https://fhir.kemkes.go.id/r4/StructureDefinition/MedicationType',
            'valueCodeableConcept' => [
                'coding' => [[
                    'system'  => 'http://terminology.kemkes.go.id/CodeSystem/medication-type',
                    'code'    => 'NC',
                    'display' => 'Non-compound',
                ]],
            ],
        ]],
    ];
    return $payload;
}

function med_get_summary(mysqli $db): array
{
    $totalMapped = 0;
    $sentCount = 0;
    $unsentCount = 0;
    $unmappedObat = 0;

    $q1 = mysqli_query($db, "
        SELECT COUNT(*) AS tot,
               SUM(CASE WHEN sm.id_medication IS NOT NULL AND sm.id_medication <> '' THEN 1 ELSE 0 END) AS sent,
               SUM(CASE WHEN sm.id_medication IS NULL OR sm.id_medication = '' THEN 1 ELSE 0 END) AS unsent
        FROM satu_sehat_mapping_obat m
        INNER JOIN databarang d ON d.kode_brng = m.kode_brng
        LEFT JOIN satu_sehat_medication sm ON sm.kode_brng = m.kode_brng
    ");
    if ($q1 && ($r = mysqli_fetch_assoc($q1))) {
        $totalMapped = (int)$r['tot'];
        $sentCount   = (int)$r['sent'];
        $unsentCount = (int)$r['unsent'];
    }

    $q2 = mysqli_query($db, "
        SELECT COUNT(*) AS c
        FROM databarang d
        LEFT JOIN satu_sehat_mapping_obat m ON m.kode_brng = d.kode_brng
        LEFT JOIN kategori_barang k ON k.kode = d.kode_kategori
        WHERE m.kode_brng IS NULL
          AND d.status = '1'
          AND (k.nama LIKE '%Obat%' OR k.nama IS NULL)
    ");
    if ($q2 && ($r = mysqli_fetch_assoc($q2))) {
        $unmappedObat = (int)$r['c'];
    }

    return [
        'total_mapped'  => $totalMapped,
        'sent'          => $sentCount,
        'unsent'        => $unsentCount,
        'unmapped_obat' => $unmappedObat,
    ];
}

try {
    $ctx = satusehat_bootstrap(true);
    /** @var mysqli $db */
    $db = $ctx['db'];
    /** @var SatuSehatClient $client */
    $client = $ctx['client'];
    $orgId = $client->getOrgId();

    switch ($action) {
        case 'list':
            $filter  = trim((string)($_GET['filter'] ?? 'all'));
            $search  = trim((string)($_GET['search'] ?? ''));
            $page    = max(1, (int)($_GET['page'] ?? 1));
            $perPage = min(200, max(10, (int)($_GET['per_page'] ?? 50)));
            $offset  = ($page - 1) * $perPage;

            $where = ['1=1'];
            $types = '';
            $params = [];

            if ($filter === 'belum_kirim') {
                $where[] = "(sm.id_medication IS NULL OR sm.id_medication = '')";
            } elseif ($filter === 'sudah_kirim') {
                $where[] = "(sm.id_medication IS NOT NULL AND sm.id_medication <> '')";
            } elseif ($filter === 'aktif') {
                $where[] = "d.status = '1'";
            } elseif ($filter === 'nonaktif') {
                $where[] = "d.status = '0'";
            }

            if ($search !== '') {
                $like = '%' . $search . '%';
                $where[] = "(m.kode_brng LIKE ? OR d.nama_brng LIKE ? OR m.obat_code LIKE ? OR m.obat_display LIKE ? OR IFNULL(sm.id_medication,'') LIKE ?)";
                $types .= 'sssss';
                array_push($params, $like, $like, $like, $like, $like);
            }

            $whereSql = implode(' AND ', $where);

            $cntSql = "SELECT COUNT(*) AS c
                       FROM satu_sehat_mapping_obat m
                       INNER JOIN databarang d ON d.kode_brng = m.kode_brng
                       LEFT JOIN satu_sehat_medication sm ON sm.kode_brng = m.kode_brng
                       WHERE $whereSql";
            $stCnt = $db->prepare($cntSql);
            if ($types !== '') {
                $stCnt->bind_param($types, ...$params);
            }
            $stCnt->execute();
            $totalFiltered = (int)($stCnt->get_result()->fetch_assoc()['c'] ?? 0);
            $stCnt->close();

            $sql = "SELECT m.kode_brng, d.nama_brng, d.status,
                           IFNULL(j.nama, '-') AS jenis,
                           IFNULL(k.nama, '-') AS kategori,
                           m.obat_code, m.obat_system, m.obat_display,
                           m.form_code, m.form_system, m.form_display,
                           m.numerator_code, m.numerator_system,
                           m.denominator_code, m.denominator_system,
                           m.route_code, m.route_system, m.route_display,
                           IFNULL(sm.id_medication, '') AS id_medication
                    FROM satu_sehat_mapping_obat m
                    INNER JOIN databarang d ON d.kode_brng = m.kode_brng
                    LEFT JOIN jenis j ON j.kdjns = d.kdjns
                    LEFT JOIN kategori_barang k ON k.kode = d.kode_kategori
                    LEFT JOIN satu_sehat_medication sm ON sm.kode_brng = m.kode_brng
                    WHERE $whereSql
                    ORDER BY (CASE WHEN sm.id_medication IS NULL OR sm.id_medication = '' THEN 0 ELSE 1 END),
                             d.status DESC,
                             d.nama_brng ASC
                    LIMIT ? OFFSET ?";

            $types2 = $types . 'ii';
            $params2 = array_merge($params, [$perPage, $offset]);
            $st = $db->prepare($sql);
            $st->bind_param($types2, ...$params2);
            $st->execute();
            $res = $st->get_result();
            $rows = [];
            while ($r = $res->fetch_assoc()) {
                $rows[] = $r;
            }
            $st->close();

            echo json_encode([
                'success'        => true,
                'org_id'         => $orgId,
                'summary'        => med_get_summary($db),
                'total_filtered' => $totalFiltered,
                'page'           => $page,
                'per_page'       => $perPage,
                'total_pages'    => max(1, (int)ceil($totalFiltered / $perPage)),
                'rows'           => $rows,
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'list_unmapped':
            $search  = trim((string)($_GET['search'] ?? ''));
            $onlyObat = (($_GET['only_obat'] ?? '1') !== '0');
            $page    = max(1, (int)($_GET['page'] ?? 1));
            $perPage = min(200, max(10, (int)($_GET['per_page'] ?? 50)));
            $offset  = ($page - 1) * $perPage;

            $where = ["m.kode_brng IS NULL", "d.status = '1'"];
            $types = '';
            $params = [];

            if ($onlyObat) {
                $where[] = "(k.nama LIKE '%Obat%' OR k.nama IS NULL)";
            }
            if ($search !== '') {
                $like = '%' . $search . '%';
                $where[] = "(d.kode_brng LIKE ? OR d.nama_brng LIKE ? OR IFNULL(j.nama,'') LIKE ?)";
                $types .= 'sss';
                array_push($params, $like, $like, $like);
            }
            $whereSql = implode(' AND ', $where);

            $cntSql = "SELECT COUNT(*) AS c
                       FROM databarang d
                       LEFT JOIN satu_sehat_mapping_obat m ON m.kode_brng = d.kode_brng
                       LEFT JOIN jenis j ON j.kdjns = d.kdjns
                       LEFT JOIN kategori_barang k ON k.kode = d.kode_kategori
                       WHERE $whereSql";
            $stCnt = $db->prepare($cntSql);
            if ($types !== '') {
                $stCnt->bind_param($types, ...$params);
            }
            $stCnt->execute();
            $totalFiltered = (int)($stCnt->get_result()->fetch_assoc()['c'] ?? 0);
            $stCnt->close();

            $sql = "SELECT d.kode_brng, d.nama_brng, d.kode_sat, d.status,
                           IFNULL(j.nama, '-') AS jenis,
                           IFNULL(k.nama, '-') AS kategori
                    FROM databarang d
                    LEFT JOIN satu_sehat_mapping_obat m ON m.kode_brng = d.kode_brng
                    LEFT JOIN jenis j ON j.kdjns = d.kdjns
                    LEFT JOIN kategori_barang k ON k.kode = d.kode_kategori
                    WHERE $whereSql
                    ORDER BY d.nama_brng ASC
                    LIMIT ? OFFSET ?";
            $st = $db->prepare($sql);
            $types2 = $types . 'ii';
            $params2 = array_merge($params, [$perPage, $offset]);
            $st->bind_param($types2, ...$params2);
            $st->execute();
            $res = $st->get_result();
            $rows = [];
            while ($r = $res->fetch_assoc()) {
                $rows[] = $r;
            }
            $st->close();

            echo json_encode([
                'success'        => true,
                'total_filtered' => $totalFiltered,
                'page'           => $page,
                'per_page'       => $perPage,
                'total_pages'    => max(1, (int)ceil($totalFiltered / $perPage)),
                'rows'           => $rows,
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'list_unsent_codes':
            $q = mysqli_query($db, "
                SELECT m.kode_brng, d.nama_brng, m.obat_code, m.obat_display
                FROM satu_sehat_mapping_obat m
                INNER JOIN databarang d ON d.kode_brng = m.kode_brng
                LEFT JOIN satu_sehat_medication sm ON sm.kode_brng = m.kode_brng
                WHERE sm.id_medication IS NULL OR sm.id_medication = ''
                ORDER BY d.status DESC, d.nama_brng ASC
            ");
            $items = [];
            while ($q && ($r = mysqli_fetch_assoc($q))) {
                $items[] = $r;
            }
            echo json_encode([
                'success' => true,
                'total'   => count($items),
                'items'   => $items,
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'search_kfa':
            $kw   = trim((string)($_GET['keyword'] ?? ''));
            $page = max(1, (int)($_GET['page'] ?? 1));
            $size = min(25, max(5, (int)($_GET['size'] ?? 15)));
            if ($kw === '') {
                throw new RuntimeException('Kata kunci pencarian KFA tidak boleh kosong.');
            }
            $kfaBase = str_replace('/fhir-r4/v1', '/kfa-v2', rtrim($client->getFhirUrl(), '/'));
            $url = $kfaBase . '/products/all?page=' . $page . '&size=' . $size . '&product_type=farmasi&keyword=' . rawurlencode($kw);
            $res = $client->requestAbsolute('GET', $url);
            if (!$res['success']) {
                throw new RuntimeException($res['error_message'] ?: 'Gagal menghubungi API KFA Kemenkes.');
            }
            $rawItems = $res['data']['items']['data'] ?? [];
            $items = [];
            foreach ($rawItems as $it) {
                $df = is_array($it['dosage_form'] ?? null) ? $it['dosage_form'] : [];
                $uom = is_array($it['uom'] ?? null) ? $it['uom'] : [];
                $items[] = [
                    'kfa_code'     => (string)($it['kfa_code'] ?? ''),
                    'name'         => (string)($it['name'] ?? ''),
                    'manufacturer' => (string)($it['manufacturer'] ?? ''),
                    'form_code'    => (string)($df['code'] ?? ''),
                    'form_display' => (string)($df['name'] ?? ''),
                    'uom'          => (string)($uom['name'] ?? ''),
                ];
            }
            echo json_encode([
                'success' => true,
                'total'   => (int)($res['data']['total'] ?? count($items)),
                'items'   => $items,
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'save_mapping':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new RuntimeException('Method harus POST.');
            }
            $kodeBrng   = med_safe_str($_POST['kode_brng'] ?? '', 15);
            $obatCode   = med_safe_str($_POST['obat_code'] ?? '', 15);
            $obatSystem = med_safe_str($_POST['obat_system'] ?? 'http://sys-ids.kemkes.go.id/kfa', 100);
            $obatDisp   = med_safe_str($_POST['obat_display'] ?? '', 80);
            $formCode   = med_safe_str($_POST['form_code'] ?? '', 30);
            $formSystem = med_safe_str($_POST['form_system'] ?? 'http://terminology.kemkes.go.id/CodeSystem/medication-form', 100);
            $formDisp   = med_safe_str($_POST['form_display'] ?? '', 80);
            $numCode    = med_safe_str($_POST['numerator_code'] ?? 'mg', 15);
            $numSystem  = med_safe_str($_POST['numerator_system'] ?? 'http://unitsofmeasure.org', 80);
            $denCode    = med_safe_str($_POST['denominator_code'] ?? 'TAB', 15);
            $denSystem  = med_safe_str($_POST['denominator_system'] ?? 'http://terminology.hl7.org/CodeSystem/v3-orderableDrugForm', 80);
            $routeCode  = med_safe_str($_POST['route_code'] ?? 'O', 30);
            $routeSys   = med_safe_str($_POST['route_system'] ?? 'http://www.whocc.no/atc', 100);
            $routeDisp  = med_safe_str($_POST['route_display'] ?? 'Oral', 80);

            if ($kodeBrng === '' || $obatCode === '' || $obatDisp === '' || $formCode === '') {
                throw new RuntimeException('Kode Barang, Kode KFA, Nama KFA, dan Form Sediaan wajib diisi.');
            }

            // Pastikan kode_brng ada di databarang
            $chk = $db->prepare("SELECT nama_brng FROM databarang WHERE kode_brng = ? LIMIT 1");
            $chk->bind_param('s', $kodeBrng);
            $chk->execute();
            $dbRow = $chk->get_result()->fetch_assoc();
            $chk->close();
            if (!$dbRow) {
                throw new RuntimeException("Kode barang '{$kodeBrng}' tidak ditemukan di master databarang.");
            }

            $st = $db->prepare("
                INSERT INTO satu_sehat_mapping_obat
                    (kode_brng, obat_code, obat_system, obat_display,
                     form_code, form_system, form_display,
                     numerator_code, numerator_system,
                     denominator_code, denominator_system,
                     route_code, route_system, route_display)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    obat_code=VALUES(obat_code), obat_system=VALUES(obat_system), obat_display=VALUES(obat_display),
                    form_code=VALUES(form_code), form_system=VALUES(form_system), form_display=VALUES(form_display),
                    numerator_code=VALUES(numerator_code), numerator_system=VALUES(numerator_system),
                    denominator_code=VALUES(denominator_code), denominator_system=VALUES(denominator_system),
                    route_code=VALUES(route_code), route_system=VALUES(route_system), route_display=VALUES(route_display)
            ");
            $st->bind_param(
                'ssssssssssssss',
                $kodeBrng, $obatCode, $obatSystem, $obatDisp,
                $formCode, $formSystem, $formDisp,
                $numCode, $numSystem,
                $denCode, $denSystem,
                $routeCode, $routeSys, $routeDisp
            );
            if (!$st->execute()) {
                $err = $st->error;
                $st->close();
                throw new RuntimeException('Gagal menyimpan mapping: ' . $err);
            }
            $st->close();

            echo json_encode([
                'success' => true,
                'message' => "Mapping KFA untuk '{$kodeBrng} - {$dbRow['nama_brng']}' berhasil disimpan.",
                'summary' => med_get_summary($db),
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'delete_mapping':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new RuntimeException('Method harus POST.');
            }
            $kodeBrng = trim((string)($_POST['kode_brng'] ?? ''));
            if ($kodeBrng === '') {
                throw new RuntimeException('kode_brng wajib diisi.');
            }
            // Jangan hapus jika sudah terdaftar di satu_sehat_medication
            $chk = $db->prepare("SELECT id_medication FROM satu_sehat_medication WHERE kode_brng = ? LIMIT 1");
            $chk->bind_param('s', $kodeBrng);
            $chk->execute();
            $mRow = $chk->get_result()->fetch_assoc();
            $chk->close();
            if ($mRow && trim((string)$mRow['id_medication']) !== '') {
                throw new RuntimeException('Obat ini sudah memiliki ID Medication di SATUSEHAT sehingga mapping tidak boleh dihapus (gunakan Edit + Update PUT).');
            }
            $del = $db->prepare("DELETE FROM satu_sehat_mapping_obat WHERE kode_brng = ?");
            $del->bind_param('s', $kodeBrng);
            $del->execute();
            $del->close();

            echo json_encode([
                'success' => true,
                'message' => "Mapping obat '{$kodeBrng}' berhasil dihapus.",
                'summary' => med_get_summary($db),
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'send_medication':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new RuntimeException('Method harus POST.');
            }
            $kodeBrng = trim((string)($_POST['kode_brng'] ?? ''));
            $mode     = trim((string)($_POST['mode'] ?? 'auto')); // auto | post | put
            if ($kodeBrng === '') {
                throw new RuntimeException('kode_brng wajib diisi.');
            }

            $st = $db->prepare("
                SELECT m.kode_brng, d.nama_brng, d.status,
                       m.obat_code, m.obat_system, m.obat_display,
                       m.form_code, m.form_system, m.form_display,
                       IFNULL(sm.id_medication, '') AS id_medication
                FROM satu_sehat_mapping_obat m
                INNER JOIN databarang d ON d.kode_brng = m.kode_brng
                LEFT JOIN satu_sehat_medication sm ON sm.kode_brng = m.kode_brng
                WHERE m.kode_brng = ?
                LIMIT 1
            ");
            $st->bind_param('s', $kodeBrng);
            $st->execute();
            $row = $st->get_result()->fetch_assoc();
            $st->close();
            if (!$row) {
                throw new RuntimeException("Obat '{$kodeBrng}' belum memiliki mapping di satu_sehat_mapping_obat.");
            }

            $existingId = trim((string)$row['id_medication']);
            if ($mode === 'post' && $existingId !== '') {
                echo json_encode([
                    'success'       => true,
                    'skipped'       => true,
                    'method'        => 'SKIP',
                    'id_medication' => $existingId,
                    'message'       => "Sudah terdaftar (ID: {$existingId}).",
                ], JSON_UNESCAPED_UNICODE);
                break;
            }
            if ($mode === 'put' && $existingId === '') {
                $mode = 'post';
            }

            $usePut = ($existingId !== '' && ($mode === 'put' || $mode === 'auto'));
            $payload = med_build_fhir_payload($row, $orgId, $usePut ? $existingId : '');

            if ($usePut) {
                $res = $client->request('PUT', '/Medication/' . $existingId, $payload);
                $method = 'PUT';
            } else {
                $res = $client->request('POST', '/Medication', $payload);
                $method = 'POST';
            }

            if (!$res['success']) {
                echo json_encode([
                    'success'       => false,
                    'method'        => $method,
                    'http_code'     => $res['http_code'],
                    'message'       => $res['error_message'] ?: 'Gagal mengirim Medication ke SATUSEHAT.',
                    'request_json'  => $payload,
                    'response_body' => $res['data'] ?? $res['raw_body'],
                ], JSON_UNESCAPED_UNICODE);
                break;
            }

            $medId = $res['resource_id'] !== '' ? $res['resource_id'] : $existingId;
            if ($medId !== '') {
                $ins = $db->prepare("
                    INSERT INTO satu_sehat_medication (kode_brng, id_medication)
                    VALUES (?, ?)
                    ON DUPLICATE KEY UPDATE id_medication = VALUES(id_medication)
                ");
                $ins->bind_param('ss', $kodeBrng, $medId);
                $ins->execute();
                $ins->close();
            }

            echo json_encode([
                'success'       => true,
                'method'        => $method,
                'http_code'     => $res['http_code'],
                'id_medication' => $medId,
                'kode_brng'     => $kodeBrng,
                'nama_brng'     => $row['nama_brng'],
                'message'       => "{$method} /Medication berhasil (ID: {$medId}).",
                'summary'       => med_get_summary($db),
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'satusehat_detail':
            $medId = trim((string)($_GET['id_medication'] ?? ''));
            if ($medId === '') {
                throw new RuntimeException('id_medication wajib diisi.');
            }
            $res = $client->request('GET', '/Medication/' . rawurlencode($medId));
            echo json_encode([
                'success'   => $res['success'],
                'http_code' => $res['http_code'],
                'message'   => $res['error_message'],
                'data'      => $res['data'],
            ], JSON_UNESCAPED_UNICODE);
            break;

        default:
            throw new RuntimeException("Action '{$action}' tidak dikenal.");
    }
} catch (Throwable $e) {
    http_response_code(200);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}
