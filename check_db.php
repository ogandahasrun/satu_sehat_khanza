<?php
require 'koneksi.php';
$q = mysqli_query($koneksi, 'SHOW COLUMNS FROM setting');
$columns = [];
while($row = mysqli_fetch_assoc($q)){
    $columns[] = $row['Field'];
}
echo json_encode($columns);
?>
