<?php
/**
 * OrthancClient - Client REST API untuk Orthanc PACS (setara fungsi/ApiOrthanc.class)
 */
class OrthancClient
{
    private string $baseUrl;
    private string $authHeader;
    private string $modality;
    private array $config;

    public function __construct(array $config)
    {
        $this->config = $config;
        $o = $config['orthanc'] ?? [];
        $url = rtrim((string)($o['url'] ?? ''), '/');
        $port = trim((string)($o['port'] ?? '8042'));
        $this->baseUrl = $url !== '' ? ($port !== '' ? "{$url}:{$port}" : $url) : '';
        $user = (string)($o['user'] ?? '');
        $pass = (string)($o['pass'] ?? '');
        $this->authHeader = 'Basic ' . base64_encode("{$user}:{$pass}");
        $this->modality = (string)($o['modality'] ?? 'DICOMROUTER');
    }

    public function isConfigured(): bool
    {
        return $this->baseUrl !== '';
    }

    public function findStudies(string $noRm, string $tgl1Ymd, string $tgl2Ymd): array
    {
        $payload = [
            'Level'  => 'Study',
            'Expand' => true,
            'Query'  => [
                'StudyDate' => $tgl1Ymd . '-' . $tgl2Ymd,
                'PatientID' => $noRm,
            ],
        ];
        return $this->post('/tools/find', $payload);
    }

    public function sendStudyToModality(string $studyId): array
    {
        return $this->post('/modalities/' . rawurlencode($this->modality) . '/store', [$studyId]);
    }

    private function post(string $path, array $payload): array
    {
        $url = $this->baseUrl . $path;
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $json,
            CURLOPT_HTTPHEADER     => [
                'Authorization: ' . $this->authHeader,
                'Content-Type: application/json',
            ],
            CURLOPT_TIMEOUT        => (int)($this->config['http_timeout'] ?? 45),
            CURLOPT_CONNECTTIMEOUT => (int)($this->config['http_connect_timeout'] ?? 15),
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
        ]);
        $body = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false) {
            return ['success' => false, 'http_code' => $code, 'data' => null, 'raw_body' => '', 'request_json' => $json, 'error_message' => 'cURL Error: ' . $err];
        }
        $decoded = json_decode($body, true);
        $ok = ($code >= 200 && $code < 300);
        return [
            'success'       => $ok,
            'http_code'     => $code,
            'data'          => $decoded,
            'raw_body'      => $body,
            'request_json'  => $json,
            'error_message' => $ok ? '' : "HTTP {$code}: " . mb_substr($body, 0, 300),
        ];
    }
}
