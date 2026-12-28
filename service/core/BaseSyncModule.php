<?php
/**
 * BaseSyncModule - Helper bersama untuk seluruh 28 modul sinkronisasi SatuSehat.
 */
abstract class BaseSyncModule
{
    protected mysqli $db;
    protected SatuSehatClient $client;
    protected MonitorStore $store;
    protected array $config;
    protected int $runId = 0;
    protected string $currentModuleKey = '';
    protected bool $dryRun = false;
    protected int $maxRecords = 0;
    protected array $filters = ['kd_pj' => '', 'status_lanjut' => '', 'kd_poli' => '', 'no_rawat' => ''];
    protected string $currentNoRawat = '';

    protected array $stats = [
        'found'   => 0,
        'sent'    => 0,
        'failed'  => 0,
        'skipped' => 0,
    ];
    protected string $lastError = '';

    public function __construct(mysqli $db, SatuSehatClient $client, MonitorStore $store, array $config)
    {
        $this->db = $db;
        $this->client = $client;
        $this->store = $store;
        $this->config = $config;
        $this->maxRecords = (int)($config['max_records_per_module'] ?? 0);
    }

    public function prepareContext(int $runId, string $moduleKey, bool $dryRun, array $filters = []): void
    {
        $this->runId = $runId;
        $this->currentModuleKey = $moduleKey;
        $this->dryRun = $dryRun;
        $this->filters = [
            'kd_pj'         => trim((string)($filters['kd_pj'] ?? '')),
            'status_lanjut' => trim((string)($filters['status_lanjut'] ?? '')),
            'kd_poli'       => trim((string)($filters['kd_poli'] ?? '')),
            'no_rawat'      => trim((string)($filters['no_rawat'] ?? '')),
        ];
        $this->currentNoRawat = '';
        $this->stats = ['found' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0];
        $this->lastError = '';
    }

    protected function shouldRunStatus(string $status): bool
    {
        $f = $this->filters['status_lanjut'] ?? '';
        return $f === '' || strcasecmp($f, $status) === 0;
    }

    protected function queryRegRows(string $sql, string $types = '', array $params = []): array
    {
        $extra = '';
        $kdPj = $this->filters['kd_pj'] ?? '';
        if ($kdPj !== '') {
            $codes = array_values(array_filter(array_map('trim', explode(',', $kdPj)), fn($v) => $v !== ''));
            if (count($codes) === 1) {
                $extra .= ' AND reg_periksa.kd_pj = ?';
                $types .= 's';
                $params[] = $codes[0];
            } elseif (count($codes) > 1) {
                $ph = implode(',', array_fill(0, count($codes), '?'));
                $extra .= " AND reg_periksa.kd_pj IN ({$ph})";
                $types .= str_repeat('s', count($codes));
                foreach ($codes as $c) {
                    $params[] = $c;
                }
            }
        }
        $st = $this->filters['status_lanjut'] ?? '';
        if ($st === 'Ralan' || $st === 'Ranap') {
            $extra .= ' AND reg_periksa.status_lanjut = ?';
            $types .= 's';
            $params[] = $st;
        }
        $kdPoli = $this->filters['kd_poli'] ?? '';
        if ($kdPoli !== '') {
            $poliCodes = array_values(array_filter(array_map('trim', explode(',', $kdPoli)), fn($v) => $v !== ''));
            if (count($poliCodes) === 1) {
                $extra .= ' AND reg_periksa.kd_poli = ?';
                $types .= 's';
                $params[] = $poliCodes[0];
            } elseif (count($poliCodes) > 1) {
                $ph = implode(',', array_fill(0, count($poliCodes), '?'));
                $extra .= " AND reg_periksa.kd_poli IN ({$ph})";
                $types .= str_repeat('s', count($poliCodes));
                foreach ($poliCodes as $pc) {
                    $params[] = $pc;
                }
            }
        }
        $nr = $this->filters['no_rawat'] ?? '';
        if ($nr !== '') {
            $extra .= ' AND reg_periksa.no_rawat = ?';
            $types .= 's';
            $params[] = $nr;
        }

        if ($extra !== '') {
            // Cari GROUP BY / ORDER BY pada level query terluar (depth tanda kurung = 0)
            // agar ORDER BY di dalam subquery SELECT/WHERE tidak ikut tersisipi filter.
            $insertPos = null;
            $len = strlen($sql);
            $depth = 0;
            $inSingle = false;
            for ($i = 0; $i < $len; $i++) {
                $ch = $sql[$i];
                if ($ch === "'" && ($i === 0 || $sql[$i - 1] !== '\\')) {
                    $inSingle = !$inSingle;
                    continue;
                }
                if ($inSingle) {
                    continue;
                }
                if ($ch === '(') {
                    $depth++;
                } elseif ($ch === ')') {
                    if ($depth > 0) $depth--;
                } elseif ($depth === 0) {
                    if (preg_match('/\G\b(?:GROUP\s+BY|ORDER\s+BY)\b/i', $sql, $m, 0, $i)) {
                        $insertPos = $i;
                        break;
                    }
                }
            }

            if ($insertPos !== null) {
                $sql = substr($sql, 0, $insertPos) . $extra . ' ' . substr($sql, $insertPos);
            } else {
                $sql .= $extra;
            }
        }
        return $this->queryRows($sql, $types, $params);
    }

    public function getStats(): array
    {
        return $this->stats;
    }

    public function getLastError(): string
    {
        return $this->lastError;
    }

    protected function limitReached(): bool
    {
        if ($this->maxRecords <= 0) {
            return false;
        }
        return ($this->stats['sent'] + $this->stats['failed']) >= $this->maxRecords;
    }

    protected function queryRows(string $sql, string $types = '', array $params = []): array
    {
        $stmt = $this->db->prepare($sql);
        if (!$stmt) {
            throw new RuntimeException('SQL Prepare gagal: ' . $this->db->error);
        }
        if ($types !== '' && !empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        if (!$stmt->execute()) {
            $err = $stmt->error;
            $stmt->close();
            throw new RuntimeException('SQL Execute gagal: ' . $err);
        }
        $res = $stmt->get_result();
        $rows = [];
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
        $stmt->close();
        return $rows;
    }

    protected function scalar(string $sql, string $types = '', array $params = []): string
    {
        $rows = $this->queryRows($sql, $types, $params);
        if (empty($rows)) {
            return '';
        }
        $first = reset($rows[0]);
        return $first !== null ? (string)$first : '';
    }

    protected function insertIgnore(string $table, array $columns, array $values): bool
    {
        $placeholders = implode(',', array_fill(0, count($columns), '?'));
        $cols = implode(',', array_map(fn($c) => "`{$c}`", $columns));
        $sql = "INSERT IGNORE INTO `{$table}` ({$cols}) VALUES ({$placeholders})";
        $stmt = $this->db->prepare($sql);
        if (!$stmt) {
            throw new RuntimeException("Insert prepare gagal ({$table}): " . $this->db->error);
        }
        $types = str_repeat('s', count($values));
        $strVals = array_map(fn($v) => (string)$v, $values);
        $stmt->bind_param($types, ...$strVals);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }

    protected function cleanText(?string $text): string
    {
        $t = (string)($text ?? '');
        $t = preg_replace('/(\r\n|\r|\n)/', '<br>', $t);
        $t = str_replace("\t", ' ', $t);
        return trim($t);
    }

    protected function toFloat(?string $val): ?float
    {
        $s = str_replace(',', '.', trim((string)($val ?? '')));
        $s = preg_replace('/[^0-9.\-]/', '', $s);
        if ($s === '' || !is_numeric($s)) {
            return null;
        }
        return (float)$s;
    }

    /**
     * Parse aturan pakai Khanza (misal "3 x 1", "2x1 sehari", "1 x 2") -> [signa1 (dosis), signa2 (frekuensi)]
     * Sama dengan logika arrSplit di frmUtama.class:
     *   signa1 = bagian kedua (dosis per minum), default 1
     *   signa2 = bagian pertama (frekuensi per hari), default 1
     */
    protected function parseSigna(?string $aturan): array
    {
        $aturan = trim((string)($aturan ?? ''));
        $signa1 = 1.0;
        $signa2 = 1.0;
        if ($aturan !== '') {
            $parts = preg_split('/[xX×]/u', $aturan);
            if (is_array($parts) && count($parts) >= 2) {
                $f = preg_replace('/[^0-9.]+/', '', $parts[0]);
                $d = preg_replace('/[^0-9.]+/', '', $parts[1]);
                if ($f !== '' && is_numeric($f) && (float)$f > 0) {
                    $signa2 = (float)$f;
                }
                if ($d !== '' && is_numeric($d) && (float)$d > 0) {
                    $signa1 = (float)$d;
                }
            } else {
                $n = preg_replace('/[^0-9.]+/', '', $aturan);
                if ($n !== '' && is_numeric($n) && (float)$n > 0) {
                    $signa2 = (float)$n;
                }
            }
        }
        return ['dose' => $signa1, 'freq' => (int)max(1, round($signa2))];
    }

    protected function isoDateTime(string $date, string $time): string
    {
        $date = trim($date);
        $time = trim($time);
        if ($time === '') {
            $time = '00:00:00';
        } elseif (strlen($time) === 5) {
            $time .= ':00';
        }
        return "{$date}T{$time}+07:00";
    }

    protected function recordSkip(string $refId, string $patientName, string $reason, string $endpoint = ''): void
    {
        $this->stats['skipped']++;
        $this->store->logItem([
            'run_id'        => $this->runId,
            'module_key'    => $this->currentModuleKey,
            'ref_id'        => $refId,
            'no_rawat'      => $this->currentNoRawat,
            'patient_name'  => $patientName,
            'http_method'   => '-',
            'endpoint'      => $endpoint,
            'http_code'     => 0,
            'status'        => 'skipped',
            'resource_id'   => '',
            'error_message' => $reason,
        ]);
    }

    /**
     * Kirim FHIR payload (atau dry-run), catat log lokal, dan jalankan callback penyimpanan DB jika sukses.
     */
    protected function sendFhir(
        string $method,
        string $endpoint,
        array $payload,
        string $refId,
        string $patientName,
        ?callable $onSuccessSave = null
    ): bool {
        if ($this->dryRun) {
            $this->stats['sent']++;
            $this->store->logItem([
                'run_id'        => $this->runId,
                'module_key'    => $this->currentModuleKey,
                'ref_id'        => $refId,
                'no_rawat'      => $this->currentNoRawat,
                'patient_name'  => $patientName,
                'http_method'   => $method,
                'endpoint'      => $endpoint,
                'http_code'     => 0,
                'status'        => 'dry_run',
                'resource_id'   => '',
                'error_message' => 'Simulasi (Dry-Run): siap dikirim',
                'request_json'  => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
            return true;
        }

        $res = $this->client->request($method, $endpoint, $payload);
        if ($res['success'] && $res['resource_id'] !== '') {
            if ($onSuccessSave !== null) {
                $onSuccessSave($res['resource_id'], $res);
            }
            $this->stats['sent']++;
            $this->store->logItem([
                'run_id'        => $this->runId,
                'module_key'    => $this->currentModuleKey,
                'ref_id'        => $refId,
                'no_rawat'      => $this->currentNoRawat,
                'patient_name'  => $patientName,
                'http_method'   => $method,
                'endpoint'      => $endpoint,
                'http_code'     => $res['http_code'],
                'status'        => 'sent',
                'resource_id'   => $res['resource_id'],
                'error_message' => '',
                'request_json'  => $res['request_json'],
                'response_json' => $res['raw_body'],
            ]);
            return true;
        }

        $err = $res['error_message'] ?: 'Response tidak memiliki resource ID';
        $this->lastError = $err;
        $this->stats['failed']++;
        $this->store->logItem([
            'run_id'        => $this->runId,
            'module_key'    => $this->currentModuleKey,
            'ref_id'        => $refId,
            'no_rawat'      => $this->currentNoRawat,
            'patient_name'  => $patientName,
            'http_method'   => $method,
            'endpoint'      => $endpoint,
            'http_code'     => $res['http_code'],
            'status'        => 'failed',
            'resource_id'   => $res['resource_id'],
            'error_message' => $err,
            'request_json'  => $res['request_json'],
            'response_json' => $res['raw_body'],
        ]);
        return false;
    }

    /**
     * Resolve IHS Pasien & Praktisi. Pada dry-run, tidak menembak API jika belum ada di cache.
     */
    protected function resolveIhs(string $nikPasien, ?string $nikPraktisi, string $refId, string $patientName, string $endpoint): ?array
    {
        $nikPasien = trim($nikPasien);
        if ($nikPasien === '') {
            $this->recordSkip($refId, $patientName, 'NIK Pasien kosong', $endpoint);
            return null;
        }

        $nikPraktisiVal = $nikPraktisi !== null ? trim($nikPraktisi) : null;
        if ($nikPraktisi !== null && $nikPraktisiVal === '') {
            $this->recordSkip($refId, $patientName, 'NIK Praktisi/Dokter kosong', $endpoint);
            return null;
        }

        if ($this->dryRun) {
            return [
                'patient'      => $this->store->getCachedIhs('patient', $nikPasien) ?: 'DRYRUN-PATIENT-' . $nikPasien,
                'practitioner' => $nikPraktisiVal !== null ? ($this->store->getCachedIhs('practitioner', $nikPraktisiVal) ?: 'DRYRUN-PRAC-' . $nikPraktisiVal) : '',
            ];
        }

        $idPasien = $this->client->getPatientIhs($nikPasien);
        if ($idPasien === '') {
            $this->recordSkip($refId, $patientName, "IHS Pasien tidak ditemukan (NIK: {$nikPasien})", $endpoint);
            return null;
        }

        $idPraktisi = '';
        if ($nikPraktisiVal !== null) {
            $idPraktisi = $this->client->getPractitionerIhs($nikPraktisiVal);
            if ($idPraktisi === '') {
                $this->recordSkip($refId, $patientName, "IHS Praktisi tidak ditemukan (NIK: {$nikPraktisiVal})", $endpoint);
                return null;
            }
        }

        return ['patient' => $idPasien, 'practitioner' => $idPraktisi];
    }
}
