<?php
// layout/sidebar.php
if (!isset($current_page)) {
    $current_page = '';
}
?>
<aside class="sidebar">
    <div class="sidebar-header">
        <i class="fas fa-heartbeat logo-icon"></i>
        <h2>SatuSehat</h2>
    </div>
    <ul class="sidebar-menu">
        <li>
            <a href="index.php" class="<?php echo ($current_page == 'index') ? 'active' : ''; ?>">
                <i class="fas fa-home"></i> Dashboard
            </a>
        </li>
        <li>
            <a href="service_monitor.php" class="<?php echo ($current_page == 'service_monitor') ? 'active' : ''; ?>">
                <i class="fas fa-satellite-dish"></i> Monitoring Service
            </a>
        </li>
        <li>
            <a href="patient_monitor.php" class="<?php echo ($current_page == 'patient_monitor') ? 'active' : ''; ?>">
                <i class="fas fa-user-injured"></i> Monitoring Per Pasien
            </a>
        </li>
        <li class="menu-header">Master &amp; Mapping</li>
        <li>
            <a href="satu_sehat_mapping_organisasi.php" class="<?php echo ($current_page == 'mapping_organisasi') ? 'active' : ''; ?>">
                <i class="fas fa-sitemap"></i> Mapping Organisasi
            </a>
        </li>
        <li>
            <a href="satu_sehat_medication.php" class="<?php echo ($current_page == 'medication') ? 'active' : ''; ?>">
                <i class="fas fa-pills"></i> Master Medication (Obat)
            </a>
        </li>
        <li class="menu-header">Integrasi Module</li>
        <li>
            <a href="satu_sehat_kirim_encounter.php" class="<?php echo ($current_page == 'encounter') ? 'active' : ''; ?>">
                <i class="fas fa-file-medical"></i> Encounter
            </a>
        </li>
        <li>
            <a href="satu_sehat_kirim_episode_of_care.php" class="<?php echo ($current_page == 'episode') ? 'active' : ''; ?>">
                <i class="fas fa-notes-medical"></i> Episode of Care
            </a>
        </li>
        <li>
            <a href="satu_sehat_kirim_vaksin.php" class="<?php echo ($current_page == 'vaksin') ? 'active' : ''; ?>">
                <i class="fas fa-syringe"></i> Vaksin
            </a>
        </li>
        <li>
            <a href="satu_sehat_kirim_alergi.php" class="<?php echo ($current_page == 'alergi') ? 'active' : ''; ?>">
                <i class="fas fa-hand-dots"></i> Alergi
            </a>
        </li>
        <li>
            <a href="satu_sehat_kirim_diet.php" class="<?php echo ($current_page == 'diet') ? 'active' : ''; ?>">
                <i class="fas fa-utensils"></i> Diet (Composition)
            </a>
        </li>
        <li>
            <a href="satu_sehat_kirim_nutrition_order.php" class="<?php echo ($current_page == 'nutrition_order') ? 'active' : ''; ?>">
                <i class="fas fa-bowl-food"></i> Instruksi Gizi (NO)
            </a>
        </li>
    </ul>
</aside>
