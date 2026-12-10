<?php
/**
 * AJAX API Backend untuk Dashboard Pemantauan Service SatuSehat (service_monitor.php)
 */
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/service/bootstrap.php';
require_once __DIR__ . '/service/core/PatientMonitorService.php';

$action = $_REQUEST['action'] ?? 'overview';
$needDb = in_array($action, ['run_sync', 'test_connection', 'penjab_list', 'patients', 'patient_detail'], true);

try {
    if ($action === 'test_connection') {
        $dbOk = false;
        $dbMsg = '';
        try {
            $ctx = satusehat_bootstrap(true);
            $dbOk = $ctx['db']->ping();
            $dbMsg = $dbOk ? 'Terhubung' : 'Ping gagal';
        } catch (Throwable $dbErr) {
            $ctx = satusehat_bootstrap(false);
            $dbMsg = $dbErr->getMessage();
        }
        /** @var SatuSehatClient $client */
        $client = $ctx['client'];
        $tok = $client->getToken(true);
        echo json_encode([
            'success' => $dbOk && $tok['success'],
            'db_ok'   => $dbOk,
            'db_msg'  => $dbMsg,
            'token'   => $tok['success'] ? 'Berhasil mendapatkan OAuth2 Token' : ($tok['message'] ?? 'Gagal'),
            'org_id'  => $ctx['org_id'],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $ctx = satusehat_bootstrap($needDb);
    /** @var MonitorStore $store */
    $store = $ctx['store'];
    /** @var SatuSehatClient $client */
    $client = $ctx['client'];
    /** @var ServiceRunner|null $runner */
    $runner = $ctx['runner'];

    switch ($action) {
        case 'overview':
            $summary = $store->getTodaySummary();
            $latestRuns = $store->getLatestModuleRuns();
            $todayByMod = $store->getTodayCountsByModule();
            $settings = $store->getAllModuleSettings();
            $registry = ServiceRunner::getModuleRegistry();

            $modules = [];
            foreach ($registry as $key => $meta) {
                $lr = $latestRuns[$key] ?? null;
                $td = $todayByMod[$key] ?? ['sent' => 0, 'failed' => 0, 'skipped' => 0];
                $modules[] = [
                    'key'         => $key,
                    'name'        => $meta['name'],
                    'category'    => $meta['category'],
                    'fhir'        => $meta['fhir'],
                    'schedule'    => $meta['schedule'],
                    'desc'        => $meta['desc'],
                    'enabled'     => $settings[$key] ?? true,
                    'today'       => $td,
                    'last_run'    => $lr ? [
                        'run_id'      => (int)$lr['run_id'],
                        'status'      => $lr['status'],
                        'finished_at' => $lr['finished_at'] ?: $lr['started_at'],
                        'found'       => (int)$lr['found_count'],
                        'sent'        => (int)$lr['sent_count'],
                        'failed'      => (int)$lr['failed_count'],
                        'skipped'     => (int)$lr['skipped_count'],
                        'duration_ms' => (int)$lr['duration_ms'],
                        'last_error'  => (string)($lr['last_error'] ?? ''),
                    ] : null,
                ];
            }

            echo json_encode([
                'success'         => true,
                'server_time'     => date('Y-m-d H:i:s'),
                'org_id'          => $ctx['org_id'],
                'summary'         => $summary,
                'default_filters' => $store->getDefaultFilters(),
                'modules'         => $modules,
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'penjab_list':
            $pms = new PatientMonitorService($ctx['db'], $store);
            echo json_encode([
                'success' => true,
                'penjab'  => $pms->getPenjabList(),
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'patients':
            $pms = new PatientMonitorService($ctx['db'], $store);
            $data = $pms->listPatients($_GET);
            echo json_encode(array_merge(['success' => true], $data), JSON_UNESCAPED_UNICODE);
            break;

        case 'patient_detail':
            $noRawat = trim((string)($_GET['no_rawat'] ?? ''));
            if ($noRawat === '') {
                throw new RuntimeException('Parameter no_rawat wajib diisi');
            }
            $pms = new PatientMonitorService($ctx['db'], $store);
            $detail = $pms->getPatientDetail($noRawat);
            if (!$detail) {
                echo json_encode(['success' => false, 'message' => 'Data kunjungan tidak ditemukan']);
            } else {
                echo json_encode(array_merge(['success' => true], $detail), JSON_UNESCAPED_UNICODE);
            }
            break;

        case 'save_default_filters':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new RuntimeException('Method harus POST');
            }
            $kdPj = trim((string)($_POST['kd_pj'] ?? ''));
            $stLanjut = trim((string)($_POST['status_lanjut'] ?? ''));
            if (!in_array($stLanjut, ['', 'Ralan', 'Ranap'], true)) {
                throw new RuntimeException('Status lanjut tidak valid');
            }
            $store->setSetting('default_kd_pj', $kdPj);
            $store->setSetting('default_status_lanjut', $stLanjut);
            echo json_encode([
                'success' => true,
                'message' => 'Filter default jadwal otomatis berhasil disimpan.',
                'default_filters' => $store->getDefaultFilters(),
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'runs':
            $limit = min(100, max(5, (int)($_GET['limit'] ?? 25)));
            echo json_encode([
                'success' => true,
                'runs'    => $store->getRecentRuns($limit),
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'logs':
            $filters = [
                'module_key' => trim((string)($_GET['module_key'] ?? '')),
                'status'     => trim((string)($_GET['status'] ?? '')),
                'date'       => trim((string)($_GET['date'] ?? '')),
                'search'     => trim((string)($_GET['search'] ?? '')),
                'run_id'     => (int)($_GET['run_id'] ?? 0),
            ];
            $limit = min(200, max(10, (int)($_GET['limit'] ?? 100)));
            $offset = max(0, (int)($_GET['offset'] ?? 0));
            echo json_encode([
                'success' => true,
                'logs'    => $store->getItemLogs($filters, $limit, $offset),
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'log_detail':
            $id = (int)($_GET['id'] ?? 0);
            $detail = $store->getItemLogDetail($id);
            if (!$detail) {
                echo json_encode(['success' => false, 'message' => 'Log tidak ditemukan']);
            } else {
                echo json_encode(['success' => true, 'detail' => $detail], JSON_UNESCAPED_UNICODE);
            }
            break;

        case 'toggle_module':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new RuntimeException('Method harus POST');
            }
            $key = trim((string)($_POST['module_key'] ?? ''));
            $enabled = ((string)($_POST['enabled'] ?? '1')) === '1';
            $reg = ServiceRunner::getModuleRegistry();
            if (!isset($reg[$key])) {
                throw new RuntimeException('Modul tidak valid');
            }
            $store->setModuleEnabled($key, $enabled);
            echo json_encode(['success' => true, 'module_key' => $key, 'enabled' => $enabled]);
            break;

        case 'run_sync':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new RuntimeException('Method harus POST');
            }
            @set_time_limit(0);
            @ini_set('memory_limit', '512M');

            $mode = trim((string)($_POST['mode'] ?? 'module'));
            $module = isset($_POST['module']) ? trim((string)$_POST['module']) : null;
            $tgl1 = trim((string)($_POST['tgl1'] ?? date('Y-m-d')));
            $tgl2 = trim((string)($_POST['tgl2'] ?? date('Y-m-d')));
            $dryRun = ((string)($_POST['dry_run'] ?? '0')) === '1';
            $filters = [
                'kd_pj'         => trim((string)($_POST['kd_pj'] ?? '')),
                'status_lanjut' => trim((string)($_POST['status_lanjut'] ?? '')),
                'no_rawat'      => trim((string)($_POST['no_rawat'] ?? '')),
            ];

            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl1) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl2)) {
                throw new RuntimeException('Format tanggal harus YYYY-MM-DD');
            }

            $res = $runner->run($mode, $tgl1, $tgl2, $module, $dryRun, 'web', null, $filters);
            echo json_encode($res, JSON_UNESCAPED_UNICODE);
            break;

        case 'clear_cache':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new RuntimeException('Method harus POST');
            }
            $type = trim((string)($_POST['type'] ?? 'token'));
            if ($type === 'ihs') {
                $n = $store->clearIhsCache();
                echo json_encode(['success' => true, 'message' => "Cache IHS dibersihkan ({$n} entri dihapus)."]);
            } else {
                $store->clearToken();
                echo json_encode(['success' => true, 'message' => 'Cache OAuth Token dibersihkan.']);
            }
            break;

        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Action tidak dikenal: ' . $action]);
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
