<?php
$page_title = "Mapping Organisasi (Departemen)";
$current_page = "mapping_organisasi";
require_once 'koneksi.php';
include 'layout/header.php';

$message = "";

// Ambil data default dari tabel setting
$query_setting = mysqli_query($koneksi, "SELECT alamat_instansi, kontak, email FROM setting LIMIT 1");
$data_setting = mysqli_fetch_assoc($query_setting);
$default_alamat = $data_setting['alamat_instansi'] ?? '';
$default_kontak = $data_setting['kontak'] ?? '';
$default_email = $data_setting['email'] ?? '';

if (isset($_POST['simpan_organisasi'])) {
    $identifier_value = $_POST['identifier_value'];
    $nama_organisasi = $_POST['nama_organisasi'];
    // Ambil langsung dari tabel setting (Sesuai request user)
    $telepon = $default_kontak;
    $email = $default_email;
    $jalan = $default_alamat;
    
    // Create token
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $URLAUTHSATUSEHAT . '/accesstoken?grant_type=client_credentials');
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, "client_id=" . $CLIENTID . "&client_secret=" . $CLIENTSECRET);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $result_auth = curl_exec($ch);
    curl_close($ch);
    $token_data = json_decode($result_auth, true);
    
    if (isset($token_data['access_token'])) {
        $token = $token_data['access_token'];
        
        $json_data = array(
            "resourceType" => "Organization",
            "active" => true,
            "identifier" => array(
                array(
                    "use" => "official",
                    "system" => "http://sys-ids.kemkes.go.id/organization/" . $ORGANIZATIONID,
                    "value" => $identifier_value
                )
            ),
            "type" => array(
                array(
                    "coding" => array(
                        array(
                            "system" => "http://terminology.hl7.org/CodeSystem/organization-type",
                            "code" => "dept",
                            "display" => "Hospital Department"
                        )
                    )
                )
            ),
            "name" => $nama_organisasi,
            "telecom" => array(
                array(
                    "system" => "phone",
                    "value" => $telepon,
                    "use" => "work"
                ),
                array(
                    "system" => "email",
                    "value" => trim($email),
                    "use" => "work"
                )
            ),
            "address" => array(
                array(
                    "use" => "work",
                    "type" => "both",
                    "line" => array($jalan),
                    "city" => "PRINGSEWU",
                    "postalCode" => $KODEPOSSATUSEHAT,
                    "country" => "ID",
                    "extension" => array(
                        array(
                            "url" => "https://fhir.kemkes.go.id/r4/StructureDefinition/administrativeCode",
                            "extension" => array(
                                array(
                                    "url" => "province",
                                    "valueCode" => $PROPINSISATUSEHAT
                                ),
                                array(
                                    "url" => "city",
                                    "valueCode" => $KABUPATENSATUSEHAT
                                ),
                                array(
                                    "url" => "district",
                                    "valueCode" => $KECAMATANSATUSEHAT
                                ),
                                array(
                                    "url" => "village",
                                    "valueCode" => $KELURAHANSATUSEHAT
                                )
                            )
                        )
                    )
                )
            ),
            "partOf" => array(
                "reference" => "Organization/" . $ORGANIZATIONID
            )
        );
        
        $json_string = json_encode($json_data);
        
        $ch2 = curl_init();
        curl_setopt($ch2, CURLOPT_URL, $URLFHIRSATUSEHAT . '/Organization');
        curl_setopt($ch2, CURLOPT_POST, 1);
        curl_setopt($ch2, CURLOPT_POSTFIELDS, $json_string);
        curl_setopt($ch2, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch2, CURLOPT_HTTPHEADER, array(
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json'
        ));
        
        $result_org = curl_exec($ch2);
        $http_code = curl_getinfo($ch2, CURLINFO_HTTP_CODE);
        curl_close($ch2);
        
        if ($http_code == 201 || $http_code == 200) {
            $resp_arr = json_decode($result_org, true);
            $satusehat_org_id = $resp_arr['id'];
            $message = "<div class='alert alert-success'>Berhasil mendaftarkan departemen/lokasi ke SATUSEHAT. Organization ID: <strong>$satusehat_org_id</strong></div>";
            
            // Create table if not exists and insert
            mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS satu_sehat_mapping_organisasi (
                id INT AUTO_INCREMENT PRIMARY KEY,
                identifier VARCHAR(100),
                nama_organisasi VARCHAR(255),
                satusehat_id VARCHAR(100),
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )");
            mysqli_query($koneksi, "INSERT INTO satu_sehat_mapping_organisasi (identifier, nama_organisasi, satusehat_id) VALUES ('$identifier_value', '$nama_organisasi', '$satusehat_org_id')");

        } else {
            $message = "<div class='alert alert-danger'>Gagal! HTTP Code: $http_code<br>Response: " . htmlspecialchars($result_org) . "</div>";
        }
        
    } else {
        $message = "<div class='alert alert-danger'>Gagal mendapatkan token auth! " . htmlspecialchars($result_auth) . "</div>";
    }
}
?>

<div class="card mb-4">
    <div class="card-header">
        <h4><i class="fas fa-sitemap"></i> Mapping Departemen / Poli ke Organisasi</h4>
    </div>
    <div class="card-body">
        <?= $message ?>
        
        <form method="POST" action="">
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label>Nama Departemen / Poli <span class="text-danger">*</span></label>
                    <input type="text" name="nama_organisasi" class="form-control" placeholder="Contoh: Poli Umum" required>
                </div>
                <div class="col-md-6 mb-3">
                    <label>Kode Internal (Identifier) <span class="text-danger">*</span></label>
                    <input type="text" name="identifier_value" class="form-control" placeholder="Contoh: POLI-UMUM" required>
                    <small class="text-muted">Kode unik yang digunakan secara internal oleh klinik</small>
                </div>
            </div>
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label>Nomor Telepon</label>
                    <input type="text" name="telepon" class="form-control" value="<?= htmlspecialchars($default_kontak) ?>" readonly>
                    <small class="text-muted">Diambil otomatis dari pengaturan (tabel setting)</small>
                </div>
                <div class="col-md-6 mb-3">
                    <label>Email</label>
                    <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($default_email) ?>" readonly>
                    <small class="text-muted">Diambil otomatis dari pengaturan (tabel setting)</small>
                </div>
            </div>
            <div class="mb-3">
                <label>Alamat (Jalan) <span class="text-danger">*</span></label>
                <input type="text" name="jalan" class="form-control" value="<?= htmlspecialchars($default_alamat) ?>" readonly>
                <small class="text-muted">Diambil otomatis dari pengaturan. Provinsi, Kota, dll menggunakan data default koneksi.php</small>
            </div>
            <button type="submit" name="simpan_organisasi" class="btn btn-primary">
                <i class="fas fa-paper-plane"></i> Kirim ke SATUSEHAT & Simpan Mapping
            </button>
        </form>
    </div>
</div>

<?php
// Tampilkan data mapping jika tabel ada
$check_table = mysqli_query($koneksi, "SHOW TABLES LIKE 'satu_sehat_mapping_organisasi'");
if (mysqli_num_rows($check_table) > 0) {
?>
<div class="card mt-4">
    <div class="card-header">
        <h4><i class="fas fa-list"></i> Data Mapping Departemen yang Tersimpan</h4>
    </div>
    <div class="card-body">
        <table class="table table-bordered table-striped">
            <thead>
                <tr>
                    <th>No</th>
                    <th>Kode Internal</th>
                    <th>Nama Departemen / Poli</th>
                    <th>SATUSEHAT ID</th>
                    <th>Waktu Mapping</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $no = 1;
                $query = mysqli_query($koneksi, "SELECT * FROM satu_sehat_mapping_organisasi ORDER BY id DESC");
                while ($row = mysqli_fetch_array($query)) {
                ?>
                <tr>
                    <td><?= $no++ ?></td>
                    <td><?= htmlspecialchars($row['identifier']) ?></td>
                    <td><?= htmlspecialchars($row['nama_organisasi']) ?></td>
                    <td><strong><?= htmlspecialchars($row['satusehat_id']) ?></strong></td>
                    <td><?= htmlspecialchars($row['created_at']) ?></td>
                </tr>
                <?php } ?>
            </tbody>
        </table>
    </div>
</div>
<?php
}

include 'layout/footer.php';
?>
