<?php
/**
 * MonitorStore - Penyimpanan lokal SQLite untuk monitoring, log pengiriman,
 * cache OAuth token, cache IHS Number, dan pengaturan modul.
 * Tidak mengubah struktur tabel database produksi SIMRS.
 */
class MonitorStore
{
    private PDO $pdo;
    private array $config;

    public function __construct(array $config)
    {
        $this->config = $config;
        $storageDir = $config['storage_dir'];
        if (!is_dir($storageDir)) {
            @mkdir($storageDir, 0775, true);
        }
        $lockDir = $config['lock_dir'];
        if (!is_dir($lockDir)) {
            @mkdir($lockDir, 0775, true);
        }

        $this->pdo = new PDO('sqlite:' . $config['sqlite_path']);
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->pdo->exec('PRAGMA journal_mode = WAL;');
        $this->pdo->exec('PRAGMA busy_timeout = 5000;');
        $this->initSchema();
    }

    private function initSchema(): void
    {
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS runs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                mode TEXT NOT NULL,
                trigger_source TEXT NOT NULL DEFAULT 'cli',
                tgl1 TEXT NOT NULL,
                tgl2 TEXT NOT NULL,
                dry_run INTEGER NOT NULL DEFAULT 0,
                status TEXT NOT NULL DEFAULT 'running',
                started_at TEXT NOT NULL,
                finished_at TEXT,
                total_found INTEGER NOT NULL DEFAULT 0,
                total_sent INTEGER NOT NULL DEFAULT 0,
                total_failed INTEGER NOT NULL DEFAULT 0,
                total_skipped INTEGER NOT NULL DEFAULT 0,
                summary_json TEXT
            );

            CREATE TABLE IF NOT EXISTS module_runs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                run_id INTEGER NOT NULL,
                module_key TEXT NOT NULL,
                module_name TEXT NOT NULL,
                category TEXT NOT NULL DEFAULT '',
                status TEXT NOT NULL DEFAULT 'running',
                started_at TEXT NOT NULL,
                finished_at TEXT,
                found_count INTEGER NOT NULL DEFAULT 0,
                sent_count INTEGER NOT NULL DEFAULT 0,
                failed_count INTEGER NOT NULL DEFAULT 0,
                skipped_count INTEGER NOT NULL DEFAULT 0,
                duration_ms INTEGER NOT NULL DEFAULT 0,
                last_error TEXT
            );
            CREATE INDEX IF NOT EXISTS idx_module_runs_key ON module_runs(module_key, id DESC);
            CREATE INDEX IF NOT EXISTS idx_module_runs_run ON module_runs(run_id);

            CREATE TABLE IF NOT EXISTS item_logs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                run_id INTEGER NOT NULL,
                module_key TEXT NOT NULL,
                ref_id TEXT NOT NULL,
                no_rawat TEXT NOT NULL DEFAULT '',
                patient_name TEXT DEFAULT '',
                http_method TEXT DEFAULT 'POST',
                endpoint TEXT DEFAULT '',
                http_code INTEGER DEFAULT 0,
                status TEXT NOT NULL,
                resource_id TEXT DEFAULT '',
                error_message TEXT DEFAULT '',
                request_json TEXT,
                response_json TEXT,
                created_at TEXT NOT NULL
            );
            CREATE INDEX IF NOT EXISTS idx_item_logs_created ON item_logs(created_at DESC);
            CREATE INDEX IF NOT EXISTS idx_item_logs_module ON item_logs(module_key, status, id DESC);
            CREATE INDEX IF NOT EXISTS idx_item_logs_run ON item_logs(run_id);

            CREATE TABLE IF NOT EXISTS kv_settings (
                k TEXT PRIMARY KEY,
                v TEXT NOT NULL DEFAULT '',
                updated_at TEXT NOT NULL
            );

            CREATE TABLE IF NOT EXISTS token_cache (
                id INTEGER PRIMARY KEY CHECK (id = 1),
                access_token TEXT NOT NULL,
                expires_at INTEGER NOT NULL,
                updated_at TEXT NOT NULL
            );

            CREATE TABLE IF NOT EXISTS ihs_cache (
                type TEXT NOT NULL,
                nik TEXT NOT NULL,
                ihs_id TEXT NOT NULL DEFAULT '',
                found INTEGER NOT NULL DEFAULT 0,
                updated_at INTEGER NOT NULL,
                PRIMARY KEY (type, nik)
            );

            CREATE TABLE IF NOT EXISTS module_settings (
                module_key TEXT PRIMARY KEY,
                enabled INTEGER NOT NULL DEFAULT 1,
                updated_at TEXT NOT NULL
            );

            CREATE TABLE IF NOT EXISTS encounter_finished (
                no_rawat TEXT PRIMARY KEY,
                id_encounter TEXT NOT NULL,
                finished_at TEXT NOT NULL
            );
        ");

        // Migrasi aman untuk database monitor.sqlite yang sudah ada: tambah kolom no_rawat di item_logs
        $cols = $this->pdo->query("PRAGMA table_info(item_logs)")->fetchAll();
        $hasNoRawat = false;
        foreach ($cols as $c) {
            if (($c['name'] ?? '') === 'no_rawat') {
                $hasNoRawat = true;
                break;
            }
        }
        if (!$hasNoRawat) {
            $this->pdo->exec("ALTER TABLE item_logs ADD COLUMN no_rawat TEXT NOT NULL DEFAULT ''");
            // Backfill no_rawat dari ref_id lama yang diawali pola YYYY/MM/DD/NNNNNN
            $this->pdo->exec("
                UPDATE item_logs
                SET no_rawat = SUBSTR(ref_id, 1, 17)
                WHERE no_rawat = '' AND ref_id GLOB '[0-9][0-9][0-9][0-9]/[0-9][0-9]/[0-9][0-9]/[0-9][0-9][0-9][0-9][0-9][0-9]*'
            ");
        }
        $this->pdo->exec("CREATE INDEX IF NOT EXISTS idx_item_logs_norawat ON item_logs(no_rawat, id DESC)");
    }

    public function getPdo(): PDO
    {
        return $this->pdo;
    }

    // --- Token Cache ---
    public function getCachedToken(): ?array
    {
        $stmt = $this->pdo->query("SELECT access_token, expires_at, updated_at FROM token_cache WHERE id = 1");
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $margin = (int)($this->config['token_safety_margin'] ?? 120);
        if (time() < ((int)$row['expires_at'] - $margin)) {
            return $row;
        }
        return null;
    }

    public function saveToken(string $token, int $expiresIn): void
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO token_cache (id, access_token, expires_at, updated_at)
            VALUES (1, ?, ?, ?)
            ON CONFLICT(id) DO UPDATE SET access_token = excluded.access_token, expires_at = excluded.expires_at, updated_at = excluded.updated_at
        ");
        $stmt->execute([$token, time() + max(60, $expiresIn), date('Y-m-d H:i:s')]);
    }

    public function clearToken(): void
    {
        $this->pdo->exec("DELETE FROM token_cache");
    }

    // --- IHS Cache ---
    public function getCachedIhs(string $type, string $nik): ?string
    {
        $stmt = $this->pdo->prepare("SELECT ihs_id, found, updated_at FROM ihs_cache WHERE type = ? AND nik = ?");
        $stmt->execute([$type, $nik]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $ttl = ((int)$row['found'] === 1)
            ? (int)($this->config['ihs_cache_ttl'] ?? 2592000)
            : (int)($this->config['ihs_notfound_ttl'] ?? 21600);
        if ((time() - (int)$row['updated_at']) < $ttl) {
            return (string)$row['ihs_id']; // '' means cached not-found
        }
        return null;
    }

    public function saveIhs(string $type, string $nik, string $ihsId): void
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO ihs_cache (type, nik, ihs_id, found, updated_at)
            VALUES (?, ?, ?, ?, ?)
            ON CONFLICT(type, nik) DO UPDATE SET ihs_id = excluded.ihs_id, found = excluded.found, updated_at = excluded.updated_at
        ");
        $stmt->execute([$type, $nik, $ihsId, $ihsId !== '' ? 1 : 0, time()]);
    }

    public function clearIhsCache(): int
    {
        return $this->pdo->exec("DELETE FROM ihs_cache");
    }

    public function getIhsCacheStats(): array
    {
        $row = $this->pdo->query("
            SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN type = 'patient' AND found = 1 THEN 1 ELSE 0 END) AS patients_found,
                SUM(CASE WHEN type = 'practitioner' AND found = 1 THEN 1 ELSE 0 END) AS practitioners_found,
                SUM(CASE WHEN found = 0 THEN 1 ELSE 0 END) AS not_found
            FROM ihs_cache
        ")->fetch();
        return $row ?: ['total' => 0, 'patients_found' => 0, 'practitioners_found' => 0, 'not_found' => 0];
    }

    // --- Encounter Finished Tracker ---
    public function isEncounterFinished(string $noRawat): bool
    {
        $stmt = $this->pdo->prepare("SELECT 1 FROM encounter_finished WHERE no_rawat = ?");
        $stmt->execute([$noRawat]);
        return (bool)$stmt->fetchColumn();
    }

    public function markEncounterFinished(string $noRawat, string $idEncounter): void
    {
        $stmt = $this->pdo->prepare("
            INSERT OR REPLACE INTO encounter_finished (no_rawat, id_encounter, finished_at)
            VALUES (?, ?, ?)
        ");
        $stmt->execute([$noRawat, $idEncounter, date('Y-m-d H:i:s')]);
    }

    // --- Module Settings ---
    public function isModuleEnabled(string $moduleKey): bool
    {
        $stmt = $this->pdo->prepare("SELECT enabled FROM module_settings WHERE module_key = ?");
        $stmt->execute([$moduleKey]);
        $val = $stmt->fetchColumn();
        if ($val === false) {
            return true; // Default aktif
        }
        return ((int)$val) === 1;
    }

    public function setModuleEnabled(string $moduleKey, bool $enabled): void
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO module_settings (module_key, enabled, updated_at)
            VALUES (?, ?, ?)
            ON CONFLICT(module_key) DO UPDATE SET enabled = excluded.enabled, updated_at = excluded.updated_at
        ");
        $stmt->execute([$moduleKey, $enabled ? 1 : 0, date('Y-m-d H:i:s')]);
    }

    public function getAllModuleSettings(): array
    {
        $rows = $this->pdo->query("SELECT module_key, enabled FROM module_settings")->fetchAll();
        $map = [];
        foreach ($rows as $r) {
            $map[$r['module_key']] = ((int)$r['enabled']) === 1;
        }
        return $map;
    }

    // --- Run Lifecycle ---
    public function startRun(string $mode, string $triggerSource, string $tgl1, string $tgl2, bool $dryRun): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO runs (mode, trigger_source, tgl1, tgl2, dry_run, status, started_at)
            VALUES (?, ?, ?, ?, ?, 'running', ?)
        ");
        $stmt->execute([$mode, $triggerSource, $tgl1, $tgl2, $dryRun ? 1 : 0, date('Y-m-d H:i:s')]);
        return (int)$this->pdo->lastInsertId();
    }

    public function finishRun(int $runId, string $status, array $totals, array $summary = []): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE runs
            SET status = ?, finished_at = ?, total_found = ?, total_sent = ?, total_failed = ?, total_skipped = ?, summary_json = ?
            WHERE id = ?
        ");
        $stmt->execute([
            $status,
            date('Y-m-d H:i:s'),
            (int)($totals['found'] ?? 0),
            (int)($totals['sent'] ?? 0),
            (int)($totals['failed'] ?? 0),
            (int)($totals['skipped'] ?? 0),
            json_encode($summary, JSON_UNESCAPED_UNICODE),
            $runId,
        ]);
    }

    public function startModuleRun(int $runId, string $key, string $name, string $category): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO module_runs (run_id, module_key, module_name, category, status, started_at)
            VALUES (?, ?, ?, ?, 'running', ?)
        ");
        $stmt->execute([$runId, $key, $name, $category, date('Y-m-d H:i:s')]);
        return (int)$this->pdo->lastInsertId();
    }

    public function finishModuleRun(int $moduleRunId, string $status, array $counts, int $durationMs, string $lastError = ''): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE module_runs
            SET status = ?, finished_at = ?, found_count = ?, sent_count = ?, failed_count = ?, skipped_count = ?, duration_ms = ?, last_error = ?
            WHERE id = ?
        ");
        $stmt->execute([
            $status,
            date('Y-m-d H:i:s'),
            (int)($counts['found'] ?? 0),
            (int)($counts['sent'] ?? 0),
            (int)($counts['failed'] ?? 0),
            (int)($counts['skipped'] ?? 0),
            $durationMs,
            $lastError,
            $moduleRunId,
        ]);
    }

    public function logItem(array $data): void
    {
        $refId = (string)($data['ref_id'] ?? '');
        $noRawat = trim((string)($data['no_rawat'] ?? ''));
        if ($noRawat === '' && preg_match('/\b(\d{4}\/\d{2}\/\d{2}\/\d{6})\b/', $refId, $m)) {
            $noRawat = $m[1];
        }
        $stmt = $this->pdo->prepare("
            INSERT INTO item_logs (
                run_id, module_key, ref_id, no_rawat, patient_name, http_method, endpoint,
                http_code, status, resource_id, error_message, request_json, response_json, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            (int)$data['run_id'],
            (string)$data['module_key'],
            $refId,
            $noRawat,
            (string)($data['patient_name'] ?? ''),
            (string)($data['http_method'] ?? 'POST'),
            (string)($data['endpoint'] ?? ''),
            (int)($data['http_code'] ?? 0),
            (string)$data['status'],
            (string)($data['resource_id'] ?? ''),
            (string)($data['error_message'] ?? ''),
            isset($data['request_json']) ? mb_substr((string)$data['request_json'], 0, 16000) : null,
            isset($data['response_json']) ? mb_substr((string)$data['response_json'], 0, 16000) : null,
            date('Y-m-d H:i:s'),
        ]);
    }

    // --- Key-Value Settings (misal default filter penjab & status_lanjut untuk scheduler) ---
    public function getSetting(string $key, string $default = ''): string
    {
        $stmt = $this->pdo->prepare("SELECT v FROM kv_settings WHERE k = ?");
        $stmt->execute([$key]);
        $val = $stmt->fetchColumn();
        return $val === false ? $default : (string)$val;
    }

    public function setSetting(string $key, string $val): void
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO kv_settings (k, v, updated_at) VALUES (?, ?, ?)
            ON CONFLICT(k) DO UPDATE SET v = excluded.v, updated_at = excluded.updated_at
        ");
        $stmt->execute([$key, $val, date('Y-m-d H:i:s')]);
    }

    public function getDefaultFilters(): array
    {
        return [
            'kd_pj'         => $this->getSetting('default_kd_pj', ''),
            'status_lanjut' => $this->getSetting('default_status_lanjut', ''),
        ];
    }

    // --- Patient Monitoring Log Helpers ---
    public function getPatientErrorSummary(array $noRawatList): array
    {
        if (empty($noRawatList)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($noRawatList), '?'));
        $stmt = $this->pdo->prepare("
            SELECT no_rawat,
                   SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failed_cnt,
                   SUM(CASE WHEN status = 'skipped' THEN 1 ELSE 0 END) AS skipped_cnt,
                   MAX(CASE WHEN status = 'failed' THEN id ELSE 0 END) AS last_fail_id,
                   MAX(CASE WHEN status = 'skipped' THEN id ELSE 0 END) AS last_skip_id
            FROM item_logs
            WHERE no_rawat IN ({$placeholders})
              AND status IN ('failed', 'skipped')
            GROUP BY no_rawat
        ");
        $stmt->execute(array_values($noRawatList));
        $rows = $stmt->fetchAll();

        $msgIds = [];
        foreach ($rows as $r) {
            if ((int)$r['last_fail_id'] > 0) $msgIds[] = (int)$r['last_fail_id'];
            elseif ((int)$r['last_skip_id'] > 0) $msgIds[] = (int)$r['last_skip_id'];
        }
        $msgMap = [];
        if (!empty($msgIds)) {
            $ph2 = implode(',', array_fill(0, count($msgIds), '?'));
            $st2 = $this->pdo->prepare("SELECT id, module_key, error_message, created_at FROM item_logs WHERE id IN ({$ph2})");
            $st2->execute($msgIds);
            foreach ($st2->fetchAll() as $m) {
                $msgMap[(int)$m['id']] = $m;
            }
        }

        $out = [];
        foreach ($rows as $r) {
            $nr = $r['no_rawat'];
            $pickId = ((int)$r['last_fail_id'] > 0) ? (int)$r['last_fail_id'] : (int)$r['last_skip_id'];
            $m = $msgMap[$pickId] ?? null;
            $out[$nr] = [
                'failed'       => (int)$r['failed_cnt'],
                'skipped'      => (int)$r['skipped_cnt'],
                'last_module'  => $m['module_key'] ?? '',
                'last_message' => $m['error_message'] ?? '',
                'last_time'    => $m['created_at'] ?? '',
            ];
        }
        return $out;
    }

    public function getPatientLogs(string $noRawat, int $limit = 100): array
    {
        $stmt = $this->pdo->prepare("
            SELECT id, run_id, module_key, ref_id, no_rawat, patient_name, http_method, endpoint,
                   http_code, status, resource_id, error_message, created_at
            FROM item_logs
            WHERE no_rawat = ? OR ref_id LIKE ?
            ORDER BY id DESC LIMIT ?
        ");
        $stmt->bindValue(1, $noRawat);
        $stmt->bindValue(2, $noRawat . '%');
        $stmt->bindValue(3, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function getFailedNoRawats(string $tgl1 = '', string $tgl2 = ''): array
    {
        $where = ["status = 'failed'", "no_rawat <> ''"];
        $params = [];
        if ($tgl1 !== '' && $tgl2 !== '') {
            // Cocokkan berdasarkan pola tanggal pada no_rawat (YYYY/MM/DD/...) agar akurat terhadap tanggal registrasi
            $d1 = str_replace('-', '/', $tgl1) . '/000000';
            $d2 = str_replace('-', '/', $tgl2) . '/999999';
            $where[] = "(no_rawat BETWEEN ? AND ?)";
            $params[] = $d1;
            $params[] = $d2;
        }
        $stmt = $this->pdo->prepare("SELECT DISTINCT no_rawat FROM item_logs WHERE " . implode(' AND ', $where));
        $stmt->execute($params);
        return array_column($stmt->fetchAll(), 'no_rawat');
    }

    public function pruneOldLogs(): void
    {
        $days = max(1, (int)($this->config['log_retention_days'] ?? 30));
        $cutoff = date('Y-m-d H:i:s', strtotime("-{$days} days"));
        $stmt = $this->pdo->prepare("DELETE FROM item_logs WHERE created_at < ?");
        $stmt->execute([$cutoff]);
        $stmt = $this->pdo->prepare("DELETE FROM module_runs WHERE started_at < ?");
        $stmt->execute([$cutoff]);
        $stmt = $this->pdo->prepare("DELETE FROM runs WHERE started_at < ?");
        $stmt->execute([$cutoff]);
    }

    // --- Dashboard Query Helpers ---
    public function getTodaySummary(): array
    {
        $today = date('Y-m-d');
        return $this->getPeriodSummary($today, $today);
    }

    public function getPeriodSummary(string $tgl1, string $tgl2): array
    {
        $d1Nr = str_replace('-', '/', $tgl1) . '/000000';
        $d2Nr = str_replace('-', '/', $tgl2) . '/999999';
        $c1 = $tgl1 . ' 00:00:00';
        $c2 = $tgl2 . ' 23:59:59';

        $stmt = $this->pdo->prepare("
            SELECT
                COUNT(*) AS total_items,
                SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) AS sent,
                SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failed,
                SUM(CASE WHEN status = 'skipped' THEN 1 ELSE 0 END) AS skipped,
                SUM(CASE WHEN status = 'dry_run' THEN 1 ELSE 0 END) AS dry_run
            FROM item_logs
            WHERE (no_rawat <> '' AND no_rawat BETWEEN ? AND ?)
               OR (no_rawat = '' AND created_at BETWEEN ? AND ?)
        ");
        $stmt->execute([$d1Nr, $d2Nr, $c1, $c2]);
        $items = $stmt->fetch() ?: [];

        $lastRun = $this->pdo->query("SELECT * FROM runs ORDER BY id DESC LIMIT 1")->fetch() ?: null;
        $runningRuns = (int)$this->pdo->query("SELECT COUNT(*) FROM runs WHERE status = 'running'")->fetchColumn();

        $counts = [
            'total_items' => (int)($items['total_items'] ?? 0),
            'sent'        => (int)($items['sent'] ?? 0),
            'failed'      => (int)($items['failed'] ?? 0),
            'skipped'     => (int)($items['skipped'] ?? 0),
            'dry_run'     => (int)($items['dry_run'] ?? 0),
        ];

        return [
            'tgl1'         => $tgl1,
            'tgl2'         => $tgl2,
            'period'       => $counts,
            'today'        => $counts,
            'last_run'     => $lastRun,
            'running_runs' => $runningRuns,
            'ihs_cache'    => $this->getIhsCacheStats(),
            'token_active' => $this->getCachedToken() !== null,
        ];
    }

    public function getLatestModuleRuns(): array
    {
        $rows = $this->pdo->query("
            SELECT mr.*, r.tgl1 AS run_tgl1, r.tgl2 AS run_tgl2, r.dry_run AS run_dry_run
            FROM module_runs mr
            INNER JOIN (
                SELECT module_key, MAX(id) AS max_id
                FROM module_runs
                GROUP BY module_key
            ) latest ON latest.max_id = mr.id
            LEFT JOIN runs r ON r.id = mr.run_id
        ")->fetchAll();
        $map = [];
        foreach ($rows as $r) {
            $map[$r['module_key']] = $r;
        }
        return $map;
    }

    public function getTodayCountsByModule(): array
    {
        $today = date('Y-m-d');
        return $this->getPeriodCountsByModule($today, $today);
    }

    public function getPeriodCountsByModule(string $tgl1, string $tgl2): array
    {
        $d1Nr = str_replace('-', '/', $tgl1) . '/000000';
        $d2Nr = str_replace('-', '/', $tgl2) . '/999999';
        $c1 = $tgl1 . ' 00:00:00';
        $c2 = $tgl2 . ' 23:59:59';

        $stmt = $this->pdo->prepare("
            SELECT module_key,
                SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) AS sent,
                SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failed,
                SUM(CASE WHEN status = 'skipped' THEN 1 ELSE 0 END) AS skipped,
                SUM(CASE WHEN status = 'dry_run' THEN 1 ELSE 0 END) AS dry_run
            FROM item_logs
            WHERE (no_rawat <> '' AND no_rawat BETWEEN ? AND ?)
               OR (no_rawat = '' AND created_at BETWEEN ? AND ?)
            GROUP BY module_key
        ");
        $stmt->execute([$d1Nr, $d2Nr, $c1, $c2]);
        $map = [];
        foreach ($stmt->fetchAll() as $r) {
            $map[$r['module_key']] = [
                'sent'    => (int)$r['sent'],
                'failed'  => (int)$r['failed'],
                'skipped' => (int)$r['skipped'],
                'dry_run' => (int)$r['dry_run'],
            ];
        }
        return $map;
    }

    public function getRecentRuns(int $limit = 20): array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM runs ORDER BY id DESC LIMIT ?");
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function getItemLogs(array $filters = [], int $limit = 100, int $offset = 0): array
    {
        $where = ['1=1'];
        $params = [];
        if (!empty($filters['module_key'])) {
            $where[] = 'module_key = ?';
            $params[] = $filters['module_key'];
        }
        if (!empty($filters['status'])) {
            $where[] = 'status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['tgl1']) && !empty($filters['tgl2'])) {
            $d1Nr = str_replace('-', '/', $filters['tgl1']) . '/000000';
            $d2Nr = str_replace('-', '/', $filters['tgl2']) . '/999999';
            $where[] = '((no_rawat <> \'\' AND no_rawat BETWEEN ? AND ?) OR (created_at >= ? AND created_at <= ?))';
            $params[] = $d1Nr;
            $params[] = $d2Nr;
            $params[] = $filters['tgl1'] . ' 00:00:00';
            $params[] = $filters['tgl2'] . ' 23:59:59';
        } elseif (!empty($filters['date'])) {
            $where[] = 'created_at >= ? AND created_at <= ?';
            $params[] = $filters['date'] . ' 00:00:00';
            $params[] = $filters['date'] . ' 23:59:59';
        }
        if (!empty($filters['search'])) {
            $where[] = '(ref_id LIKE ? OR patient_name LIKE ? OR error_message LIKE ? OR resource_id LIKE ?)';
            $q = '%' . $filters['search'] . '%';
            array_push($params, $q, $q, $q, $q);
        }
        if (!empty($filters['run_id'])) {
            $where[] = 'run_id = ?';
            $params[] = (int)$filters['run_id'];
        }

        $sql = "SELECT id, run_id, module_key, ref_id, patient_name, http_method, endpoint, http_code, status, resource_id, error_message, created_at
                FROM item_logs
                WHERE " . implode(' AND ', $where) . "
                ORDER BY id DESC LIMIT ? OFFSET ?";
        $stmt = $this->pdo->prepare($sql);
        $i = 1;
        foreach ($params as $p) {
            $stmt->bindValue($i++, $p);
        }
        $stmt->bindValue($i++, $limit, PDO::PARAM_INT);
        $stmt->bindValue($i++, $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function getItemLogDetail(int $id): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM item_logs WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }
}
