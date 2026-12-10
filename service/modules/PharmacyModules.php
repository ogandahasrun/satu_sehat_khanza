<?php
require_once __DIR__ . '/../core/BaseSyncModule.php';

/**
 * PharmacyModules - 5 modul farmasi:
 * 11. medication (Master Obat - diperbaiki agar bisa POST obat baru + opsional PUT)
 * 12. medicationrequest (Resep Ralan/Ranap, Non-Racikan & Racikan)
 * 13. medicationdispense (Penyerahan Obat Ralan/Ranap)
 * 14. medicationstatement (Pernyataan Obat Diserahkan Ralan/Ranap, Non-Racikan & Racikan)
 * 15. qrtelaahresep (Telaah Resep & Obat -> QuestionnaireResponse)
 */
class PharmacyModules extends BaseSyncModule
{
    /**
     * Modul 11: medication
     * - BUG FIX: Mendukung POST /Medication untuk obat baru yang belum punya id_medication
     * - Jika config['medication_post_new_only'] = false, juga PUT update obat yang sudah ada
     */
    public function runMedication(string $tgl1, string $tgl2): void
    {
        $postNewOnly = (bool)($this->config['medication_post_new_only'] ?? true);
        $orgId = $this->client->getOrgId();

        $sql = "SELECT satu_sehat_mapping_obat.obat_code, satu_sehat_mapping_obat.obat_system,
                       databarang.status, satu_sehat_mapping_obat.kode_brng, satu_sehat_mapping_obat.obat_display,
                       satu_sehat_mapping_obat.form_code, satu_sehat_mapping_obat.form_system,
                       satu_sehat_mapping_obat.form_display,
                       IFNULL(satu_sehat_medication.id_medication, '') AS id_medication
                FROM satu_sehat_mapping_obat
                INNER JOIN databarang ON satu_sehat_mapping_obat.kode_brng = databarang.kode_brng
                LEFT JOIN satu_sehat_medication ON satu_sehat_medication.kode_brng = satu_sehat_mapping_obat.kode_brng";
        if ($postNewOnly) {
            $sql .= " WHERE satu_sehat_medication.id_medication IS NULL OR satu_sehat_medication.id_medication = ''";
        }
        $sql .= " ORDER BY satu_sehat_mapping_obat.obat_display";

        foreach ($this->queryRows($sql) as $row) {
            if ($this->limitReached()) {
                break;
            }
            $this->stats['found']++;
            $existingId = trim((string)$row['id_medication']);
            $statusStr = ((string)$row['status'] === '0') ? 'inactive' : 'active';

            $payload = [
                'resourceType' => 'Medication',
            ];
            if ($existingId !== '') {
                $payload['id'] = $existingId;
            }
            $payload += [
                'meta'       => ['profile' => ['https://fhir.kemkes.go.id/r4/StructureDefinition/Medication']],
                'identifier' => [[
                    'system' => 'http://sys-ids.kemkes.go.id/medication/' . $orgId,
                    'use'    => 'official',
                    'value'  => $row['kode_brng'],
                ]],
                'code'       => [
                    'coding' => [[
                        'system'  => $row['obat_system'],
                        'code'    => $row['obat_code'],
                        'display' => $row['obat_display'],
                    ]],
                ],
                'status'     => $statusStr,
                'form'       => [
                    'coding' => [[
                        'system'  => $row['form_system'],
                        'code'    => $row['form_code'],
                        'display' => $row['form_display'],
                    ]],
                ],
                'extension'  => [[
                    'url'                  => 'https://fhir.kemkes.go.id/r4/StructureDefinition/MedicationType',
                    'valueCodeableConcept' => [
                        'coding' => [[
                            'system'  => 'http://terminology.kemkes.go.id/CodeSystem/medication-type',
                            'code'    => 'NC',
                            'display' => 'Non-compound',
                        ]],
                    ],
                ]],
            ];

            if ($existingId === '') {
                $this->sendFhir('POST', '/Medication', $payload, (string)$row['kode_brng'], (string)$row['obat_display'], function (string $id) use ($row) {
                    $this->insertIgnore('satu_sehat_medication', ['kode_brng', 'id_medication'], [$row['kode_brng'], $id]);
                });
            } else {
                $this->sendFhir('PUT', '/Medication/' . $existingId, $payload, (string)$row['kode_brng'], (string)$row['obat_display']);
            }
        }
    }

    /**
     * Modul 12: medicationrequest (Ralan/Ranap, Non-Racikan & Racikan)
     */
    public function runMedicationRequest(string $tgl1, string $tgl2): void
    {
        $orgId = $this->client->getOrgId();
        $cats = [
            ['st' => 'Ralan', 'code' => 'outpatient', 'display' => 'Outpatient'],
            ['st' => 'Ranap', 'code' => 'inpatient', 'display' => 'Inpatient'],
        ];

        // A. Non-Racikan
        foreach ($cats as $c) {
            if (!$this->shouldRunStatus($c['st'])) {
                continue;
            }
            $sql = "SELECT reg_periksa.no_rawat, pasien.nm_pasien, pasien.no_ktp,
                           pegawai.nama, pegawai.no_ktp AS ktppraktisi, satu_sehat_encounter.id_encounter,
                           resep_dokter.kode_brng, satu_sehat_mapping_obat.obat_display,
                           satu_sehat_mapping_obat.route_code, satu_sehat_mapping_obat.route_system,
                           satu_sehat_mapping_obat.route_display, satu_sehat_mapping_obat.denominator_code,
                           satu_sehat_mapping_obat.denominator_system,
                           resep_obat.tgl_peresepan, resep_obat.jam_peresepan,
                           resep_dokter.jml, satu_sehat_medication.id_medication,
                           resep_dokter.aturan_pakai, resep_dokter.no_resep
                    FROM reg_periksa
                    INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
                    INNER JOIN resep_obat ON reg_periksa.no_rawat = resep_obat.no_rawat
                    INNER JOIN pegawai ON resep_obat.kd_dokter = pegawai.nik
                    INNER JOIN satu_sehat_encounter ON satu_sehat_encounter.no_rawat = reg_periksa.no_rawat
                    INNER JOIN resep_dokter ON resep_dokter.no_resep = resep_obat.no_resep
                    INNER JOIN satu_sehat_mapping_obat ON satu_sehat_mapping_obat.kode_brng = resep_dokter.kode_brng
                    INNER JOIN satu_sehat_medication ON satu_sehat_medication.kode_brng = satu_sehat_mapping_obat.kode_brng
                    LEFT JOIN satu_sehat_medicationrequest mr ON mr.no_resep = resep_dokter.no_resep
                                                             AND mr.kode_brng = resep_dokter.kode_brng
                    WHERE reg_periksa.status_lanjut = ?
                      AND (mr.id_medicationrequest IS NULL OR mr.id_medicationrequest = '')
                      AND reg_periksa.tgl_registrasi BETWEEN ? AND ?";

            foreach ($this->queryRegRows($sql, 'sss', [$c['st'], $tgl1, $tgl2]) as $row) {
                if ($this->limitReached()) {
                    return;
                }
                $this->currentNoRawat = (string)$row['no_rawat'];
                $this->stats['found']++;
                $ref = "{$row['no_resep']}/{$row['kode_brng']}";
                $ihs = $this->resolveIhs((string)$row['no_ktp'], (string)$row['ktppraktisi'], $ref, (string)$row['nm_pasien'], '/MedicationRequest');
                if ($ihs === null) {
                    continue;
                }
                $payload = $this->buildMedReqPayload($row, $ihs, $orgId, $c['code'], $c['display'], (string)$row['kode_brng']);
                $this->sendFhir('POST', '/MedicationRequest', $payload, $ref, (string)$row['nm_pasien'], function (string $id) use ($row) {
                    $this->insertIgnore('satu_sehat_medicationrequest', ['no_resep', 'kode_brng', 'id_medicationrequest'], [
                        $row['no_resep'], $row['kode_brng'], $id,
                    ]);
                });
            }
        }

        // B. Racikan
        foreach ($cats as $c) {
            if (!$this->shouldRunStatus($c['st'])) {
                continue;
            }
            $sql = "SELECT reg_periksa.no_rawat, pasien.nm_pasien, pasien.no_ktp,
                           pegawai.nama, pegawai.no_ktp AS ktppraktisi, satu_sehat_encounter.id_encounter,
                           resep_dokter_racikan_detail.kode_brng, satu_sehat_mapping_obat.obat_display,
                           satu_sehat_mapping_obat.route_code, satu_sehat_mapping_obat.route_system,
                           satu_sehat_mapping_obat.route_display, satu_sehat_mapping_obat.denominator_code,
                           satu_sehat_mapping_obat.denominator_system,
                           resep_obat.tgl_peresepan, resep_obat.jam_peresepan,
                           resep_dokter_racikan_detail.jml, satu_sehat_medication.id_medication,
                           resep_dokter_racikan.aturan_pakai, resep_dokter_racikan.no_resep,
                           resep_dokter_racikan_detail.no_racik
                    FROM reg_periksa
                    INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
                    INNER JOIN resep_obat ON reg_periksa.no_rawat = resep_obat.no_rawat
                    INNER JOIN pegawai ON resep_obat.kd_dokter = pegawai.nik
                    INNER JOIN satu_sehat_encounter ON satu_sehat_encounter.no_rawat = reg_periksa.no_rawat
                    INNER JOIN resep_dokter_racikan ON resep_dokter_racikan.no_resep = resep_obat.no_resep
                    INNER JOIN resep_dokter_racikan_detail ON resep_dokter_racikan_detail.no_resep = resep_dokter_racikan.no_resep
                                                          AND resep_dokter_racikan_detail.no_racik = resep_dokter_racikan.no_racik
                    INNER JOIN satu_sehat_mapping_obat ON satu_sehat_mapping_obat.kode_brng = resep_dokter_racikan_detail.kode_brng
                    INNER JOIN satu_sehat_medication ON satu_sehat_medication.kode_brng = satu_sehat_mapping_obat.kode_brng
                    LEFT JOIN satu_sehat_medicationrequest_racikan mr ON mr.no_resep = resep_dokter_racikan_detail.no_resep
                                                                     AND mr.kode_brng = resep_dokter_racikan_detail.kode_brng
                                                                     AND mr.no_racik = resep_dokter_racikan_detail.no_racik
                    WHERE reg_periksa.status_lanjut = ?
                      AND (mr.id_medicationrequest IS NULL OR mr.id_medicationrequest = '')
                      AND reg_periksa.tgl_registrasi BETWEEN ? AND ?";

            foreach ($this->queryRegRows($sql, 'sss', [$c['st'], $tgl1, $tgl2]) as $row) {
                if ($this->limitReached()) {
                    return;
                }
                $this->currentNoRawat = (string)$row['no_rawat'];
                $this->stats['found']++;
                $ref = "{$row['no_resep']}/{$row['kode_brng']}-R{$row['no_racik']}";
                $ihs = $this->resolveIhs((string)$row['no_ktp'], (string)$row['ktppraktisi'], $ref, (string)$row['nm_pasien'], '/MedicationRequest');
                if ($ihs === null) {
                    continue;
                }
                $itemId = $row['kode_brng'] . '-' . $row['no_racik'];
                $payload = $this->buildMedReqPayload($row, $ihs, $orgId, $c['code'], $c['display'], $itemId);
                $this->sendFhir('POST', '/MedicationRequest', $payload, $ref, (string)$row['nm_pasien'], function (string $id) use ($row) {
                    $this->insertIgnore('satu_sehat_medicationrequest_racikan', ['no_resep', 'kode_brng', 'no_racik', 'id_medicationrequest'], [
                        $row['no_resep'], $row['kode_brng'], $row['no_racik'], $id,
                    ]);
                });
            }
        }
    }

    private function buildMedReqPayload(array $row, array $ihs, string $orgId, string $catCode, string $catDisplay, string $itemValue): array
    {
        $sig = $this->parseSigna($row['aturan_pakai'] ?? '');
        return [
            'resourceType'        => 'MedicationRequest',
            'identifier'          => [
                ['system' => 'http://sys-ids.kemkes.go.id/prescription/' . $orgId, 'use' => 'official', 'value' => $row['no_resep']],
                ['system' => 'http://sys-ids.kemkes.go.id/prescription-item/' . $orgId, 'use' => 'official', 'value' => $itemValue],
            ],
            'status'              => 'completed',
            'intent'              => 'order',
            'category'            => [[
                'coding' => [[
                    'system'  => 'http://terminology.hl7.org/CodeSystem/medicationrequest-category',
                    'code'    => $catCode,
                    'display' => $catDisplay,
                ]],
            ]],
            'medicationReference' => [
                'reference' => 'Medication/' . $row['id_medication'],
                'display'   => $row['obat_display'],
            ],
            'subject'             => [
                'reference' => 'Patient/' . $ihs['patient'],
                'display'   => $row['nm_pasien'],
            ],
            'encounter'           => ['reference' => 'Encounter/' . $row['id_encounter']],
            'authoredOn'          => $this->isoDateTime($row['tgl_peresepan'], $row['jam_peresepan']),
            'requester'           => [
                'reference' => 'Practitioner/' . $ihs['practitioner'],
                'display'   => $row['nama'],
            ],
            'dosageInstruction'   => [[
                'sequence'           => 1,
                'patientInstruction' => (string)$row['aturan_pakai'],
                'timing'             => ['repeat' => ['frequency' => $sig['freq'], 'period' => 1, 'periodUnit' => 'd']],
                'route'              => [
                    'coding' => [[
                        'system'  => $row['route_system'],
                        'code'    => $row['route_code'],
                        'display' => $row['route_display'],
                    ]],
                ],
                'doseAndRate'        => [[
                    'doseQuantity' => [
                        'value'  => $sig['dose'],
                        'unit'   => $row['denominator_code'],
                        'system' => $row['denominator_system'],
                        'code'   => $row['denominator_code'],
                    ],
                ]],
            ]],
            'dispenseRequest'     => [
                'quantity'  => [
                    'value'  => (float)$row['jml'],
                    'unit'   => $row['denominator_code'],
                    'system' => $row['denominator_system'],
                    'code'   => $row['denominator_code'],
                ],
                'performer' => ['reference' => 'Organization/' . $orgId],
            ],
        ];
    }

    /**
     * Modul 13: medicationdispense (Ralan & Ranap)
     */
    public function runMedicationDispense(string $tgl1, string $tgl2): void
    {
        $orgId = $this->client->getOrgId();
        $cats = [
            ['st' => 'Ralan', 'code' => 'outpatient', 'display' => 'Outpatient'],
            ['st' => 'Ranap', 'code' => 'inpatient', 'display' => 'Inpatient'],
        ];

        foreach ($cats as $c) {
            if (!$this->shouldRunStatus($c['st'])) {
                continue;
            }
            $sql = "SELECT reg_periksa.no_rawat, pasien.nm_pasien, pasien.no_ktp,
                           pegawai.nama, pegawai.no_ktp AS ktppraktisi, satu_sehat_encounter.id_encounter,
                           detail_pemberian_obat.kode_brng, satu_sehat_mapping_obat.obat_display,
                           satu_sehat_mapping_obat.route_code, satu_sehat_mapping_obat.route_system,
                           satu_sehat_mapping_obat.route_display, satu_sehat_mapping_obat.denominator_code,
                           satu_sehat_mapping_obat.denominator_system,
                           resep_obat.tgl_peresepan, resep_obat.jam_peresepan, resep_obat.no_resep,
                           detail_pemberian_obat.jml, satu_sehat_medication.id_medication,
                           aturan_pakai.aturan, detail_pemberian_obat.no_batch, detail_pemberian_obat.no_faktur,
                           detail_pemberian_obat.tgl_perawatan, detail_pemberian_obat.jam,
                           satu_sehat_mapping_lokasi_depo_farmasi.id_lokasi_satusehat, bangsal.nm_bangsal
                    FROM reg_periksa
                    INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
                    INNER JOIN resep_obat ON reg_periksa.no_rawat = resep_obat.no_rawat
                    INNER JOIN pegawai ON resep_obat.kd_dokter = pegawai.nik
                    INNER JOIN satu_sehat_encounter ON satu_sehat_encounter.no_rawat = reg_periksa.no_rawat
                    INNER JOIN detail_pemberian_obat ON detail_pemberian_obat.no_rawat = resep_obat.no_rawat
                                                    AND detail_pemberian_obat.tgl_perawatan = resep_obat.tgl_perawatan
                                                    AND detail_pemberian_obat.jam = resep_obat.jam
                    INNER JOIN aturan_pakai ON detail_pemberian_obat.no_rawat = aturan_pakai.no_rawat
                                           AND detail_pemberian_obat.tgl_perawatan = aturan_pakai.tgl_perawatan
                                           AND detail_pemberian_obat.jam = aturan_pakai.jam
                                           AND detail_pemberian_obat.kode_brng = aturan_pakai.kode_brng
                    INNER JOIN satu_sehat_mapping_obat ON satu_sehat_mapping_obat.kode_brng = detail_pemberian_obat.kode_brng
                    INNER JOIN bangsal ON bangsal.kd_bangsal = detail_pemberian_obat.kd_bangsal
                    INNER JOIN satu_sehat_mapping_lokasi_depo_farmasi ON satu_sehat_mapping_lokasi_depo_farmasi.kd_bangsal = bangsal.kd_bangsal
                    INNER JOIN satu_sehat_medication ON satu_sehat_medication.kode_brng = satu_sehat_mapping_obat.kode_brng
                    LEFT JOIN satu_sehat_medicationdispense md ON md.no_rawat = detail_pemberian_obat.no_rawat
                                                              AND md.tgl_perawatan = detail_pemberian_obat.tgl_perawatan
                                                              AND md.jam = detail_pemberian_obat.jam
                                                              AND md.kode_brng = detail_pemberian_obat.kode_brng
                                                              AND md.no_batch = detail_pemberian_obat.no_batch
                                                              AND md.no_faktur = detail_pemberian_obat.no_faktur
                    WHERE reg_periksa.status_lanjut = ?
                      AND (md.id_medicationdispanse IS NULL OR md.id_medicationdispanse = '')
                      AND reg_periksa.tgl_registrasi BETWEEN ? AND ?";

            foreach ($this->queryRegRows($sql, 'sss', [$c['st'], $tgl1, $tgl2]) as $row) {
                if ($this->limitReached()) {
                    return;
                }
                $this->currentNoRawat = (string)$row['no_rawat'];
                $this->stats['found']++;
                $ref = "{$row['no_rawat']}/{$row['kode_brng']}";
                $ihs = $this->resolveIhs((string)$row['no_ktp'], (string)$row['ktppraktisi'], $ref, (string)$row['nm_pasien'], '/MedicationDispense');
                if ($ihs === null) {
                    continue;
                }
                $idReq = $this->scalar(
                    "SELECT id_medicationrequest FROM satu_sehat_medicationrequest WHERE no_resep = ? AND kode_brng = ? LIMIT 1",
                    'ss',
                    [$row['no_resep'], $row['kode_brng']]
                );
                $sig = $this->parseSigna($row['aturan'] ?? '');
                $payload = [
                    'resourceType'        => 'MedicationDispense',
                    'identifier'          => [
                        ['system' => 'http://sys-ids.kemkes.go.id/prescription/' . $orgId, 'use' => 'official', 'value' => $row['no_resep']],
                        ['system' => 'http://sys-ids.kemkes.go.id/prescription-item/' . $orgId, 'use' => 'official', 'value' => $row['kode_brng']],
                    ],
                    'status'              => 'completed',
                    'category'            => [
                        'coding' => [[
                            'system'  => 'http://terminology.hl7.org/fhir/CodeSystem/medicationdispense-category',
                            'code'    => $c['code'],
                            'display' => $c['display'],
                        ]],
                    ],
                    'medicationReference' => [
                        'reference' => 'Medication/' . $row['id_medication'],
                        'display'   => $row['obat_display'],
                    ],
                    'subject'             => [
                        'reference' => 'Patient/' . $ihs['patient'],
                        'display'   => $row['nm_pasien'],
                    ],
                    'context'             => ['reference' => 'Encounter/' . $row['id_encounter']],
                    'performer'           => [[
                        'actor' => [
                            'reference' => 'Practitioner/' . $ihs['practitioner'],
                            'display'   => $row['nama'],
                        ],
                    ]],
                    'location'            => [
                        'reference' => 'Location/' . $row['id_lokasi_satusehat'],
                        'display'   => $row['nm_bangsal'],
                    ],
                    'quantity'            => [
                        'system' => $row['denominator_system'],
                        'code'   => $row['denominator_code'],
                        'value'  => (float)$row['jml'],
                    ],
                    'whenPrepared'        => $this->isoDateTime($row['tgl_peresepan'], $row['jam_peresepan']),
                    'whenHandedOver'      => $this->isoDateTime($row['tgl_perawatan'], $row['jam']),
                    'dosageInstruction'   => [[
                        'sequence'    => 1,
                        'text'        => (string)$row['aturan'],
                        'timing'      => ['repeat' => ['frequency' => $sig['freq'], 'period' => 1, 'periodUnit' => 'd']],
                        'route'       => [
                            'coding' => [[
                                'system'  => $row['route_system'],
                                'code'    => $row['route_code'],
                                'display' => $row['route_display'],
                            ]],
                        ],
                        'doseAndRate' => [[
                            'doseQuantity' => [
                                'value'  => $sig['dose'],
                                'unit'   => $row['denominator_code'],
                                'system' => $row['denominator_system'],
                                'code'   => $row['denominator_code'],
                            ],
                        ]],
                    ]],
                ];
                if ($idReq !== '') {
                    $payload['authorizingPrescription'] = [['reference' => 'MedicationRequest/' . $idReq]];
                }

                $this->sendFhir('POST', '/MedicationDispense', $payload, $ref, (string)$row['nm_pasien'], function (string $id) use ($row) {
                    $this->insertIgnore(
                        'satu_sehat_medicationdispense',
                        ['no_rawat', 'tgl_perawatan', 'jam', 'kode_brng', 'no_batch', 'no_faktur', 'id_medicationdispanse'],
                        [$row['no_rawat'], $row['tgl_perawatan'], $row['jam'], $row['kode_brng'], $row['no_batch'], $row['no_faktur'], $id]
                    );
                });
            }
        }
    }

    /**
     * Modul 14: medicationstatement (Ralan/Ranap, Non-Racikan & Racikan)
     */
    public function runMedicationStatement(string $tgl1, string $tgl2): void
    {
        $orgId = $this->client->getOrgId();
        $cats = [
            ['st' => 'Ralan', 'code' => 'outpatient', 'display' => 'Outpatient'],
            ['st' => 'Ranap', 'code' => 'inpatient', 'display' => 'Inpatient'],
        ];

        // A. Non-Racikan
        foreach ($cats as $c) {
            if (!$this->shouldRunStatus($c['st'])) {
                continue;
            }
            $sql = "SELECT reg_periksa.no_rawat, pasien.nm_pasien, pasien.no_ktp,
                           satu_sehat_encounter.id_encounter, resep_dokter.kode_brng,
                           satu_sehat_mapping_obat.obat_display, satu_sehat_mapping_obat.route_code,
                           satu_sehat_mapping_obat.route_system, satu_sehat_mapping_obat.route_display,
                           satu_sehat_mapping_obat.denominator_code, satu_sehat_mapping_obat.denominator_system,
                           resep_obat.tgl_penyerahan, resep_obat.jam_penyerahan,
                           satu_sehat_medication.id_medication, resep_dokter.aturan_pakai, resep_dokter.no_resep
                    FROM reg_periksa
                    INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
                    INNER JOIN resep_obat ON reg_periksa.no_rawat = resep_obat.no_rawat
                    INNER JOIN satu_sehat_encounter ON satu_sehat_encounter.no_rawat = reg_periksa.no_rawat
                    INNER JOIN resep_dokter ON resep_dokter.no_resep = resep_obat.no_resep
                    INNER JOIN satu_sehat_mapping_obat ON satu_sehat_mapping_obat.kode_brng = resep_dokter.kode_brng
                    INNER JOIN satu_sehat_medication ON satu_sehat_medication.kode_brng = satu_sehat_mapping_obat.kode_brng
                    LEFT JOIN satu_sehat_medicationstatement ms ON ms.no_resep = resep_dokter.no_resep
                                                               AND ms.kode_brng = resep_dokter.kode_brng
                    WHERE reg_periksa.status_lanjut = ?
                      AND resep_obat.tgl_penyerahan <> '0000-00-00'
                      AND (ms.id_medicationstatement IS NULL OR ms.id_medicationstatement = '')
                      AND reg_periksa.tgl_registrasi BETWEEN ? AND ?";

            foreach ($this->queryRegRows($sql, 'sss', [$c['st'], $tgl1, $tgl2]) as $row) {
                if ($this->limitReached()) {
                    return;
                }
                $this->currentNoRawat = (string)$row['no_rawat'];
                $this->stats['found']++;
                $ref = "{$row['no_resep']}/{$row['kode_brng']}";
                $ihs = $this->resolveIhs((string)$row['no_ktp'], null, $ref, (string)$row['nm_pasien'], '/MedicationStatement');
                if ($ihs === null) {
                    continue;
                }
                $idVal = "{$row['no_resep']}-{$row['kode_brng']}";
                $payload = $this->buildMedStmtPayload($row, $ihs, $orgId, $c['code'], $c['display'], $idVal);
                $this->sendFhir('POST', '/MedicationStatement', $payload, $ref, (string)$row['nm_pasien'], function (string $id) use ($row) {
                    $this->insertIgnore('satu_sehat_medicationstatement', ['no_resep', 'kode_brng', 'id_medicationstatement'], [
                        $row['no_resep'], $row['kode_brng'], $id,
                    ]);
                });
            }
        }

        // B. Racikan
        foreach ($cats as $c) {
            if (!$this->shouldRunStatus($c['st'])) {
                continue;
            }
            $sql = "SELECT reg_periksa.no_rawat, pasien.nm_pasien, pasien.no_ktp,
                           satu_sehat_encounter.id_encounter, resep_dokter_racikan_detail.kode_brng,
                           satu_sehat_mapping_obat.obat_display, satu_sehat_mapping_obat.route_code,
                           satu_sehat_mapping_obat.route_system, satu_sehat_mapping_obat.route_display,
                           satu_sehat_mapping_obat.denominator_code, satu_sehat_mapping_obat.denominator_system,
                           resep_obat.tgl_penyerahan, resep_obat.jam_penyerahan,
                           satu_sehat_medication.id_medication, resep_dokter_racikan.aturan_pakai,
                           resep_dokter_racikan.no_resep, resep_dokter_racikan_detail.no_racik
                    FROM reg_periksa
                    INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
                    INNER JOIN resep_obat ON reg_periksa.no_rawat = resep_obat.no_rawat
                    INNER JOIN satu_sehat_encounter ON satu_sehat_encounter.no_rawat = reg_periksa.no_rawat
                    INNER JOIN resep_dokter_racikan ON resep_dokter_racikan.no_resep = resep_obat.no_resep
                    INNER JOIN resep_dokter_racikan_detail ON resep_dokter_racikan_detail.no_resep = resep_dokter_racikan.no_resep
                                                          AND resep_dokter_racikan_detail.no_racik = resep_dokter_racikan.no_racik
                    INNER JOIN satu_sehat_mapping_obat ON satu_sehat_mapping_obat.kode_brng = resep_dokter_racikan_detail.kode_brng
                    INNER JOIN satu_sehat_medication ON satu_sehat_medication.kode_brng = satu_sehat_mapping_obat.kode_brng
                    LEFT JOIN satu_sehat_medicationstatement_racikan ms ON ms.no_resep = resep_dokter_racikan_detail.no_resep
                                                                       AND ms.kode_brng = resep_dokter_racikan_detail.kode_brng
                                                                       AND ms.no_racik = resep_dokter_racikan_detail.no_racik
                    WHERE reg_periksa.status_lanjut = ?
                      AND resep_obat.tgl_penyerahan <> '0000-00-00'
                      AND (ms.id_medicationstatement IS NULL OR ms.id_medicationstatement = '')
                      AND reg_periksa.tgl_registrasi BETWEEN ? AND ?";

            foreach ($this->queryRegRows($sql, 'sss', [$c['st'], $tgl1, $tgl2]) as $row) {
                if ($this->limitReached()) {
                    return;
                }
                $this->currentNoRawat = (string)$row['no_rawat'];
                $this->stats['found']++;
                $ref = "{$row['no_resep']}/{$row['kode_brng']}-R{$row['no_racik']}";
                $ihs = $this->resolveIhs((string)$row['no_ktp'], null, $ref, (string)$row['nm_pasien'], '/MedicationStatement');
                if ($ihs === null) {
                    continue;
                }
                $idVal = "{$row['no_resep']}-{$row['kode_brng']}-{$row['no_racik']}";
                $payload = $this->buildMedStmtPayload($row, $ihs, $orgId, $c['code'], $c['display'], $idVal);
                $this->sendFhir('POST', '/MedicationStatement', $payload, $ref, (string)$row['nm_pasien'], function (string $id) use ($row) {
                    $this->insertIgnore('satu_sehat_medicationstatement_racikan', ['no_resep', 'kode_brng', 'no_racik', 'id_medicationstatement'], [
                        $row['no_resep'], $row['kode_brng'], $row['no_racik'], $id,
                    ]);
                });
            }
        }
    }

    private function buildMedStmtPayload(array $row, array $ihs, string $orgId, string $catCode, string $catDisplay, string $idVal): array
    {
        $sig = $this->parseSigna($row['aturan_pakai'] ?? '');
        return [
            'resourceType'        => 'MedicationStatement',
            'identifier'          => [[
                'system' => 'http://sys-ids.kemkes.go.id/medicationstatement/' . $orgId,
                'use'    => 'official',
                'value'  => $idVal,
            ]],
            'status'              => 'completed',
            'category'            => [
                'coding' => [[
                    'system'  => 'http://terminology.hl7.org/CodeSystem/medication-statement-category',
                    'code'    => $catCode,
                    'display' => $catDisplay,
                ]],
            ],
            'medicationReference' => [
                'reference' => 'Medication/' . $row['id_medication'],
                'display'   => $row['obat_display'],
            ],
            'subject'             => [
                'reference' => 'Patient/' . $ihs['patient'],
                'display'   => $row['nm_pasien'],
            ],
            'dosage'              => [[
                'text'        => (string)$row['aturan_pakai'],
                'timing'      => ['repeat' => ['frequency' => $sig['freq'], 'period' => 1, 'periodUnit' => 'd']],
                'route'       => [
                    'coding' => [[
                        'system'  => $row['route_system'],
                        'code'    => $row['route_code'],
                        'display' => $row['route_display'],
                    ]],
                ],
                'doseAndRate' => [[
                    'doseQuantity' => [
                        'value'  => $sig['dose'],
                        'unit'   => $row['denominator_code'],
                        'system' => $row['denominator_system'],
                        'code'   => $row['denominator_code'],
                    ],
                ]],
            ]],
            'dateAsserted'        => $this->isoDateTime($row['tgl_penyerahan'], $row['jam_penyerahan']),
            'informationSource'   => [
                'reference' => 'Patient/' . $ihs['patient'],
                'display'   => $row['nm_pasien'],
            ],
            'context'             => ['reference' => 'Encounter/' . $row['id_encounter']],
            'note'                => [['text' => 'Sudah dilakukan proses telaah obat oleh petugas dan obat sudah diserahkan ke pasien']],
        ];
    }

    /**
     * Modul 15: qrtelaahresep (Telaah Farmasi -> QuestionnaireResponse)
     */
    public function runQrTelaahResep(string $tgl1, string $tgl2): void
    {
        $sql = "SELECT reg_periksa.no_rawat, reg_periksa.no_rkm_medis, pasien.nm_pasien, pasien.no_ktp,
                       pegawai.nama, pegawai.no_ktp AS ktppraktisi, satu_sehat_encounter.id_encounter,
                       resep_obat.tgl_peresepan, resep_obat.jam_peresepan, resep_obat.no_resep,
                       telaah_farmasi.resep_identifikasi_pasien, telaah_farmasi.resep_ket_identifikasi_pasien,
                       telaah_farmasi.resep_tepat_obat, telaah_farmasi.resep_ket_tepat_obat,
                       telaah_farmasi.resep_tepat_dosis, telaah_farmasi.resep_ket_tepat_dosis,
                       telaah_farmasi.resep_tepat_cara_pemberian, telaah_farmasi.resep_ket_tepat_cara_pemberian,
                       telaah_farmasi.resep_tepat_waktu_pemberian, telaah_farmasi.resep_ket_tepat_waktu_pemberian,
                       telaah_farmasi.resep_ada_tidak_duplikasi_obat, telaah_farmasi.resep_ket_ada_tidak_duplikasi_obat,
                       telaah_farmasi.resep_interaksi_obat, telaah_farmasi.resep_ket_interaksi_obat,
                       telaah_farmasi.resep_kontra_indikasi_obat, telaah_farmasi.resep_ket_kontra_indikasi_obat,
                       telaah_farmasi.obat_tepat_pasien, telaah_farmasi.obat_tepat_obat,
                       telaah_farmasi.obat_tepat_dosis, telaah_farmasi.obat_tepat_cara_pemberian,
                       telaah_farmasi.obat_tepat_waktu_pemberian
                FROM reg_periksa
                INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
                INNER JOIN resep_obat ON reg_periksa.no_rawat = resep_obat.no_rawat
                INNER JOIN telaah_farmasi ON telaah_farmasi.no_resep = resep_obat.no_resep
                INNER JOIN pegawai ON telaah_farmasi.nip = pegawai.nik
                INNER JOIN satu_sehat_encounter ON satu_sehat_encounter.no_rawat = reg_periksa.no_rawat
                LEFT JOIN satu_sehat_questionresponse_telaah_farmasi qr ON qr.no_resep = resep_obat.no_resep
                WHERE (qr.id_questionresponse IS NULL OR qr.id_questionresponse = '')
                  AND resep_obat.tgl_peresepan BETWEEN ? AND ?";

        foreach ($this->queryRegRows($sql, 'ss', [$tgl1, $tgl2]) as $row) {
            if ($this->limitReached()) {
                break;
            }
            $this->currentNoRawat = (string)$row['no_rawat'];
            $this->stats['found']++;
            $ref = (string)$row['no_resep'];
            $ihs = $this->resolveIhs((string)$row['no_ktp'], (string)$row['ktppraktisi'], $ref, (string)$row['nm_pasien'], '/QuestionnaireResponse');
            if ($ihs === null) {
                continue;
            }
            $ans = fn(string $k) => [['valueString' => (string)($row[$k] ?? '')]];
            $payload = [
                'resourceType' => 'QuestionnaireResponse',
                'status'       => 'completed',
                'authored'     => $this->isoDateTime($row['tgl_peresepan'], $row['jam_peresepan']),
                'subject'      => ['reference' => 'Patient/' . $ihs['patient'], 'display' => $row['nm_pasien']],
                'source'       => ['reference' => 'Patient/' . $ihs['patient']],
                'encounter'    => ['reference' => 'Encounter/' . $row['id_encounter']],
                'author'       => ['reference' => 'Practitioner/' . $ihs['practitioner'], 'display' => $row['nama']],
                'item'         => [
                    [
                        'linkId' => 'identitas',
                        'text'   => 'Identitas',
                        'item'   => [
                            ['linkId' => 'no-rawat', 'text' => 'No. Rawat', 'answer' => $ans('no_rawat')],
                            ['linkId' => 'no-rm', 'text' => 'No. RM', 'answer' => $ans('no_rkm_medis')],
                            ['linkId' => 'no-resep', 'text' => 'No. Resep', 'answer' => $ans('no_resep')],
                        ],
                    ],
                    [
                        'linkId' => 'telaah-resep',
                        'text'   => 'Pengkajian Resep',
                        'item'   => [
                            ['linkId' => 'tr-1-tepat-identifikasi-pasien', 'text' => '1. Tepat Identifikasi Pasien', 'answer' => $ans('resep_identifikasi_pasien')],
                            ['linkId' => 'tr-1-tepat-identifikasi-pasien-ket', 'text' => 'Keterangan', 'answer' => $ans('resep_ket_identifikasi_pasien')],
                            ['linkId' => 'tr-2-tepat-obat', 'text' => '2. Tepat Obat', 'answer' => $ans('resep_tepat_obat')],
                            ['linkId' => 'tr-2-tepat-obat-ket', 'text' => 'Keterangan', 'answer' => $ans('resep_ket_tepat_obat')],
                            ['linkId' => 'tr-3-tepat-dosis', 'text' => '3. Tepat Dosis', 'answer' => $ans('resep_tepat_dosis')],
                            ['linkId' => 'tr-3-tepat-dosis-ket', 'text' => 'Keterangan', 'answer' => $ans('resep_ket_tepat_dosis')],
                            ['linkId' => 'tr-4-tepat-cara-pemberian', 'text' => '4. Tepat Cara Pemberian', 'answer' => $ans('resep_tepat_cara_pemberian')],
                            ['linkId' => 'tr-4-tepat-cara-pemberian-ket', 'text' => 'Keterangan', 'answer' => $ans('resep_ket_tepat_cara_pemberian')],
                            ['linkId' => 'tr-5-tepat-waktu-pemberian', 'text' => '5. Tepat Waktu Pemberian', 'answer' => $ans('resep_tepat_waktu_pemberian')],
                            ['linkId' => 'tr-5-tepat-waktu-pemberian-ket', 'text' => 'Keterangan', 'answer' => $ans('resep_ket_tepat_waktu_pemberian')],
                            ['linkId' => 'tr-6-duplikasi-obat', 'text' => '6. Ada Tidak Duplikasi Obat', 'answer' => $ans('resep_ada_tidak_duplikasi_obat')],
                            ['linkId' => 'tr-6-duplikasi-obat-ket', 'text' => 'Keterangan', 'answer' => $ans('resep_ket_ada_tidak_duplikasi_obat')],
                            ['linkId' => 'tr-7-interaksi-obat', 'text' => '7. Interaksi Obat', 'answer' => $ans('resep_interaksi_obat')],
                            ['linkId' => 'tr-7-interaksi-obat-ket', 'text' => 'Keterangan', 'answer' => $ans('resep_ket_interaksi_obat')],
                            ['linkId' => 'tr-8-kontra-indikasi-obat', 'text' => '8. Kontra Indikasi Obat', 'answer' => $ans('resep_kontra_indikasi_obat')],
                            ['linkId' => 'tr-8-kontra-indikasi-obat-ket', 'text' => 'Keterangan', 'answer' => $ans('resep_ket_kontra_indikasi_obat')],
                        ],
                    ],
                    [
                        'linkId' => 'telaah-obat',
                        'text'   => 'Pengkajian Obat',
                        'item'   => [
                            ['linkId' => 'to-1-tepat-pasien', 'text' => '1. Tepat Pasien', 'answer' => $ans('obat_tepat_pasien')],
                            ['linkId' => 'to-2-tepat-obat', 'text' => '2. Tepat Obat', 'answer' => $ans('obat_tepat_obat')],
                            ['linkId' => 'to-3-tepat-dosis', 'text' => '3. Tepat Dosis', 'answer' => $ans('obat_tepat_dosis')],
                            ['linkId' => 'to-4-tepat-cara-pemberian', 'text' => '4. Tepat Cara Pemberian', 'answer' => $ans('obat_tepat_cara_pemberian')],
                            ['linkId' => 'to-5-tepat-waktu-pemberian', 'text' => '5. Tepat Waktu Pemberian', 'answer' => $ans('obat_tepat_waktu_pemberian')],
                        ],
                    ],
                ],
            ];
            $this->sendFhir('POST', '/QuestionnaireResponse', $payload, $ref, (string)$row['nm_pasien'], function (string $id) use ($row) {
                $this->insertIgnore('satu_sehat_questionresponse_telaah_farmasi', ['no_resep', 'id_questionresponse'], [
                    $row['no_resep'], $id,
                ]);
            });
        }
    }
}
