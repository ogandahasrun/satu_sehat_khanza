<?php 
$koneksi = mysqli_connect("localhost","user","password","database");
if (mysqli_connect_errno()){
	echo "Koneksi database gagal : " . mysqli_connect_error();
}else{
echo "";
}

//KONFIGURASI SATU SEHAT
$URLAUTHSATUSEHAT = "https://api-satusehat.kemkes.go.id/oauth2/v1";
$URLFHIRSATUSEHAT = "https://api-satusehat.kemkes.go.id/fhir-r4/v1";
$URLRMESATUSEHAT = "https://api-satusehat.kemkes.go.id/ssrme/v2/ntl";   
$URLAPPLINKSATUSEHAT = "https://applink-stg.dto.kemkes.go.id/ssm/tte";
$IDORGBPJSSATUSEHAT = "-";
$ORGANIZATIONID = "-";
$CLIENTID = "-";
$CLIENTSECRET = "-";
$KELURAHANSATUSEHAT = "-";
$KECAMATANSATUSEHAT = "-";
$KABUPATENSATUSEHAT = "-";
$PROPINSISATUSEHAT = "-";
$KODEPOSSATUSEHAT = "-";

?>
