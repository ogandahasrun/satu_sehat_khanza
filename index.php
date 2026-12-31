<?php
$page_title = "Dashboard";
$current_page = "index";
require_once 'koneksi.php';
include 'layout/header.php';
?>

<div class="welcome-card card mb-4">
    <div class="card-body">
        <h2>Selamat Datang di Modul SatuSehat</h2>
        <p>Aplikasi ini digunakan untuk mengintegrasikan data Rumah Sakit ke platform SatuSehat Kementerian Kesehatan Republik Indonesia.</p>
        <p>Silakan gunakan menu di sebelah kiri untuk mengakses modul-modul integrasi yang tersedia seperti Encounter, Episode of Care, dan Vaksin.</p>
    </div>
</div>

<div class="dashboard-cards mt-4">
    <a href="service_monitor.php" style="text-decoration: none; color: inherit;">
        <div class="card stat-card primary">
            <div class="card-icon"><i class="fas fa-satellite-dish"></i></div>
            <div class="card-info">
                <h3>Monitoring Service</h3>
                <p>Pantau &amp; Jalankan 30 Modul Otomatis</p>
            </div>
        </div>
    </a>
    <a href="patient_monitor.php" style="text-decoration: none; color: inherit;">
        <div class="card stat-card success">
            <div class="card-icon"><i class="fas fa-user-injured"></i></div>
            <div class="card-info">
                <h3>Monitoring Per Pasien</h3>
                <p>Cek Status &amp; Error Kirim per Kunjungan</p>
            </div>
        </div>
    </a>
    <a href="satu_sehat_kirim_encounter.php" style="text-decoration: none; color: inherit;">
        <div class="card stat-card primary">
            <div class="card-icon"><i class="fas fa-file-medical"></i></div>
            <div class="card-info">
                <h3>Encounter</h3>
                <p>Kelola Data Kunjungan Pasien</p>
            </div>
        </div>
    </a>
    <a href="satu_sehat_kirim_episode_of_care.php" style="text-decoration: none; color: inherit;">
        <div class="card stat-card success">
            <div class="card-icon"><i class="fas fa-notes-medical"></i></div>
            <div class="card-info">
                <h3>Episode of Care</h3>
                <p>Kelola Periode Perawatan</p>
            </div>
        </div>
    </a>
    <a href="satu_sehat_kirim_vaksin.php" style="text-decoration: none; color: inherit;">
        <div class="card stat-card warning">
            <div class="card-icon"><i class="fas fa-syringe"></i></div>
            <div class="card-info">
                <h3>Vaksinasi</h3>
                <p>Kelola Data Vaksin &amp; Imunisasi</p>
            </div>
        </div>
    </a>
    <a href="satu_sehat_kirim_alergi.php" style="text-decoration: none; color: inherit;">
        <div class="card stat-card warning">
            <div class="card-icon"><i class="fas fa-hand-dots"></i></div>
            <div class="card-info">
                <h3>Alergi (AllergyIntolerance)</h3>
                <p>Pantau &amp; Kirim Data Alergi Ralan/Ranap</p>
            </div>
        </div>
    </a>
    <a href="satu_sehat_kirim_diet.php" style="text-decoration: none; color: inherit;">
        <div class="card stat-card success">
            <div class="card-icon"><i class="fas fa-utensils"></i></div>
            <div class="card-info">
                <h3>Diet (Composition)</h3>
                <p>ADIME &amp; Asuhan Gizi → Composition</p>
            </div>
        </div>
    </a>
    <a href="satu_sehat_kirim_nutrition_order.php" style="text-decoration: none; color: inherit;">
        <div class="card stat-card primary">
            <div class="card-icon"><i class="fas fa-bowl-food"></i></div>
            <div class="card-info">
                <h3>Instruksi Gizi (NutritionOrder)</h3>
                <p>Order Diet Oral &amp; Enteral (Terpisah dari Diet)</p>
            </div>
        </div>
    </a>
    <a href="satu_sehat_mapping_organisasi.php" style="text-decoration: none; color: inherit;">
        <div class="card stat-card primary">
            <div class="card-icon"><i class="fas fa-sitemap"></i></div>
            <div class="card-info">
                <h3>Mapping Organisasi</h3>
                <p>Kelola Mapping Departemen ke SATUSEHAT</p>
            </div>
        </div>
    </a>
    <a href="satu_sehat_medication.php" style="text-decoration: none; color: inherit;">
        <div class="card stat-card success">
            <div class="card-icon"><i class="fas fa-pills"></i></div>
            <div class="card-info">
                <h3>Master Medication (Obat)</h3>
                <p>Mapping KFA, POST &amp; PUT Medication SATUSEHAT</p>
            </div>
        </div>
    </a>
</div>

<style>
.mb-4 { margin-bottom: 1.5rem; }
.stat-card { cursor: pointer; }
</style>

<?php
include 'layout/footer.php';
?>
