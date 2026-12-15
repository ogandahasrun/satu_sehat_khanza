<?php
/**
 * SatuSehatClient - HTTP Client untuk API SatuSehat Kemenkes
 * Fitur:
 * - OAuth2 token cache persisten di SQLite (tidak request ulang setiap baris)
 * - Auto-retry 1x jika token 401 Unauthorized
 * - Lookup & cache IHS Number Pasien (/Patient) dan Praktisi (/Practitioner)
 * - Parsing error FHIR OperationOutcome yang mudah dibaca
 */
class SatuSehatClient
{
    private string $authUrl;
    private string $fhirUrl;
    private string $clientId;
    private string $clientSecret;
    private string $orgId;
    private MonitorStore $store;
    private array $config;

    // In-memory cache untuk mempercepat dalam 1 proses
    private ?string $memToken = null;
    private array $memIhs = [];

    public function __construct(
        string $authUrl,
        string $fhirUrl,
        string $clientId,
        string $clientSecret,
        string $orgId,
        MonitorStore $store,
        array $config
    ) {
        $this->authUrl = rtrim($authUrl, '/');
        $this->fhirUrl = rtrim($fhirUrl, '/');
        $this->clientId = $clientId;
        $this->clientSecret = $clientSecret;
        $this->orgId = $orgId;
        $this->store = $store;
        $this->config = $config;
    }

    public function getOrgId(): string
    {
        return $this->orgId;
    }

    public function getFhirUrl(): string
    {
        return $this->fhirUrl;
    }

    public function getToken(bool $forceRefresh = false): array
    {
        if (!$forceRefresh && $this->memToken !== null) {
            return ['success' => true, 'token' => $this->memToken, 'cached' => true];
        }
        if (!$forceRefresh) {
            $cached = $this->store->getCachedToken();
            if ($cached && !empty($cached['access_token'])) {
                $this->memToken = $cached['access_token'];
                return ['success' => true, 'token' => $this->memToken, 'cached' => true];
            }
        }

        $url = $this->authUrl . '/accesstoken?grant_type=client_credentials';
        $body = http_build_query([
            'client_id'     => $this->clientId,
            'client_secret' => $this->clientSecret,
        ]);

        $res = $this->rawRequest('POST', $url, $body, [
            'Content-Type: application/x-www-form-urlencoded',
        ]);

        if (!$res['ok']) {
            return [
                'success' => false,
                'message' => 'Gagal autentikasi OAuth2 SatuSehat: ' . $res['error'],
                'http_code' => $res['http_code'],
            ];
        }

        $json = json_decode($res['body'], true);
        $token = $json['access_token'] ?? '';
        if ($token === '') {
            return [
                'success' => false,
                'message' => 'Response token tidak mengandung access_token: ' . mb_substr($res['body'], 0, 300),
                'http_code' => $res['http_code'],
            ];
        }

        $expiresIn = (int)($json['expires_in'] ?? 3599);
        $this->memToken = $token;
        $this->store->saveToken($token, $expiresIn);

        return ['success' => true, 'token' => $token, 'cached' => false];
    }

    public function getPatientIhs(string $nik): string
    {
        return $this->lookupIhs('patient', $nik);
    }

    public function getPractitionerIhs(string $nik): string
    {
        return $this->lookupIhs('practitioner', $nik);
    }

    private function lookupIhs(string $type, string $nik): string
    {
        $nik = trim($nik);
        if ($nik === '' || strlen($nik) < 8) {
            return '';
        }

        $cacheKey = $type . ':' . $nik;
        if (array_key_exists($cacheKey, $this->memIhs)) {
            return $this->memIhs[$cacheKey];
        }

        $cached = $this->store->getCachedIhs($type, $nik);
        if ($cached !== null) {
            $this->memIhs[$cacheKey] = $cached;
            return $cached;
        }

        $resource = ($type === 'patient') ? 'Patient' : 'Practitioner';
        $endpoint = '/' . $resource . '?identifier=' . rawurlencode('https://fhir.kemkes.go.id/id/nik|' . $nik);
        $res = $this->request('GET', $endpoint);

        $ihsId = '';
        if ($res['success'] && is_array($res['data'])) {
            $entries = $res['data']['entry'] ?? [];
            if (is_array($entries) && isset($entries[0]['resource']['id'])) {
                $ihsId = (string)$entries[0]['resource']['id'];
            }
        }

        // Hanya simpan ke cache jika HTTP call berhasil (2xx), jangan cache jika network error
        if ($res['http_code'] >= 200 && $res['http_code'] < 300) {
            $this->store->saveIhs($type, $nik, $ihsId);
            $this->memIhs[$cacheKey] = $ihsId;
        }

        return $ihsId;
    }

    public function request(string $method, string $endpoint, ?array $payload = null, bool $retried = false): array
    {
        $url = $this->fhirUrl . '/' . ltrim($endpoint, '/');
        return $this->requestAbsolute($method, $url, $payload, $retried);
    }

    /**
     * Request ke URL absolut SATUSEHAT (misalnya Master Data Wilayah /masterdata/v1/...)
     * menggunakan token OAuth2 dan auto-retry 401 yang sama.
     */
    public function requestAbsolute(string $method, string $url, ?array $payload = null, bool $retried = false): array
    {
        $tokenRes = $this->getToken($retried);
        if (!$tokenRes['success']) {
            return [
                'success'       => false,
                'http_code'     => $tokenRes['http_code'] ?? 0,
                'resource_id'   => '',
                'data'          => null,
                'raw_body'      => '',
                'request_json'  => $payload !== null ? json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                'error_message' => $tokenRes['message'],
            ];
        }

        $jsonBody = $payload !== null ? json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
        $headers = [
            'Authorization: Bearer ' . $tokenRes['token'],
            'Accept: application/json',
        ];
        if ($jsonBody !== null) {
            $headers[] = 'Content-Type: application/json';
        }

        $res = $this->rawRequest($method, $url, $jsonBody, $headers);

        // Auto-retry sekali jika 401 (token expired di sisi server)
        if ($res['http_code'] === 401 && !$retried) {
            $this->memToken = null;
            $this->store->clearToken();
            return $this->requestAbsolute($method, $url, $payload, true);
        }

        $decoded = json_decode($res['body'], true);
        $isHttpSuccess = ($res['http_code'] >= 200 && $res['http_code'] < 300) && $res['ok'];
        $resourceId = is_array($decoded) && isset($decoded['id']) ? (string)$decoded['id'] : '';

        $errMsg = '';
        if (!$isHttpSuccess) {
            $errMsg = $this->extractFhirError($decoded, $res['body'], $res['error'], $res['http_code']);
        }

        return [
            'success'       => $isHttpSuccess,
            'http_code'     => $res['http_code'],
            'resource_id'   => $resourceId,
            'data'          => $decoded,
            'raw_body'      => $res['body'],
            'request_json'  => $jsonBody,
            'error_message' => $errMsg,
        ];
    }

    private function extractFhirError($decoded, string $rawBody, string $curlErr, int $httpCode): string
    {
        if ($curlErr !== '') {
            return 'cURL Error: ' . $curlErr;
        }
        if (is_array($decoded)) {
            if (($decoded['resourceType'] ?? '') === 'OperationOutcome' && !empty($decoded['issue'])) {
                $parts = [];
                foreach ($decoded['issue'] as $issue) {
                    $txt = $issue['details']['text'] ?? $issue['diagnostics'] ?? $issue['code'] ?? 'Error';
                    $expr = !empty($issue['expression']) ? ' [' . implode(', ', (array)$issue['expression']) . ']' : '';
                    $parts[] = $txt . $expr;
                }
                return "HTTP {$httpCode}: " . implode(' | ', $parts);
            }
            if (!empty($decoded['fault']['faultstring'])) {
                return "HTTP {$httpCode}: " . $decoded['fault']['faultstring'];
            }
            if (!empty($decoded['message'])) {
                return "HTTP {$httpCode}: " . $decoded['message'];
            }
        }
        return "HTTP {$httpCode}: " . mb_substr(trim($rawBody), 0, 300);
    }

    private function rawRequest(string $method, string $url, ?string $body, array $headers): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => strtoupper($method),
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => (int)($this->config['http_timeout'] ?? 45),
            CURLOPT_CONNECTTIMEOUT => (int)($this->config['http_connect_timeout'] ?? 15),
            CURLOPT_SSL_VERIFYPEER => (bool)($this->config['ssl_verify'] ?? true),
            CURLOPT_SSL_VERIFYHOST => (bool)($this->config['ssl_verify'] ?? true) ? 2 : 0,
        ]);

        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $response = curl_exec($ch);
        $curlErr = curl_error($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false) {
            return ['ok' => false, 'http_code' => $httpCode, 'body' => '', 'error' => $curlErr];
        }
        return ['ok' => true, 'http_code' => $httpCode, 'body' => $response, 'error' => ''];
    }
}
