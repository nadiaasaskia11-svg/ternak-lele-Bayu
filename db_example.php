<?php
$host = 'YOUR_DB_HOST';
$port = '5432';
$dbname = 'YOUR_DB_NAME';
$user = 'YOUR_DB_USER';
$password = 'YOUR_DB_PASSWORD';

try {
    $conn = new PDO(
        "pgsql:host=$host;port=$port;dbname=$dbname;sslmode=require",
        $user,
        $password
    );

    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

} catch (PDOException $e) {
    die("Koneksi database gagal: " . $e->getMessage());
}
?>