<?php
/**
 * Bootstrap bersama untuk CLI worker & Web Dashboard Monitoring SatuSehat.
 * Mendukung koneksi MySQL lazy ($needDb = false) agar dashboard monitoring & log
 * tetap terbuka cepat meski server DB produksi sedang lambat/tidak terjangkau.
 */
require_once __DIR__ . '/core/MonitorStore.php';
require_once __DIR__ . '/core/SatuSehatClient.php';
require_once __DIR__ . '/core/ServiceRunner.php';

function satusehat_load_config_vars(): array
{
    $koneksiFile = dirname(__DIR__) . '/koneksi.php';
    $raw = is_file($koneksiFile) ? (string)file_get_contents($koneksiFile) : '';
    $vars = [
        'URLAUTHSATUSEHAT'   => '',
        'URLFHIRSATUSEHAT'   => '',
        'ORGANIZATIONID'     => '',
        'CLIENTID'           => '',
        'CLIENTSECRET'       => '',
        'PROPINSISATUSEHAT'  => '',
        'KABUPATENSATUSEHAT' => '',
        'KECAMATANSATUSEHAT' => '',
        'KELURAHANSATUSEHAT' => '',
        'KODEPOSSATUSEHAT'   => '',
    ];
    foreach (array_keys($vars) as $k) {
        if (preg_match('/\$' . $k . '\s*=\s*["\']([^"\']*)["\']/', $raw, $m)) {
            $vars[$k] = $m[1];
        }
    }
    return $vars;
}

function satusehat_bootstrap(bool $needDb = true): array
{
    $config = require __DIR__ . '/config.php';
    date_default_timezone_set($config['timezone'] ?? 'Asia/Jakarta');

    $store = new MonitorStore($config);
    $db = null;
    $vars = satusehat_load_config_vars();

    if ($needDb) {
        // Load koneksi.php dari root workspace tanpa mencemari output JSON/CLI
        ob_start();
        require dirname(__DIR__) . '/koneksi.php';
        $koneksiOutput = trim((string)ob_get_clean());

        if (!isset($koneksi) || !($koneksi instanceof mysqli) || mysqli_connect_errno()) {
            $err = mysqli_connect_error() ?: $koneksiOutput ?: 'Objek $koneksi tidak tersedia';
            throw new RuntimeException('Koneksi database SIMRS gagal: ' . $err);
        }
        $koneksi->set_charset('utf8mb4');
        $db = $koneksi;

        $vars['URLAUTHSATUSEHAT']   = (string)($URLAUTHSATUSEHAT ?? $vars['URLAUTHSATUSEHAT']);
        $vars['URLFHIRSATUSEHAT']   = (string)($URLFHIRSATUSEHAT ?? $vars['URLFHIRSATUSEHAT']);
        $vars['ORGANIZATIONID']     = (string)($ORGANIZATIONID ?? $vars['ORGANIZATIONID']);
        $vars['CLIENTID']           = (string)($CLIENTID ?? $vars['CLIENTID']);
        $vars['CLIENTSECRET']       = (string)($CLIENTSECRET ?? $vars['CLIENTSECRET']);
        $vars['PROPINSISATUSEHAT']  = (string)($PROPINSISATUSEHAT ?? $vars['PROPINSISATUSEHAT']);
        $vars['KABUPATENSATUSEHAT'] = (string)($KABUPATENSATUSEHAT ?? $vars['KABUPATENSATUSEHAT']);
        $vars['KECAMATANSATUSEHAT'] = (string)($KECAMATANSATUSEHAT ?? $vars['KECAMATANSATUSEHAT']);
        $vars['KELURAHANSATUSEHAT'] = (string)($KELURAHANSATUSEHAT ?? $vars['KELURAHANSATUSEHAT']);
        $vars['KODEPOSSATUSEHAT']   = (string)($KODEPOSSATUSEHAT ?? $vars['KODEPOSSATUSEHAT']);
    }

    $client = new SatuSehatClient(
        $vars['URLAUTHSATUSEHAT'],
        $vars['URLFHIRSATUSEHAT'],
        $vars['CLIENTID'],
        $vars['CLIENTSECRET'],
        $vars['ORGANIZATIONID'],
        $store,
        $config
    );

    $runner = ($db !== null) ? new ServiceRunner($db, $store, $client, $config) : null;

    return [
        'config'  => $config,
        'db'      => $db,
        'store'   => $store,
        'client'  => $client,
        'runner'  => $runner,
        'org_id'  => $vars['ORGANIZATIONID'],
        'wilayah' => [
            'province'    => $vars['PROPINSISATUSEHAT'],
            'city'        => $vars['KABUPATENSATUSEHAT'],
            'district'    => $vars['KECAMATANSATUSEHAT'],
            'village'     => $vars['KELURAHANSATUSEHAT'],
            'postal_code' => $vars['KODEPOSSATUSEHAT'],
        ],
    ];
}
