<?php
require_once __DIR__ . '/../core/BaseSyncModule.php';
require_once __DIR__ . '/../core/OrthancClient.php';

/**
 * RadiologyModules - 5 modul radiologi:
 * 16. servicerequestradiologi (Tiap 4 menit)
 * 17. specimenradiologi
 * 18. observationradiologi
 * 19. diagnosticreportradiologi
 * 20. kirimdicomrouter (Orthanc PACS -> DICOMROUTER)
 */
class RadiologyModules extends BaseSyncModule
{
    /**
     * Modul 16: servicerequestradiologi
     */
    public function runServiceRequestRadiologi(string $tgl1, string $tgl2): void
    {
        $orgId = $this->client->getOrgId();
        $sql = "SELECT reg_periksa.no_rawat, reg_periksa.no_rkm_medis, pasien.nm_pasien, pasien.no_ktp,
                       pegawai.nama, pegawai.no_ktp AS ktpdokter, satu_sehat_encounter.id_encounter,
                       permintaan_radiologi.noorder, permintaan_radiologi.tgl_permintaan,
                       permintaan_radiologi.jam_permintaan, permintaan_radiologi.diagnosa_klinis,
                       jns_perawatan_radiologi.nm_perawatan, satu_sehat_mapping_radiologi.code,
                       satu_sehat_mapping_radiologi.system, satu_sehat_mapping_radiologi.display,
                       permintaan_pemeriksaan_radiologi.kd_jenis_prw
                FROM reg_periksa
                INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
                INNER JOIN pegawai ON pegawai.nik = reg_periksa.kd_dokter
                INNER JOIN satu_sehat_encounter ON satu_sehat_encounter.no_rawat = reg_periksa.no_rawat
                INNER JOIN permintaan_radiologi ON permintaan_radiologi.no_rawat = reg_periksa.no_rawat
                INNER JOIN permintaan_pemeriksaan_radiologi ON permintaan_pemeriksaan_radiologi.noorder = permintaan_radiologi.noorder
                INNER JOIN jns_perawatan_radiologi ON jns_perawatan_radiologi.kd_jenis_prw = permintaan_pemeriksaan_radiologi.kd_jenis_prw
                INNER JOIN satu_sehat_mapping_radiologi ON satu_sehat_mapping_radiologi.kd_jenis_prw = jns_perawatan_radiologi.kd_jenis_prw
                LEFT JOIN satu_sehat_servicerequest_radiologi sr ON sr.noorder = permintaan_pemeriksaan_radiologi.noorder
                                                                AND sr.kd_jenis_prw = permintaan_pemeriksaan_radiologi.kd_jenis_prw
                WHERE (sr.id_servicerequest IS NULL OR sr.id_servicerequest = '')
                  AND reg_periksa.tgl_registrasi BETWEEN ? AND ?";

        foreach ($this->queryRegRows($sql, 'ss', [$tgl1, $tgl2]) as $row) {
            if ($this->limitReached()) {
                break;
            }
            $this->currentNoRawat = (string)$row['no_rawat'];
            $this->stats['found']++;
            $ref = "{$row['noorder']}/{$row['kd_jenis_prw']}";
            $ihs = $this->resolveIhs((string)$row['no_ktp'], (string)$row['ktpdokter'], $ref, (string)$row['nm_pasien'], '/ServiceRequest');
            if ($ihs === null) {
                continue;
            }
            $acsn = str_replace('PR', '', (string)$row['noorder']) . $row['kd_jenis_prw'];
            $payload = [
                'resourceType' => 'ServiceRequest',
                'identifier'   => [[
                    'system' => 'http://sys-ids.kemkes.go.id/acsn/' . $orgId,
                    'value'  => $acsn,
                ]],
                'status'       => 'active',
                'intent'       => 'order',
                'category'     => [[
                    'coding' => [[
                        'system'  => 'http://snomed.info/sct',
                        'code'    => '363679005',
                        'display' => 'Imaging',
                    ]],
                ]],
                'code'         => [
                    'coding' => [[
                        'system'  => $row['system'],
                        'code'    => $row['code'],
                        'display' => $row['display'],
                    ]],
                    'text' => $row['nm_perawatan'],
                ],
                'subject'      => ['reference' => 'Patient/' . $ihs['patient']],
                'encounter'    => [
                    'reference' => 'Encounter/' . $row['id_encounter'],
                    'display'   => "Permintaan {$row['nm_perawatan']} atas nama pasien {$row['nm_pasien']} No.RM {$row['no_rkm_medis']} No.Rawat {$row['no_rawat']}, pada tanggal {$row['tgl_permintaan']} {$row['jam_permintaan']}",
                ],
                'authoredOn'   => $this->isoDateTime($row['tgl_permintaan'], $row['jam_permintaan']),
                'requester'    => [
                    'reference' => 'Practitioner/' . $ihs['practitioner'],
                    'display'   => $row['nama'],
                ],
                'performer'    => [[
                    'reference' => 'Organization/' . $orgId,
                    'display'   => 'Ruang Radiologi/Petugas Radiologi',
                ]],
                'reasonCode'   => [['text' => (string)$row['diagnosa_klinis']]],
            ];
            $this->sendFhir('POST', '/ServiceRequest', $payload, $ref, (string)$row['nm_pasien'], function (string $id) use ($row) {
                $this->insertIgnore('satu_sehat_servicerequest_radiologi', ['noorder', 'kd_jenis_prw', 'id_servicerequest'], [
                    $row['noorder'], $row['kd_jenis_prw'], $id,
                ]);
            });
        }
    }

    /**
     * Modul 17: specimenradiologi (Ralan & Ranap)
     */
    public function runSpecimenRadiologi(string $tgl1, string $tgl2): void
    {
        $orgId = $this->client->getOrgId();
        $sql = "SELECT reg_periksa.no_rawat, pasien.nm_pasien, pasien.no_ktp, permintaan_radiologi.noorder,
                       permintaan_radiologi.tgl_sampel, permintaan_radiologi.jam_sampel,
                       satu_sehat_mapping_radiologi.sampel_code, satu_sehat_mapping_radiologi.sampel_system,
                       satu_sehat_mapping_radiologi.sampel_display,
                       satu_sehat_servicerequest_radiologi.id_servicerequest,
                       permintaan_pemeriksaan_radiologi.kd_jenis_prw
                FROM reg_periksa
                INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
                INNER JOIN permintaan_radiologi ON permintaan_radiologi.no_rawat = reg_periksa.no_rawat
                INNER JOIN permintaan_pemeriksaan_radiologi ON permintaan_pemeriksaan_radiologi.noorder = permintaan_radiologi.noorder
                INNER JOIN jns_perawatan_radiologi ON jns_perawatan_radiologi.kd_jenis_prw = permintaan_pemeriksaan_radiologi.kd_jenis_prw
                INNER JOIN satu_sehat_mapping_radiologi ON satu_sehat_mapping_radiologi.kd_jenis_prw = jns_perawatan_radiologi.kd_jenis_prw
                INNER JOIN satu_sehat_servicerequest_radiologi ON satu_sehat_servicerequest_radiologi.noorder = permintaan_pemeriksaan_radiologi.noorder
                                                              AND satu_sehat_servicerequest_radiologi.kd_jenis_prw = permintaan_pemeriksaan_radiologi.kd_jenis_prw
                LEFT JOIN satu_sehat_specimen_radiologi sp ON sp.noorder = satu_sehat_servicerequest_radiologi.noorder
                                                          AND sp.kd_jenis_prw = satu_sehat_servicerequest_radiologi.kd_jenis_prw
                WHERE (sp.id_specimen IS NULL OR sp.id_specimen = '')
                  AND permintaan_radiologi.tgl_sampel <> '0000-00-00'
                  AND reg_periksa.tgl_registrasi BETWEEN ? AND ?";

        foreach ($this->queryRegRows($sql, 'ss', [$tgl1, $tgl2]) as $row) {
            if ($this->limitReached()) {
                break;
            }
            $this->currentNoRawat = (string)$row['no_rawat'];
            $this->stats['found']++;
            $ref = "{$row['noorder']}/{$row['kd_jenis_prw']}";
            $ihs = $this->resolveIhs((string)$row['no_ktp'], null, $ref, (string)$row['nm_pasien'], '/Specimen');
            if ($ihs === null) {
                continue;
            }
            $payload = [
                'resourceType' => 'Specimen',
                'identifier'   => [[
                    'system' => 'http://sys-ids.kemkes.go.id/specimen/' . $orgId,
                    'value'  => $row['noorder'] . '.' . $row['kd_jenis_prw'],
                ]],
                'status'       => 'available',
                'type'         => [
                    'coding' => [[
                        'system'  => $row['sampel_system'],
                        'code'    => $row['sampel_code'],
                        'display' => $row['sampel_display'],
                    ]],
                ],
                'subject'      => [
                    'reference' => 'Patient/' . $ihs['patient'],
                    'display'   => $row['nm_pasien'],
                ],
                'request'      => [['reference' => 'ServiceRequest/' . $row['id_servicerequest']]],
                'receivedTime' => $this->isoDateTime($row['tgl_sampel'], $row['jam_sampel']),
            ];
            $this->sendFhir('POST', '/Specimen', $payload, $ref, (string)$row['nm_pasien'], function (string $id) use ($row) {
                $this->insertIgnore('satu_sehat_specimen_radiologi', ['noorder', 'kd_jenis_prw', 'id_specimen'], [
                    $row['noorder'], $row['kd_jenis_prw'], $id,
                ]);
            });
        }
    }

    /**
     * Modul 18: observationradiologi (Ralan & Ranap)
     */
    public function runObservationRadiologi(string $tgl1, string $tgl2): void
    {
        $orgId = $this->client->getOrgId();
        $sql = "SELECT reg_periksa.no_rawat, reg_periksa.no_rkm_medis, pasien.nm_pasien, pasien.no_ktp,
                       permintaan_radiologi.noorder, permintaan_radiologi.tgl_hasil, permintaan_radiologi.jam_hasil,
                       jns_perawatan_radiologi.nm_perawatan, satu_sehat_mapping_radiologi.code,
                       satu_sehat_mapping_radiologi.system, satu_sehat_mapping_radiologi.display,
                       hasil_radiologi.hasil, permintaan_pemeriksaan_radiologi.kd_jenis_prw,
                       satu_sehat_specimen_radiologi.id_specimen, pegawai.no_ktp AS ktppraktisi,
                       satu_sehat_encounter.id_encounter
                FROM reg_periksa
                INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
                INNER JOIN permintaan_radiologi ON permintaan_radiologi.no_rawat = reg_periksa.no_rawat
                INNER JOIN permintaan_pemeriksaan_radiologi ON permintaan_pemeriksaan_radiologi.noorder = permintaan_radiologi.noorder
                INNER JOIN jns_perawatan_radiologi ON jns_perawatan_radiologi.kd_jenis_prw = permintaan_pemeriksaan_radiologi.kd_jenis_prw
                INNER JOIN satu_sehat_mapping_radiologi ON satu_sehat_mapping_radiologi.kd_jenis_prw = jns_perawatan_radiologi.kd_jenis_prw
                INNER JOIN satu_sehat_specimen_radiologi ON satu_sehat_specimen_radiologi.noorder = permintaan_pemeriksaan_radiologi.noorder
                                                        AND satu_sehat_specimen_radiologi.kd_jenis_prw = permintaan_pemeriksaan_radiologi.kd_jenis_prw
                INNER JOIN periksa_radiologi ON periksa_radiologi.no_rawat = permintaan_radiologi.no_rawat
                                            AND periksa_radiologi.tgl_periksa = permintaan_radiologi.tgl_hasil
                                            AND periksa_radiologi.jam = permintaan_radiologi.jam_hasil
                                            AND periksa_radiologi.dokter_perujuk = permintaan_radiologi.dokter_perujuk
                INNER JOIN hasil_radiologi ON periksa_radiologi.no_rawat = hasil_radiologi.no_rawat
                                          AND periksa_radiologi.tgl_periksa = hasil_radiologi.tgl_periksa
                                          AND periksa_radiologi.jam = hasil_radiologi.jam
                INNER JOIN satu_sehat_encounter ON satu_sehat_encounter.no_rawat = reg_periksa.no_rawat
                INNER JOIN pegawai ON periksa_radiologi.kd_dokter = pegawai.nik
                LEFT JOIN satu_sehat_observation_radiologi ob ON ob.noorder = satu_sehat_specimen_radiologi.noorder
                                                             AND ob.kd_jenis_prw = satu_sehat_specimen_radiologi.kd_jenis_prw
                WHERE (ob.id_observation IS NULL OR ob.id_observation = '')
                  AND reg_periksa.tgl_registrasi BETWEEN ? AND ?";

        foreach ($this->queryRegRows($sql, 'ss', [$tgl1, $tgl2]) as $row) {
            if ($this->limitReached()) {
                break;
            }
            $this->currentNoRawat = (string)$row['no_rawat'];
            $this->stats['found']++;
            $ref = "{$row['noorder']}/{$row['kd_jenis_prw']}";
            $ihs = $this->resolveIhs((string)$row['no_ktp'], (string)$row['ktppraktisi'], $ref, (string)$row['nm_pasien'], '/Observation');
            if ($ihs === null) {
                continue;
            }
            $dt = $this->isoDateTime($row['tgl_hasil'], $row['jam_hasil']);
            $payload = [
                'resourceType'      => 'Observation',
                'identifier'        => [[
                    'system' => 'http://sys-ids.kemkes.go.id/observation/' . $orgId,
                    'value'  => $row['noorder'] . '.' . $row['kd_jenis_prw'],
                ]],
                'status'            => 'final',
                'category'          => [[
                    'coding' => [[
                        'system'  => 'http://terminology.hl7.org/CodeSystem/observation-category',
                        'code'    => 'imaging',
                        'display' => 'Imaging',
                    ]],
                ]],
                'code'              => [
                    'coding' => [[
                        'system'  => $row['system'],
                        'code'    => $row['code'],
                        'display' => $row['display'],
                    ]],
                ],
                'subject'           => ['reference' => 'Patient/' . $ihs['patient']],
                'performer'         => [['reference' => 'Practitioner/' . $ihs['practitioner']]],
                'encounter'         => [
                    'reference' => 'Encounter/' . $row['id_encounter'],
                    'display'   => "Hasil Pemeriksaan Radiologi {$row['nm_perawatan']} No.Rawat {$row['no_rawat']}, Atas Nama Pasien {$row['nm_pasien']}, No.RM {$row['no_rkm_medis']}, Pada Tanggal {$row['tgl_hasil']} {$row['jam_hasil']}",
                ],
                'specimen'          => ['reference' => 'Specimen/' . $row['id_specimen']],
                'effectiveDateTime' => $dt,
                'issued'            => $dt,
                'valueString'       => $this->cleanText($row['hasil']),
            ];
            $this->sendFhir('POST', '/Observation', $payload, $ref, (string)$row['nm_pasien'], function (string $id) use ($row) {
                $this->insertIgnore('satu_sehat_observation_radiologi', ['noorder', 'kd_jenis_prw', 'id_observation'], [
                    $row['noorder'], $row['kd_jenis_prw'], $id,
                ]);
            });
        }
    }

    /**
     * Modul 19: diagnosticreportradiologi (Ralan & Ranap)
     */
    public function runDiagnosticReportRadiologi(string $tgl1, string $tgl2): void
    {
        $orgId = $this->client->getOrgId();
        $sql = "SELECT reg_periksa.no_rawat, reg_periksa.no_rkm_medis, pasien.nm_pasien, pasien.no_ktp,
                       pegawai.nama, pegawai.no_ktp AS ktpdokter, satu_sehat_encounter.id_encounter,
                       permintaan_radiologi.noorder, permintaan_radiologi.tgl_hasil, permintaan_radiologi.jam_hasil,
                       satu_sehat_mapping_radiologi.code, satu_sehat_mapping_radiologi.system,
                       satu_sehat_mapping_radiologi.display,
                       satu_sehat_servicerequest_radiologi.id_servicerequest,
                       permintaan_pemeriksaan_radiologi.kd_jenis_prw,
                       satu_sehat_specimen_radiologi.id_specimen,
                       satu_sehat_observation_radiologi.id_observation,
                       hasil_radiologi.hasil
                FROM reg_periksa
                INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
                INNER JOIN satu_sehat_encounter ON satu_sehat_encounter.no_rawat = reg_periksa.no_rawat
                INNER JOIN permintaan_radiologi ON permintaan_radiologi.no_rawat = reg_periksa.no_rawat
                INNER JOIN permintaan_pemeriksaan_radiologi ON permintaan_pemeriksaan_radiologi.noorder = permintaan_radiologi.noorder
                INNER JOIN jns_perawatan_radiologi ON jns_perawatan_radiologi.kd_jenis_prw = permintaan_pemeriksaan_radiologi.kd_jenis_prw
                INNER JOIN satu_sehat_mapping_radiologi ON satu_sehat_mapping_radiologi.kd_jenis_prw = jns_perawatan_radiologi.kd_jenis_prw
                INNER JOIN satu_sehat_servicerequest_radiologi ON satu_sehat_servicerequest_radiologi.noorder = permintaan_pemeriksaan_radiologi.noorder
                                                              AND satu_sehat_servicerequest_radiologi.kd_jenis_prw = permintaan_pemeriksaan_radiologi.kd_jenis_prw
                INNER JOIN satu_sehat_specimen_radiologi ON satu_sehat_specimen_radiologi.noorder = satu_sehat_servicerequest_radiologi.noorder
                                                        AND satu_sehat_specimen_radiologi.kd_jenis_prw = satu_sehat_servicerequest_radiologi.kd_jenis_prw
                INNER JOIN periksa_radiologi ON periksa_radiologi.no_rawat = permintaan_radiologi.no_rawat
                                            AND periksa_radiologi.tgl_periksa = permintaan_radiologi.tgl_hasil
                                            AND periksa_radiologi.jam = permintaan_radiologi.jam_hasil
                                            AND periksa_radiologi.dokter_perujuk = permintaan_radiologi.dokter_perujuk
                INNER JOIN hasil_radiologi ON periksa_radiologi.no_rawat = hasil_radiologi.no_rawat
                                          AND periksa_radiologi.tgl_periksa = hasil_radiologi.tgl_periksa
                                          AND periksa_radiologi.jam = hasil_radiologi.jam
                INNER JOIN satu_sehat_observation_radiologi ON satu_sehat_observation_radiologi.noorder = satu_sehat_specimen_radiologi.noorder
                                                           AND satu_sehat_observation_radiologi.kd_jenis_prw = satu_sehat_specimen_radiologi.kd_jenis_prw
                INNER JOIN pegawai ON periksa_radiologi.kd_dokter = pegawai.nik
                LEFT JOIN satu_sehat_diagnosticreport_radiologi dr ON dr.noorder = satu_sehat_servicerequest_radiologi.noorder
                                                                  AND dr.kd_jenis_prw = satu_sehat_servicerequest_radiologi.kd_jenis_prw
                WHERE (dr.id_diagnosticreport IS NULL OR dr.id_diagnosticreport = '')
                  AND reg_periksa.tgl_registrasi BETWEEN ? AND ?";

        foreach ($this->queryRegRows($sql, 'ss', [$tgl1, $tgl2]) as $row) {
            if ($this->limitReached()) {
                break;
            }
            $this->currentNoRawat = (string)$row['no_rawat'];
            $this->stats['found']++;
            $ref = "{$row['noorder']}/{$row['kd_jenis_prw']}";
            $ihs = $this->resolveIhs((string)$row['no_ktp'], (string)$row['ktpdokter'], $ref, (string)$row['nm_pasien'], '/DiagnosticReport');
            if ($ihs === null) {
                continue;
            }
            $dt = $this->isoDateTime($row['tgl_hasil'], $row['jam_hasil']);
            $payload = [
                'resourceType'      => 'DiagnosticReport',
                'identifier'        => [[
                    'system' => 'http://sys-ids.kemkes.go.id/diagnostic/' . $orgId . '/rad',
                    'use'    => 'official',
                    'value'  => $row['noorder'] . '.' . $row['kd_jenis_prw'],
                ]],
                'status'            => 'final',
                'category'          => [[
                    'coding' => [[
                        'system'  => 'http://terminology.hl7.org/CodeSystem/v2-0074',
                        'code'    => 'RAD',
                        'display' => 'Radiology',
                    ]],
                ]],
                'code'              => [
                    'coding' => [[
                        'code'    => $row['code'],
                        'display' => $row['display'],
                        'system'  => $row['system'],
                    ]],
                ],
                'subject'           => ['reference' => 'Patient/' . $ihs['patient']],
                'encounter'         => ['reference' => 'Encounter/' . $row['id_encounter']],
                'effectiveDateTime' => $dt,
                'issued'            => $dt,
                'performer'         => [['reference' => 'Practitioner/' . $ihs['practitioner']]],
                'specimen'          => [['reference' => 'Specimen/' . $row['id_specimen']]],
                'result'            => [['reference' => 'Observation/' . $row['id_observation']]],
                'basedOn'           => [['reference' => 'ServiceRequest/' . $row['id_servicerequest']]],
                'conclusion'        => $this->cleanText($row['hasil']),
            ];
            $this->sendFhir('POST', '/DiagnosticReport', $payload, $ref, (string)$row['nm_pasien'], function (string $id) use ($row) {
                $this->insertIgnore('satu_sehat_diagnosticreport_radiologi', ['noorder', 'kd_jenis_prw', 'id_diagnosticreport'], [
                    $row['noorder'], $row['kd_jenis_prw'], $id,
                ]);
            });
        }
    }

    /**
     * Modul 20: kirimdicomrouter (Orthanc PACS -> DICOMROUTER)
     */
    public function runKirimDicomRouter(string $tgl1, string $tgl2): void
    {
        $orthanc = new OrthancClient($this->config);
        if (!$orthanc->isConfigured()) {
            $this->lastError = 'Konfigurasi Orthanc belum diisi di service/config.php (orthanc.url kosong)';
            return;
        }

        $sql = "SELECT DISTINCT reg_periksa.no_rawat, reg_periksa.no_rkm_medis, pasien.nm_pasien
                FROM periksa_radiologi
                INNER JOIN reg_periksa ON reg_periksa.no_rawat = periksa_radiologi.no_rawat
                INNER JOIN pasien ON pasien.no_rkm_medis = reg_periksa.no_rkm_medis
                WHERE periksa_radiologi.tgl_periksa BETWEEN ? AND ?";

        $tgl1Ymd = str_replace('-', '', $tgl1);
        $tgl2Ymd = str_replace('-', '', $tgl2);

        foreach ($this->queryRegRows($sql, 'ss', [$tgl1, $tgl2]) as $row) {
            if ($this->limitReached()) {
                break;
            }
            $this->currentNoRawat = (string)$row['no_rawat'];
            $this->stats['found']++;
            $noRm = (string)$row['no_rkm_medis'];
            $nm = (string)$row['nm_pasien'];

            if ($this->dryRun) {
                $this->stats['sent']++;
                $this->store->logItem([
                    'run_id'        => $this->runId,
                    'module_key'    => $this->currentModuleKey,
                    'ref_id'        => $noRm,
                    'patient_name'  => $nm,
                    'http_method'   => 'POST',
                    'endpoint'      => '/tools/find -> /modalities/DICOMROUTER/store',
                    'http_code'     => 0,
                    'status'        => 'dry_run',
                    'error_message' => 'Simulasi (Dry-Run): siap cari & kirim study Orthanc',
                ]);
                continue;
            }

            $findRes = $orthanc->findStudies($noRm, $tgl1Ymd, $tgl2Ymd);
            if (!$findRes['success'] || !is_array($findRes['data'])) {
                $this->stats['failed']++;
                $this->lastError = $findRes['error_message'];
                $this->store->logItem([
                    'run_id'        => $this->runId,
                    'module_key'    => $this->currentModuleKey,
                    'ref_id'        => $noRm,
                    'patient_name'  => $nm,
                    'http_method'   => 'POST',
                    'endpoint'      => '/tools/find',
                    'http_code'     => $findRes['http_code'],
                    'status'        => 'failed',
                    'error_message' => $findRes['error_message'],
                ]);
                continue;
            }

            if (empty($findRes['data'])) {
                $this->recordSkip($noRm, $nm, 'Tidak ada Study DICOM di Orthanc untuk rentang tanggal ini', '/tools/find');
                continue;
            }

            foreach ($findRes['data'] as $study) {
                $studyId = (string)($study['ID'] ?? '');
                if ($studyId === '') {
                    continue;
                }
                $storeRes = $orthanc->sendStudyToModality($studyId);
                if ($storeRes['success']) {
                    $this->stats['sent']++;
                    $this->store->logItem([
                        'run_id'       => $this->runId,
                        'module_key'   => $this->currentModuleKey,
                        'ref_id'       => "{$noRm}/{$studyId}",
                        'patient_name' => $nm,
                        'http_method'  => 'POST',
                        'endpoint'     => '/modalities/DICOMROUTER/store',
                        'http_code'    => $storeRes['http_code'],
                        'status'       => 'sent',
                        'resource_id'  => $studyId,
                    ]);
                } else {
                    $this->stats['failed']++;
                    $this->lastError = $storeRes['error_message'];
                    $this->store->logItem([
                        'run_id'        => $this->runId,
                        'module_key'    => $this->currentModuleKey,
                        'ref_id'        => "{$noRm}/{$studyId}",
                        'patient_name'  => $nm,
                        'http_method'   => 'POST',
                        'endpoint'      => '/modalities/DICOMROUTER/store',
                        'http_code'     => $storeRes['http_code'],
                        'status'        => 'failed',
                        'error_message' => $storeRes['error_message'],
                    ]);
                }
            }
        }
    }
}
