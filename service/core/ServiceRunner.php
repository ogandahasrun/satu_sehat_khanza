<?php
require_once __DIR__ . '/MonitorStore.php';
require_once __DIR__ . '/SatuSehatClient.php';
require_once __DIR__ . '/../modules/EncounterModules.php';
require_once __DIR__ . '/../modules/ClinicalModules.php';
require_once __DIR__ . '/../modules/PharmacyModules.php';
require_once __DIR__ . '/../modules/RadiologyModules.php';
require_once __DIR__ . '/../modules/LabModules.php';

/**
 * ServiceRunner - Orchestrator seluruh 28 modul sinkronisasi SatuSehat.
 * Mendukung mode:
 * - 'fast'   : Jadwal 4 menit (encounter2, servicerequestradiologi)
 * - 'full'   : Jadwal 4 jam (26 modul lengkap berurutan sesuai ketergantungan FHIR)
 * - 'all'    : Seluruh 28 modul sekaligus
 * - 'module' : 1 modul spesifik
 */
class ServiceRunner
{
    private mysqli $db;
    private MonitorStore $store;
    private SatuSehatClient $client;
    private array $config;
    private array $registry;

    public function __construct(mysqli $db, MonitorStore $store, SatuSehatClient $client, array $config)
    {
        $this->db = $db;
        $this->store = $store;
        $this->client = $client;
        $this->config = $config;
        $this->registry = self::getModuleRegistry();
    }

    public static function getModuleRegistry(): array
    {
        return [
            // Fast 5-minute group (Encounter otomatis + Radiologi cepat)
            'encounter' => [
                'name' => 'Encounter Kunjungan', 'category' => 'Encounter', 'fhir' => 'Encounter',
                'schedule' => 'fast', 'class' => EncounterModules::class, 'method' => 'runEncounter', 'args' => [],
                'desc' => 'Semua kunjungan non-Batal: POST arrived (tanpa tunggu bayar) & PUT finished (saat Sudah Bayar)',
            ],
            'encounter2' => [
                'name' => 'Encounter Radiologi', 'category' => 'Encounter', 'fhir' => 'Encounter',
                'schedule' => 'fast', 'class' => EncounterModules::class, 'method' => 'runEncounterRadiologi', 'args' => [],
                'desc' => 'Cadangan Encounter pasien permintaan radiologi (tanpa filter Sudah Bayar)',
            ],
            'servicerequestradiologi' => [
                'name' => 'ServiceRequest Radiologi', 'category' => 'Radiologi', 'fhir' => 'ServiceRequest',
                'schedule' => 'fast', 'class' => RadiologyModules::class, 'method' => 'runServiceRequestRadiologi', 'args' => [],
                'desc' => 'Permintaan pemeriksaan radiologi (ACSN)',
            ],

            // Full 4-hour group (modul lengkap berurutan sesuai dependensi FHIR)
            'medication' => [
                'name' => 'Medication (Master Obat)', 'category' => 'Farmasi', 'fhir' => 'Medication',
                'schedule' => 'full', 'class' => PharmacyModules::class, 'method' => 'runMedication', 'args' => [],
                'desc' => 'Master obat KFA (POST baru + opsional PUT)',
            ],
            'observationTTV' => [
                'name' => 'Observation TTV (10 Tanda Vital)', 'category' => 'Klinis', 'fhir' => 'Observation',
                'schedule' => 'full', 'class' => ClinicalModules::class, 'method' => 'runObservationTTV', 'args' => [],
                'desc' => 'Suhu, Respirasi, Nadi, SpO2, GCS, Kesadaran, Tensi, TB, BB, LP',
            ],
            'vaksin' => [
                'name' => 'Imunisasi / Vaksin', 'category' => 'Klinis', 'fhir' => 'Immunization',
                'schedule' => 'full', 'class' => ClinicalModules::class, 'method' => 'runVaksin', 'args' => [],
                'desc' => 'Pemberian vaksin & imunisasi pasien',
            ],
            'prosedur' => [
                'name' => 'Prosedur (ICD-9-CM)', 'category' => 'Klinis', 'fhir' => 'Procedure',
                'schedule' => 'full', 'class' => ClinicalModules::class, 'method' => 'runProsedur', 'args' => [],
                'desc' => 'Tindakan & prosedur medis pasien',
            ],
            'condition' => [
                'name' => 'Diagnosa (ICD-10)', 'category' => 'Klinis', 'fhir' => 'Condition',
                'schedule' => 'full', 'class' => ClinicalModules::class, 'method' => 'runCondition', 'args' => [],
                'desc' => 'Diagnosa penyakit pasien (Ralan & Ranap)',
            ],
            'episodeofcare' => [
                'name' => 'EpisodeOfCare (ANC & TBC)', 'category' => 'Klinis', 'fhir' => 'EpisodeOfCare',
                'schedule' => 'full', 'class' => ClinicalModules::class, 'method' => 'runEpisodeOfCare', 'args' => [],
                'desc' => 'Episode perawatan program ANC (Z34/Z35/Z36/O*) & TBC (A15-A19) per pasien unik',
            ],
            'clinicalimpression' => [
                'name' => 'Clinical Impression', 'category' => 'Klinis', 'fhir' => 'ClinicalImpression',
                'schedule' => 'full', 'class' => ClinicalModules::class, 'method' => 'runClinicalImpression', 'args' => [],
                'desc' => 'Penilaian klinis SOAP (butuh Condition)',
            ],
            'dietgizi' => [
                'name' => 'Diet / ADIME Gizi (Composition)', 'category' => 'Klinis', 'fhir' => 'Composition',
                'schedule' => 'full', 'class' => ClinicalModules::class, 'method' => 'runDietGizi', 'args' => [],
                'desc' => 'Instruksi diet dari ADIME & Asuhan Gizi (Composition)',
            ],
            'nutritionorder' => [
                'name' => 'Instruksi Gizi (NutritionOrder)', 'category' => 'Klinis', 'fhir' => 'NutritionOrder',
                'schedule' => 'full', 'class' => ClinicalModules::class, 'method' => 'runNutritionOrder', 'args' => [],
                'desc' => 'Order gizi oral/enteral SNOMED dari ADIME & Asuhan Gizi',
            ],
            'medicationrequest' => [
                'name' => 'MedicationRequest (Resep)', 'category' => 'Farmasi', 'fhir' => 'MedicationRequest',
                'schedule' => 'full', 'class' => PharmacyModules::class, 'method' => 'runMedicationRequest', 'args' => [],
                'desc' => 'Peresepan obat non-racikan & racikan (Ralan & Ranap)',
            ],
            'medicationdispense' => [
                'name' => 'MedicationDispense (Penyerahan)', 'category' => 'Farmasi', 'fhir' => 'MedicationDispense',
                'schedule' => 'full', 'class' => PharmacyModules::class, 'method' => 'runMedicationDispense', 'args' => [],
                'desc' => 'Pengeluaran/penyerahan obat farmasi',
            ],
            'medicationstatement' => [
                'name' => 'MedicationStatement', 'category' => 'Farmasi', 'fhir' => 'MedicationStatement',
                'schedule' => 'full', 'class' => PharmacyModules::class, 'method' => 'runMedicationStatement', 'args' => [],
                'desc' => 'Pernyataan obat telah diserahkan (non-racikan & racikan)',
            ],
            'specimenradiologi' => [
                'name' => 'Specimen Radiologi', 'category' => 'Radiologi', 'fhir' => 'Specimen',
                'schedule' => 'full', 'class' => RadiologyModules::class, 'method' => 'runSpecimenRadiologi', 'args' => [],
                'desc' => 'Spesimen pemeriksaan radiologi',
            ],
            'observationradiologi' => [
                'name' => 'Observation Radiologi', 'category' => 'Radiologi', 'fhir' => 'Observation',
                'schedule' => 'full', 'class' => RadiologyModules::class, 'method' => 'runObservationRadiologi', 'args' => [],
                'desc' => 'Hasil bacaan pemeriksaan radiologi',
            ],
            'diagnosticreportradiologi' => [
                'name' => 'DiagnosticReport Radiologi', 'category' => 'Radiologi', 'fhir' => 'DiagnosticReport',
                'schedule' => 'full', 'class' => RadiologyModules::class, 'method' => 'runDiagnosticReportRadiologi', 'args' => [],
                'desc' => 'Laporan diagnostik radiologi',
            ],
            'servicerequestlabpk' => [
                'name' => 'ServiceRequest Lab PK', 'category' => 'Laboratorium', 'fhir' => 'ServiceRequest',
                'schedule' => 'full', 'class' => LabModules::class, 'method' => 'runServiceRequestLab', 'args' => [false],
                'desc' => 'Permintaan Lab Patologi Klinik',
            ],
            'servicerequestlabmb' => [
                'name' => 'ServiceRequest Lab MB', 'category' => 'Laboratorium', 'fhir' => 'ServiceRequest',
                'schedule' => 'full', 'class' => LabModules::class, 'method' => 'runServiceRequestLab', 'args' => [true],
                'desc' => 'Permintaan Lab Mikrobiologi (bug tabel diperbaiki)',
            ],
            'specimenlabpk' => [
                'name' => 'Specimen Lab PK', 'category' => 'Laboratorium', 'fhir' => 'Specimen',
                'schedule' => 'full', 'class' => LabModules::class, 'method' => 'runSpecimenLab', 'args' => [false],
                'desc' => 'Spesimen Lab Patologi Klinik',
            ],
            'specimenlabmb' => [
                'name' => 'Specimen Lab MB', 'category' => 'Laboratorium', 'fhir' => 'Specimen',
                'schedule' => 'full', 'class' => LabModules::class, 'method' => 'runSpecimenLab', 'args' => [true],
                'desc' => 'Spesimen Lab Mikrobiologi',
            ],
            'observationlabpk' => [
                'name' => 'Observation Lab PK', 'category' => 'Laboratorium', 'fhir' => 'Observation',
                'schedule' => 'full', 'class' => LabModules::class, 'method' => 'runObservationLab', 'args' => [false],
                'desc' => 'Hasil Lab PK (bug nm_perawatan diperbaiki)',
            ],
            'observationlabmb' => [
                'name' => 'Observation Lab MB', 'category' => 'Laboratorium', 'fhir' => 'Observation',
                'schedule' => 'full', 'class' => LabModules::class, 'method' => 'runObservationLab', 'args' => [true],
                'desc' => 'Hasil Lab MB (bug nm_perawatan diperbaiki)',
            ],
            'diagnosticreportlabpk' => [
                'name' => 'DiagnosticReport Lab PK', 'category' => 'Laboratorium', 'fhir' => 'DiagnosticReport',
                'schedule' => 'full', 'class' => LabModules::class, 'method' => 'runDiagnosticReportLab', 'args' => [false],
                'desc' => 'Laporan diagnostik Lab PK',
            ],
            'diagnosticreportlabmb' => [
                'name' => 'DiagnosticReport Lab MB', 'category' => 'Laboratorium', 'fhir' => 'DiagnosticReport',
                'schedule' => 'full', 'class' => LabModules::class, 'method' => 'runDiagnosticReportLab', 'args' => [true],
                'desc' => 'Laporan diagnostik Lab MB (bug tabel diperbaiki)',
            ],
            'careplan' => [
                'name' => 'CarePlan (RTL)', 'category' => 'Klinis', 'fhir' => 'CarePlan',
                'schedule' => 'full', 'class' => ClinicalModules::class, 'method' => 'runCarePlan', 'args' => [],
                'desc' => 'Rencana tindak lanjut medis & keperawatan',
            ],
            'qrtelaahresep' => [
                'name' => 'Telaah Resep (QR)', 'category' => 'Farmasi', 'fhir' => 'QuestionnaireResponse',
                'schedule' => 'full', 'class' => PharmacyModules::class, 'method' => 'runQrTelaahResep', 'args' => [],
                'desc' => 'Pengkajian resep & telaah obat farmasi',
            ],
            'alergi' => [
                'name' => 'Alergi (AllergyIntolerance)', 'category' => 'Klinis', 'fhir' => 'AllergyIntolerance',
                'schedule' => 'full', 'class' => ClinicalModules::class, 'method' => 'runAlergi', 'args' => [],
                'desc' => 'Riwayat alergi pasien (bug status Ranap diperbaiki)',
            ],
            'kirimdicomrouter' => [
                'name' => 'Orthanc DICOM Router', 'category' => 'Radiologi', 'fhir' => 'Orthanc PACS',
                'schedule' => 'full', 'class' => RadiologyModules::class, 'method' => 'runKirimDicomRouter', 'args' => [],
                'desc' => 'Pengiriman Study DICOM Orthanc ke DICOMROUTER',
            ],
        ];
    }

    public function run(
        string $mode,
        string $tgl1,
        string $tgl2,
        ?string $singleModule = null,
        bool $dryRun = false,
        string $triggerSource = 'cli',
        ?callable $progressCallback = null,
        array $filters = []
    ): array {
        $normFilters = [
            'kd_pj'         => trim((string)($filters['kd_pj'] ?? '')),
            'status_lanjut' => trim((string)($filters['status_lanjut'] ?? '')),
            'kd_poli'       => trim((string)($filters['kd_poli'] ?? '')),
            'no_rawat'      => trim((string)($filters['no_rawat'] ?? '')),
        ];

        // File lock anti-overlapping per mode
        $lockKey = $normFilters['no_rawat'] !== ''
            ? 'patient_' . preg_replace('/[^A-Za-z0-9]/', '_', $normFilters['no_rawat'])
            : (($mode === 'module' && $singleModule) ? 'mod_' . $singleModule : 'mode_' . $mode);
        $lockFile = $this->config['lock_dir'] . '/' . $lockKey . '.lock';
        $fp = @fopen($lockFile, 'c+');
        if (!$fp || !flock($fp, LOCK_EX | LOCK_NB)) {
            if ($fp) {
                fclose($fp);
            }
            return [
                'success' => false,
                'locked'  => true,
                'message' => "Proses '{$lockKey}' masih sedang berjalan. Eksekusi dilewati agar tidak tumpang tindih.",
            ];
        }

        // Tentukan daftar modul yang akan dijalankan
        $moduleKeys = [];
        if ($mode === 'module') {
            if (!$singleModule || !isset($this->registry[$singleModule])) {
                flock($fp, LOCK_UN);
                fclose($fp);
                return ['success' => false, 'message' => "Modul tidak ditemukan: {$singleModule}"];
            }
            $moduleKeys = [$singleModule];
        } elseif ($mode === 'fast') {
            foreach ($this->registry as $k => $meta) {
                if ($meta['schedule'] === 'fast' && $this->store->isModuleEnabled($k)) {
                    $moduleKeys[] = $k;
                }
            }
        } elseif ($mode === 'full') {
            foreach ($this->registry as $k => $meta) {
                if (($meta['schedule'] === 'full' || $k === 'encounter') && $this->store->isModuleEnabled($k)) {
                    $moduleKeys[] = $k;
                }
            }
        } else { // 'all'
            foreach ($this->registry as $k => $meta) {
                if ($this->store->isModuleEnabled($k)) {
                    $moduleKeys[] = $k;
                }
            }
        }

        $runLabel = ($mode === 'module') ? "module:{$singleModule}" : $mode;
        if ($normFilters['no_rawat'] !== '') {
            $runLabel = "patient:{$normFilters['no_rawat']}";
        } else {
            $tags = [];
            if ($normFilters['kd_pj'] !== '') $tags[] = 'pj=' . $normFilters['kd_pj'];
            if ($normFilters['status_lanjut'] !== '') $tags[] = $normFilters['status_lanjut'];
            if (!empty($tags)) {
                $runLabel .= ' [' . implode(',', $tags) . ']';
            }
        }
        $runId = $this->store->startRun($runLabel, $triggerSource, $tgl1, $tgl2, $dryRun);
        $totals = ['found' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0];
        $summary = [];
        $instances = [];
        $hasError = false;

        try {
            // Prune log lama saat mode full/all
            if (in_array($mode, ['full', 'all'], true)) {
                $this->store->pruneOldLogs();
            }

            foreach ($moduleKeys as $key) {
                // Jangan jalankan master medication / kirimdicomrouter saat kirim ulang khusus 1 pasien
                if ($normFilters['no_rawat'] !== '' && $key === 'medication') {
                    continue;
                }
                $meta = $this->registry[$key];
                $cls = $meta['class'];
                if (!isset($instances[$cls])) {
                    $instances[$cls] = new $cls($this->db, $this->client, $this->store, $this->config);
                }
                /** @var BaseSyncModule $mod */
                $mod = $instances[$cls];
                $mod->prepareContext($runId, $key, $dryRun, $normFilters);

                $modRunId = $this->store->startModuleRun($runId, $key, $meta['name'], $meta['category']);
                $t0 = microtime(true);
                $modStatus = 'done';
                $modErr = '';

                try {
                    $args = array_merge([$tgl1, $tgl2], $meta['args']);
                    call_user_func_array([$mod, $meta['method']], $args);
                    $stats = $mod->getStats();
                    $modErr = $mod->getLastError();
                    if ($stats['failed'] > 0) {
                        $modStatus = ($stats['sent'] > 0) ? 'partial' : 'error';
                    }
                } catch (Throwable $e) {
                    $hasError = true;
                    $modStatus = 'error';
                    $modErr = $e->getMessage();
                    $stats = $mod->getStats();
                }

                $durMs = (int)round((microtime(true) - $t0) * 1000);
                $this->store->finishModuleRun($modRunId, $modStatus, $stats, $durMs, $modErr);

                $totals['found']   += $stats['found'];
                $totals['sent']    += $stats['sent'];
                $totals['failed']  += $stats['failed'];
                $totals['skipped'] += $stats['skipped'];

                $summary[$key] = [
                    'name'        => $meta['name'],
                    'status'      => $modStatus,
                    'found'       => $stats['found'],
                    'sent'        => $stats['sent'],
                    'failed'      => $stats['failed'],
                    'skipped'     => $stats['skipped'],
                    'duration_ms' => $durMs,
                    'last_error'  => $modErr,
                ];

                if ($progressCallback !== null) {
                    $progressCallback($key, $summary[$key]);
                }
            }

            $runStatus = $hasError ? 'error' : ($totals['failed'] > 0 ? 'partial' : 'done');
            $this->store->finishRun($runId, $runStatus, $totals, $summary);
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }

        return [
            'success' => true,
            'run_id'  => $runId,
            'mode'    => $runLabel,
            'dry_run' => $dryRun,
            'tgl1'    => $tgl1,
            'tgl2'    => $tgl2,
            'totals'  => $totals,
            'modules' => $summary,
        ];
    }
}
