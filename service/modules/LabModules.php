<?php
require_once __DIR__ . '/../core/BaseSyncModule.php';

/**
 * LabModules - 8 modul Laboratorium (PK & MB):
 * 21. servicerequestlabpk
 * 22. servicerequestlabmb     (BUG FIX: simpan ke satu_sehat_servicerequest_lab_mb)
 * 23. specimenlabpk
 * 24. specimenlabmb
 * 25. observationlabpk        (BUG FIX: pakai kolom Pemeriksaan, bukan nm_perawatan)
 * 26. observationlabmb        (BUG FIX: pakai kolom Pemeriksaan, bukan nm_perawatan)
 * 27. diagnosticreportlabpk
 * 28. diagnosticreportlabmb   (BUG FIX: simpan ke satu_sehat_diagnosticreport_lab_mb)
 */
class LabModules extends BaseSyncModule
{
    private function tables(bool $isMb): array
    {
        if ($isMb) {
            return [
                'permintaan' => 'permintaan_labmb',
                'detail'     => 'permintaan_detail_permintaan_labmb',
                'sr'         => 'satu_sehat_servicerequest_lab_mb',
                'sp'         => 'satu_sehat_specimen_lab_mb',
                'ob'         => 'satu_sehat_observation_lab_mb',
                'dr'         => 'satu_sehat_diagnosticreport_lab_mb',
            ];
        }
        return [
            'permintaan' => 'permintaan_lab',
            'detail'     => 'permintaan_detail_permintaan_lab',
            'sr'         => 'satu_sehat_servicerequest_lab',
            'sp'         => 'satu_sehat_specimen_lab',
            'ob'         => 'satu_sehat_observation_lab',
            'dr'         => 'satu_sehat_diagnosticreport_lab',
        ];
    }

    /**
     * Modul 21 (PK) & 22 (MB): ServiceRequest Lab
     */
    public function runServiceRequestLab(string $tgl1, string $tgl2, bool $isMb = false): void
    {
        $t = $this->tables($isMb);
        $orgId = $this->client->getOrgId();

        $sql = "SELECT reg_periksa.no_rawat, reg_periksa.no_rkm_medis, pasien.nm_pasien, pasien.no_ktp,
                       pegawai.nama, pegawai.no_ktp AS ktpdokter, satu_sehat_encounter.id_encounter,
                       {$t['permintaan']}.noorder, {$t['permintaan']}.tgl_permintaan,
                       {$t['permintaan']}.jam_permintaan, {$t['permintaan']}.diagnosa_klinis,
                       template_laboratorium.Pemeriksaan, satu_sehat_mapping_lab.code,
                       satu_sehat_mapping_lab.system, satu_sehat_mapping_lab.display,
                       {$t['detail']}.id_template, {$t['detail']}.kd_jenis_prw
                FROM reg_periksa
                INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
                INNER JOIN pegawai ON pegawai.nik = reg_periksa.kd_dokter
                INNER JOIN satu_sehat_encounter ON satu_sehat_encounter.no_rawat = reg_periksa.no_rawat
                INNER JOIN {$t['permintaan']} ON {$t['permintaan']}.no_rawat = reg_periksa.no_rawat
                INNER JOIN {$t['detail']} ON {$t['detail']}.noorder = {$t['permintaan']}.noorder
                INNER JOIN template_laboratorium ON template_laboratorium.id_template = {$t['detail']}.id_template
                INNER JOIN satu_sehat_mapping_lab ON satu_sehat_mapping_lab.id_template = template_laboratorium.id_template
                LEFT JOIN {$t['sr']} sr ON sr.noorder = {$t['detail']}.noorder
                                       AND sr.id_template = {$t['detail']}.id_template
                                       AND sr.kd_jenis_prw = {$t['detail']}.kd_jenis_prw
                WHERE (sr.id_servicerequest IS NULL OR sr.id_servicerequest = '')
                  AND reg_periksa.tgl_registrasi BETWEEN ? AND ?";

        foreach ($this->queryRegRows($sql, 'ss', [$tgl1, $tgl2]) as $row) {
            if ($this->limitReached()) {
                break;
            }
            $this->currentNoRawat = (string)$row['no_rawat'];
            $this->stats['found']++;
            $ref = "{$row['noorder']}.{$row['id_template']}";
            $ihs = $this->resolveIhs((string)$row['no_ktp'], (string)$row['ktpdokter'], $ref, (string)$row['nm_pasien'], '/ServiceRequest');
            if ($ihs === null) {
                continue;
            }
            $payload = [
                'resourceType' => 'ServiceRequest',
                'identifier'   => [[
                    'system' => 'http://sys-ids.kemkes.go.id/servicerequest/' . $orgId,
                    'value'  => $row['noorder'] . '.' . $row['id_template'],
                ]],
                'status'       => 'active',
                'intent'       => 'order',
                'category'     => [[
                    'coding' => [[
                        'system'  => 'http://snomed.info/sct',
                        'code'    => '108252007',
                        'display' => 'Laboratory procedure',
                    ]],
                ]],
                'code'         => [
                    'coding' => [[
                        'system'  => $row['system'],
                        'code'    => $row['code'],
                        'display' => $row['display'],
                    ]],
                    'text' => $row['Pemeriksaan'],
                ],
                'subject'      => ['reference' => 'Patient/' . $ihs['patient']],
                'encounter'    => [
                    'reference' => 'Encounter/' . $row['id_encounter'],
                    'display'   => "Permintaan {$row['Pemeriksaan']} atas nama pasien {$row['nm_pasien']} No.RM {$row['no_rkm_medis']} No.Rawat {$row['no_rawat']}, pada tanggal {$row['tgl_permintaan']} {$row['jam_permintaan']}",
                ],
                'authoredOn'   => $this->isoDateTime($row['tgl_permintaan'], $row['jam_permintaan']),
                'requester'    => [
                    'reference' => 'Practitioner/' . $ihs['practitioner'],
                    'display'   => $row['nama'],
                ],
                'performer'    => [[
                    'reference' => 'Organization/' . $orgId,
                    'display'   => 'Ruang Laborat/Petugas Laborat',
                ]],
                'reasonCode'   => [['text' => (string)$row['diagnosa_klinis']]],
            ];
            $targetTable = $t['sr'];
            $this->sendFhir('POST', '/ServiceRequest', $payload, $ref, (string)$row['nm_pasien'], function (string $id) use ($targetTable, $row) {
                $this->insertIgnore($targetTable, ['noorder', 'kd_jenis_prw', 'id_template', 'id_servicerequest'], [
                    $row['noorder'], $row['kd_jenis_prw'], $row['id_template'], $id,
                ]);
            });
        }
    }

    /**
     * Modul 23 (PK) & 24 (MB): Specimen Lab
     */
    public function runSpecimenLab(string $tgl1, string $tgl2, bool $isMb = false): void
    {
        $t = $this->tables($isMb);
        $orgId = $this->client->getOrgId();

        $sql = "SELECT reg_periksa.no_rawat, pasien.nm_pasien, pasien.no_ktp,
                       {$t['permintaan']}.noorder, {$t['permintaan']}.tgl_sampel, {$t['permintaan']}.jam_sampel,
                       satu_sehat_mapping_lab.sampel_code, satu_sehat_mapping_lab.sampel_system,
                       satu_sehat_mapping_lab.sampel_display,
                       sr.id_servicerequest, {$t['detail']}.id_template, {$t['detail']}.kd_jenis_prw
                FROM reg_periksa
                INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
                INNER JOIN {$t['permintaan']} ON {$t['permintaan']}.no_rawat = reg_periksa.no_rawat
                INNER JOIN {$t['detail']} ON {$t['detail']}.noorder = {$t['permintaan']}.noorder
                INNER JOIN template_laboratorium ON template_laboratorium.id_template = {$t['detail']}.id_template
                INNER JOIN satu_sehat_mapping_lab ON satu_sehat_mapping_lab.id_template = template_laboratorium.id_template
                INNER JOIN {$t['sr']} sr ON sr.noorder = {$t['detail']}.noorder
                                        AND sr.id_template = {$t['detail']}.id_template
                                        AND sr.kd_jenis_prw = {$t['detail']}.kd_jenis_prw
                LEFT JOIN {$t['sp']} sp ON sp.noorder = sr.noorder
                                       AND sp.id_template = sr.id_template
                                       AND sp.kd_jenis_prw = sr.kd_jenis_prw
                WHERE (sp.id_specimen IS NULL OR sp.id_specimen = '')
                  AND {$t['permintaan']}.tgl_sampel <> '0000-00-00'
                  AND reg_periksa.tgl_registrasi BETWEEN ? AND ?";

        foreach ($this->queryRegRows($sql, 'ss', [$tgl1, $tgl2]) as $row) {
            if ($this->limitReached()) {
                break;
            }
            $this->currentNoRawat = (string)$row['no_rawat'];
            $this->stats['found']++;
            $ref = "{$row['noorder']}.{$row['id_template']}";
            $ihs = $this->resolveIhs((string)$row['no_ktp'], null, $ref, (string)$row['nm_pasien'], '/Specimen');
            if ($ihs === null) {
                continue;
            }
            $payload = [
                'resourceType' => 'Specimen',
                'identifier'   => [[
                    'system' => 'http://sys-ids.kemkes.go.id/specimen/' . $orgId,
                    'value'  => $row['noorder'] . '.' . $row['id_template'],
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
            $targetTable = $t['sp'];
            $this->sendFhir('POST', '/Specimen', $payload, $ref, (string)$row['nm_pasien'], function (string $id) use ($targetTable, $row) {
                $this->insertIgnore($targetTable, ['noorder', 'kd_jenis_prw', 'id_template', 'id_specimen'], [
                    $row['noorder'], $row['kd_jenis_prw'], $row['id_template'], $id,
                ]);
            });
        }
    }

    /**
     * Modul 25 (PK) & 26 (MB): Observation Lab
     * BUG FIX: Menggunakan kolom template_laboratorium.Pemeriksaan (bukan nm_perawatan yang bikin SQLException di JAR)
     */
    public function runObservationLab(string $tgl1, string $tgl2, bool $isMb = false): void
    {
        $t = $this->tables($isMb);
        $orgId = $this->client->getOrgId();

        $sql = "SELECT reg_periksa.no_rawat, reg_periksa.no_rkm_medis, pasien.nm_pasien, pasien.no_ktp,
                       {$t['permintaan']}.noorder, {$t['permintaan']}.tgl_hasil, {$t['permintaan']}.jam_hasil,
                       template_laboratorium.Pemeriksaan, template_laboratorium.satuan,
                       satu_sehat_mapping_lab.code, satu_sehat_mapping_lab.system, satu_sehat_mapping_lab.display,
                       detail_periksa_lab.nilai, detail_periksa_lab.nilai_rujukan, detail_periksa_lab.keterangan,
                       {$t['detail']}.id_template, sp.id_specimen, pegawai.no_ktp AS ktppraktisi,
                       satu_sehat_encounter.id_encounter, detail_periksa_lab.kd_jenis_prw
                FROM reg_periksa
                INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
                INNER JOIN {$t['permintaan']} ON {$t['permintaan']}.no_rawat = reg_periksa.no_rawat
                INNER JOIN {$t['detail']} ON {$t['detail']}.noorder = {$t['permintaan']}.noorder
                INNER JOIN template_laboratorium ON template_laboratorium.id_template = {$t['detail']}.id_template
                INNER JOIN satu_sehat_mapping_lab ON satu_sehat_mapping_lab.id_template = template_laboratorium.id_template
                INNER JOIN {$t['sp']} sp ON sp.noorder = {$t['detail']}.noorder
                                        AND sp.id_template = {$t['detail']}.id_template
                                        AND sp.kd_jenis_prw = {$t['detail']}.kd_jenis_prw
                INNER JOIN periksa_lab ON periksa_lab.no_rawat = {$t['permintaan']}.no_rawat
                                      AND periksa_lab.tgl_periksa = {$t['permintaan']}.tgl_hasil
                                      AND periksa_lab.jam = {$t['permintaan']}.jam_hasil
                                      AND periksa_lab.dokter_perujuk = {$t['permintaan']}.dokter_perujuk
                INNER JOIN detail_periksa_lab ON periksa_lab.no_rawat = detail_periksa_lab.no_rawat
                                             AND periksa_lab.tgl_periksa = detail_periksa_lab.tgl_periksa
                                             AND periksa_lab.jam = detail_periksa_lab.jam
                                             AND detail_periksa_lab.id_template = {$t['detail']}.id_template
                INNER JOIN satu_sehat_encounter ON satu_sehat_encounter.no_rawat = reg_periksa.no_rawat
                INNER JOIN pegawai ON periksa_lab.kd_dokter = pegawai.nik
                LEFT JOIN {$t['ob']} ob ON ob.noorder = sp.noorder
                                       AND ob.id_template = sp.id_template
                                       AND ob.kd_jenis_prw = sp.kd_jenis_prw
                WHERE (ob.id_observation IS NULL OR ob.id_observation = '')
                  AND reg_periksa.tgl_registrasi BETWEEN ? AND ?";

        foreach ($this->queryRegRows($sql, 'ss', [$tgl1, $tgl2]) as $row) {
            if ($this->limitReached()) {
                break;
            }
            $this->currentNoRawat = (string)$row['no_rawat'];
            $this->stats['found']++;
            $ref = "{$row['noorder']}.{$row['id_template']}";
            $ihs = $this->resolveIhs((string)$row['no_ktp'], (string)$row['ktppraktisi'], $ref, (string)$row['nm_pasien'], '/Observation');
            if ($ihs === null) {
                continue;
            }
            $dt = $this->isoDateTime($row['tgl_hasil'], $row['jam_hasil']);
            $ket = trim((string)($row['keterangan'] ?? ''));
            $valStr = "Hasil Lab : {$row['nilai']} {$row['satuan']}, Nilai Rujukan : {$row['nilai_rujukan']}"
                    . ($ket !== '' ? ", Keterangan : {$ket}" : '');

            $payload = [
                'resourceType'      => 'Observation',
                'identifier'        => [[
                    'system' => 'http://sys-ids.kemkes.go.id/observation/' . $orgId,
                    'value'  => $row['noorder'] . '.' . $row['id_template'],
                ]],
                'status'            => 'final',
                'category'          => [[
                    'coding' => [[
                        'system'  => 'http://terminology.hl7.org/CodeSystem/observation-category',
                        'code'    => 'laboratory',
                        'display' => 'Laboratory',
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
                    'display'   => "Hasil Pemeriksaan Lab {$row['Pemeriksaan']} No.Rawat {$row['no_rawat']}, Atas Nama Pasien {$row['nm_pasien']}, No.RM {$row['no_rkm_medis']}, Pada Tanggal {$row['tgl_hasil']} {$row['jam_hasil']}",
                ],
                'specimen'          => ['reference' => 'Specimen/' . $row['id_specimen']],
                'effectiveDateTime' => $dt,
                'issued'            => $dt,
                'valueString'       => $this->cleanText($valStr),
            ];
            $targetTable = $t['ob'];
            $this->sendFhir('POST', '/Observation', $payload, $ref, (string)$row['nm_pasien'], function (string $id) use ($targetTable, $row) {
                $this->insertIgnore($targetTable, ['noorder', 'kd_jenis_prw', 'id_template', 'id_observation'], [
                    $row['noorder'], $row['kd_jenis_prw'], $row['id_template'], $id,
                ]);
            });
        }
    }

    /**
     * Modul 27 (PK) & 28 (MB): DiagnosticReport Lab
     * BUG FIX: MB menyimpan ke satu_sehat_diagnosticreport_lab_mb
     */
    public function runDiagnosticReportLab(string $tgl1, string $tgl2, bool $isMb = false): void
    {
        $t = $this->tables($isMb);
        $orgId = $this->client->getOrgId();

        $sql = "SELECT reg_periksa.no_rawat, reg_periksa.no_rkm_medis, pasien.nm_pasien, pasien.no_ktp,
                       pegawai.nama, pegawai.no_ktp AS ktpdokter, satu_sehat_encounter.id_encounter,
                       {$t['permintaan']}.noorder, {$t['permintaan']}.tgl_hasil, {$t['permintaan']}.jam_hasil,
                       satu_sehat_mapping_lab.code, satu_sehat_mapping_lab.system, satu_sehat_mapping_lab.display,
                       sr.id_servicerequest, {$t['detail']}.id_template, sp.id_specimen, ob.id_observation,
                       saran_kesan_lab.kesan, template_laboratorium.kd_jenis_prw
                FROM reg_periksa
                INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
                INNER JOIN satu_sehat_encounter ON satu_sehat_encounter.no_rawat = reg_periksa.no_rawat
                INNER JOIN {$t['permintaan']} ON {$t['permintaan']}.no_rawat = reg_periksa.no_rawat
                INNER JOIN {$t['detail']} ON {$t['detail']}.noorder = {$t['permintaan']}.noorder
                INNER JOIN template_laboratorium ON template_laboratorium.id_template = {$t['detail']}.id_template
                INNER JOIN satu_sehat_mapping_lab ON satu_sehat_mapping_lab.id_template = template_laboratorium.id_template
                INNER JOIN {$t['sr']} sr ON sr.noorder = {$t['detail']}.noorder
                                        AND sr.id_template = {$t['detail']}.id_template
                                        AND sr.kd_jenis_prw = {$t['detail']}.kd_jenis_prw
                INNER JOIN {$t['sp']} sp ON sp.noorder = sr.noorder
                                        AND sp.id_template = sr.id_template
                                        AND sp.kd_jenis_prw = sr.kd_jenis_prw
                INNER JOIN periksa_lab ON periksa_lab.no_rawat = {$t['permintaan']}.no_rawat
                                      AND periksa_lab.tgl_periksa = {$t['permintaan']}.tgl_hasil
                                      AND periksa_lab.jam = {$t['permintaan']}.jam_hasil
                                      AND periksa_lab.dokter_perujuk = {$t['permintaan']}.dokter_perujuk
                INNER JOIN saran_kesan_lab ON periksa_lab.no_rawat = saran_kesan_lab.no_rawat
                                          AND periksa_lab.tgl_periksa = saran_kesan_lab.tgl_periksa
                                          AND periksa_lab.jam = saran_kesan_lab.jam
                INNER JOIN {$t['ob']} ob ON ob.noorder = sp.noorder
                                        AND ob.id_template = sp.id_template
                                        AND ob.kd_jenis_prw = sp.kd_jenis_prw
                INNER JOIN pegawai ON periksa_lab.kd_dokter = pegawai.nik
                LEFT JOIN {$t['dr']} dr ON dr.noorder = sr.noorder
                                       AND dr.id_template = sr.id_template
                                       AND dr.kd_jenis_prw = sr.kd_jenis_prw
                WHERE (dr.id_diagnosticreport IS NULL OR dr.id_diagnosticreport = '')
                  AND reg_periksa.tgl_registrasi BETWEEN ? AND ?";

        foreach ($this->queryRegRows($sql, 'ss', [$tgl1, $tgl2]) as $row) {
            if ($this->limitReached()) {
                break;
            }
            $this->currentNoRawat = (string)$row['no_rawat'];
            $this->stats['found']++;
            $ref = "{$row['noorder']}.{$row['id_template']}";
            $ihs = $this->resolveIhs((string)$row['no_ktp'], (string)$row['ktpdokter'], $ref, (string)$row['nm_pasien'], '/DiagnosticReport');
            if ($ihs === null) {
                continue;
            }
            $dt = $this->isoDateTime($row['tgl_hasil'], $row['jam_hasil']);
            $payload = [
                'resourceType'      => 'DiagnosticReport',
                'identifier'        => [[
                    'system' => 'http://sys-ids.kemkes.go.id/diagnostic/' . $orgId . '/lab',
                    'use'    => 'official',
                    'value'  => $row['noorder'] . '.' . $row['id_template'],
                ]],
                'status'            => 'final',
                'category'          => [[
                    'coding' => [[
                        'system'  => 'http://terminology.hl7.org/CodeSystem/v2-0074',
                        'code'    => 'LAB',
                        'display' => 'Laboratory',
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
                'conclusion'        => $this->cleanText($row['kesan']),
            ];
            $targetTable = $t['dr'];
            $this->sendFhir('POST', '/DiagnosticReport', $payload, $ref, (string)$row['nm_pasien'], function (string $id) use ($targetTable, $row) {
                $this->insertIgnore($targetTable, ['noorder', 'kd_jenis_prw', 'id_template', 'id_diagnosticreport'], [
                    $row['noorder'], $row['kd_jenis_prw'], $row['id_template'], $id,
                ]);
            });
        }
    }
}
