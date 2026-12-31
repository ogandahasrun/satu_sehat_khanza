<?php
require_once __DIR__ . '/../core/BaseSyncModule.php';

/**
 * EncounterModules - Modul 1 (encounter) dan Modul 2 (encounter2 / Radiologi)
 */
class EncounterModules extends BaseSyncModule
{
    private function buildEncounterClass(string $kdPoli, string $statusLanjut): array
    {
        if (strtoupper($kdPoli) === 'IGDK') {
            return [
                'system'  => 'http://terminology.hl7.org/CodeSystem/v3-ActCode',
                'code'    => 'EMER',
                'display' => 'emergency',
            ];
        }
        if ($statusLanjut === 'Ralan') {
            return [
                'system'  => 'http://terminology.hl7.org/CodeSystem/v3-ActCode',
                'code'    => 'AMB',
                'display' => 'ambulatory',
            ];
        }
        return [
            'system'  => 'http://terminology.hl7.org/CodeSystem/v3-ActCode',
            'code'    => 'IMP',
            'display' => 'inpatient encounter',
        ];
    }

    private function buildEncounterPayload(array $row, array $ihs, string $status, ?string $existingId = null): array
    {
        $orgId = $this->client->getOrgId();
        $start = $this->isoDateTime($row['tgl_registrasi'], $row['jam_reg']);
        $end = $row['pulang'] ?: $start;

        $payload = [
            'resourceType' => 'Encounter',
        ];
        if ($existingId !== null && $existingId !== '') {
            $payload['id'] = $existingId;
        }
        $payload += [
            'status'      => $status,
            'class'       => $this->buildEncounterClass((string)($row['kd_poli'] ?? ''), (string)$row['status_lanjut']),
            'subject'     => [
                'reference' => 'Patient/' . $ihs['patient'],
                'display'   => $row['nm_pasien'],
            ],
            'participant' => [[
                'type'       => [[
                    'coding' => [[
                        'system'  => 'http://terminology.hl7.org/CodeSystem/v3-ParticipationType',
                        'code'    => 'ATND',
                        'display' => 'attender',
                    ]],
                ]],
                'individual' => [
                    'reference' => 'Practitioner/' . $ihs['practitioner'],
                    'display'   => $row['nama'],
                ],
            ]],
            'period'          => ['start' => $start],
            'location'        => [[
                'location' => [
                    'reference' => 'Location/' . $row['id_lokasi_satusehat'],
                    'display'   => $row['nm_poli'],
                ],
            ]],
            'statusHistory'   => [[
                'status' => 'arrived',
                'period' => ['start' => $start, 'end' => $end],
            ]],
            'serviceProvider' => ['reference' => 'Organization/' . $orgId],
            'identifier'      => [[
                'system' => 'http://sys-ids.kemkes.go.id/encounter/' . $orgId,
                'value'  => $row['no_rawat'],
            ]],
        ];

        if ($status === 'finished') {
            $payload['period']['end'] = $end;
            $payload['statusHistory'][] = [
                'status' => 'finished',
                'period' => ['start' => $end, 'end' => $end],
            ];
        }

        return $payload;
    }

    /**
     * Modul 1: encounter (Tiap 5 menit di mode fast & ikut di mode full)
     * - Semua kunjungan non-Batal tanpa id_encounter -> POST /Encounter (arrived), TANPA menunggu Sudah Bayar
     * - Kunjungan Sudah Bayar yang sudah punya id_encounter & belum di-mark finished -> PUT /Encounter/{id} (finished)
     * - Mendukung lokasi dari satu_sehat_mapping_lokasi_ralan dengan fallback ke satu_sehat_mapping_lokasi_ranap (via kamar_inap)
     */
    public function runEncounter(string $tgl1, string $tgl2): void
    {
        $sql = "SELECT reg_periksa.tgl_registrasi, reg_periksa.jam_reg, reg_periksa.no_rawat,
                       pasien.nm_pasien, pasien.no_ktp, reg_periksa.kd_poli,
                       pegawai.nama, pegawai.no_ktp AS ktpdokter,
                       IFNULL(poliklinik.nm_poli, reg_periksa.kd_poli) AS nm_poli,
                       COALESCE(
                           NULLIF(ml.id_lokasi_satusehat, ''),
                           (SELECT mlr.id_lokasi_satusehat
                            FROM kamar_inap ki
                            INNER JOIN satu_sehat_mapping_lokasi_ranap mlr ON mlr.kd_kamar = ki.kd_kamar
                            WHERE ki.no_rawat = reg_periksa.no_rawat
                              AND mlr.id_lokasi_satusehat <> ''
                            ORDER BY ki.tgl_masuk DESC, ki.jam_masuk DESC
                            LIMIT 1),
                           ''
                       ) AS id_lokasi_satusehat,
                       reg_periksa.status_lanjut,
                       reg_periksa.status_bayar,
                       CONCAT(reg_periksa.tgl_registrasi, 'T', reg_periksa.jam_reg, '+07:00') AS pulang,
                       IFNULL(satu_sehat_encounter.id_encounter, '') AS id_encounter
                FROM reg_periksa
                INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
                INNER JOIN pegawai ON pegawai.nik = reg_periksa.kd_dokter
                LEFT JOIN poliklinik ON reg_periksa.kd_poli = poliklinik.kd_poli
                LEFT JOIN satu_sehat_mapping_lokasi_ralan ml ON ml.kd_poli = reg_periksa.kd_poli
                LEFT JOIN satu_sehat_encounter ON satu_sehat_encounter.no_rawat = reg_periksa.no_rawat
                WHERE reg_periksa.stts <> 'Batal'
                  AND (
                      NULLIF(ml.id_lokasi_satusehat, '') IS NOT NULL
                      OR EXISTS (
                          SELECT 1 FROM kamar_inap ki
                          INNER JOIN satu_sehat_mapping_lokasi_ranap mlr ON mlr.kd_kamar = ki.kd_kamar
                          WHERE ki.no_rawat = reg_periksa.no_rawat
                            AND mlr.id_lokasi_satusehat <> ''
                      )
                  )
                  AND reg_periksa.tgl_registrasi BETWEEN ? AND ?";

        $rows = $this->queryRegRows($sql, 'ss', [$tgl1, $tgl2]);
        foreach ($rows as $row) {
            if ($this->limitReached()) {
                break;
            }
            $noRawat = $row['no_rawat'];
            $this->currentNoRawat = (string)$noRawat;
            $existingId = trim((string)$row['id_encounter']);
            $sudahBayar = (trim((string)($row['status_bayar'] ?? '')) === 'Sudah Bayar');

            // Jika sudah punya id_encounter:
            // - Skip jika belum close billing (tunggu Sudah Bayar untuk PUT finished)
            // - Skip jika sudah pernah di-PUT finished
            if ($existingId !== '' && (!$sudahBayar || $this->store->isEncounterFinished($noRawat))) {
                continue;
            }

            $this->stats['found']++;
            $endpoint = ($existingId === '') ? '/Encounter' : '/Encounter/' . $existingId;
            $ihs = $this->resolveIhs((string)$row['no_ktp'], (string)$row['ktpdokter'], $noRawat, (string)$row['nm_pasien'], $endpoint);
            if ($ihs === null) {
                continue;
            }

            if ($existingId === '') {
                $payload = $this->buildEncounterPayload($row, $ihs, 'arrived');
                $this->sendFhir('POST', '/Encounter', $payload, $noRawat, (string)$row['nm_pasien'], function (string $id) use ($noRawat) {
                    $this->insertIgnore('satu_sehat_encounter', ['no_rawat', 'id_encounter'], [$noRawat, $id]);
                });
            } else {
                $payload = $this->buildEncounterPayload($row, $ihs, 'finished', $existingId);
                $this->sendFhir('PUT', '/Encounter/' . $existingId, $payload, $noRawat, (string)$row['nm_pasien'], function (string $id) use ($noRawat) {
                    $this->store->markEncounterFinished($noRawat, $id);
                });
            }
        }
    }

    /**
     * Modul 2: encounter2 (Tiap 4 menit - khusus pasien yang memiliki permintaan radiologi, tanpa filter Sudah Bayar)
     */
    public function runEncounterRadiologi(string $tgl1, string $tgl2): void
    {
        $sql = "SELECT reg_periksa.tgl_registrasi, reg_periksa.jam_reg, reg_periksa.no_rawat,
                       pasien.nm_pasien, pasien.no_ktp, reg_periksa.kd_poli,
                       pegawai.nama, pegawai.no_ktp AS ktpdokter,
                       IFNULL(poliklinik.nm_poli, reg_periksa.kd_poli) AS nm_poli,
                       COALESCE(
                           NULLIF(ml.id_lokasi_satusehat, ''),
                           (SELECT mlr.id_lokasi_satusehat
                            FROM kamar_inap ki
                            INNER JOIN satu_sehat_mapping_lokasi_ranap mlr ON mlr.kd_kamar = ki.kd_kamar
                            WHERE ki.no_rawat = reg_periksa.no_rawat
                              AND mlr.id_lokasi_satusehat <> ''
                            ORDER BY ki.tgl_masuk DESC, ki.jam_masuk DESC
                            LIMIT 1),
                           ''
                       ) AS id_lokasi_satusehat,
                       reg_periksa.status_lanjut,
                       CONCAT(reg_periksa.tgl_registrasi, 'T', reg_periksa.jam_reg, '+07:00') AS pulang,
                       IFNULL(satu_sehat_encounter.id_encounter, '') AS id_encounter
                FROM reg_periksa
                INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
                INNER JOIN pegawai ON pegawai.nik = reg_periksa.kd_dokter
                INNER JOIN permintaan_radiologi ON permintaan_radiologi.no_rawat = reg_periksa.no_rawat
                LEFT JOIN poliklinik ON reg_periksa.kd_poli = poliklinik.kd_poli
                LEFT JOIN satu_sehat_mapping_lokasi_ralan ml ON ml.kd_poli = reg_periksa.kd_poli
                LEFT JOIN satu_sehat_encounter ON satu_sehat_encounter.no_rawat = reg_periksa.no_rawat
                WHERE (satu_sehat_encounter.id_encounter IS NULL OR satu_sehat_encounter.id_encounter = '')
                  AND (
                      NULLIF(ml.id_lokasi_satusehat, '') IS NOT NULL
                      OR EXISTS (
                          SELECT 1 FROM kamar_inap ki
                          INNER JOIN satu_sehat_mapping_lokasi_ranap mlr ON mlr.kd_kamar = ki.kd_kamar
                          WHERE ki.no_rawat = reg_periksa.no_rawat
                            AND mlr.id_lokasi_satusehat <> ''
                      )
                  )
                  AND reg_periksa.tgl_registrasi BETWEEN ? AND ?
                GROUP BY reg_periksa.no_rawat";

        $rows = $this->queryRegRows($sql, 'ss', [$tgl1, $tgl2]);
        foreach ($rows as $row) {
            if ($this->limitReached()) {
                break;
            }
            $noRawat = $row['no_rawat'];
            $this->currentNoRawat = (string)$noRawat;
            $this->stats['found']++;

            $ihs = $this->resolveIhs((string)$row['no_ktp'], (string)$row['ktpdokter'], $noRawat, (string)$row['nm_pasien'], '/Encounter');
            if ($ihs === null) {
                continue;
            }

            $payload = $this->buildEncounterPayload($row, $ihs, 'arrived');
            $this->sendFhir('POST', '/Encounter', $payload, $noRawat, (string)$row['nm_pasien'], function (string $id) use ($noRawat) {
                $this->insertIgnore('satu_sehat_encounter', ['no_rawat', 'id_encounter'], [$noRawat, $id]);
            });
        }
    }
}
