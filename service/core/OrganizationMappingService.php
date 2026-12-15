<?php
/**
 * OrganizationMappingService
 * Mengelola Mapping Organisasi / Departemen SIMRS Khanza ke FHIR Organization SATUSEHAT.
 * Menggunakan tabel resmi SIMRS Khanza:
 *  - departemen (dep_id, nama)
 *  - satu_sehat_mapping_departemen (dep_id, id_organisasi_satusehat)
 *  - setting (profil faskes untuk telecom & address)
 * Serta proteksi FK terhadap 8 tabel satu_sehat_mapping_lokasi_*.
 */
class OrganizationMappingService
{
    private mysqli $db;
    private SatuSehatClient $client;
    private array $wilayah;

    /** Daftar tabel lokasi yang memiliki FK ON DELETE CASCADE ke satu_sehat_mapping_departemen */
    private const LOCATION_TABLES = [
        'satu_sehat_mapping_lokasi_ralan'        => 'Lokasi Ralan (Poli)',
        'satu_sehat_mapping_lokasi_ranap'        => 'Lokasi Ranap (Kamar)',
        'satu_sehat_mapping_lokasi_depo_farmasi' => 'Depo Farmasi',
        'satu_sehat_mapping_lokasi_ruanglab'     => 'Ruang Lab PK',
        'satu_sehat_mapping_lokasi_ruanglabmb'   => 'Ruang Lab MB',
        'satu_sehat_mapping_lokasi_ruanglabpa'   => 'Ruang Lab PA',
        'satu_sehat_mapping_lokasi_ruangok'      => 'Ruang Operasi (OK)',
        'satu_sehat_mapping_lokasi_ruangrad'     => 'Ruang Radiologi',
    ];

    /** Kode tipe organisasi standar HL7 FHIR yang diterima SATUSEHAT */
    public const ORG_TYPES = [
        'dept'  => 'Hospital Department',
        'prov'  => 'Healthcare Provider',
        'team'  => 'Organizational team',
        'cg'    => 'Community Group',
        'govt'  => 'Government',
        'other' => 'Other',
    ];

    public function __construct(mysqli $db, SatuSehatClient $client, array $wilayah)
    {
        $this->db = $db;
        $this->client = $client;
        $this->wilayah = $wilayah;
    }

    /**
     * Ambil profil instansi dari tabel setting + kode wilayah dari koneksi.php
     */
    public function getHospitalProfile(): array
    {
        $setting = [
            'nama_instansi'   => '',
            'alamat_instansi' => '',
            'kabupaten'       => '',
            'propinsi'        => '',
            'kontak'          => '',
            'email'           => '',
        ];

        $res = $this->db->query("SELECT nama_instansi, alamat_instansi, kabupaten, propinsi, kontak, email FROM setting LIMIT 1");
        if ($res && ($row = $res->fetch_assoc())) {
            foreach ($setting as $k => $_) {
                $setting[$k] = trim((string)($row[$k] ?? ''));
            }
            $res->free();
        }

        return [
            'org_id'          => $this->client->getOrgId(),
            'fhir_url'        => $this->client->getFhirUrl(),
            'nama_instansi'   => $setting['nama_instansi'],
            'alamat_instansi' => $setting['alamat_instansi'],
            'kabupaten'       => $setting['kabupaten'],
            'propinsi'        => $setting['propinsi'],
            'kontak'          => $setting['kontak'],
            'email'           => $setting['email'],
            'wilayah'         => [
                'province'    => trim((string)($this->wilayah['province'] ?? '')),
                'city'        => trim((string)($this->wilayah['city'] ?? '')),
                'district'    => trim((string)($this->wilayah['district'] ?? '')),
                'village'     => trim((string)($this->wilayah['village'] ?? '')),
                'postal_code' => trim((string)($this->wilayah['postal_code'] ?? '')),
            ],
        ];
    }

    /**
     * Daftar seluruh departemen di SIMRS beserta status mapping & jumlah lokasi terhubung.
     */
    public function listDepartments(): array
    {
        $usageMap = $this->getLocationUsageByOrgId();

        $sql = "SELECT d.dep_id, d.nama, m.id_organisasi_satusehat
                FROM departemen d
                LEFT JOIN satu_sehat_mapping_departemen m ON m.dep_id = d.dep_id
                ORDER BY (m.id_organisasi_satusehat IS NULL) ASC, d.dep_id ASC";

        $res = $this->db->query($sql);
        if (!$res) {
            throw new RuntimeException('Gagal membaca tabel departemen: ' . $this->db->error);
        }

        $rows = [];
        $mappedCount = 0;
        $unmappedCount = 0;
        $totalLocations = 0;

        while ($r = $res->fetch_assoc()) {
            $depId = (string)$r['dep_id'];
            $nama = (string)$r['nama'];
            $orgId = trim((string)($r['id_organisasi_satusehat'] ?? ''));
            $isMapped = ($orgId !== '');

            if ($isMapped) {
                $mappedCount++;
            } else {
                $unmappedCount++;
            }

            $locDetail = $isMapped && isset($usageMap[$orgId]) ? $usageMap[$orgId] : ['total' => 0, 'breakdown' => []];
            $totalLocations += $locDetail['total'];

            $rows[] = [
                'dep_id'                  => $depId,
                'nama'                    => $nama,
                'id_organisasi_satusehat' => $orgId,
                'is_mapped'               => $isMapped,
                'location_count'          => $locDetail['total'],
                'location_breakdown'      => $locDetail['breakdown'],
            ];
        }
        $res->free();

        return [
            'summary' => [
                'total_departemen' => count($rows),
                'mapped'           => $mappedCount,
                'unmapped'         => $unmappedCount,
                'total_locations'  => $totalLocations,
            ],
            'departments' => $rows,
            'org_types'   => self::ORG_TYPES,
        ];
    }

    /**
     * Tambah master departemen baru ke tabel departemen SIMRS.
     */
    public function createDepartment(string $depId, string $nama): array
    {
        $depId = strtoupper(trim($depId));
        $nama = trim($nama);

        if ($depId === '' || strlen($depId) > 4) {
            throw new RuntimeException('Kode Departemen (dep_id) wajib diisi dan maksimal 4 karakter.');
        }
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $depId)) {
            throw new RuntimeException('Kode Departemen hanya boleh huruf, angka, tanda hubung (-), atau garis bawah (_).');
        }
        if ($nama === '' || mb_strlen($nama) > 25) {
            throw new RuntimeException('Nama Departemen wajib diisi dan maksimal 25 karakter (batas kolom DB Khanza).');
        }

        $chk = $this->db->prepare("SELECT dep_id FROM departemen WHERE dep_id = ?");
        $chk->bind_param('s', $depId);
        $chk->execute();
        $exists = $chk->get_result()->fetch_assoc();
        $chk->close();

        if ($exists) {
            throw new RuntimeException("Departemen dengan kode '{$depId}' sudah ada di SIMRS.");
        }

        $ins = $this->db->prepare("INSERT INTO departemen (dep_id, nama) VALUES (?, ?)");
        $ins->bind_param('ss', $depId, $nama);
        if (!$ins->execute()) {
            $err = $ins->error;
            $ins->close();
            throw new RuntimeException('Gagal menyimpan departemen ke SIMRS: ' . $err);
        }
        $ins->close();

        return [
            'dep_id' => $depId,
            'nama'   => $nama,
        ];
    }

    /**
     * POST Organization baru ke SATUSEHAT dan simpan hasil ID ke satu_sehat_mapping_departemen.
     */
    public function createAndMap(string $depId, array $opts = []): array
    {
        $dept = $this->findDepartment($depId);
        if (!$dept) {
            throw new RuntimeException("Departemen '{$depId}' tidak ditemukan di tabel departemen.");
        }
        if (!empty($dept['id_organisasi_satusehat'])) {
            throw new RuntimeException("Departemen '{$depId}' sudah memiliki mapping SATUSEHAT ({$dept['id_organisasi_satusehat']}). Gunakan fitur Update jika ingin mengubah.");
        }

        $payload = $this->buildFhirPayload($dept['dep_id'], $dept['nama'], $opts, null);
        $res = $this->client->request('POST', '/Organization', $payload);

        if (!$res['success']) {
            return [
                'success'       => false,
                'http_code'     => $res['http_code'],
                'message'       => 'Gagal mengirim Organization ke SATUSEHAT: ' . $res['error_message'],
                'request_json'  => $payload,
                'response_data' => $res['data'] ?? $res['raw_body'],
            ];
        }

        $newOrgId = trim((string)$res['resource_id']);
        if ($newOrgId === '') {
            return [
                'success'       => false,
                'http_code'     => $res['http_code'],
                'message'       => 'SATUSEHAT tidak mengembalikan Organization ID pada response.',
                'request_json'  => $payload,
                'response_data' => $res['data'] ?? $res['raw_body'],
            ];
        }

        $ins = $this->db->prepare("INSERT INTO satu_sehat_mapping_departemen (dep_id, id_organisasi_satusehat) VALUES (?, ?)");
        $ins->bind_param('ss', $dept['dep_id'], $newOrgId);
        if (!$ins->execute()) {
            $err = $ins->error;
            $ins->close();
            throw new RuntimeException("Organization terbuat di SATUSEHAT ({$newOrgId}), tetapi gagal simpan ke DB lokal: {$err}");
        }
        $ins->close();

        return [
            'success'                 => true,
            'http_code'               => $res['http_code'],
            'message'                 => "Berhasil mendaftarkan '{$payload['name']}' ke SATUSEHAT dan menyimpan mapping.",
            'dep_id'                  => $dept['dep_id'],
            'id_organisasi_satusehat' => $newOrgId,
            'request_json'            => $payload,
            'response_data'           => $res['data'],
        ];
    }

    /**
     * PUT Organization yang sudah termapping di SATUSEHAT (update nama, tipe, partOf, active, alamat/kontak).
     */
    public function updateMapping(string $depId, array $opts = []): array
    {
        $dept = $this->findDepartment($depId);
        if (!$dept) {
            throw new RuntimeException("Departemen '{$depId}' tidak ditemukan.");
        }
        $orgId = trim((string)($dept['id_organisasi_satusehat'] ?? ''));
        if ($orgId === '') {
            throw new RuntimeException("Departemen '{$depId}' belum memiliki mapping SATUSEHAT.");
        }

        $payload = $this->buildFhirPayload($dept['dep_id'], $dept['nama'], $opts, $orgId);
        $res = $this->client->request('PUT', '/Organization/' . rawurlencode($orgId), $payload);

        if (!$res['success']) {
            return [
                'success'       => false,
                'http_code'     => $res['http_code'],
                'message'       => 'Gagal memperbarui Organization di SATUSEHAT: ' . $res['error_message'],
                'request_json'  => $payload,
                'response_data' => $res['data'] ?? $res['raw_body'],
            ];
        }

        return [
            'success'                 => true,
            'http_code'               => $res['http_code'],
            'message'                 => "Data Organization '{$payload['name']}' berhasil diperbarui di SATUSEHAT.",
            'dep_id'                  => $dept['dep_id'],
            'id_organisasi_satusehat' => $orgId,
            'request_json'            => $payload,
            'response_data'           => $res['data'],
        ];
    }

    /**
     * Tautkan ID Organization SATUSEHAT yang sudah ada ke departemen SIMRS secara manual / dari hasil tarik SATUSEHAT.
     */
    public function linkManual(string $depId, string $satusehatOrgId, bool $verifyApi = true): array
    {
        $satusehatOrgId = trim($satusehatOrgId);
        if ($satusehatOrgId === '' || strlen($satusehatOrgId) > 40) {
            throw new RuntimeException('ID Organisasi SATUSEHAT wajib diisi (maksimal 40 karakter).');
        }
        if (!preg_match('/^[A-Za-z0-9-]+$/', $satusehatOrgId)) {
            throw new RuntimeException('Format ID Organisasi SATUSEHAT tidak valid.');
        }

        $dept = $this->findDepartment($depId);
        if (!$dept) {
            throw new RuntimeException("Departemen '{$depId}' tidak ditemukan di tabel departemen.");
        }
        if (!empty($dept['id_organisasi_satusehat'])) {
            throw new RuntimeException("Departemen '{$depId}' sudah terhubung ke ID {$dept['id_organisasi_satusehat']}.");
        }

        // Cek apakah ID SATUSEHAT sudah dipakai departemen lain
        $chk = $this->db->prepare("SELECT dep_id FROM satu_sehat_mapping_departemen WHERE id_organisasi_satusehat = ?");
        $chk->bind_param('s', $satusehatOrgId);
        $chk->execute();
        $dup = $chk->get_result()->fetch_assoc();
        $chk->close();
        if ($dup) {
            throw new RuntimeException("ID Organisasi SATUSEHAT '{$satusehatOrgId}' sudah dipakai oleh departemen '{$dup['dep_id']}'.");
        }

        $verifiedData = null;
        if ($verifyApi) {
            $res = $this->client->request('GET', '/Organization/' . rawurlencode($satusehatOrgId));
            if (!$res['success'] || (($res['data']['resourceType'] ?? '') !== 'Organization')) {
                throw new RuntimeException('Verifikasi ke SATUSEHAT gagal: ' . ($res['error_message'] ?: 'Resource Organization tidak ditemukan.'));
            }
            $verifiedData = $res['data'];
        }

        $ins = $this->db->prepare("INSERT INTO satu_sehat_mapping_departemen (dep_id, id_organisasi_satusehat) VALUES (?, ?)");
        $ins->bind_param('ss', $dept['dep_id'], $satusehatOrgId);
        if (!$ins->execute()) {
            $err = $ins->error;
            $ins->close();
            throw new RuntimeException('Gagal menyimpan tautan mapping: ' . $err);
        }
        $ins->close();

        $orgName = $verifiedData['name'] ?? $dept['nama'];
        return [
            'success'                 => true,
            'message'                 => "Departemen '{$dept['dep_id']} - {$dept['nama']}' berhasil ditautkan ke Organization '{$orgName}' ({$satusehatOrgId}).",
            'dep_id'                  => $dept['dep_id'],
            'id_organisasi_satusehat' => $satusehatOrgId,
            'verified_data'           => $verifiedData,
        ];
    }

    /**
     * Hapus baris mapping lokal di satu_sehat_mapping_departemen (dengan proteksi FK lokasi!).
     */
    public function unlinkMapping(string $depId): array
    {
        $dept = $this->findDepartment($depId);
        if (!$dept || empty($dept['id_organisasi_satusehat'])) {
            throw new RuntimeException("Mapping untuk departemen '{$depId}' tidak ditemukan.");
        }

        $orgId = (string)$dept['id_organisasi_satusehat'];
        $usage = $this->getLocationUsageByOrgId();
        if (isset($usage[$orgId]) && $usage[$orgId]['total'] > 0) {
            $parts = [];
            foreach ($usage[$orgId]['breakdown'] as $label => $cnt) {
                $parts[] = "{$label}: {$cnt}";
            }
            throw new RuntimeException(
                "Tidak dapat menghapus mapping '{$depId}' karena ID Organisasi ini masih dipakai oleh {$usage[$orgId]['total']} data mapping lokasi ("
                . implode(', ', $parts)
                . "). Menghapusnya akan memicu ON DELETE CASCADE pada tabel lokasi."
            );
        }

        $del = $this->db->prepare("DELETE FROM satu_sehat_mapping_departemen WHERE dep_id = ?");
        $del->bind_param('s', $dept['dep_id']);
        if (!$del->execute()) {
            $err = $del->error;
            $del->close();
            throw new RuntimeException('Gagal menghapus mapping lokal: ' . $err);
        }
        $del->close();

        return [
            'success' => true,
            'message' => "Mapping lokal untuk departemen '{$dept['dep_id']} - {$dept['nama']}' berhasil dihapus. (Resource di server SATUSEHAT tidak ikut terhapus).",
        ];
    }

    /**
     * Tarik daftar sub-organisasi yang sudah terdaftar di server SATUSEHAT di bawah root Organization ID.
     */
    public function fetchFromSatuSehat(?string $parentOrgId = null): array
    {
        $partOf = trim((string)($parentOrgId ?: $this->client->getOrgId()));
        if ($partOf === '') {
            throw new RuntimeException('Organization ID utama (root) belum dikonfigurasi di koneksi.php.');
        }

        // Ambil peta mapping lokal saat ini & master departemen untuk pencocokan otomatis
        $localMappedByOrgId = [];
        $resMap = $this->db->query("SELECT m.dep_id, d.nama, m.id_organisasi_satusehat
                                    FROM satu_sehat_mapping_departemen m
                                    LEFT JOIN departemen d ON d.dep_id = m.dep_id");
        if ($resMap) {
            while ($r = $resMap->fetch_assoc()) {
                $localMappedByOrgId[(string)$r['id_organisasi_satusehat']] = [
                    'dep_id' => (string)$r['dep_id'],
                    'nama'   => (string)($r['nama'] ?? ''),
                ];
            }
            $resMap->free();
        }

        $deptById = [];
        $resDept = $this->db->query("SELECT dep_id, nama FROM departemen");
        if ($resDept) {
            while ($r = $resDept->fetch_assoc()) {
                $deptById[strtoupper((string)$r['dep_id'])] = [
                    'dep_id' => (string)$r['dep_id'],
                    'nama'   => (string)$r['nama'],
                ];
            }
            $resDept->free();
        }

        $res = $this->client->request('GET', '/Organization?partof=' . rawurlencode($partOf));
        if (!$res['success']) {
            throw new RuntimeException('Gagal menarik data dari SATUSEHAT: ' . $res['error_message']);
        }

        $entries = $res['data']['entry'] ?? [];
        $items = [];
        foreach ($entries as $entry) {
            $r = $entry['resource'] ?? null;
            if (!is_array($r) || ($r['resourceType'] ?? '') !== 'Organization') {
                continue;
            }
            $id = (string)($r['id'] ?? '');
            $identifierVal = '';
            if (!empty($r['identifier']) && is_array($r['identifier'])) {
                $identifierVal = (string)($r['identifier'][0]['value'] ?? '');
            }
            $typeCode = '';
            $typeDisplay = '';
            if (!empty($r['type'][0]['coding'][0])) {
                $typeCode = (string)($r['type'][0]['coding'][0]['code'] ?? '');
                $typeDisplay = (string)($r['type'][0]['coding'][0]['display'] ?? '');
            }

            $linked = $localMappedByOrgId[$id] ?? null;
            $suggestedDep = null;
            if (!$linked && $identifierVal !== '' && isset($deptById[strtoupper($identifierVal)])) {
                $suggestedDep = $deptById[strtoupper($identifierVal)];
            }

            $items[] = [
                'id'               => $id,
                'name'             => (string)($r['name'] ?? ''),
                'active'           => (bool)($r['active'] ?? true),
                'identifier'       => $identifierVal,
                'type_code'        => $typeCode,
                'type_display'     => $typeDisplay,
                'part_of'          => (string)($r['partOf']['reference'] ?? ''),
                'last_updated'     => (string)($r['meta']['lastUpdated'] ?? ''),
                'linked_dep_id'    => $linked['dep_id'] ?? '',
                'linked_dep_nama'  => $linked['nama'] ?? '',
                'suggested_dep_id' => $suggestedDep['dep_id'] ?? '',
            ];
        }

        return [
            'part_of' => $partOf,
            'total'   => (int)($res['data']['total'] ?? count($items)),
            'items'   => $items,
        ];
    }

    /**
     * Ambil detail JSON lengkap satu Organization langsung dari SATUSEHAT (GET /Organization/{id}).
     */
    public function getSatuSehatDetail(string $orgId): array
    {
        $orgId = trim($orgId);
        if ($orgId === '') {
            $orgId = $this->client->getOrgId();
        }
        if ($orgId === '') {
            throw new RuntimeException('Organization ID wajib diisi.');
        }

        $res = $this->client->request('GET', '/Organization/' . rawurlencode($orgId));
        if (!$res['success']) {
            throw new RuntimeException('Gagal mengambil detail Organization: ' . $res['error_message']);
        }

        return [
            'http_code' => $res['http_code'],
            'resource'  => $res['data'],
        ];
    }

    /**
     * Cari satu departemen beserta mappingnya.
     */
    private function findDepartment(string $depId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT d.dep_id, d.nama, m.id_organisasi_satusehat
             FROM departemen d
             LEFT JOIN satu_sehat_mapping_departemen m ON m.dep_id = d.dep_id
             WHERE d.dep_id = ?"
        );
        $stmt->bind_param('s', $depId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return $row ?: null;
    }

    /**
     * Hitung jumlah lokasi yang mereferensikan setiap id_organisasi_satusehat di 8 tabel lokasi Khanza.
     */
    private function getLocationUsageByOrgId(): array
    {
        $existingTables = [];
        $res = $this->db->query("SHOW TABLES LIKE 'satu_sehat_mapping_lokasi_%'");
        if ($res) {
            while ($r = $res->fetch_row()) {
                $existingTables[$r[0]] = true;
            }
            $res->free();
        }

        $usage = [];
        foreach (self::LOCATION_TABLES as $table => $label) {
            if (!isset($existingTables[$table])) {
                continue;
            }
            $q = $this->db->query(
                "SELECT id_organisasi_satusehat, COUNT(*) AS cnt
                 FROM `{$table}`
                 WHERE id_organisasi_satusehat IS NOT NULL AND id_organisasi_satusehat <> ''
                 GROUP BY id_organisasi_satusehat"
            );
            if (!$q) {
                continue;
            }
            while ($r = $q->fetch_assoc()) {
                $oid = (string)$r['id_organisasi_satusehat'];
                $cnt = (int)$r['cnt'];
                if ($cnt <= 0) {
                    continue;
                }
                if (!isset($usage[$oid])) {
                    $usage[$oid] = ['total' => 0, 'breakdown' => []];
                }
                $usage[$oid]['total'] += $cnt;
                $usage[$oid]['breakdown'][$label] = $cnt;
            }
            $q->free();
        }

        return $usage;
    }

    /**
     * Ambil kode wilayah resmi Kemendagri langsung dari profil Root Organization di SATUSEHAT.
     */
    public function getRootAdministrativeCodes(): array
    {
        $rootOrgId = $this->client->getOrgId();
        if ($rootOrgId === '') {
            throw new RuntimeException('ORGANIZATIONID belum dikonfigurasi di koneksi.php.');
        }

        $res = $this->client->request('GET', '/Organization/' . rawurlencode($rootOrgId));
        if (!$res['success'] || !is_array($res['data'])) {
            throw new RuntimeException('Gagal mengambil profil Root Organization: ' . ($res['error_message'] ?: 'Response kosong'));
        }

        $org = $res['data'];
        $out = [
            'org_id'       => $rootOrgId,
            'name'         => (string)($org['name'] ?? ''),
            'province'     => '',
            'city'         => '',
            'district'     => '',
            'village'      => '',
            'postal_code'  => '',
            'city_name'    => '',
            'address_line' => '',
        ];

        $addr = $org['address'][0] ?? null;
        if (is_array($addr)) {
            $out['city_name'] = trim((string)($addr['city'] ?? ''));
            $out['postal_code'] = trim((string)($addr['postalCode'] ?? ''));
            if (!empty($addr['line'][0])) {
                $out['address_line'] = trim((string)$addr['line'][0]);
            }
            foreach (($addr['extension'] ?? []) as $ext) {
                if (isset($ext['url']) && strpos((string)$ext['url'], 'administrativeCode') !== false) {
                    foreach (($ext['extension'] ?? []) as $sub) {
                        $u = (string)($sub['url'] ?? '');
                        if (isset($out[$u])) {
                            $out[$u] = trim((string)($sub['valueCode'] ?? ''));
                        }
                    }
                }
            }
        }

        return $out;
    }

    /**
     * Deteksi & konversi otomatis kode wilayah BPS (contoh: district 7 digit '1811070' atau village '1811070002')
     * menjadi kode wilayah Kemendagri resmi yang valid di SATUSEHAT (RuleNumber 10633/10634).
     */
    public function resolveAdministrativeCodes(array $wilayah): array
    {
        $prov = preg_replace('/\D+/', '', (string)($wilayah['province'] ?? ''));
        $city = preg_replace('/\D+/', '', (string)($wilayah['city'] ?? ''));
        $dist = preg_replace('/\D+/', '', (string)($wilayah['district'] ?? ''));
        $vill = preg_replace('/\D+/', '', (string)($wilayah['village'] ?? ''));

        $needsDistFix = ($dist !== '' && strlen($dist) !== 6);
        $needsVillFix = ($vill !== '' && (strlen($vill) !== 10 || !in_array($vill[6] ?? '', ['1', '2'], true)));

        if ($needsDistFix || $needsVillFix) {
            $baseHost = preg_replace('#/fhir-r4/v1/?$#', '', $this->client->getFhirUrl());
            $masterBase = rtrim((string)$baseHost, '/') . '/masterdata/v1';

            // 1. Konversi kode kecamatan BPS -> Kemendagri via Master Data SATUSEHAT
            if ($city !== '' && $needsDistFix) {
                $dRes = $this->client->requestAbsolute('GET', $masterBase . '/districts?city_codes=' . rawurlencode($city));
                if ($dRes['success'] && !empty($dRes['data']['data']) && is_array($dRes['data']['data'])) {
                    foreach ($dRes['data']['data'] as $item) {
                        if ((string)($item['bps_code'] ?? '') === $dist && !empty($item['code'])) {
                            $dist = (string)$item['code'];
                            $needsDistFix = false;
                            break;
                        }
                    }
                }
            }

            // 2. Konversi kode desa/kelurahan BPS -> Kemendagri via Master Data SATUSEHAT
            if ($dist !== '' && strlen($dist) === 6 && $needsVillFix) {
                $vRes = $this->client->requestAbsolute('GET', $masterBase . '/sub-districts?district_codes=' . rawurlencode($dist));
                if ($vRes['success'] && !empty($vRes['data']['data']) && is_array($vRes['data']['data'])) {
                    foreach ($vRes['data']['data'] as $item) {
                        if ((string)($item['bps_code'] ?? '') === $vill && !empty($item['code'])) {
                            $vill = (string)$item['code'];
                            $needsVillFix = false;
                            break;
                        }
                    }
                }
            }

            // 3. Fallback ke kode resmi dari Root Organization jika masih belum valid
            if ($needsDistFix || $needsVillFix || $prov === '' || $city === '') {
                try {
                    $rootCodes = $this->getRootAdministrativeCodes();
                    if ($prov === '' && $rootCodes['province'] !== '') {
                        $prov = $rootCodes['province'];
                    }
                    if ($city === '' && $rootCodes['city'] !== '') {
                        $city = $rootCodes['city'];
                    }
                    if (($needsDistFix || $dist === '') && $rootCodes['district'] !== '') {
                        $dist = $rootCodes['district'];
                    }
                    if (($needsVillFix || $vill === '') && $rootCodes['village'] !== '') {
                        $vill = $rootCodes['village'];
                    }
                } catch (Throwable $ignore) {
                    // Biarkan error validasi dari SATUSEHAT muncul jika root tidak bisa diakses
                }
            }
        }

        return [
            'province' => $prov,
            'city'     => $city,
            'district' => $dist,
            'village'  => $vill,
        ];
    }

    /**
     * Susun payload FHIR R4 Organization sesuai standar SATUSEHAT Kemenkes.
     */
    private function buildFhirPayload(string $depId, string $defaultNama, array $opts, ?string $existingOrgId): array
    {
        $profile = $this->getHospitalProfile();
        $rootOrgId = $profile['org_id'];
        if ($rootOrgId === '') {
            throw new RuntimeException('ORGANIZATIONID belum dikonfigurasi di koneksi.php.');
        }

        $name = trim((string)($opts['name'] ?? $defaultNama));
        if ($name === '') {
            $name = $defaultNama;
        }

        $identifierValue = trim((string)($opts['identifier'] ?? $depId));
        if ($identifierValue === '') {
            $identifierValue = $depId;
        }

        $typeCode = trim((string)($opts['type_code'] ?? 'dept'));
        if (!isset(self::ORG_TYPES[$typeCode])) {
            $typeCode = 'dept';
        }
        $typeDisplay = self::ORG_TYPES[$typeCode];

        $partOfId = trim((string)($opts['part_of'] ?? $rootOrgId));
        if ($partOfId === '') {
            $partOfId = $rootOrgId;
        }
        // Cegah self-reference saat PUT
        if ($existingOrgId !== null && $partOfId === $existingOrgId) {
            $partOfId = $rootOrgId;
        }

        $active = isset($opts['active']) ? (bool)$opts['active'] : true;
        $phone = trim((string)($opts['phone'] ?? $profile['kontak']));
        $email = trim((string)($opts['email'] ?? $profile['email']));
        $alamat = trim((string)($opts['address_line'] ?? $profile['alamat_instansi']));
        $cityName = trim((string)($opts['city_name'] ?? $profile['kabupaten']));
        $postalCode = trim((string)($opts['postal_code'] ?? $profile['wilayah']['postal_code']));

        $rawWilayah = [
            'province' => trim((string)(($opts['province'] ?? '') !== '' ? $opts['province'] : $profile['wilayah']['province'])),
            'city'     => trim((string)(($opts['city'] ?? '') !== '' ? $opts['city'] : $profile['wilayah']['city'])),
            'district' => trim((string)(($opts['district'] ?? '') !== '' ? $opts['district'] : $profile['wilayah']['district'])),
            'village'  => trim((string)(($opts['village'] ?? '') !== '' ? $opts['village'] : $profile['wilayah']['village'])),
        ];
        $resolvedWilayah = $this->resolveAdministrativeCodes($rawWilayah);

        $telecom = [];
        if ($phone !== '') {
            $telecom[] = [
                'system' => 'phone',
                'value'  => $phone,
                'use'    => 'work',
            ];
        }
        if ($email !== '') {
            $telecom[] = [
                'system' => 'email',
                'value'  => $email,
                'use'    => 'work',
            ];
        }

        $adminExt = [];
        foreach (['province', 'city', 'district', 'village'] as $codeKey) {
            $val = trim((string)($resolvedWilayah[$codeKey] ?? ''));
            if ($val !== '') {
                $adminExt[] = [
                    'url'       => $codeKey,
                    'valueCode' => $val,
                ];
            }
        }

        $addressItem = [
            'use'     => 'work',
            'type'    => 'both',
            'line'    => [$alamat !== '' ? $alamat : '-'],
            'city'    => $cityName !== '' ? $cityName : '-',
            'country' => 'ID',
        ];
        if ($postalCode !== '') {
            $addressItem['postalCode'] = $postalCode;
        }
        if (!empty($adminExt)) {
            $addressItem['extension'] = [
                [
                    'url'       => 'https://fhir.kemkes.go.id/r4/StructureDefinition/administrativeCode',
                    'extension' => $adminExt,
                ],
            ];
        }

        $payload = [
            'resourceType' => 'Organization',
            'active'       => $active,
            'identifier'   => [
                [
                    'use'    => 'official',
                    'system' => 'http://sys-ids.kemkes.go.id/organization/' . $rootOrgId,
                    'value'  => $identifierValue,
                ],
            ],
            'type' => [
                [
                    'coding' => [
                        [
                            'system'  => 'http://terminology.hl7.org/CodeSystem/organization-type',
                            'code'    => $typeCode,
                            'display' => $typeDisplay,
                        ],
                    ],
                ],
            ],
            'name'    => $name,
            'telecom' => $telecom,
            'address' => [$addressItem],
            'partOf'  => [
                'reference' => 'Organization/' . $partOfId,
            ],
        ];

        if ($existingOrgId !== null) {
            $payload = array_merge(['resourceType' => 'Organization', 'id' => $existingOrgId], $payload);
        }

        return $payload;
    }
}
