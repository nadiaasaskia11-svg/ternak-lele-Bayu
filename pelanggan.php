
<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/db.php';

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$pesan = '';
$error = '';
$editData = null;

// ==========================================
// PROSES SIMPAN DAN UPDATE
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    $id = strtoupper(trim($_POST['id_pelanggan'] ?? ''));
    $kategori = trim($_POST['kategori'] ?? '');
    $nama = trim($_POST['nama'] ?? '');
    $alamat = trim($_POST['alamat'] ?? '');

    // Nomor telepon untuk Pasar menggunakan string kosong,
    // bukan NULL karena kolom database NOT NULL.
    $telepon = $kategori === 'PO'
        ? trim($_POST['no_telepon'] ?? '')
        : '';

    // Email pelanggan Pasar boleh kosong.
    $email = $kategori === 'PO'
        ? trim($_POST['email'] ?? '')
        : '';

    // ======================================
    // VALIDASI
    // ======================================
    if ($id === '' || $nama === '' || $alamat === '') {
        $error = 'ID, nama, dan alamat wajib diisi.';

    } elseif (!in_array($kategori, ['PO', 'Pasar'], true)) {
        $error = 'Kategori pelanggan tidak valid.';

    } elseif (
        ($kategori === 'PO' && !preg_match('/^PLG[0-9]+$/', $id)) ||
        ($kategori === 'Pasar' && !preg_match('/^PSR[0-9]+$/', $id))
    ) {
        $error = $kategori === 'PO'
            ? 'ID pelanggan PO harus menggunakan format PLG001, PLG002, dan seterusnya.'
            : 'ID pelanggan Pasar harus menggunakan format PSR001, PSR002, dan seterusnya.';

    } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Format email tidak valid.';

    } else {
        try {
            // ==================================
            // TAMBAH PELANGGAN
            // ==================================
            if ($aksi === 'simpan') {
                $sql = "
                    INSERT INTO PELANGGAN
                    (
                        ID_Pelanggan,
                        Kategori,
                        Nama,
                        Alamat,
                        No_Telepon,
                        Email
                    )
                    VALUES
                    (
                        :id,
                        :kategori,
                        :nama,
                        :alamat,
                        :telepon,
                        :email
                    )
                ";

                $stmt = $conn->prepare($sql);

                $stmt->execute([
                    ':id' => $id,
                    ':kategori' => $kategori,
                    ':nama' => $nama,
                    ':alamat' => $alamat,
                    ':telepon' => $telepon,
                    ':email' => $email
                ]);

                header('Location: pelanggan.php?status=tambah');
                exit;
            }

            // ==================================
            // UPDATE PELANGGAN
            // ==================================
            elseif ($aksi === 'update') {
                $sql = "
                    UPDATE PELANGGAN
                    SET
                        Kategori = :kategori,
                        Nama = :nama,
                        Alamat = :alamat,
                        No_Telepon = :telepon,
                        Email = :email
                    WHERE ID_Pelanggan = :id
                ";

                $stmt = $conn->prepare($sql);

                $stmt->execute([
                    ':id' => $id,
                    ':kategori' => $kategori,
                    ':nama' => $nama,
                    ':alamat' => $alamat,
                    ':telepon' => $telepon,
                    ':email' => $email
                ]);

                header('Location: pelanggan.php?status=update');
                exit;
            }

        } catch (PDOException $ex) {
            if ($ex->getCode() === '23505') {
                $error = 'ID pelanggan sudah digunakan. Silakan gunakan ID yang berbeda.';
            } else {
                $error = 'Gagal menyimpan data pelanggan. Periksa kembali data dan struktur database.';
            }
        }
    }
}

// ==========================================
// PROSES HAPUS
// ==========================================
if (isset($_GET['hapus'])) {
    try {
        $stmt = $conn->prepare("
            DELETE FROM PELANGGAN
            WHERE ID_Pelanggan = :id
        ");

        $stmt->execute([
            ':id' => $_GET['hapus']
        ]);

        header('Location: pelanggan.php?status=hapus');
        exit;

    } catch (PDOException $ex) {
        $error = 'Pelanggan tidak dapat dihapus karena masih digunakan dalam transaksi.';
    }
}

// ==========================================
// DATA UNTUK EDIT
// ==========================================
if (isset($_GET['edit'])) {
    $stmt = $conn->prepare("
        SELECT *
        FROM PELANGGAN
        WHERE ID_Pelanggan = :id
    ");

    $stmt->execute([
        ':id' => $_GET['edit']
    ]);

    $editData = $stmt->fetch(PDO::FETCH_ASSOC);
}

// ==========================================
// NOTIFIKASI
// ==========================================
if (isset($_GET['status'])) {
    $notifikasi = [
        'tambah' => 'Data pelanggan berhasil ditambahkan.',
        'update' => 'Data pelanggan berhasil diperbarui.',
        'hapus' => 'Data pelanggan berhasil dihapus.'
    ];

    $pesan = $notifikasi[$_GET['status']] ?? '';
}

// ==========================================
// DATA PELANGGAN
// ==========================================
$stmt = $conn->query("
    SELECT *
    FROM PELANGGAN
    ORDER BY Kategori ASC, ID_Pelanggan ASC
");

$dataPelanggan = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>Data Pelanggan - Ternak Lele Bayu</title>

<style>
* {
    box-sizing: border-box;
}

body {
    font-family: Arial, sans-serif;
    background: #f3f6f4;
    color: #26352d;
    margin: 0;
    padding: 30px;
}

.container {
    max-width: 1250px;
    margin: auto;
}

h1 {
    color: #205640;
    font-size: 32px;
    margin-bottom: 10px;
}

h2 {
    color: #26352d;
    font-size: 25px;
    margin-top: 0;
}

p {
    color: #52635a;
}

.card {
    background: white;
    padding: 25px;
    border-radius: 14px;
    margin-bottom: 22px;
    box-shadow: 0 3px 12px #0000000d;
}

label {
    display: block;
    color: #34483c;
    font-weight: 600;
    margin-top: 10px;
}

input, select, textarea {
    width: 100%;
    padding: 12px;
    margin: 7px 0 15px;
    border: 1px solid #ccd5ce;
    border-radius: 7px;
    font-family: Arial, sans-serif;
    font-size: 14px;
}

input:focus, select:focus, textarea:focus {
    outline: none;
    border-color: #28734e;
    box-shadow: 0 0 0 2px #28734e20;
}

button, .btn {
    padding: 11px 17px;
    border: 0;
    border-radius: 7px;
    cursor: pointer;
    text-decoration: none;
    display: inline-block;
    font-size: 14px;
    font-weight: 600;
}

.primary {
    background: #28734e;
    color: white;
}

.edit {
    background: #e7a83e;
    color: white;
}

.delete {
    background: #d9534f;
    color: white;
}

.cancel {
    background: #777;
    color: white;
}

button:hover, .btn:hover {
    opacity: 0.85;
}

.alert {
    background: #e3f4e8;
    color: #205640;
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 15px;
}

.error {
    background: #fbe4e4;
    color: #a12626;
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 15px;
}

.info {
    background: #e9f2ec;
    color: #205640;
    padding: 14px;
    border-radius: 8px;
    margin-bottom: 18px;
    line-height: 1.7;
    font-size: 13px;
}

.badge-po {
    background: #e0edff;
    color: #24538a;
    padding: 5px 10px;
    border-radius: 5px;
    font-size: 12px;
    font-weight: bold;
}

.badge-pasar {
    background: #fff0d8;
    color: #98600b;
    padding: 5px 10px;
    border-radius: 5px;
    font-size: 12px;
    font-weight: bold;
}

.table-wrap {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    background: white;
}

th, td {
    padding: 14px;
    border-bottom: 1px solid #e5e9e6;
    text-align: left;
    vertical-align: top;
}

th {
    background: #e9f2ec;
    color: #205640;
    font-weight: 700;
}

tr:hover td {
    background: #f8faf8;
}

.aksi {
    white-space: nowrap;
}

.actions {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
}

@media (max-width: 768px) {
    body {
        padding: 15px;
    }

    .card {
        padding: 16px;
        overflow-x: auto;
    }

    table {
        min-width: 900px;
    }
}
</style>
</head>

<body>

<?php include 'menu.php'; ?>

<div class="container">

    <h1>Data Pelanggan</h1>
    <p>Sistem Informasi Budidaya Lele Bayu</p>

    <?php if ($pesan): ?>
        <div class="alert">
            <?= e($pesan) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="error">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <!-- FORM PELANGGAN -->
    <div class="card">

        <h2>
            <?= $editData ? 'Edit Pelanggan' : 'Tambah Pelanggan' ?>
        </h2>

        <form method="POST">

            <input type="hidden"
                   name="aksi"
                   value="<?= $editData ? 'update' : 'simpan' ?>">

            <label>ID Pelanggan</label>

            <input type="text"
                   name="id_pelanggan"
                   id="id_pelanggan"
                   placeholder="Pilih kategori terlebih dahulu"
                   value="<?= e($editData['id_pelanggan'] ?? '') ?>"
                   <?= $editData ? 'readonly' : '' ?>
                   required>

            <div class="info" id="infoID">
                Format ID PO: PLG001, PLG002, dan seterusnya.
                Format ID Pasar: PSR001, PSR002, dan seterusnya.
            </div>

            <label>Kategori Pelanggan</label>

            <select name="kategori"
                    id="kategori"
                    onchange="aturForm()"
                    required>

                <option value="">-- Pilih Kategori --</option>

                <option value="PO"
                    <?= ($editData['kategori'] ?? '') === 'PO' ? 'selected' : '' ?>>
                    PO (Pre-Order)
                </option>

                <option value="Pasar"
                    <?= ($editData['kategori'] ?? '') === 'Pasar' ? 'selected' : '' ?>>
                    Pasar
                </option>

            </select>

            <label id="labelNama">Nama Pelanggan</label>

            <input type="text"
                   name="nama"
                   id="nama"
                   placeholder="Masukkan nama pelanggan"
                   value="<?= e($editData['nama'] ?? '') ?>"
                   required>

            <label>Alamat</label>

            <textarea name="alamat"
                      id="alamat"
                      rows="3"
                      placeholder="Masukkan alamat pelanggan"
                      required><?= e($editData['alamat'] ?? '') ?></textarea>

            <div id="dataPO">

                <label>No. Telepon</label>

                <input type="text"
                       name="no_telepon"
                       placeholder="Masukkan nomor telepon"
                       value="<?= e($editData['no_telepon'] ?? '') ?>">

                <label>Email</label>

                <input type="email"
                       name="email"
                       placeholder="Masukkan email"
                       value="<?= e($editData['email'] ?? '') ?>">

            </div>

            <button class="primary" type="submit">
                <?= $editData ? 'Update Pelanggan' : 'Simpan Pelanggan' ?>
            </button>

            <?php if ($editData): ?>
                <a href="pelanggan.php" class="btn cancel">
                    Batal
                </a>
            <?php endif; ?>

        </form>
    </div>

    <!-- TABEL PELANGGAN -->
    <div class="card">

        <h2>Data Pelanggan</h2>

        <div class="table-wrap">

            <table>

                <thead>
                    <tr>
                        <th>No.</th>
                        <th>ID Pelanggan</th>
                        <th>Kategori</th>
                        <th>Nama</th>
                        <th>Alamat</th>
                        <th>No. Telepon</th>
                        <th>Email</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (count($dataPelanggan) > 0): ?>

                        <?php $no = 1; ?>

                        <?php foreach ($dataPelanggan as $row): ?>

                            <tr>

                                <td><?= $no++ ?></td>

                                <td><?= e($row['id_pelanggan']) ?></td>

                                <td>
                                    <?php if ($row['kategori'] === 'Pasar'): ?>
                                        <span class="badge-pasar">Pasar</span>
                                    <?php else: ?>
                                        <span class="badge-po">PO</span>
                                    <?php endif; ?>
                                </td>

                                <td><?= e($row['nama']) ?></td>

                                <td><?= e($row['alamat'] ?: '-') ?></td>

                                <td>
                                    <?= e($row['no_telepon'] !== '' ? $row['no_telepon'] : '-') ?>
                                </td>

                                <td>
                                    <?= e($row['email'] ?: '-') ?>
                                </td>

                                <td class="aksi">

                                    <div class="actions">

                                        <a class="btn edit"
                                           href="pelanggan.php?edit=<?= urlencode($row['id_pelanggan']) ?>">
                                            Edit
                                        </a>

                                        <a class="btn delete"
                                           href="pelanggan.php?hapus=<?= urlencode($row['id_pelanggan']) ?>"
                                           onclick="return confirm('Yakin ingin menghapus pelanggan ini?')">
                                            Hapus
                                        </a>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="8" style="text-align:center;">
                                Belum ada data pelanggan.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>

<script>
function aturForm() {
    const kategori = document.getElementById('kategori').value;
    const dataPO = document.getElementById('dataPO');
    const labelNama = document.getElementById('labelNama');
    const inputNama = document.getElementById('nama');
    const inputID = document.getElementById('id_pelanggan');
    const infoID = document.getElementById('infoID');

    if (kategori === 'Pasar') {

        dataPO.style.display = 'none';

        labelNama.textContent = 'Nama Pasar';
        inputNama.placeholder = 'Contoh: Pasar Bogor';

        infoID.textContent =
            'Gunakan format ID Pasar: PSR001, PSR002, dan seterusnya.';

        if (!inputID.readOnly && !inputID.value.startsWith('PSR')) {
            inputID.value = '';
        }

        if (!inputID.readOnly) {
            inputID.placeholder = 'Contoh: PSR001';
        }

    } else if (kategori === 'PO') {

        dataPO.style.display = 'block';

        labelNama.textContent = 'Nama Pelanggan';
        inputNama.placeholder = 'Contoh: Restoran Sunda Gurih';

        infoID.textContent =
            'Gunakan format ID PO: PLG001, PLG002, dan seterusnya.';

        if (!inputID.readOnly && !inputID.value.startsWith('PLG')) {
            inputID.value = '';
        }

        if (!inputID.readOnly) {
            inputID.placeholder = 'Contoh: PLG006';
        }

    } else {

        dataPO.style.display = 'none';

        labelNama.textContent = 'Nama Pelanggan';

        infoID.textContent =
            'Format ID PO: PLG001. Format ID Pasar: PSR001.';
    }
}

aturForm();
</script>

</body>
</html>
