<?php
require_once __DIR__ . '/../core/BaseSyncModule.php';

/**
 * ClinicalModules - 8 modul klinis:
 * 3. observationTTV (10 jenis TTV Ralan & Ranap)
 * 4. condition (Diagnosa ICD-10)
 * 5. prosedur (Prosedur ICD-9-CM)
 * 6. clinicalimpression (Penilaian Klinis)
 * 7. careplan (Rencana Perawatan / RTL)
 * 8. dietgizi (ADIME Gizi -> Composition)
 * 9. vaksin (Imunisasi -> Immunization)
 * 10. alergi (Alergi -> AllergyIntolerance, bug status Ranap diperbaiki)
 */
class ClinicalModules extends BaseSyncModule
{
    /**
     * Modul 3: observationTTV (10 jenis vital signs: Suhu, Respirasi, Nadi, SpO2, GCS, Kesadaran, Tensi, TB, BB, Lingkar Perut)
     */
    public function runObservationTTV(string $tgl1, string $tgl2): void
    {
        $numericDefs = [
            [
                'col' => 'suhu_tubuh', 'table' => 'satu_sehat_observationttvsuhu', 'label' => 'Suhu Badan',
                'code' => '8310-5', 'display' => 'Body temperature', 'unit' => 'degree Celsius', 'ucum' => 'Cel',
            ],
            [
                'col' => 'respirasi', 'table' => 'satu_sehat_observationttvrespirasi', 'label' => 'Respirasi',
                'code' => '9279-1', 'display' => 'Respiratory rate', 'unit' => 'breaths/minute', 'ucum' => '/min',
            ],
            [
                'col' => 'nadi', 'table' => 'satu_sehat_observationttvnadi', 'label' => 'Nadi',
                'code' => '8867-4', 'display' => 'Heart rate', 'unit' => 'beats/minute', 'ucum' => '/min',
            ],
            [
                'col' => 'spo2', 'table' => 'satu_sehat_observationttvspo2', 'label' => 'SpO2',
                'code' => '59408-5', 'display' => 'Oxygen saturation', 'unit' => 'percent saturation', 'ucum' => '%',
            ],
            [
                'col' => 'gcs', 'table' => 'satu_sehat_observationttvgcs', 'label' => 'GCS',
                'code' => '9269-2', 'display' => 'Glasgow coma score total', 'unit' => null, 'ucum' => '{score}',
            ],
            [
                'col' => 'tinggi', 'table' => 'satu_sehat_observationttvtb', 'label' => 'Tinggi Badan',
                'code' => '8302-2', 'display' => 'Body height', 'unit' => 'centimeter', 'ucum' => 'cm',
            ],
            [
                'col' => 'berat', 'table' => 'satu_sehat_observationttvbb', 'label' => 'Berat Badan',
                'code' => '29463-7', 'display' => 'Body Weight', 'unit' => 'kilogram', 'ucum' => 'kg',
            ],
            [
                'col' => 'lingkar_perut', 'table' => 'satu_sehat_observationttvlp', 'label' => 'Lingkar Perut',
                'code' => '8280-0', 'display' => 'Waist Circumference at umbilicus by Tape measure', 'unit' => 'centimeter', 'ucum' => 'cm',
                'ralan_only' => true, // pemeriksaan_ranap biasanya tidak punya kolom lingkar_perut
            ],
        ];

        $sources = [
            ['src' => 'pemeriksaan_ralan', 'status' => 'Ralan', 'tempat' => 'Rawat Jalan/IGD'],
            ['src' => 'pemeriksaan_ranap', 'status' => 'Ranap', 'tempat' => 'Rawat Inap'],
        ];

        // A. 8 TTV Numerik
        foreach ($numericDefs as $def) {
            foreach ($sources as $s) {
                if (!empty($def['ralan_only']) && $s['status'] === 'Ranap') {
                    continue;
                }
                if (!$this->shouldRunStatus($s['status'])) {
                    continue;
                }
                if ($this->limitReached()) {
                    return;
                }
                $col = $def['col'];
                $tbl = $def['table'];
                $src = $s['src'];
                $st = $s['status'];

                $sql = "SELECT reg_periksa.no_rawat, pasien.nm_pasien, pasien.no_ktp,
                               satu_sehat_encounter.id_encounter, pegawai.no_ktp AS ktppraktisi,
                               {$src}.tgl_perawatan, {$src}.jam_rawat, {$src}.{$col} AS nilai
                        FROM reg_periksa
                        INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
                        INNER JOIN satu_sehat_encounter ON satu_sehat_encounter.no_rawat = reg_periksa.no_rawat
                        INNER JOIN {$src} ON {$src}.no_rawat = reg_periksa.no_rawat
                        INNER JOIN pegawai ON {$src}.nip = pegawai.nik
                        LEFT JOIN {$tbl} ON {$tbl}.no_rawat = {$src}.no_rawat
                                        AND {$tbl}.tgl_perawatan = {$src}.tgl_perawatan
                                        AND {$tbl}.jam_rawat = {$src}.jam_rawat
                                        AND {$tbl}.status = '{$st}'
                        WHERE {$src}.{$col} <> '' AND {$src}.{$col} IS NOT NULL
                          AND ({$tbl}.id_observation IS NULL OR {$tbl}.id_observation = '')
                          AND reg_periksa.tgl_registrasi BETWEEN ? AND ?";

                $rows = $this->queryRegRows($sql, 'ss', [$tgl1, $tgl2]);
                foreach ($rows as $row) {
                    if ($this->limitReached()) {
                        return;
                    }
                    $this->currentNoRawat = (string)$row['no_rawat'];
                    $this->stats['found']++;
                    $ref = "{$row['no_rawat']} ({$def['label']} {$st})";
                    $valNum = $this->toFloat($row['nilai']);
                    if ($valNum === null || $valNum <= 0) {
                        $this->recordSkip($ref, (string)$row['nm_pasien'], "Nilai {$def['label']} tidak valid: '{$row['nilai']}'", '/Observation');
                        continue;
                    }
                    $ihs = $this->resolveIhs((string)$row['no_ktp'], (string)$row['ktppraktisi'], $ref, (string)$row['nm_pasien'], '/Observation');
                    if ($ihs === null) {
                        continue;
                    }
                    $dt = $this->isoDateTime($row['tgl_perawatan'], $row['jam_rawat']);
                    $vq = [
                        'value'  => $valNum,
                        'system' => 'http://unitsofmeasure.org',
                        'code'   => $def['ucum'],
                    ];
                    if ($def['unit'] !== null) {
                        $vq['unit'] = $def['unit'];
                    }
                    $payload = [
                        'resourceType'      => 'Observation',
                        'status'            => 'final',
                        'category'          => [[
                            'coding' => [[
                                'system'  => 'http://terminology.hl7.org/CodeSystem/observation-category',
                                'code'    => 'vital-signs',
                                'display' => 'Vital Signs',
                            ]],
                        ]],
                        'code'              => [
                            'coding' => [[
                                'system'  => 'http://loinc.org',
                                'code'    => $def['code'],
                                'display' => $def['display'],
                            ]],
                        ],
                        'subject'           => ['reference' => 'Patient/' . $ihs['patient']],
                        'performer'         => [['reference' => 'Practitioner/' . $ihs['practitioner']]],
                        'encounter'         => [
                            'reference' => 'Encounter/' . $row['id_encounter'],
                            'display'   => "Pemeriksaan Fisik {$def['label']} di {$s['tempat']}, Pasien {$row['nm_pasien']} Pada Tanggal {$row['tgl_perawatan']} Jam {$row['jam_rawat']}",
                        ],
                        'effectiveDateTime' => $dt,
                        'issued'            => $dt,
                        'valueQuantity'     => $vq,
                    ];
                    $this->sendFhir('POST', '/Observation', $payload, $ref, (string)$row['nm_pasien'], function (string $id) use ($tbl, $row, $st) {
                        $this->insertIgnore($tbl, ['no_rawat', 'tgl_perawatan', 'jam_rawat', 'status', 'id_observation'], [
                            $row['no_rawat'], $row['tgl_perawatan'], $row['jam_rawat'], $st, $id,
                        ]);
                    });
                }
            }
        }

        // B. Kesadaran (ACVPU)
        $kesadaranMap = [
            'Compos Mentis' => 'Alert',
            'Somnolence'    => 'Voice',
            'Sopor'         => 'Pain',
            'Coma'          => 'Unresponsive',
        ];
        foreach ($sources as $s) {
            if (!$this->shouldRunStatus($s['status'])) {
                continue;
            }
            if ($this->limitReached()) {
                return;
            }
            $src = $s['src'];
            $st = $s['status'];
            $sql = "SELECT reg_periksa.no_rawat, pasien.nm_pasien, pasien.no_ktp,
                           satu_sehat_encounter.id_encounter, pegawai.no_ktp AS ktppraktisi,
                           {$src}.tgl_perawatan, {$src}.jam_rawat, {$src}.kesadaran
                    FROM reg_periksa
                    INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
                    INNER JOIN satu_sehat_encounter ON satu_sehat_encounter.no_rawat = reg_periksa.no_rawat
                    INNER JOIN {$src} ON {$src}.no_rawat = reg_periksa.no_rawat
                    INNER JOIN pegawai ON {$src}.nip = pegawai.nik
                    LEFT JOIN satu_sehat_observationttvkesadaran t ON t.no_rawat = {$src}.no_rawat
                                    AND t.tgl_perawatan = {$src}.tgl_perawatan
                                    AND t.jam_rawat = {$src}.jam_rawat
                                    AND t.status = '{$st}'
                    WHERE {$src}.kesadaran <> '' AND {$src}.kesadaran IS NOT NULL
                      AND (t.id_observation IS NULL OR t.id_observation = '')
                      AND reg_periksa.tgl_registrasi BETWEEN ? AND ?";

            foreach ($this->queryRegRows($sql, 'ss', [$tgl1, $tgl2]) as $row) {
                if ($this->limitReached()) {
                    return;
                }
                $this->currentNoRawat = (string)$row['no_rawat'];
                $this->stats['found']++;
                $ref = "{$row['no_rawat']} (Kesadaran {$st})";
                $ihs = $this->resolveIhs((string)$row['no_ktp'], (string)$row['ktppraktisi'], $ref, (string)$row['nm_pasien'], '/Observation');
                if ($ihs === null) {
                    continue;
                }
                $dt = $this->isoDateTime($row['tgl_perawatan'], $row['jam_rawat']);
                $kesadaranText = $kesadaranMap[$row['kesadaran']] ?? $row['kesadaran'];
                $payload = [
                    'resourceType'         => 'Observation',
                    'status'               => 'final',
                    'category'             => [[
                        'coding' => [[
                            'system'  => 'http://terminology.hl7.org/CodeSystem/observation-category',
                            'code'    => 'exam',
                            'display' => 'Exam',
                        ]],
                    ]],
                    'code'                 => [
                        'coding' => [[
                            'system'  => 'http://snomed.info/sct',
                            'code'    => '1104441000000107',
                            'display' => 'ACVPU (Alert Confusion Voice Pain Unresponsive) scale score',
                        ]],
                    ],
                    'subject'              => ['reference' => 'Patient/' . $ihs['patient']],
                    'performer'            => [['reference' => 'Practitioner/' . $ihs['practitioner']]],
                    'encounter'            => [
                        'reference' => 'Encounter/' . $row['id_encounter'],
                        'display'   => "Pemeriksaan Fisik Kesadaran di {$s['tempat']}, Pasien {$row['nm_pasien']} Pada Tanggal {$row['tgl_perawatan']} Jam {$row['jam_rawat']}",
                    ],
                    'effectiveDateTime'    => $dt,
                    'issued'               => $dt,
                    'valueCodeableConcept' => ['text' => $kesadaranText],
                ];
                $this->sendFhir('POST', '/Observation', $payload, $ref, (string)$row['nm_pasien'], function (string $id) use ($row, $st) {
                    $this->insertIgnore('satu_sehat_observationttvkesadaran', ['no_rawat', 'tgl_perawatan', 'jam_rawat', 'status', 'id_observation'], [
                        $row['no_rawat'], $row['tgl_perawatan'], $row['jam_rawat'], $st, $id,
                    ]);
                });
            }
        }

        // C. Tensi (Sistole / Diastole)
        foreach ($sources as $s) {
            if (!$this->shouldRunStatus($s['status'])) {
                continue;
            }
            if ($this->limitReached()) {
                return;
            }
            $src = $s['src'];
            $st = $s['status'];
            $sql = "SELECT reg_periksa.no_rawat, pasien.nm_pasien, pasien.no_ktp,
                           satu_sehat_encounter.id_encounter, pegawai.no_ktp AS ktppraktisi,
                           {$src}.tgl_perawatan, {$src}.jam_rawat, {$src}.tensi
                    FROM reg_periksa
                    INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
                    INNER JOIN satu_sehat_encounter ON satu_sehat_encounter.no_rawat = reg_periksa.no_rawat
                    INNER JOIN {$src} ON {$src}.no_rawat = reg_periksa.no_rawat
                    INNER JOIN pegawai ON {$src}.nip = pegawai.nik
                    LEFT JOIN satu_sehat_observationttvtensi t ON t.no_rawat = {$src}.no_rawat
                                    AND t.tgl_perawatan = {$src}.tgl_perawatan
                                    AND t.jam_rawat = {$src}.jam_rawat
                                    AND t.status = '{$st}'
                    WHERE {$src}.tensi <> '' AND {$src}.tensi IS NOT NULL
                      AND (t.id_observation IS NULL OR t.id_observation = '')
                      AND reg_periksa.tgl_registrasi BETWEEN ? AND ?";

            foreach ($this->queryRegRows($sql, 'ss', [$tgl1, $tgl2]) as $row) {
                if ($this->limitReached()) {
                    return;
                }
                $this->currentNoRawat = (string)$row['no_rawat'];
                $this->stats['found']++;
                $ref = "{$row['no_rawat']} (Tensi {$st})";
                $parts = explode('/', (string)$row['tensi']);
                $sistole = isset($parts[0]) ? $this->toFloat($parts[0]) : null;
                $diastole = isset($parts[1]) ? $this->toFloat($parts[1]) : null;
                if ($sistole === null || $diastole === null || $sistole <= 0 || $diastole <= 0) {
                    $this->recordSkip($ref, (string)$row['nm_pasien'], "Format tensi tidak valid: '{$row['tensi']}'", '/Observation');
                    continue;
                }
                $ihs = $this->resolveIhs((string)$row['no_ktp'], (string)$row['ktppraktisi'], $ref, (string)$row['nm_pasien'], '/Observation');
                if ($ihs === null) {
                    continue;
                }
                $dt = $this->isoDateTime($row['tgl_perawatan'], $row['jam_rawat']);
                $payload = [
                    'resourceType'      => 'Observation',
                    'status'            => 'final',
                    'category'          => [[
                        'coding' => [[
                            'system'  => 'http://terminology.hl7.org/CodeSystem/observation-category',
                            'code'    => 'vital-signs',
                            'display' => 'Vital Signs',
                        ]],
                    ]],
                    'code'              => [
                        'coding' => [[
                            'system'  => 'http://loinc.org',
                            'code'    => '35094-2',
                            'display' => 'Blood pressure panel',
                        ]],
                        'text' => 'Blood pressure systolic & diastolic',
                    ],
                    'subject'           => ['reference' => 'Patient/' . $ihs['patient']],
                    'performer'         => [['reference' => 'Practitioner/' . $ihs['practitioner']]],
                    'encounter'         => [
                        'reference' => 'Encounter/' . $row['id_encounter'],
                        'display'   => "Pemeriksaan Fisik Tensi di {$s['tempat']}, Pasien {$row['nm_pasien']} Pada Tanggal {$row['tgl_perawatan']} Jam {$row['jam_rawat']}",
                    ],
                    'effectiveDateTime' => $dt,
                    'issued'            => $dt,
                    'component'         => [
                        [
                            'code'          => [
                                'coding' => [[
                                    'system'  => 'http://loinc.org',
                                    'code'    => '8480-6',
                                    'display' => 'Systolic blood pressure',
                                ]],
                            ],
                            'valueQuantity' => [
                                'value'  => $sistole,
                                'unit'   => 'mmHg',
                                'system' => 'http://unitsofmeasure.org',
                                'code'   => 'mm[Hg]',
                            ],
                        ],
                        [
                            'code'          => [
                                'coding' => [[
                                    'system'  => 'http://loinc.org',
                                    'code'    => '8462-4',
                                    'display' => 'Diastolic blood pressure',
                                ]],
                            ],
                            'valueQuantity' => [
                                'value'  => $diastole,
                                'unit'   => 'mmHg',
                                'system' => 'http://unitsofmeasure.org',
                                'code'   => 'mm[Hg]',
                            ],
                        ],
                    ],
                ];
                $this->sendFhir('POST', '/Observation', $payload, $ref, (string)$row['nm_pasien'], function (string $id) use ($row, $st) {
                    $this->insertIgnore('satu_sehat_observationttvtensi', ['no_rawat', 'tgl_perawatan', 'jam_rawat', 'status', 'id_observation'], [
                        $row['no_rawat'], $row['tgl_perawatan'], $row['jam_rawat'], $st, $id,
                    ]);
                });
            }
        }
    }

    /**
     * Modul 4: condition (Diagnosa ICD-10)
     */
    public function runCondition(string $tgl1, string $tgl2): void
    {
        $sql = "SELECT reg_periksa.tgl_registrasi, reg_periksa.jam_reg, reg_periksa.no_rawat,
                       pasien.nm_pasien, pasien.no_ktp, diagnosa_pasien.status,
                       CONCAT(reg_periksa.tgl_registrasi, ' ', reg_periksa.jam_reg) AS pulang,
                       satu_sehat_encounter.id_encounter, diagnosa_pasien.kd_penyakit, penyakit.nm_penyakit
                FROM reg_periksa
                INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
                INNER JOIN satu_sehat_encounter ON satu_sehat_encounter.no_rawat = reg_periksa.no_rawat
                INNER JOIN diagnosa_pasien ON diagnosa_pasien.no_rawat = reg_periksa.no_rawat
                INNER JOIN penyakit ON diagnosa_pasien.kd_penyakit = penyakit.kd_penyakit
                LEFT JOIN satu_sehat_condition ON satu_sehat_condition.no_rawat = diagnosa_pasien.no_rawat
                                              AND satu_sehat_condition.kd_penyakit = diagnosa_pasien.kd_penyakit
                                              AND satu_sehat_condition.status = diagnosa_pasien.status
                WHERE (satu_sehat_condition.id_condition IS NULL OR satu_sehat_condition.id_condition = '')
                  AND reg_periksa.tgl_registrasi BETWEEN ? AND ?";

        foreach ($this->queryRegRows($sql, 'ss', [$tgl1, $tgl2]) as $row) {
            if ($this->limitReached()) {
                break;
            }
            $this->currentNoRawat = (string)$row['no_rawat'];
            $this->stats['found']++;
            $ref = "{$row['no_rawat']} ({$row['kd_penyakit']})";
            $ihs = $this->resolveIhs((string)$row['no_ktp'], null, $ref, (string)$row['nm_pasien'], '/Condition');
            if ($ihs === null) {
                continue;
            }
            $payload = [
                'resourceType'   => 'Condition',
                'clinicalStatus' => [
                    'coding' => [[
                        'system'  => 'http://terminology.hl7.org/CodeSystem/condition-clinical',
                        'code'    => 'active',
                        'display' => 'Active',
                    ]],
                ],
                'category'       => [[
                    'coding' => [[
                        'system'  => 'http://terminology.hl7.org/CodeSystem/condition-category',
                        'code'    => 'encounter-diagnosis',
                        'display' => 'Encounter Diagnosis',
                    ]],
                ]],
                'code'           => [
                    'coding' => [[
                        'system'  => 'http://hl7.org/fhir/sid/icd-10',
                        'code'    => $row['kd_penyakit'],
                        'display' => $row['nm_penyakit'],
                    ]],
                ],
                'subject'        => [
                    'reference' => 'Patient/' . $ihs['patient'],
                    'display'   => $row['nm_pasien'],
                ],
                'encounter'      => [
                    'reference' => 'Encounter/' . $row['id_encounter'],
                    'display'   => "Diagnosa pasien {$row['nm_pasien']} selama kunjungan/dirawat dari tanggal {$row['tgl_registrasi']} {$row['jam_reg']} sampai {$row['pulang']}",
                ],
            ];
            $this->sendFhir('POST', '/Condition', $payload, $ref, (string)$row['nm_pasien'], function (string $id) use ($row) {
                $this->insertIgnore('satu_sehat_condition', ['no_rawat', 'kd_penyakit', 'status', 'id_condition'], [
                    $row['no_rawat'], $row['kd_penyakit'], $row['status'], $id,
                ]);
            });
        }
    }

    /**
     * Modul 5: prosedur (ICD-9-CM)
     */
    public function runProsedur(string $tgl1, string $tgl2): void
    {
        $sql = "SELECT reg_periksa.tgl_registrasi, reg_periksa.jam_reg, reg_periksa.no_rawat,
                       pasien.nm_pasien, pasien.no_ktp, prosedur_pasien.status,
                       CONCAT(reg_periksa.tgl_registrasi, 'T', reg_periksa.jam_reg, '+07:00') AS pulang,
                       satu_sehat_encounter.id_encounter, prosedur_pasien.kode, icd9.deskripsi_panjang
                FROM reg_periksa
                INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
                INNER JOIN satu_sehat_encounter ON satu_sehat_encounter.no_rawat = reg_periksa.no_rawat
                INNER JOIN prosedur_pasien ON prosedur_pasien.no_rawat = reg_periksa.no_rawat
                INNER JOIN icd9 ON prosedur_pasien.kode = icd9.kode
                LEFT JOIN satu_sehat_procedure ON satu_sehat_procedure.no_rawat = prosedur_pasien.no_rawat
                                              AND satu_sehat_procedure.kode = prosedur_pasien.kode
                                              AND satu_sehat_procedure.status = prosedur_pasien.status
                WHERE (satu_sehat_procedure.id_procedure IS NULL OR satu_sehat_procedure.id_procedure = '')
                  AND reg_periksa.tgl_registrasi BETWEEN ? AND ?";

        foreach ($this->queryRegRows($sql, 'ss', [$tgl1, $tgl2]) as $row) {
            if ($this->limitReached()) {
                break;
            }
            $this->currentNoRawat = (string)$row['no_rawat'];
            $this->stats['found']++;
            $ref = "{$row['no_rawat']} ({$row['kode']})";
            $ihs = $this->resolveIhs((string)$row['no_ktp'], null, $ref, (string)$row['nm_pasien'], '/Procedure');
            if ($ihs === null) {
                continue;
            }
            $start = $this->isoDateTime($row['tgl_registrasi'], $row['jam_reg']);
            $end = $row['pulang'] ?: $start;
            $payload = [
                'resourceType'    => 'Procedure',
                'status'          => 'completed',
                'category'        => [
                    'coding' => [[
                        'system'  => 'http://snomed.info/sct',
                        'code'    => '103693007',
                        'display' => 'Diagnostic procedure',
                    ]],
                    'text' => 'Diagnostic procedure',
                ],
                'code'            => [
                    'coding' => [[
                        'system'  => 'http://hl7.org/fhir/sid/icd-9-cm',
                        'code'    => $row['kode'],
                        'display' => $row['deskripsi_panjang'],
                    ]],
                ],
                'subject'         => [
                    'reference' => 'Patient/' . $ihs['patient'],
                    'display'   => $row['nm_pasien'],
                ],
                'encounter'       => [
                    'reference' => 'Encounter/' . $row['id_encounter'],
                    'display'   => "Prosedur kepada {$row['nm_pasien']} selama kunjungan/dirawat dari tanggal {$start} sampai {$end}",
                ],
                'performedPeriod' => ['start' => $start, 'end' => $end],
            ];
            $this->sendFhir('POST', '/Procedure', $payload, $ref, (string)$row['nm_pasien'], function (string $id) use ($row) {
                $this->insertIgnore('satu_sehat_procedure', ['no_rawat', 'kode', 'status', 'id_procedure'], [
                    $row['no_rawat'], $row['kode'], $row['status'], $id,
                ]);
            });
        }
    }

    /**
     * Modul 6: clinicalimpression (Ralan & Ranap)
     */
    public function runClinicalImpression(string $tgl1, string $tgl2): void
    {
        $sources = [
            ['src' => 'pemeriksaan_ralan', 'status' => 'Ralan'],
            ['src' => 'pemeriksaan_ranap', 'status' => 'Ranap'],
        ];

        foreach ($sources as $s) {
            if (!$this->shouldRunStatus($s['status'])) {
                continue;
            }
            $src = $s['src'];
            $st = $s['status'];
            $sql = "SELECT reg_periksa.no_rawat, pasien.nm_pasien, pasien.no_ktp,
                           satu_sehat_encounter.id_encounter, pegawai.no_ktp AS ktppraktisi,
                           {$src}.tgl_perawatan, {$src}.jam_rawat, {$src}.penilaian, {$src}.keluhan, {$src}.pemeriksaan,
                           satu_sehat_condition.kd_penyakit, penyakit.nm_penyakit, satu_sehat_condition.id_condition
                    FROM reg_periksa
                    INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
                    INNER JOIN satu_sehat_encounter ON satu_sehat_encounter.no_rawat = reg_periksa.no_rawat
                    INNER JOIN satu_sehat_condition ON satu_sehat_condition.no_rawat = reg_periksa.no_rawat
                                                   AND satu_sehat_condition.status = '{$st}'
                    INNER JOIN penyakit ON penyakit.kd_penyakit = satu_sehat_condition.kd_penyakit
                    INNER JOIN {$src} ON {$src}.no_rawat = reg_periksa.no_rawat
                    INNER JOIN pegawai ON {$src}.nip = pegawai.nik
                    LEFT JOIN satu_sehat_clinicalimpression ci ON ci.no_rawat = {$src}.no_rawat
                                    AND ci.tgl_perawatan = {$src}.tgl_perawatan
                                    AND ci.jam_rawat = {$src}.jam_rawat
                                    AND ci.status = '{$st}'
                    WHERE {$src}.penilaian <> '' AND {$src}.penilaian IS NOT NULL
                      AND (ci.id_clinicalimpression IS NULL OR ci.id_clinicalimpression = '')
                      AND reg_periksa.tgl_registrasi BETWEEN ? AND ?";

            foreach ($this->queryRegRows($sql, 'ss', [$tgl1, $tgl2]) as $row) {
                if ($this->limitReached()) {
                    return;
                }
                $this->currentNoRawat = (string)$row['no_rawat'];
                $this->stats['found']++;
                $ref = "{$row['no_rawat']} ({$st} {$row['tgl_perawatan']})";
                $ihs = $this->resolveIhs((string)$row['no_ktp'], (string)$row['ktppraktisi'], $ref, (string)$row['nm_pasien'], '/ClinicalImpression');
                if ($ihs === null) {
                    continue;
                }
                $dt = $this->isoDateTime($row['tgl_perawatan'], $row['jam_rawat']);
                $desc = $this->cleanText(($row['keluhan'] ?? '') . ', ' . ($row['pemeriksaan'] ?? ''));
                $payload = [
                    'resourceType'            => 'ClinicalImpression',
                    'status'                  => 'completed',
                    'description'             => $desc,
                    'subject'                 => ['reference' => 'Patient/' . $ihs['patient']],
                    'encounter'               => ['reference' => 'Encounter/' . $row['id_encounter']],
                    'effectiveDateTime'       => $dt,
                    'date'                    => $dt,
                    'assessor'                => ['reference' => 'Practitioner/' . $ihs['practitioner']],
                    'summary'                 => $this->cleanText($row['penilaian']),
                    'finding'                 => [[
                        'itemCodeableConcept' => [
                            'coding' => [[
                                'system'  => 'http://hl7.org/fhir/sid/icd-10',
                                'code'    => $row['kd_penyakit'],
                                'display' => $row['nm_penyakit'],
                            ]],
                        ],
                        'itemReference' => ['reference' => 'Condition/' . $row['id_condition']],
                    ]],
                    'prognosisCodeableConcept' => [[
                        'coding' => [[
                            'system'  => 'http://terminology.kemkes.go.id/CodeSystem/clinical-term',
                            'code'    => 'PR000001',
                            'display' => 'Prognosis',
                        ]],
                    ]],
                ];
                $this->sendFhir('POST', '/ClinicalImpression', $payload, $ref, (string)$row['nm_pasien'], function (string $id) use ($row, $st) {
                    $this->insertIgnore('satu_sehat_clinicalimpression', ['no_rawat', 'tgl_perawatan', 'jam_rawat', 'status', 'id_clinicalimpression'], [
                        $row['no_rawat'], $row['tgl_perawatan'], $row['jam_rawat'], $st, $id,
                    ]);
                });
            }
        }
    }

    /**
     * Modul 7: careplan (Rencana Perawatan / RTL - Ralan & Ranap)
     */
    public function runCarePlan(string $tgl1, string $tgl2): void
    {
        $sources = [
            ['src' => 'pemeriksaan_ralan', 'status' => 'Ralan', 'code' => '736271009', 'display' => 'Outpatient care plan'],
            ['src' => 'pemeriksaan_ranap', 'status' => 'Ranap', 'code' => '736353004', 'display' => 'Inpatient care plan'],
        ];
        $orgId = $this->client->getOrgId();

        foreach ($sources as $s) {
            if (!$this->shouldRunStatus($s['status'])) {
                continue;
            }
            $src = $s['src'];
            $st = $s['status'];
            $sql = "SELECT reg_periksa.tgl_registrasi, reg_periksa.jam_reg, reg_periksa.no_rawat,
                           pasien.nm_pasien, pasien.no_ktp, satu_sehat_encounter.id_encounter,
                           {$src}.rtl, pegawai.nama, pegawai.no_ktp AS ktppraktisi,
                           {$src}.tgl_perawatan, {$src}.jam_rawat
                    FROM reg_periksa
                    INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
                    INNER JOIN satu_sehat_encounter ON satu_sehat_encounter.no_rawat = reg_periksa.no_rawat
                    INNER JOIN {$src} ON {$src}.no_rawat = reg_periksa.no_rawat
                    INNER JOIN pegawai ON {$src}.nip = pegawai.nik
                    LEFT JOIN satu_sehat_careplan cp ON cp.no_rawat = {$src}.no_rawat
                                    AND cp.tgl_perawatan = {$src}.tgl_perawatan
                                    AND cp.jam_rawat = {$src}.jam_rawat
                                    AND cp.status = '{$st}'
                    WHERE {$src}.rtl <> '' AND {$src}.rtl IS NOT NULL
                      AND (cp.id_careplan IS NULL OR cp.id_careplan = '')
                      AND reg_periksa.tgl_registrasi BETWEEN ? AND ?";

            foreach ($this->queryRegRows($sql, 'ss', [$tgl1, $tgl2]) as $row) {
                if ($this->limitReached()) {
                    return;
                }
                $this->currentNoRawat = (string)$row['no_rawat'];
                $this->stats['found']++;
                $ref = "{$row['no_rawat']} ({$st} {$row['tgl_perawatan']})";
                $ihs = $this->resolveIhs((string)$row['no_ktp'], (string)$row['ktppraktisi'], $ref, (string)$row['nm_pasien'], '/CarePlan');
                if ($ihs === null) {
                    continue;
                }
                $payload = [
                    'resourceType' => 'CarePlan',
                    'identifier'   => [[
                        'system' => 'http://sys-ids.kemkes.go.id/careplan/' . $orgId,
                        'value'  => $row['no_rawat'],
                    ]],
                    'title'        => 'Instruksi Medik dan Keperawatan Pasien',
                    'status'       => 'active',
                    'category'     => [[
                        'coding' => [[
                            'system'  => 'http://snomed.info/sct',
                            'code'    => $s['code'],
                            'display' => $s['display'],
                        ]],
                    ]],
                    'intent'       => 'plan',
                    'description'  => $this->cleanText($row['rtl']),
                    'subject'      => [
                        'reference' => 'Patient/' . $ihs['patient'],
                        'display'   => $row['nm_pasien'],
                    ],
                    'encounter'    => [
                        'reference' => 'Encounter/' . $row['id_encounter'],
                        'display'   => "Kunjungan {$row['nm_pasien']} pada tanggal {$row['tgl_registrasi']} dengan nomor kunjungan {$row['no_rawat']}",
                    ],
                    'created'      => $this->isoDateTime($row['tgl_perawatan'], $row['jam_rawat']),
                    'author'       => [
                        'reference' => 'Practitioner/' . $ihs['practitioner'],
                        'display'   => $row['nama'],
                    ],
                ];
                $this->sendFhir('POST', '/CarePlan', $payload, $ref, (string)$row['nm_pasien'], function (string $id) use ($row, $st) {
                    $this->insertIgnore('satu_sehat_careplan', ['no_rawat', 'tgl_perawatan', 'jam_rawat', 'status', 'id_careplan'], [
                        $row['no_rawat'], $row['tgl_perawatan'], $row['jam_rawat'], $st, $id,
                    ]);
                });
            }
        }
    }

    /**
     * Modul 8: dietgizi (ADIME Gizi + Asuhan Gizi -> Composition Discharge Diet)
     * - Membaca dari catatan_adime_gizi (kolom instruksi) DAN asuhan_gizi (kolom intervensi_gizi)
     * - Filter tanggal mencakup tgl_registrasi ATAU tanggal input gizi agar pasien Ranap tetap terjaring
     * - Fallback author ke DPJP jika NIK Ahli Gizi (nip) belum 16 digit
     */
    public function runDietGizi(string $tgl1, string $tgl2): void
    {
        $orgId = $this->client->getOrgId();

        // Sumber 1: catatan_adime_gizi
        $sqlAdime = "SELECT reg_periksa.tgl_registrasi, reg_periksa.jam_reg, reg_periksa.no_rawat,
                            pasien.nm_pasien, pasien.no_ktp, satu_sehat_encounter.id_encounter,
                            catatan_adime_gizi.instruksi AS isi_diet,
                            IFNULL(catatan_adime_gizi.intervensi, '') AS intervensi_extra,
                            IFNULL(peg_nip.nama, '') AS nm_petugas, IFNULL(peg_nip.no_ktp, '') AS ktp_petugas,
                            IFNULL(peg_dok.nama, '') AS nm_dokter, IFNULL(peg_dok.no_ktp, '') AS ktp_dokter,
                            catatan_adime_gizi.tanggal AS tgl_simpan
                     FROM reg_periksa
                     INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
                     INNER JOIN satu_sehat_encounter ON satu_sehat_encounter.no_rawat = reg_periksa.no_rawat
                     INNER JOIN catatan_adime_gizi ON catatan_adime_gizi.no_rawat = reg_periksa.no_rawat
                     LEFT JOIN pegawai peg_nip ON catatan_adime_gizi.nip = peg_nip.nik
                     LEFT JOIN pegawai peg_dok ON reg_periksa.kd_dokter = peg_dok.nik
                     LEFT JOIN satu_sehat_diet ON satu_sehat_diet.no_rawat = catatan_adime_gizi.no_rawat
                                              AND satu_sehat_diet.tanggal = catatan_adime_gizi.tanggal
                     WHERE catatan_adime_gizi.instruksi <> '' AND catatan_adime_gizi.instruksi IS NOT NULL
                       AND (satu_sehat_diet.id_diet IS NULL OR satu_sehat_diet.id_diet = '')
                       AND (reg_periksa.tgl_registrasi BETWEEN ? AND ? OR DATE(catatan_adime_gizi.tanggal) BETWEEN ? AND ?)";

        // Sumber 2: asuhan_gizi (tanggal bertipe DATE -> disimpan sebagai 'YYYY-MM-DD 00:00:00' di satu_sehat_diet)
        $sqlAsuhan = "SELECT reg_periksa.tgl_registrasi, reg_periksa.jam_reg, reg_periksa.no_rawat,
                             pasien.nm_pasien, pasien.no_ktp, satu_sehat_encounter.id_encounter,
                             asuhan_gizi.intervensi_gizi AS isi_diet,
                             IFNULL(asuhan_gizi.diagnosis, '') AS intervensi_extra,
                             IFNULL(peg_nip.nama, '') AS nm_petugas, IFNULL(peg_nip.no_ktp, '') AS ktp_petugas,
                             IFNULL(peg_dok.nama, '') AS nm_dokter, IFNULL(peg_dok.no_ktp, '') AS ktp_dokter,
                             CONCAT(asuhan_gizi.tanggal, ' 00:00:00') AS tgl_simpan
                      FROM reg_periksa
                      INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
                      INNER JOIN satu_sehat_encounter ON satu_sehat_encounter.no_rawat = reg_periksa.no_rawat
                      INNER JOIN asuhan_gizi ON asuhan_gizi.no_rawat = reg_periksa.no_rawat
                      LEFT JOIN pegawai peg_nip ON asuhan_gizi.nip = peg_nip.nik
                      LEFT JOIN pegawai peg_dok ON reg_periksa.kd_dokter = peg_dok.nik
                      LEFT JOIN satu_sehat_diet ON satu_sehat_diet.no_rawat = asuhan_gizi.no_rawat
                                               AND satu_sehat_diet.tanggal = CONCAT(asuhan_gizi.tanggal, ' 00:00:00')
                      WHERE asuhan_gizi.intervensi_gizi <> '' AND asuhan_gizi.intervensi_gizi IS NOT NULL
                        AND (satu_sehat_diet.id_diet IS NULL OR satu_sehat_diet.id_diet = '')
                        AND (reg_periksa.tgl_registrasi BETWEEN ? AND ? OR asuhan_gizi.tanggal BETWEEN ? AND ?)";

        foreach ([['ADIME', $sqlAdime], ['AsuhanGizi', $sqlAsuhan]] as [$label, $sql]) {
            foreach ($this->queryRegRows($sql, 'ssss', [$tgl1, $tgl2, $tgl1, $tgl2]) as $row) {
                if ($this->limitReached()) {
                    return;
                }
                $this->currentNoRawat = (string)$row['no_rawat'];
                $this->stats['found']++;
                $ref = "{$row['no_rawat']} ({$label} {$row['tgl_simpan']})";

                $ktpNip = trim((string)$row['ktp_petugas']);
                $ktpDok = trim((string)$row['ktp_dokter']);
                if (preg_match('/^\d{16}$/', $ktpNip)) {
                    $ktpAuthor = $ktpNip;
                    $nmAuthor = (string)$row['nm_petugas'];
                } else {
                    $ktpAuthor = $ktpDok;
                    $nmAuthor = (string)$row['nm_dokter'];
                }

                $ihs = $this->resolveIhs((string)$row['no_ktp'], $ktpAuthor, $ref, (string)$row['nm_pasien'], '/Composition');
                if ($ihs === null) {
                    continue;
                }

                $isoTgl = str_replace(' ', 'T', trim((string)$row['tgl_simpan'])) . '+07:00';
                $divText = trim((string)$row['isi_diet']);
                if ($label === 'AsuhanGizi' && trim((string)$row['intervensi_extra']) !== '') {
                    $divText = "Intervensi Gizi: {$divText}\nDiagnosis Gizi: " . trim((string)$row['intervensi_extra']);
                }

                $payload = [
                    'resourceType' => 'Composition',
                    'identifier'   => [
                        'system' => 'http://sys-ids.kemkes.go.id/composition/' . $orgId,
                        'value'  => $row['no_rawat'],
                    ],
                    'status'       => 'final',
                    'type'         => [
                        'coding' => [[
                            'system'  => 'http://loinc.org',
                            'code'    => '18842-5',
                            'display' => 'Discharge summary',
                        ]],
                    ],
                    'category'     => [[
                        'coding' => [[
                            'system'  => 'http://loinc.org',
                            'code'    => 'LP173421-1',
                            'display' => 'Report',
                        ]],
                    ]],
                    'subject'      => [
                        'reference' => 'Patient/' . $ihs['patient'],
                        'display'   => $row['nm_pasien'],
                    ],
                    'encounter'    => [
                        'reference' => 'Encounter/' . $row['id_encounter'],
                        'display'   => "Kunjungan {$row['nm_pasien']} pada tanggal {$row['tgl_registrasi']} dengan nomor kunjungan {$row['no_rawat']}",
                    ],
                    'date'         => $isoTgl,
                    'author'       => [[
                        'reference' => 'Practitioner/' . $ihs['practitioner'],
                        'display'   => $nmAuthor,
                    ]],
                    'title'        => ($label === 'AsuhanGizi') ? 'Asuhan Gizi & Diet' : 'Modul Gizi',
                    'custodian'    => ['reference' => 'Organization/' . $orgId],
                    'section'      => [[
                        'code' => [
                            'coding' => [[
                                'system'  => 'http://loinc.org',
                                'code'    => '42344-2',
                                'display' => 'Discharge diet (narrative)',
                            ]],
                        ],
                        'text' => [
                            'status' => 'additional',
                            'div'    => $this->cleanText($divText),
                        ],
                    ]],
                ];
                $this->sendFhir('POST', '/Composition', $payload, $ref, (string)$row['nm_pasien'], function (string $id) use ($row) {
                    $this->insertIgnore('satu_sehat_diet', ['no_rawat', 'tanggal', 'id_diet'], [
                        $row['no_rawat'], $row['tgl_simpan'], $id,
                    ]);
                });
            }
        }
    }

    /**
     * Modul 8b: nutritionorder (ADIME Gizi + Asuhan Gizi -> NutritionOrder)
     * - Terpisah dari dietgizi (Composition), hasil tersimpan di tabel MySQL satu_sehat_nutritionorder
     * - Deteksi otomatis tipe diet SNOMED-CT dari teks intervensi/instruksi gizi
     */
    public function runNutritionOrder(string $tgl1, string $tgl2): void
    {
        $sqlAdime = "SELECT reg_periksa.tgl_registrasi, reg_periksa.jam_reg, reg_periksa.no_rawat,
                            pasien.nm_pasien, pasien.no_ktp, satu_sehat_encounter.id_encounter,
                            catatan_adime_gizi.instruksi AS isi_diet,
                            IFNULL(catatan_adime_gizi.intervensi, '') AS intervensi_extra,
                            IFNULL(peg_nip.nama, '') AS nm_petugas, IFNULL(peg_nip.no_ktp, '') AS ktp_petugas,
                            IFNULL(peg_dok.nama, '') AS nm_dokter, IFNULL(peg_dok.no_ktp, '') AS ktp_dokter,
                            catatan_adime_gizi.tanggal AS tgl_simpan
                     FROM reg_periksa
                     INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
                     INNER JOIN satu_sehat_encounter ON satu_sehat_encounter.no_rawat = reg_periksa.no_rawat
                     INNER JOIN catatan_adime_gizi ON catatan_adime_gizi.no_rawat = reg_periksa.no_rawat
                     LEFT JOIN pegawai peg_nip ON catatan_adime_gizi.nip = peg_nip.nik
                     LEFT JOIN pegawai peg_dok ON reg_periksa.kd_dokter = peg_dok.nik
                     LEFT JOIN satu_sehat_nutritionorder sno ON sno.no_rawat = catatan_adime_gizi.no_rawat
                                                            AND sno.tanggal = catatan_adime_gizi.tanggal
                     WHERE catatan_adime_gizi.instruksi <> '' AND catatan_adime_gizi.instruksi IS NOT NULL
                       AND (sno.id_nutritionorder IS NULL OR sno.id_nutritionorder = '')
                       AND (reg_periksa.tgl_registrasi BETWEEN ? AND ? OR DATE(catatan_adime_gizi.tanggal) BETWEEN ? AND ?)";

        $sqlAsuhan = "SELECT reg_periksa.tgl_registrasi, reg_periksa.jam_reg, reg_periksa.no_rawat,
                             pasien.nm_pasien, pasien.no_ktp, satu_sehat_encounter.id_encounter,
                             asuhan_gizi.intervensi_gizi AS isi_diet,
                             IFNULL(asuhan_gizi.diagnosis, '') AS intervensi_extra,
                             IFNULL(peg_nip.nama, '') AS nm_petugas, IFNULL(peg_nip.no_ktp, '') AS ktp_petugas,
                             IFNULL(peg_dok.nama, '') AS nm_dokter, IFNULL(peg_dok.no_ktp, '') AS ktp_dokter,
                             CONCAT(asuhan_gizi.tanggal, ' 00:00:00') AS tgl_simpan
                      FROM reg_periksa
                      INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
                      INNER JOIN satu_sehat_encounter ON satu_sehat_encounter.no_rawat = reg_periksa.no_rawat
                      INNER JOIN asuhan_gizi ON asuhan_gizi.no_rawat = reg_periksa.no_rawat
                      LEFT JOIN pegawai peg_nip ON asuhan_gizi.nip = peg_nip.nik
                      LEFT JOIN pegawai peg_dok ON reg_periksa.kd_dokter = peg_dok.nik
                      LEFT JOIN satu_sehat_nutritionorder sno ON sno.no_rawat = asuhan_gizi.no_rawat
                                                             AND sno.tanggal = CONCAT(asuhan_gizi.tanggal, ' 00:00:00')
                      WHERE asuhan_gizi.intervensi_gizi <> '' AND asuhan_gizi.intervensi_gizi IS NOT NULL
                        AND (sno.id_nutritionorder IS NULL OR sno.id_nutritionorder = '')
                        AND (reg_periksa.tgl_registrasi BETWEEN ? AND ? OR asuhan_gizi.tanggal BETWEEN ? AND ?)";

        foreach ([['ADIME', $sqlAdime], ['AsuhanGizi', $sqlAsuhan]] as [$label, $sql]) {
            foreach ($this->queryRegRows($sql, 'ssss', [$tgl1, $tgl2, $tgl1, $tgl2]) as $row) {
                if ($this->limitReached()) {
                    return;
                }

                $this->currentNoRawat = (string)$row['no_rawat'];
                $this->stats['found']++;
                $ref = "{$row['no_rawat']} ({$label} NO {$row['tgl_simpan']})";

                $ktpNip = trim((string)$row['ktp_petugas']);
                $ktpDok = trim((string)$row['ktp_dokter']);
                if (preg_match('/^\d{16}$/', $ktpNip)) {
                    $ktpOrd = $ktpNip;
                    $nmOrd = (string)$row['nm_petugas'];
                } else {
                    $ktpOrd = $ktpDok;
                    $nmOrd = (string)$row['nm_dokter'];
                }

                $ihs = $this->resolveIhs((string)$row['no_ktp'], $ktpOrd, $ref, (string)$row['nm_pasien'], '/NutritionOrder');
                if ($ihs === null) {
                    continue;
                }

                $isoTgl = str_replace(' ', 'T', trim((string)$row['tgl_simpan'])) . '+07:00';
                $instruction = trim((string)preg_replace('/\s+/', ' ', (string)$row['isi_diet']));
                $snomed = self::detectSnomedDiet((string)$row['isi_diet'] . ' ' . (string)$row['intervensi_extra']);

                $payload = [
                    'resourceType' => 'NutritionOrder',
                    'status'       => 'active',
                    'intent'       => 'order',
                    'patient'      => [
                        'reference' => 'Patient/' . $ihs['patient'],
                        'display'   => (string)$row['nm_pasien'],
                    ],
                    'encounter'    => ['reference' => 'Encounter/' . $row['id_encounter']],
                    'dateTime'     => $isoTgl,
                    'orderer'      => [
                        'reference' => 'Practitioner/' . $ihs['practitioner'],
                        'display'   => $nmOrd,
                    ],
                    'oralDiet'     => [
                        'type' => [[
                            'coding' => [[
                                'system'  => 'http://snomed.info/sct',
                                'code'    => $snomed['code'],
                                'display' => $snomed['display'],
                            ]],
                        ]],
                        'instruction' => $instruction,
                    ],
                ];

                $noRawat = (string)$row['no_rawat'];
                $tglSimpan = (string)$row['tgl_simpan'];
                $this->sendFhir('POST', '/NutritionOrder', $payload, $ref, (string)$row['nm_pasien'], function (string $id) use ($noRawat, $tglSimpan) {
                    $this->insertIgnore('satu_sehat_nutritionorder', ['no_rawat', 'tanggal', 'id_nutritionorder'], [
                        $noRawat, $tglSimpan, $id,
                    ]);
                });
            }
        }
    }

    public static function detectSnomedDiet(string $text): array
    {
        $t = mb_strtolower($text);
        if (preg_match('/\b(cair|ngt|nephrisol|enteral|sonde)\b/i', $t)) {
            return ['code' => '437401000124100', 'display' => 'Liquid diet'];
        }
        if (preg_match('/\b(rprg|rendah protein|rp\b|ginjal|ckd)\b/i', $t)) {
            return ['code' => '437051000124101', 'display' => 'Low protein diet'];
        }
        if (preg_match('/\b(dm|dmdjrg|diabetes|diabetik|rendah gula)\b/i', $t)) {
            return ['code' => '160670007', 'display' => 'Diabetic diet'];
        }
        if (preg_match('/\b(djrg|rg\b|rendah garam|hipertensi|stroke|jantung)\b/i', $t)) {
            return ['code' => '438131005', 'display' => 'Low sodium diet'];
        }
        if (preg_match('/\b(lunak|bubur|bbrg|bb\b|dl\b|etpt)\b/i', $t)) {
            return ['code' => '437421000124105', 'display' => 'Soft diet'];
        }
        return ['code' => '435801000124108', 'display' => 'General healthful diet'];
    }

    /**
     * Modul 9: vaksin (Imunisasi -> Immunization)
     * Membaca dari detail_pemberian_obat + satu_sehat_mapping_vaksin.
     * - aturan_pakai bersifat opsional (LEFT JOIN, default dosis = 1)
     * - no_batch bersifat opsional (lotNumber & expirationDate hanya dikirim jika valid)
     * - Lokasi mendukung ralan (satu_sehat_mapping_lokasi_ralan) & fallback ranap (satu_sehat_mapping_lokasi_ranap)
     */
    public function runVaksin(string $tgl1, string $tgl2): void
    {
        $sql = "SELECT reg_periksa.no_rawat, pasien.nm_pasien, pasien.no_ktp,
                       satu_sehat_encounter.id_encounter,
                       satu_sehat_mapping_vaksin.vaksin_code, satu_sehat_mapping_vaksin.vaksin_system,
                       satu_sehat_mapping_vaksin.kode_brng, satu_sehat_mapping_vaksin.vaksin_display,
                       satu_sehat_mapping_vaksin.route_code, satu_sehat_mapping_vaksin.route_system,
                       satu_sehat_mapping_vaksin.route_display, satu_sehat_mapping_vaksin.dose_quantity_code,
                       satu_sehat_mapping_vaksin.dose_quantity_system, satu_sehat_mapping_vaksin.dose_quantity_unit,
                       detail_pemberian_obat.no_batch, detail_pemberian_obat.tgl_perawatan,
                       detail_pemberian_obat.jam, detail_pemberian_obat.jml, detail_pemberian_obat.no_faktur,
                       IFNULL(aturan_pakai.aturan, '') AS aturan,
                       COALESCE(
                           NULLIF(ml.id_lokasi_satusehat, ''),
                           (SELECT mlr.id_lokasi_satusehat
                            FROM kamar_inap ki
                            INNER JOIN satu_sehat_mapping_lokasi_ranap mlr ON mlr.kd_kamar = ki.kd_kamar
                            WHERE ki.no_rawat = reg_periksa.no_rawat
                            ORDER BY ki.tgl_masuk DESC, ki.jam_masuk DESC
                            LIMIT 1),
                           ''
                       ) AS id_lokasi_satusehat,
                       IFNULL(poliklinik.nm_poli, '') AS nm_poli,
                       pegawai.nama AS nm_dokter,
                       pegawai.no_ktp AS ktppraktisi
                FROM reg_periksa
                INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
                INNER JOIN satu_sehat_encounter ON satu_sehat_encounter.no_rawat = reg_periksa.no_rawat
                INNER JOIN detail_pemberian_obat ON detail_pemberian_obat.no_rawat = reg_periksa.no_rawat
                INNER JOIN satu_sehat_mapping_vaksin ON satu_sehat_mapping_vaksin.kode_brng = detail_pemberian_obat.kode_brng
                INNER JOIN pegawai ON reg_periksa.kd_dokter = pegawai.nik
                LEFT JOIN aturan_pakai ON aturan_pakai.tgl_perawatan = detail_pemberian_obat.tgl_perawatan
                                      AND aturan_pakai.jam = detail_pemberian_obat.jam
                                      AND aturan_pakai.no_rawat = detail_pemberian_obat.no_rawat
                                      AND aturan_pakai.kode_brng = detail_pemberian_obat.kode_brng
                LEFT JOIN satu_sehat_mapping_lokasi_ralan ml ON ml.kd_poli = reg_periksa.kd_poli
                LEFT JOIN poliklinik ON poliklinik.kd_poli = reg_periksa.kd_poli
                LEFT JOIN satu_sehat_immunization im ON im.no_rawat = detail_pemberian_obat.no_rawat
                                                    AND im.tgl_perawatan = detail_pemberian_obat.tgl_perawatan
                                                    AND im.jam = detail_pemberian_obat.jam
                                                    AND im.kode_brng = detail_pemberian_obat.kode_brng
                                                    AND im.no_batch = detail_pemberian_obat.no_batch
                                                    AND im.no_faktur = detail_pemberian_obat.no_faktur
                WHERE (im.id_immunization IS NULL OR im.id_immunization = '')
                  AND reg_periksa.tgl_registrasi BETWEEN ? AND ?";

        foreach ($this->queryRegRows($sql, 'ss', [$tgl1, $tgl2]) as $row) {
            if ($this->limitReached()) {
                break;
            }
            $this->currentNoRawat = (string)$row['no_rawat'];
            $this->stats['found']++;
            $ref = "{$row['no_rawat']} ({$row['kode_brng']})";
            $ihs = $this->resolveIhs((string)$row['no_ktp'], (string)$row['ktppraktisi'], $ref, (string)$row['nm_pasien'], '/Immunization');
            if ($ihs === null) {
                continue;
            }

            $dt = $this->isoDateTime($row['tgl_perawatan'], $row['jam']);
            $doseNum = (int)preg_replace('/[^0-9]/', '', (string)$row['aturan']);
            if ($doseNum <= 0) {
                $doseNum = 1;
            }

            $locId = trim((string)($row['id_lokasi_satusehat'] ?? ''));
            $locDisplay = trim((string)($row['nm_poli'] ?? '')) ?: 'Fasilitas Kesehatan';
            $locationObj = ['display' => $locDisplay];
            if ($locId !== '') {
                $locationObj = [
                    'reference' => 'Location/' . $locId,
                    'display'   => $locDisplay,
                ];
            }

            $payload = [
                'resourceType'       => 'Immunization',
                'status'             => 'completed',
                'vaccineCode'        => [
                    'coding' => [[
                        'system'  => $row['vaksin_system'] ?: 'http://sys-ids.kemkes.go.id/kfa',
                        'code'    => $row['vaksin_code'],
                        'display' => $row['vaksin_display'],
                    ]],
                ],
                'patient'            => [
                    'reference' => 'Patient/' . $ihs['patient'],
                    'display'   => (string)$row['nm_pasien'],
                ],
                'encounter'          => ['reference' => 'Encounter/' . $row['id_encounter']],
                'occurrenceDateTime' => $dt,
                'recorded'           => $dt,
                'primarySource'      => true,
                'location'           => $locationObj,
                'performer'          => [[
                    'function' => [
                        'coding' => [[
                            'system'  => 'http://terminology.hl7.org/CodeSystem/v2-0443',
                            'code'    => 'AP',
                            'display' => 'Administering Provider',
                        ]],
                    ],
                    'actor' => [
                        'reference' => 'Practitioner/' . $ihs['practitioner'],
                        'display'   => (string)$row['nm_dokter'],
                    ],
                ]],
                'reasonCode'         => [[
                    'coding' => [[
                        'system'  => 'http://terminology.kemkes.go.id/CodeSystem/immunization-reason',
                        'code'    => 'IM-Program',
                        'display' => 'Imunisasi Program',
                    ]],
                ]],
                'protocolApplied'    => [['doseNumberPositiveInt' => $doseNum]],
            ];

            if (trim((string)$row['route_code']) !== '') {
                $payload['route'] = [
                    'coding' => [[
                        'system'  => $row['route_system'] ?: 'http://www.whocc.no/atc',
                        'code'    => $row['route_code'],
                        'display' => $row['route_display'],
                    ]],
                ];
            }

            if (trim((string)$row['dose_quantity_code']) !== '' && (float)$row['jml'] > 0) {
                $payload['doseQuantity'] = [
                    'value'  => (float)$row['jml'],
                    'unit'   => $row['dose_quantity_unit'] ?: $row['dose_quantity_code'],
                    'system' => $row['dose_quantity_system'] ?: 'http://unitsofmeasure.org',
                    'code'   => $row['dose_quantity_code'],
                ];
            }

            $batchClean = trim((string)($row['no_batch'] ?? ''));
            $expDate = '';
            $tglPemberian = (string)$row['tgl_perawatan'];
            if ($batchClean !== '' && $batchClean !== '-' && strtolower($batchClean) !== 'null') {
                $payload['lotNumber'] = $batchClean;
                $expDate = $this->scalar(
                    "SELECT tgl_kadaluarsa FROM data_batch WHERE no_batch = ? AND kode_brng = ? AND no_faktur = ? LIMIT 1",
                    'sss',
                    [$row['no_batch'], $row['kode_brng'], $row['no_faktur']]
                );
            } else {
                // Fallback 1: cek batch terbaru di data_batch untuk kode_brng ini
                $fbRows = $this->queryRows(
                    "SELECT no_batch, tgl_kadaluarsa FROM data_batch WHERE kode_brng = ? AND no_batch <> '' AND no_batch <> '-' ORDER BY tgl_beli DESC LIMIT 1",
                    's',
                    [$row['kode_brng']]
                );
                if (!empty($fbRows)) {
                    $payload['lotNumber'] = trim((string)$fbRows[0]['no_batch']);
                    $expDate = trim((string)($fbRows[0]['tgl_kadaluarsa'] ?? ''));
                } else {
                    // Fallback 2: SATUSEHAT Rule 10306 mewajibkan elemen lotNumber saat primarySource=true
                    $payload['lotNumber'] = '-';
                }
            }

            // SATUSEHAT Rule 10307 mewajibkan Immunization.expirationDate saat primarySource=true
            // Pastikan tanggal valid dan tidak lebih lama dari tanggal pemberian vaksin
            if ($expDate === '' || $expDate === '0000-00-00' || $expDate < $tglPemberian) {
                $masterExp = $this->scalar(
                    "SELECT expire FROM databarang WHERE kode_brng = ? LIMIT 1",
                    's',
                    [$row['kode_brng']]
                );
                if ($masterExp !== '' && $masterExp !== '0000-00-00' && $masterExp >= $tglPemberian) {
                    $expDate = $masterExp;
                } else {
                    $expDate = date('Y-m-d', strtotime($tglPemberian . ' +1 year'));
                }
            }
            $payload['expirationDate'] = $expDate;

            $this->sendFhir('POST', '/Immunization', $payload, $ref, (string)$row['nm_pasien'], function (string $id) use ($row) {
                $this->insertIgnore(
                    'satu_sehat_immunization',
                    ['no_rawat', 'tgl_perawatan', 'jam', 'kode_brng', 'no_batch', 'no_faktur', 'id_immunization'],
                    [$row['no_rawat'], $row['tgl_perawatan'], $row['jam'], $row['kode_brng'], $row['no_batch'], $row['no_faktur'], $id]
                );
            });
        }
    }

    /**
     * Modul 10: alergi (AllergyIntolerance - Ralan & Ranap)
     * - Filter negasi agar kalimat seperti "tidak ada alergi obat" tidak salah terkirim
     * - Fallback recorder ke DPJP (reg_periksa.kd_dokter) jika NIK petugas input (nip) belum 16 digit
     */
    public function runAlergi(string $tgl1, string $tgl2): void
    {
        $mappings = $this->loadAlergiMapping();
        if (empty($mappings)) {
            $this->lastError = 'File mapping alergi (alergisatusehat.json / .iyem) kosong atau tidak ditemukan';
            return;
        }

        $orgId = $this->client->getOrgId();
        $sources = [
            ['src' => 'pemeriksaan_ralan', 'status' => 'Ralan'],
            ['src' => 'pemeriksaan_ranap', 'status' => 'Ranap'],
        ];

        foreach ($sources as $s) {
            if (!$this->shouldRunStatus($s['status'])) {
                continue;
            }
            $src = $s['src'];
            $st = $s['status'];
            $sql = "SELECT reg_periksa.tgl_registrasi, reg_periksa.jam_reg, reg_periksa.no_rawat,
                           pasien.nm_pasien, pasien.no_ktp, satu_sehat_encounter.id_encounter,
                           {$src}.alergi,
                           IFNULL(peg_nip.nama, '') AS nm_petugas, IFNULL(peg_nip.no_ktp, '') AS ktp_petugas,
                           IFNULL(peg_dok.nama, '') AS nm_dokter, IFNULL(peg_dok.no_ktp, '') AS ktp_dokter,
                           {$src}.tgl_perawatan, {$src}.jam_rawat
                    FROM reg_periksa
                    INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
                    INNER JOIN satu_sehat_encounter ON satu_sehat_encounter.no_rawat = reg_periksa.no_rawat
                    INNER JOIN {$src} ON {$src}.no_rawat = reg_periksa.no_rawat
                    LEFT JOIN pegawai peg_nip ON {$src}.nip = peg_nip.nik
                    LEFT JOIN pegawai peg_dok ON reg_periksa.kd_dokter = peg_dok.nik
                    LEFT JOIN satu_sehat_allergy_intolerance ai ON ai.no_rawat = {$src}.no_rawat
                                    AND ai.tgl_perawatan = {$src}.tgl_perawatan
                                    AND ai.jam_rawat = {$src}.jam_rawat
                                    AND ai.status = '{$st}'
                    WHERE {$src}.alergi <> '' AND {$src}.alergi IS NOT NULL
                      AND (ai.id_allergy_intolerance IS NULL OR ai.id_allergy_intolerance = '')
                      AND reg_periksa.tgl_registrasi BETWEEN ? AND ?";

            foreach ($this->queryRegRows($sql, 'ss', [$tgl1, $tgl2]) as $row) {
                if ($this->limitReached()) {
                    return;
                }
                $this->currentNoRawat = (string)$row['no_rawat'];
                $alergiRaw = trim((string)$row['alergi']);
                if (self::isNegatedAlergiText($alergiRaw)) {
                    continue;
                }

                $alergiLower = mb_strtolower($alergiRaw);
                $matched = null;
                foreach ($mappings as $m) {
                    $kw = mb_strtolower(trim((string)($m['keyword'] ?? '')));
                    if ($kw !== '' && str_contains($alergiLower, $kw)) {
                        $matched = $m;
                        break;
                    }
                }
                if ($matched === null) {
                    continue;
                }

                // Pilih NIK petugas input jika 16 digit, fallback ke DPJP (kd_dokter)
                $ktpNip = trim((string)$row['ktp_petugas']);
                $ktpDok = trim((string)$row['ktp_dokter']);
                if (preg_match('/^\d{16}$/', $ktpNip)) {
                    $ktpRecorder = $ktpNip;
                    $nmRecorder = (string)$row['nm_petugas'];
                } else {
                    $ktpRecorder = $ktpDok;
                    $nmRecorder = (string)$row['nm_dokter'];
                }

                $this->stats['found']++;
                $ref = "{$row['no_rawat']} ({$st} Alergi)";
                $ihs = $this->resolveIhs((string)$row['no_ktp'], $ktpRecorder, $ref, (string)$row['nm_pasien'], '/AllergyIntolerance');
                if ($ihs === null) {
                    continue;
                }

                $payload = [
                    'resourceType'       => 'AllergyIntolerance',
                    'identifier'         => [[
                        'system' => 'http://sys-ids.kemkes.go.id/allergy/' . $orgId,
                        'value'  => $row['no_rawat'],
                    ]],
                    'clinicalStatus'     => [
                        'coding' => [[
                            'system'  => 'http://terminology.hl7.org/CodeSystem/allergyintolerance-clinical',
                            'code'    => 'active',
                            'display' => 'Active',
                        ]],
                    ],
                    'verificationStatus' => [
                        'coding' => [[
                            'system'  => 'http://terminology.hl7.org/CodeSystem/allergyintolerance-verification',
                            'code'    => 'confirmed',
                            'display' => 'Confirmed',
                        ]],
                    ],
                    'category'           => [$matched['category']],
                    'code'               => [
                        'coding' => [[
                            'system'  => $matched['coding_system'],
                            'code'    => $matched['coding_code'],
                            'display' => $matched['coding_display'],
                        ]],
                        'text' => $alergiRaw,
                    ],
                    'patient'            => [
                        'reference' => 'Patient/' . $ihs['patient'],
                        'display'   => $row['nm_pasien'],
                    ],
                    'encounter'          => [
                        'reference' => 'Encounter/' . $row['id_encounter'],
                        'display'   => "Kunjungan {$row['nm_pasien']} pada tanggal {$row['tgl_registrasi']} {$row['jam_reg']} dengan nomor kunjungan {$row['no_rawat']}",
                    ],
                    'recordedDate'       => $this->isoDateTime($row['tgl_perawatan'], $row['jam_rawat']),
                    'recorder'           => [
                        'reference' => 'Practitioner/' . $ihs['practitioner'],
                        'display'   => $nmRecorder,
                    ],
                ];
                $this->sendFhir('POST', '/AllergyIntolerance', $payload, $ref, (string)$row['nm_pasien'], function (string $id) use ($row, $st) {
                    $this->insertIgnore('satu_sehat_allergy_intolerance', ['no_rawat', 'tgl_perawatan', 'jam_rawat', 'status', 'id_allergy_intolerance'], [
                        $row['no_rawat'], $row['tgl_perawatan'], $row['jam_rawat'], $st, $id,
                    ]);
                });
            }
        }
    }

    public static function isNegatedAlergiText(string $text): bool
    {
        $t = mb_strtolower(trim($text));
        if ($t === '' || preg_match('/^[\-\*\(\)\.\,\s0-9\/_+]+$/', $t)) {
            return true;
        }
        return (bool)preg_match('/\b(tidak|tdk|tidk|tidka|tida|titdak|tidakl|tidakj|t6idak|tidakada|tak|bukan|tanpa|nihil|none|no|belum|negatif|neg)\b/i', $t);
    }

    /**
     * Modul 11: episodeofcare (Program ANC & TBC -> EpisodeOfCare)
     * - ANC: ICD-10 Z34%, Z35%, Z36%, O% (type: ANC)
     * - TBC: ICD-10 A15% - A19% (type: TB-SO)
     * - Otomatis 1 EpisodeOfCare aktif per pasien unik (no_rkm_medis) dalam 365 hari terakhir.
     */
    public function runEpisodeOfCare(string $tgl1, string $tgl2): void
    {
        $orgId = $this->client->getOrgId();
        $ancCond = "(dp.kd_penyakit LIKE 'Z34%' OR dp.kd_penyakit LIKE 'Z35%' OR dp.kd_penyakit LIKE 'Z36%' OR dp.kd_penyakit LIKE 'O%')";
        $tbcCond = "(dp.kd_penyakit LIKE 'A15%' OR dp.kd_penyakit LIKE 'A16%' OR dp.kd_penyakit LIKE 'A17%' OR dp.kd_penyakit LIKE 'A18%' OR dp.kd_penyakit LIKE 'A19%')";

        $sql = "SELECT reg_periksa.no_rawat, reg_periksa.no_rkm_medis,
                       reg_periksa.tgl_registrasi, reg_periksa.jam_reg,
                       pasien.nm_pasien, IFNULL(pasien.no_ktp, '') AS no_ktp,
                       IFNULL(pegawai.nama, '') AS nm_dokter, IFNULL(pegawai.no_ktp, '') AS ktppraktisi,
                       dp.kd_penyakit, IFNULL(penyakit.nm_penyakit, dp.kd_penyakit) AS nm_penyakit,
                       CASE WHEN {$ancCond} THEN 'ANC' ELSE 'TB-SO' END AS program_code,
                       IFNULL(sc.id_condition, '') AS id_condition,
                       IFNULL(eoc.id_encounter, '') AS id_episodeofcare
                FROM reg_periksa
                INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
                INNER JOIN diagnosa_pasien dp ON dp.no_rawat = reg_periksa.no_rawat
                LEFT JOIN penyakit ON penyakit.kd_penyakit = dp.kd_penyakit
                LEFT JOIN pegawai ON pegawai.nik = reg_periksa.kd_dokter
                LEFT JOIN satu_sehat_condition sc ON sc.no_rawat = dp.no_rawat
                                                 AND sc.kd_penyakit = dp.kd_penyakit
                                                 AND sc.status = dp.status
                LEFT JOIN satu_sehat_episodeofcare eoc ON eoc.no_rawat = reg_periksa.no_rawat
                WHERE ({$ancCond} OR {$tbcCond})
                  AND reg_periksa.tgl_registrasi BETWEEN ? AND ?
                ORDER BY reg_periksa.tgl_registrasi ASC, reg_periksa.jam_reg ASC, dp.prioritas ASC";

        $rawRows = $this->queryRegRows($sql, 'ss', [$tgl1, $tgl2]);
        if (empty($rawRows)) {
            return;
        }

        // Deduplikasi per (no_rkm_medis, program_code)
        $grouped = [];
        $rmSet = [];
        foreach ($rawRows as $r) {
            $key = $r['no_rkm_medis'] . '|' . $r['program_code'];
            $rmSet[$r['no_rkm_medis']] = true;
            if (!isset($grouped[$key])) {
                $grouped[$key] = $r;
            } else {
                if (trim((string)$grouped[$key]['id_episodeofcare']) === '' && trim((string)$r['id_episodeofcare']) !== '') {
                    $grouped[$key]['id_episodeofcare'] = $r['id_episodeofcare'];
                }
                if (trim((string)$grouped[$key]['id_condition']) === '' && trim((string)$r['id_condition']) !== '') {
                    $grouped[$key]['id_condition'] = $r['id_condition'];
                    $grouped[$key]['kd_penyakit'] = $r['kd_penyakit'];
                    $grouped[$key]['nm_penyakit'] = $r['nm_penyakit'];
                }
            }
        }

        // Cek apakah pasien sudah punya EpisodeOfCare aktif dalam 365 hari terakhir
        $existingRm = [];
        $rms = array_keys($rmSet);
        if (!empty($rms)) {
            $ph = implode(',', array_fill(0, count($rms), '?'));
            $checkSql = "SELECT DISTINCT rp.no_rkm_medis
                         FROM satu_sehat_episodeofcare eoc
                         INNER JOIN reg_periksa rp ON rp.no_rawat = eoc.no_rawat
                         WHERE rp.no_rkm_medis IN ({$ph})
                           AND rp.tgl_registrasi >= DATE_SUB(CURDATE(), INTERVAL 365 DAY)
                           AND eoc.id_encounter IS NOT NULL AND eoc.id_encounter <> ''";
            foreach ($this->queryRows($checkSql, str_repeat('s', count($rms)), $rms) as $er) {
                $existingRm[$er['no_rkm_medis']] = true;
            }
        }

        foreach ($grouped as $row) {
            if ($this->limitReached()) {
                break;
            }
            if (trim((string)$row['id_episodeofcare']) !== '' || isset($existingRm[$row['no_rkm_medis']])) {
                continue;
            }

            $this->currentNoRawat = (string)$row['no_rawat'];
            $this->stats['found']++;
            $progCode = (string)$row['program_code'];
            $progDisplay = ($progCode === 'ANC') ? 'Antenatal Care' : 'Tuberkulosis Sensitif Obat';
            $ref = "{$row['no_rawat']} ({$progCode} {$row['kd_penyakit']})";

            $ihs = $this->resolveIhs((string)$row['no_ktp'], null, $ref, (string)$row['nm_pasien'], '/EpisodeOfCare');
            if ($ihs === null) {
                continue;
            }

            $startIso = $this->isoDateTime($row['tgl_registrasi'], $row['jam_reg']);
            $idVal = $progCode . '-' . str_replace('/', '-', (string)$row['no_rawat']);

            $payload = [
                'resourceType' => 'EpisodeOfCare',
                'identifier'   => [[
                    'system' => 'http://sys-ids.kemkes.go.id/episode-of-care/' . $orgId,
                    'use'    => 'official',
                    'value'  => $idVal,
                ]],
                'status'        => 'active',
                'statusHistory' => [[
                    'status' => 'active',
                    'period' => ['start' => $startIso],
                ]],
                'type' => [[
                    'coding' => [[
                        'system'  => 'http://terminology.kemkes.go.id/CodeSystem/episodeofcare-type',
                        'code'    => $progCode,
                        'display' => $progDisplay,
                    ]],
                ]],
                'patient' => [
                    'reference' => 'Patient/' . $ihs['patient'],
                    'display'   => (string)$row['nm_pasien'],
                ],
                'managingOrganization' => [
                    'reference' => 'Organization/' . $orgId,
                ],
                'period' => [
                    'start' => $startIso,
                ],
            ];

            if (trim((string)$row['id_condition']) !== '') {
                $payload['diagnosis'] = [[
                    'condition' => [
                        'reference' => 'Condition/' . trim((string)$row['id_condition']),
                        'display'   => (string)$row['nm_penyakit'],
                    ],
                    'role' => [
                        'coding' => [[
                            'system'  => 'http://terminology.hl7.org/CodeSystem/diagnosis-role',
                            'code'    => 'DD',
                            'display' => 'Discharge diagnosis',
                        ]],
                    ],
                    'rank' => 1,
                ]];
            }

            // Opsional careManager jika NIK dokter 16 digit ditemukan di SATUSEHAT (non-blocking)
            $nikDok = trim((string)$row['ktppraktisi']);
            if (preg_match('/^\d{16}$/', $nikDok)) {
                $pracIhs = $this->client->getPractitionerIhs($nikDok);
                if (!empty($pracIhs)) {
                    $payload['careManager'] = [
                        'reference' => 'Practitioner/' . $pracIhs,
                        'display'   => (string)$row['nm_dokter'],
                    ];
                }
            }

            $noRawat = (string)$row['no_rawat'];
            $noRm = (string)$row['no_rkm_medis'];
            $this->sendFhir('POST', '/EpisodeOfCare', $payload, $ref, (string)$row['nm_pasien'], function (string $id) use ($noRawat, $noRm, &$existingRm) {
                $this->insertIgnore('satu_sehat_episodeofcare', ['no_rawat', 'id_encounter'], [$noRawat, $id]);
                $existingRm[$noRm] = true;
            });
        }
    }

    private function loadAlergiMapping(): array
    {
        foreach ($this->config['alergi_mapping_paths'] ?? [] as $path) {
            if (is_file($path)) {
                $raw = file_get_contents($path);
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    // Format Khanza .iyem terkadang membungkus dalam key root (misal {"alergi":[...]})
                    if (isset($decoded[0]) && is_array($decoded[0])) {
                        return $decoded;
                    }
                    foreach ($decoded as $val) {
                        if (is_array($val) && isset($val[0]) && is_array($val[0])) {
                            return $val;
                        }
                    }
                }
            }
        }
        return [];
    }
}
