<?php
/**
 * AJAX API Backend untuk Halaman Mapping Organisasi (Departemen) SATUSEHAT
 * Endpoint digunakan oleh satu_sehat_mapping_organisasi.php
 */
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/service/bootstrap.php';
require_once __DIR__ . '/service/core/OrganizationMappingService.php';

$action = trim((string)($_REQUEST['action'] ?? 'list'));

try {
    $ctx = satusehat_bootstrap(true);
    $svc = new OrganizationMappingService($ctx['db'], $ctx['client'], $ctx['wilayah']);

    switch ($action) {
        case 'list':
            $profile = $svc->getHospitalProfile();
            $data = $svc->listDepartments();
            echo json_encode([
                'success'     => true,
                'profile'     => $profile,
                'summary'     => $data['summary'],
                'departments' => $data['departments'],
                'org_types'   => $data['org_types'],
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'satusehat_list':
            $parentId = trim((string)($_GET['part_of'] ?? ''));
            $data = $svc->fetchFromSatuSehat($parentId !== '' ? $parentId : null);
            echo json_encode(array_merge(['success' => true], $data), JSON_UNESCAPED_UNICODE);
            break;

        case 'satusehat_detail':
            $orgId = trim((string)($_GET['org_id'] ?? ''));
            $data = $svc->getSatuSehatDetail($orgId);
            echo json_encode(array_merge(['success' => true], $data), JSON_UNESCAPED_UNICODE);
            break;

        case 'root_wilayah':
            $data = $svc->getRootAdministrativeCodes();
            echo json_encode([
                'success' => true,
                'wilayah' => $data,
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'create_department':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new RuntimeException('Method harus POST.');
            }
            $depId = (string)($_POST['dep_id'] ?? '');
            $nama = (string)($_POST['nama'] ?? '');
            $created = $svc->createDepartment($depId, $nama);
            echo json_encode([
                'success'    => true,
                'message'    => "Departemen '{$created['dep_id']} - {$created['nama']}' berhasil ditambahkan ke SIMRS.",
                'department' => $created,
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'send_new':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new RuntimeException('Method harus POST.');
            }
            $depId = trim((string)($_POST['dep_id'] ?? ''));
            if ($depId === '') {
                throw new RuntimeException('Kode Departemen (dep_id) wajib dipilih.');
            }
            $opts = [
                'name'         => trim((string)($_POST['name'] ?? '')),
                'identifier'   => trim((string)($_POST['identifier'] ?? $depId)),
                'type_code'    => trim((string)($_POST['type_code'] ?? 'dept')),
                'part_of'      => trim((string)($_POST['part_of'] ?? '')),
                'active'       => !isset($_POST['active']) || ($_POST['active'] !== '0' && $_POST['active'] !== 'false'),
                'phone'        => trim((string)($_POST['phone'] ?? '')),
                'email'        => trim((string)($_POST['email'] ?? '')),
                'address_line' => trim((string)($_POST['address_line'] ?? '')),
                'city_name'    => trim((string)($_POST['city_name'] ?? '')),
                'postal_code'  => trim((string)($_POST['postal_code'] ?? '')),
                'province'     => trim((string)($_POST['province'] ?? '')),
                'city'         => trim((string)($_POST['city'] ?? '')),
                'district'     => trim((string)($_POST['district'] ?? '')),
                'village'      => trim((string)($_POST['village'] ?? '')),
            ];
            $result = $svc->createAndMap($depId, $opts);
            echo json_encode($result, JSON_UNESCAPED_UNICODE);
            break;

        case 'update_satusehat':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new RuntimeException('Method harus POST.');
            }
            $depId = trim((string)($_POST['dep_id'] ?? ''));
            if ($depId === '') {
                throw new RuntimeException('Kode Departemen (dep_id) wajib diisi.');
            }
            $opts = [
                'name'         => trim((string)($_POST['name'] ?? '')),
                'identifier'   => trim((string)($_POST['identifier'] ?? $depId)),
                'type_code'    => trim((string)($_POST['type_code'] ?? 'dept')),
                'part_of'      => trim((string)($_POST['part_of'] ?? '')),
                'active'       => !isset($_POST['active']) || ($_POST['active'] !== '0' && $_POST['active'] !== 'false'),
                'phone'        => trim((string)($_POST['phone'] ?? '')),
                'email'        => trim((string)($_POST['email'] ?? '')),
                'address_line' => trim((string)($_POST['address_line'] ?? '')),
                'city_name'    => trim((string)($_POST['city_name'] ?? '')),
                'postal_code'  => trim((string)($_POST['postal_code'] ?? '')),
                'province'     => trim((string)($_POST['province'] ?? '')),
                'city'         => trim((string)($_POST['city'] ?? '')),
                'district'     => trim((string)($_POST['district'] ?? '')),
                'village'      => trim((string)($_POST['village'] ?? '')),
            ];
            $result = $svc->updateMapping($depId, $opts);
            echo json_encode($result, JSON_UNESCAPED_UNICODE);
            break;

        case 'link_manual':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new RuntimeException('Method harus POST.');
            }
            $depId = trim((string)($_POST['dep_id'] ?? ''));
            $orgId = trim((string)($_POST['id_organisasi_satusehat'] ?? ''));
            $verifyApi = !isset($_POST['verify_api']) || ($_POST['verify_api'] !== '0' && $_POST['verify_api'] !== 'false');
            $result = $svc->linkManual($depId, $orgId, $verifyApi);
            echo json_encode($result, JSON_UNESCAPED_UNICODE);
            break;

        case 'unlink':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new RuntimeException('Method harus POST.');
            }
            $depId = trim((string)($_POST['dep_id'] ?? ''));
            $result = $svc->unlinkMapping($depId);
            echo json_encode($result, JSON_UNESCAPED_UNICODE);
            break;

        default:
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Action tidak dikenal: ' . $action,
            ], JSON_UNESCAPED_UNICODE);
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}
