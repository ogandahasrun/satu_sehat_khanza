<?php
/**
 * CLI Runner untuk Service Otomatis SatuSehat (pengganti KhanzaHMSServiceSatuSehat.jar)
 *
 * Contoh penggunaan:
 *   C:\xampp\php\php.exe C:\xampp\htdocs\satusehat\service\run_cli.php --mode=fast
 *   C:\xampp\php\php.exe C:\xampp\htdocs\satusehat\service\run_cli.php --mode=full
 *   C:\xampp\php\php.exe C:\xampp\htdocs\satusehat\service\run_cli.php --mode=all --tgl1=2026-12-07 --tgl2=2026-12-07
 *   C:\xampp\php\php.exe C:\xampp\htdocs\satusehat\service\run_cli.php --mode=module --module=encounter --dry-run
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Script ini hanya boleh dijalankan melalui PHP CLI.');
}

@set_time_limit(0);
@ini_set('memory_limit', '512M');

require_once __DIR__ . '/bootstrap.php';

$opts = getopt('', ['mode::', 'module::', 'tgl1::', 'tgl2::', 'kd_pj::', 'status_lanjut::', 'no_rawat::', 'dry-run', 'trigger::', 'list']);

if (isset($opts['list'])) {
    echo "Daftar 28 Modul SatuSehat PHP Service:\n";
    echo str_repeat('-', 85) . "\n";
    printf("%-28s | %-12s | %-6s | %s\n", 'KEY', 'KATEGORI', 'JADWAL', 'NAMA');
    echo str_repeat('-', 85) . "\n";
    foreach (ServiceRunner::getModuleRegistry() as $k => $m) {
        printf("%-28s | %-12s | %-6s | %s\n", $k, $m['category'], $m['schedule'], $m['name']);
    }
    exit(0);
}

$mode = (string)($opts['mode'] ?? 'full');
$module = isset($opts['module']) ? (string)$opts['module'] : null;
$today = date('Y-m-d');
$tgl1 = (string)($opts['tgl1'] ?? $today);
$tgl2 = (string)($opts['tgl2'] ?? $today);
$dryRun = array_key_exists('dry-run', $opts);
$trigger = (string)($opts['trigger'] ?? 'cli');

try {
    $ctx = satusehat_bootstrap();
    /** @var ServiceRunner $runner */
    $runner = $ctx['runner'];
    /** @var MonitorStore $store */
    $store = $ctx['store'];

    // Ambil filter default dari pengaturan dashboard jika CLI tidak menentukan secara eksplisit
    $defFilters = $store->getDefaultFilters();
    $filters = [
        'kd_pj'         => array_key_exists('kd_pj', $opts) ? (string)$opts['kd_pj'] : $defFilters['kd_pj'],
        'status_lanjut' => array_key_exists('status_lanjut', $opts) ? (string)$opts['status_lanjut'] : $defFilters['status_lanjut'],
        'no_rawat'      => isset($opts['no_rawat']) ? (string)$opts['no_rawat'] : '',
    ];

    $filterDesc = [];
    if ($filters['kd_pj'] !== '') $filterDesc[] = 'Penjab=' . $filters['kd_pj'];
    if ($filters['status_lanjut'] !== '') $filterDesc[] = 'Status=' . $filters['status_lanjut'];
    if ($filters['no_rawat'] !== '') $filterDesc[] = 'NoRawat=' . $filters['no_rawat'];

    echo "[" . date('Y-m-d H:i:s') . "] Mulai SatuSehat Service | Mode={$mode}"
       . ($module ? " ({$module})" : '')
       . " | Tanggal={$tgl1} s.d. {$tgl2}"
       . (!empty($filterDesc) ? " | " . implode(', ', $filterDesc) : '')
       . ($dryRun ? " [DRY-RUN]" : '') . "\n";

    $result = $runner->run($mode, $tgl1, $tgl2, $module, $dryRun, $trigger, function (string $key, array $info) {
        $err = $info['last_error'] !== '' ? " | ERR: " . mb_substr($info['last_error'], 0, 120) : '';
        printf(
            "  - %-26s [%s] found=%d sent=%d failed=%d skipped=%d (%dms)%s\n",
            $key,
            strtoupper($info['status']),
            $info['found'],
            $info['sent'],
            $info['failed'],
            $info['skipped'],
            $info['duration_ms'],
            $err
        );
    }, $filters);

    if (!$result['success']) {
        echo "[SKIP/ERROR] " . ($result['message'] ?? 'Gagal menjalankan service') . "\n";
        exit(!empty($result['locked']) ? 0 : 1);
    }

    $t = $result['totals'];
    echo "[" . date('Y-m-d H:i:s') . "] Selesai Run #{$result['run_id']} | "
       . "Found={$t['found']}, Sent={$t['sent']}, Failed={$t['failed']}, Skipped={$t['skipped']}\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "[FATAL] " . $e->getMessage() . "\n");
    exit(1);
}
