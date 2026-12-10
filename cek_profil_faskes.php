<?php
$token = "";
$result_data = null;
$error = "";
$parsed_codes = [];

// Default URL API (Production)
$default_auth = "https://api-satusehat.kemkes.go.id/oauth2/v1";
$default_fhir = "https://api-satusehat.kemkes.go.id/fhir-r4/v1";

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $url_auth = $_POST['url_auth'] ?? $default_auth;
    $url_fhir = $_POST['url_fhir'] ?? $default_fhir;
    $client_id = trim($_POST['client_id'] ?? '');
    $client_secret = trim($_POST['client_secret'] ?? '');
    $organization_id = trim($_POST['organization_id'] ?? '');

    if ($client_id && $client_secret && $organization_id) {
        // 1. Dapatkan Access Token
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url_auth . '/accesstoken?grant_type=client_credentials');
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, "client_id=" . $client_id . "&client_secret=" . $client_secret);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false); // Matikan sementara jika ada isu sertifikat SSL lokal
        $result = curl_exec($ch);
        curl_close($ch);

        $token_data = json_decode($result, true);

        if (isset($token_data['access_token'])) {
            $token = $token_data['access_token'];

            // 2. Dapatkan Data Organization
            $ch2 = curl_init();
            curl_setopt($ch2, CURLOPT_URL, $url_fhir . '/Organization/' . $organization_id);
            curl_setopt($ch2, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch2, CURLOPT_HTTPHEADER, array(
                'Authorization: Bearer ' . $token
            ));
            curl_setopt($ch2, CURLOPT_SSL_VERIFYPEER, false);
            $org_result = curl_exec($ch2);
            curl_close($ch2);
            
            $result_data = json_decode($org_result, true);

            // Cek apakah ada error dari FHIR
            if (isset($result_data['issue'])) {
                 $error = "Gagal mengambil data Organisasi: " . ($result_data['issue'][0]['diagnostics'] ?? 'Terjadi kesalahan tidak dikenal');
            } else if (isset($result_data['resourceType']) && $result_data['resourceType'] == 'Organization') {
                // Parsing struktur Administrative Code
                if (isset($result_data['address']) && is_array($result_data['address'])) {
                    foreach ($result_data['address'] as $address) {
                        if (isset($address['extension'])) {
                            foreach ($address['extension'] as $ext) {
                                if (isset($ext['url']) && strpos($ext['url'], 'administrativeCode') !== false) {
                                    if (isset($ext['extension'])) {
                                        foreach ($ext['extension'] as $sub_ext) {
                                            $parsed_codes[$sub_ext['url']] = $sub_ext['valueCode'] ?? '';
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }
        } else {
            $error = "Autentikasi Gagal! Periksa kembali Client ID dan Client Secret.";
        }
    } else {
        $error = "Pastikan Client ID, Client Secret, dan Organization ID sudah diisi.";
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cek Profil & Kode Wilayah Faskes - SatuSehat</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #10b981;
            --primary-dark: #059669;
            --bg-color: #f3f4f6;
            --card-bg: #ffffff;
            --text-main: #1f2937;
            --text-muted: #6b7280;
            --border-color: #e5e7eb;
        }
        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--bg-color);
            color: var(--text-main);
            margin: 0;
            padding: 2rem 1rem;
            display: flex;
            justify-content: center;
        }
        .container {
            max-width: 800px;
            width: 100%;
        }
        .card {
            background-color: var(--card-bg);
            border-radius: 12px;
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            padding: 2rem;
            margin-bottom: 2rem;
        }
        h1 {
            font-size: 1.5rem;
            font-weight: 700;
            margin-top: 0;
            margin-bottom: 0.5rem;
            color: #111827;
        }
        p.subtitle {
            color: var(--text-muted);
            font-size: 0.95rem;
            margin-bottom: 2rem;
        }
        .form-group {
            margin-bottom: 1.5rem;
        }
        label {
            display: block;
            font-size: 0.875rem;
            font-weight: 500;
            margin-bottom: 0.5rem;
            color: #374151;
        }
        input[type="text"] {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            font-size: 1rem;
            font-family: inherit;
            box-sizing: border-box;
            transition: border-color 0.2s;
        }
        input[type="text"]:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.2);
        }
        button {
            background-color: var(--primary);
            color: white;
            border: none;
            padding: 0.75rem 1.5rem;
            font-size: 1rem;
            font-weight: 600;
            border-radius: 8px;
            cursor: pointer;
            width: 100%;
            transition: background-color 0.2s, transform 0.1s;
        }
        button:hover {
            background-color: var(--primary-dark);
        }
        button:active {
            transform: scale(0.98);
        }
        .alert {
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
            font-size: 0.95rem;
        }
        .alert-error {
            background-color: #fee2e2;
            color: #b91c1c;
            border: 1px solid #f87171;
        }
        .alert-success {
            background-color: #d1fae5;
            color: #047857;
            border: 1px solid #34d399;
        }
        .result-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1rem;
            margin-top: 1.5rem;
        }
        .data-box {
            background: #f9fafb;
            border: 1px solid var(--border-color);
            padding: 1rem;
            border-radius: 8px;
        }
        .data-box h3 {
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--text-muted);
            margin: 0 0 0.5rem 0;
        }
        .data-box p {
            font-size: 1.25rem;
            font-weight: 600;
            margin: 0;
            color: var(--primary-dark);
        }
        .code-snippet {
            background-color: #1f2937;
            color: #f3f4f6;
            padding: 1.5rem;
            border-radius: 8px;
            font-family: monospace;
            overflow-x: auto;
            margin-top: 1rem;
            line-height: 1.5;
        }
        .flex-row {
            display: flex;
            gap: 1rem;
        }
        .flex-row .form-group {
            flex: 1;
        }
    </style>
</head>
<body>

<div class="container">
    <div class="card">
        <h1>🔍 Cek Kode Wilayah Faskes</h1>
        <p class="subtitle">Tarik data kode wilayah (Provinsi, Kabupaten, Kecamatan, Kelurahan) langsung dari server SatuSehat untuk dimasukkan ke file <b>koneksi.php</b>.</p>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST">
            <div class="flex-row">
                <div class="form-group">
                    <label>URL Auth</label>
                    <input type="text" name="url_auth" value="<?= htmlspecialchars($_POST['url_auth'] ?? $default_auth) ?>" required>
                </div>
                <div class="form-group">
                    <label>URL FHIR</label>
                    <input type="text" name="url_fhir" value="<?= htmlspecialchars($_POST['url_fhir'] ?? $default_fhir) ?>" required>
                </div>
            </div>

            <div class="form-group">
                <label>Organization ID</label>
                <input type="text" name="organization_id" placeholder="Contoh: 101229821" value="<?= htmlspecialchars($_POST['organization_id'] ?? '') ?>" required>
            </div>
            
            <div class="form-group">
                <label>Client ID</label>
                <input type="text" name="client_id" placeholder="Masukkan Client ID" value="<?= htmlspecialchars($_POST['client_id'] ?? '') ?>" required>
            </div>
            
            <div class="form-group">
                <label>Client Secret</label>
                <input type="text" name="client_secret" placeholder="Masukkan Client Secret" value="<?= htmlspecialchars($_POST['client_secret'] ?? '') ?>" required>
            </div>

            <button type="submit">Tarik Data Faskes</button>
        </form>
    </div>

    <?php if ($result_data && isset($result_data['resourceType']) && $result_data['resourceType'] == 'Organization'): ?>
    <div class="card">
        <h1>✅ Data Ditemukan</h1>
        <p class="subtitle">Profil Faskes: <b><?= htmlspecialchars($result_data['name'] ?? 'Tidak diketahui') ?></b></p>
        
        <?php if (empty($parsed_codes)): ?>
            <div class="alert alert-error">Data kode administratif tidak ditemukan pada response FHIR Organisasi ini.</div>
        <?php else: ?>
            <div class="alert alert-success">Berhasil mengekstrak kode wilayah! Silakan salin variabel di bawah ini ke file koneksi.php Anda.</div>
            
            <div class="result-grid">
                <div class="data-box">
                    <h3>Provinsi (province)</h3>
                    <p><?= htmlspecialchars($parsed_codes['province'] ?? '-') ?></p>
                </div>
                <div class="data-box">
                    <h3>Kab/Kota (city)</h3>
                    <p><?= htmlspecialchars($parsed_codes['city'] ?? '-') ?></p>
                </div>
                <div class="data-box">
                    <h3>Kecamatan (district)</h3>
                    <p><?= htmlspecialchars($parsed_codes['district'] ?? '-') ?></p>
                </div>
                <div class="data-box">
                    <h3>Kelurahan (village)</h3>
                    <p><?= htmlspecialchars($parsed_codes['village'] ?? '-') ?></p>
                </div>
            </div>

            <h3 style="margin-top:2rem; font-size:1rem;">Snippet untuk koneksi.php</h3>
            <div class="code-snippet">
$KELURAHANSATUSEHAT = "<?= htmlspecialchars($parsed_codes['village'] ?? '') ?>";<br>
$KECAMATANSATUSEHAT = "<?= htmlspecialchars($parsed_codes['district'] ?? '') ?>";<br>
$KABUPATENSATUSEHAT = "<?= htmlspecialchars($parsed_codes['city'] ?? '') ?>";<br>
$PROPINSISATUSEHAT = "<?= htmlspecialchars($parsed_codes['province'] ?? '') ?>";
            </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

</body>
</html>
