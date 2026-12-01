
<?php
session_start();
require_once __DIR__ . '/db.php';

// Jika sudah login, langsung ke dashboard
if (isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $conn->prepare("
        SELECT id, username, password, role
        FROM users
        WHERE username = :username
        LIMIT 1
    ");

    $stmt->execute([':username' => $username]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (
        $user &&
        $user['role'] === 'admin' &&
        password_verify($password, $user['password'])
    ) {
        session_regenerate_id(true);

        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $user['role'];

        header("Location: index.php");
        exit;
    } else {
        $error = "Username atau password salah!";
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login Admin - Ternak Lele Bayu</title>

<style>
* {
    box-sizing: border-box;
}

body {
    font-family: Arial, sans-serif;
    background: #f3f6f4;
    margin: 0;
    min-height: 100vh;
    display: flex;
    justify-content: center;
    align-items: center;
    color: #26352d;
}

.login-card {
    background: white;
    width: 100%;
    max-width: 420px;
    padding: 35px;
    border-radius: 16px;
    box-shadow: 0 5px 25px #00000012;
}

.logo {
    text-align: center;
    color: #205640;
    font-size: 25px;
    font-weight: bold;
    margin-bottom: 8px;
}

.subtitle {
    text-align: center;
    color: #718078;
    margin-bottom: 30px;
    font-size: 14px;
}

h2 {
    color: #205640;
    text-align: center;
    margin-bottom: 25px;
}

label {
    display: block;
    font-weight: 600;
    margin-bottom: 8px;
}

input {
    width: 100%;
    padding: 13px;
    border: 1px solid #ccd5ce;
    border-radius: 7px;
    margin-bottom: 18px;
    font-size: 14px;
}

input:focus {
    outline: none;
    border-color: #28734e;
}

button {
    width: 100%;
    padding: 13px;
    background: #28734e;
    color: white;
    border: none;
    border-radius: 7px;
    font-size: 15px;
    font-weight: bold;
    cursor: pointer;
}

button:hover {
    background: #205640;
}

.error {
    background: #fde8e7;
    color: #b83232;
    padding: 12px;
    border-radius: 7px;
    margin-bottom: 18px;
    font-size: 14px;
}

.footer {
    text-align: center;
    color: #89958e;
    font-size: 12px;
    margin-top: 25px;
}
</style>
</head>

<body>

<div class="login-card">

    <div class="logo">🐟 TERNAK LELE BAYU</div>

    <div class="subtitle">
        Sistem Informasi Budidaya Lele
    </div>

    <h2>Login Admin</h2>

    <?php if ($error): ?>
        <div class="error">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST">

        <label>Username</label>
        <input
            type="text"
            name="username"
            placeholder="Masukkan username"
            required
            autocomplete="username"
        >

        <label>Password</label>
        <input
            type="password"
            name="password"
            placeholder="Masukkan password"
            required
            autocomplete="current-password"
        >

        <button type="submit">LOGIN</button>

    </form>

    <div class="footer">
        &copy; 2026 Ternak Lele Bayu
    </div>

</div>

</body>
</html>
