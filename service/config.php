<?php
/**
 * Konfigurasi Tambahan untuk SatuSehat PHP Service
 * Koneksi DB & Kredensial utama SatuSehat tetap dibaca dari ../koneksi.php
 */

return [
    // Zona waktu sistem
    'timezone' => 'Asia/Jakarta',

    // Lokasi storage lokal (SQLite monitoring + lock files)
    'storage_dir' => __DIR__ . '/storage',
    'sqlite_path' => __DIR__ . '/storage/monitor.sqlite',
    'lock_dir'    => __DIR__ . '/storage/locks',

    // Cache TTL (dalam detik)
    'token_safety_margin' => 120,      // Refresh token 2 menit sebelum expired
    'ihs_cache_ttl'       => 86400 * 30, // Cache IHS Number pasien/praktisi selama 30 hari
    'ihs_notfound_ttl'    => 3600 * 6,   // Jika NIK belum terdaftar di SatuSehat, cek ulang setelah 6 jam

    // HTTP Client (cURL)
    'http_timeout'         => 45,
    'http_connect_timeout' => 15,
    'ssl_verify'           => true,    // Set false hanya jika server RS tidak punya CA bundle terbaru

    // Retensi log lokal SQLite (hari)
    'log_retention_days' => 30,

    // Batas maksimal record per sekali jalan per modul (0 = tanpa batas)
    'max_records_per_module' => 0,

    // Default modul Medication:
    // true = hanya POST obat baru yang belum punya id_medication (disarankan agar tidak spam PUT)
    // false = juga melakukan PUT update obat yang sudah punya id_medication (seperti JAR)
    'medication_post_new_only' => true,

    // Path file referensi mapping alergi (mendukung format Khanza .iyem maupun .json)
    'alergi_mapping_paths' => [
        dirname(__DIR__) . '/cache/alergisatusehat.iyem',
        __DIR__ . '/cache/alergisatusehat.json',
    ],

    // Konfigurasi Orthanc PACS (untuk modul kirimdicomrouter)
    // Isi URLORTHANC jika RS menggunakan Orthanc + DICOM Router SatuSehat
    'orthanc' => [
        'url'      => '', // Contoh: 'http://192.168.1.10'
        'port'     => '8042',
        'user'     => 'orthanc',
        'pass'     => 'orthanc',
        'modality' => 'DICOMROUTER',
    ],
];
