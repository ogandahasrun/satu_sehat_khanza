<?php
include "koneksi.php";

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $URLAUTHSATUSEHAT . '/accesstoken?grant_type=client_credentials');
curl_setopt($ch, CURLOPT_POST, 1);
curl_setopt($ch, CURLOPT_POSTFIELDS, "client_id=" . $CLIENTID . "&client_secret=" . $CLIENTSECRET);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$result = curl_exec($ch);
curl_close($ch);

$token_data = json_decode($result, true);

if (isset($token_data['access_token'])) {
    echo "AUTH SUCCESS\n";
    $token = $token_data['access_token'];

    // Check Organization
    $ch2 = curl_init();
    curl_setopt($ch2, CURLOPT_URL, $URLFHIRSATUSEHAT . '/Organization/' . $ORGANIZATIONID);
    curl_setopt($ch2, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch2, CURLOPT_HTTPHEADER, array(
        'Authorization: Bearer ' . $token
    ));
    $org_result = curl_exec($ch2);
    curl_close($ch2);
    echo "ORGANIZATION: " . $org_result;
} else {
    echo "AUTH FAILED: " . $result;
}
?>
