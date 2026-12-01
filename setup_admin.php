
<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/db.php';

try {
    // Membuat tabel users
    $sql = "
        CREATE TABLE IF NOT EXISTS users (
            id SERIAL PRIMARY KEY,
            username VARCHAR(50) UNIQUE NOT NULL,
            password VARCHAR(255) NOT NULL,
            role VARCHAR(20) NOT NULL DEFAULT 'admin',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ";

    $conn->exec($sql);

    // Data akun Admin
    $username = 'admin';
    $adminPassword = 'Nadiask1711';

    // Enkripsi password
    $hashedPassword = password_hash(
        $adminPassword,
        PASSWORD_DEFAULT
    );

    // Membuat akun jika belum tersedia
    $stmt = $conn->prepare("
        INSERT INTO users (username, password, role)
        VALUES (:username, :password, 'admin')
        ON CONFLICT (username) DO NOTHING
    ");

    $stmt->execute([
        ':username' => $username,
        ':password' => $hashedPassword
    ]);

    echo "Tabel users berhasil dibuat!<br>";
    echo "Setup akun Admin selesai.";

} catch (PDOException $e) {
    die("Terjadi kesalahan: " . $e->getMessage());
}
?>
