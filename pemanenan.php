
<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/db.php';

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

// ==========================================
// DAFTAR HARGA TETAP PRODUK SAMPING
// ==========================================
$hargaProduk = [
    'PRD001' => 22000,
    'PRD002' => 35000,
    'PRD003' => 18000,
    'PRD004' => 28000,
    'PRD005' => 10000
];

function ambilHargaProduk($idProduk, $hargaProduk) {
    if (!isset($hargaProduk[$idProduk])) {
        throw new Exception('Produk tidak ditemukan dalam daftar harga tetap.');
    }

    return $hargaProduk[$idProduk];
}

$pesan = '';
$error = '';
$editData = null;
$editProduksi = null;

// ==========================================
// PROSES SIMPAN DAN UPDATE
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $aksi = $_POST['aksi'] ?? '';

    try {

        // ==================================
        // SIMPAN / UPDATE PEMANENAN LELE
        // ==================================
        if ($aksi === 'simpan_panen' || $aksi === 'update_panen') {

            $id = strtoupper(trim($_POST['id_panen'] ?? ''));
            $kolam = trim($_POST['id_kolam'] ?? '');
            $berat = trim($_POST['jumlah_kg'] ?? '');
            $tanggal = $_POST['tgl_panen'] ?? '';

            if ($id === '' || $kolam === '' || $berat === '' || $tanggal === '') {
                throw new Exception('Semua data pemanenan lele wajib diisi.');
            }

            if (!preg_match('/^PN[0-9]+$/', $id)) {
                throw new Exception('Format ID Panen tidak valid.');
            }

            if (!is_numeric($berat) || (float)$berat <= 0) {
                throw new Exception('Berat lele harus lebih dari 0 kg.');
            }

            if ($aksi === 'simpan_panen') {

                $stmt = $conn->prepare("
                    INSERT INTO HASIL_PANEN
                    (
                        ID_Hasil_Panen,
                        ID_Kolam,
                        Tgl_Panen,
                        Jumlah_Kg
                    )
                    VALUES
                    (:id, :kolam, :tanggal, :berat)
                ");

            } else {

                $stmtCek = $conn->prepare("
                    SELECT COALESCE(SUM(Jumlah), 0)
                    FROM DETAIL_PENGIRIMAN
                    WHERE ID_Hasil_Panen = :id
                ");

                $stmtCek->execute([':id' => $id]);
                $sudahDikirim = (float)$stmtCek->fetchColumn();

                if ((float)$berat < $sudahDikirim) {
                    throw new Exception(
                        'Berat panen tidak boleh lebih kecil dari jumlah yang sudah dikirim (' .
                        number_format($sudahDikirim, 2, ',', '.') . ' kg).'
                    );
                }

                $stmt = $conn->prepare("
                    UPDATE HASIL_PANEN
                    SET
                        ID_Kolam = :kolam,
                        Tgl_Panen = :tanggal,
                        Jumlah_Kg = :berat
                    WHERE ID_Hasil_Panen = :id
                ");
            }

            $stmt->execute([
                ':id' => $id,
                ':kolam' => $kolam,
                ':tanggal' => $tanggal,
                ':berat' => $berat
            ]);

            header('Location: pemanenan.php?status=' .
                ($aksi === 'simpan_panen' ? 'tambah_panen' : 'update_panen'));
            exit;
        }

        // ==================================
        // SIMPAN PRODUKSI PRODUK SAMPING
        // ==================================
        elseif ($aksi === 'simpan_produksi') {

            $id = strtoupper(trim($_POST['id_produksi'] ?? ''));
            $produk = trim($_POST['id_produk_samping'] ?? '');
            $tanggal = $_POST['tgl_produksi'] ?? '';
            $jumlah = trim($_POST['jumlah_pcs'] ?? '');

            if ($id === '' || $produk === '' || $tanggal === '' || $jumlah === '') {
                throw new Exception('Semua data produksi produk samping wajib diisi.');
            }

            if (!preg_match('/^PS[0-9]+$/', $id)) {
                throw new Exception('Format ID Produksi tidak valid.');
            }

            if (!filter_var($jumlah, FILTER_VALIDATE_INT) || (int)$jumlah <= 0) {
                throw new Exception('Jumlah produksi harus berupa angka PCS lebih dari 0.');
            }

            $harga = ambilHargaProduk($produk, $hargaProduk);

            $stmt = $conn->prepare("
                INSERT INTO PRODUKSI_SAMPING
                (
                    ID_Produksi_Samping,
                    ID_Produk_Samping,
                    Tgl_Produksi,
                    Jumlah_Pcs,
                    Harga_Jual
                )
                VALUES
                (:id, :produk, :tanggal, :jumlah, :harga)
            ");

            $stmt->execute([
                ':id' => $id,
                ':produk' => $produk,
                ':tanggal' => $tanggal,
                ':jumlah' => $jumlah,
                ':harga' => $harga
            ]);

            header('Location: pemanenan.php?status=tambah_produksi');
            exit;
        }

        // ==================================
        // UPDATE PRODUKSI PRODUK SAMPING
        // ==================================
        elseif ($aksi === 'update_produksi') {

            $id = strtoupper(trim($_POST['id_produksi'] ?? ''));
            $produk = trim($_POST['id_produk_samping'] ?? '');
            $tanggal = $_POST['tgl_produksi'] ?? '';
            $jumlah = trim($_POST['jumlah_pcs'] ?? '');

            if ($id === '' || $produk === '' || $tanggal === '' || $jumlah === '') {
                throw new Exception('Semua data produksi produk samping wajib diisi.');
            }

            if (!filter_var($jumlah, FILTER_VALIDATE_INT) || (int)$jumlah <= 0) {
                throw new Exception('Jumlah produksi harus berupa angka PCS lebih dari 0.');
            }

            $stmtCek = $conn->prepare("
                SELECT COALESCE(SUM(Jumlah), 0)
                FROM DETAIL_PENGIRIMAN
                WHERE ID_Produksi_Samping = :id
            ");

            $stmtCek->execute([':id' => $id]);
            $sudahDikirim = (float)$stmtCek->fetchColumn();

            if ((int)$jumlah < $sudahDikirim) {
                throw new Exception(
                    'Jumlah produksi tidak boleh lebih kecil dari jumlah yang sudah dikirim (' .
                    $sudahDikirim . ' PCS).'
                );
            }

            $harga = ambilHargaProduk($produk, $hargaProduk);

            $stmt = $conn->prepare("
                UPDATE PRODUKSI_SAMPING
                SET
                    ID_Produk_Samping = :produk,
                    Tgl_Produksi = :tanggal,
                    Jumlah_Pcs = :jumlah,
                    Harga_Jual = :harga
                WHERE ID_Produksi_Samping = :id
            ");

            $stmt->execute([
                ':id' => $id,
                ':produk' => $produk,
                ':tanggal' => $tanggal,
                ':jumlah' => $jumlah,
                ':harga' => $harga
            ]);

            header('Location: pemanenan.php?status=update_produksi');
            exit;
        }

    } catch (PDOException $ex) {

        if ($ex->getCode() === '23505') {
            $error = 'ID sudah digunakan. Silakan gunakan ID yang berbeda.';
        } else {
            $error = 'Gagal menyimpan data. Periksa kembali data dan struktur database.';
        }

    } catch (Exception $ex) {
        $error = $ex->getMessage();
    }
}

// ==========================================
// HAPUS DATA PEMANENAN LELE
// ==========================================
if (isset($_GET['hapus_panen'])) {

    try {
        $stmt = $conn->prepare("
            DELETE FROM HASIL_PANEN
            WHERE ID_Hasil_Panen = :id
        ");

        $stmt->execute([
            ':id' => $_GET['hapus_panen']
        ]);

        header('Location: pemanenan.php?status=hapus_panen');
        exit;

    } catch (PDOException $ex) {
        $error = 'Data panen tidak dapat dihapus karena sudah digunakan dalam pengiriman.';
    }
}

// ==========================================
// HAPUS DATA PRODUKSI SAMPING
// ==========================================
if (isset($_GET['hapus_produksi'])) {

    try {
        $stmtCek = $conn->prepare("
            SELECT COALESCE(SUM(Jumlah), 0)
            FROM DETAIL_PENGIRIMAN
            WHERE ID_Produksi_Samping = :id
        ");

        $stmtCek->execute([
            ':id' => $_GET['hapus_produksi']
        ]);

        $sudahDikirim = (float)$stmtCek->fetchColumn();

        if ($sudahDikirim > 0) {
            throw new Exception(
                'Produksi tidak dapat dihapus karena sudah digunakan dalam pengiriman.'
            );
        }

        $stmt = $conn->prepare("
            DELETE FROM PRODUKSI_SAMPING
            WHERE ID_Produksi_Samping = :id
        ");

        $stmt->execute([
            ':id' => $_GET['hapus_produksi']
        ]);

        header('Location: pemanenan.php?status=hapus_produksi');
        exit;

    } catch (PDOException $ex) {
        $error = 'Data produksi tidak dapat dihapus.';
    } catch (Exception $ex) {
        $error = $ex->getMessage();
    }
}

// ==========================================
// DATA UNTUK EDIT PEMANENAN
// ==========================================
if (isset($_GET['edit_panen'])) {

    $stmt = $conn->prepare("
        SELECT *
        FROM HASIL_PANEN
        WHERE ID_Hasil_Panen = :id
    ");

    $stmt->execute([
        ':id' => $_GET['edit_panen']
    ]);

    $editData = $stmt->fetch(PDO::FETCH_ASSOC);
}

// ==========================================
// DATA UNTUK EDIT PRODUKSI
// ==========================================
if (isset($_GET['edit_produksi'])) {

    $stmt = $conn->prepare("
        SELECT *
        FROM PRODUKSI_SAMPING
        WHERE ID_Produksi_Samping = :id
    ");

    $stmt->execute([
        ':id' => $_GET['edit_produksi']
    ]);

    $editProduksi = $stmt->fetch(PDO::FETCH_ASSOC);
}

// ==========================================
// NOTIFIKASI
// ==========================================
if (isset($_GET['status'])) {

    $notifikasi = [
        'tambah_panen' => 'Data pemanenan lele berhasil ditambahkan.',
        'update_panen' => 'Data pemanenan lele berhasil diperbarui.',
        'hapus_panen' => 'Data pemanenan lele berhasil dihapus.',
        'tambah_produksi' => 'Data produksi produk samping berhasil ditambahkan.',
        'update_produksi' => 'Data produksi produk samping berhasil diperbarui.',
        'hapus_produksi' => 'Data produksi produk samping berhasil dihapus.'
    ];

    $pesan = $notifikasi[$_GET['status']] ?? '';
}

// ==========================================
// DATA KOLAM
// ==========================================
$dataKolam = $conn->query("
    SELECT ID_Kolam
    FROM KOLAM_LELE
    ORDER BY ID_Kolam ASC
")->fetchAll(PDO::FETCH_ASSOC);

// ==========================================
// DATA PRODUK SAMPING
// ==========================================
$dataProduk = $conn->query("
    SELECT
        ID_Produk_Samping,
        Nama_Produk
    FROM PRODUK_SAMPING
    ORDER BY ID_Produk_Samping ASC
")->fetchAll(PDO::FETCH_ASSOC);

// ==========================================
// DATA PEMANENAN LELE
// URUTAN DATA LAMA KE DATA BARU
// ==========================================
$dataPanen = $conn->query("
    SELECT
        hp.ID_Hasil_Panen,
        hp.ID_Kolam,
        hp.Tgl_Panen,
        hp.Jumlah_Kg,
        COALESCE(SUM(dp.Jumlah), 0) AS Sudah_Dikirim,
        hp.Jumlah_Kg - COALESCE(SUM(dp.Jumlah), 0) AS Stok_Tersedia
    FROM HASIL_PANEN hp
    LEFT JOIN DETAIL_PENGIRIMAN dp
        ON hp.ID_Hasil_Panen = dp.ID_Hasil_Panen
    GROUP BY
        hp.ID_Hasil_Panen,
        hp.ID_Kolam,
        hp.Tgl_Panen,
        hp.Jumlah_Kg
    ORDER BY
        hp.Tgl_Panen ASC,
        hp.ID_Hasil_Panen ASC
")->fetchAll(PDO::FETCH_ASSOC);

// ==========================================
// DATA PRODUKSI SAMPING
// URUTAN DATA LAMA KE DATA BARU
// ==========================================
$dataProduksi = $conn->query("
    SELECT
        ps.ID_Produksi_Samping,
        ps.ID_Produk_Samping,
        p.Nama_Produk,
        ps.Tgl_Produksi,
        ps.Jumlah_Pcs,
        ps.Harga_Jual,
        COALESCE(SUM(dp.Jumlah), 0) AS Sudah_Dikirim,
        ps.Jumlah_Pcs - COALESCE(SUM(dp.Jumlah), 0) AS Stok_Tersedia
    FROM PRODUKSI_SAMPING ps
    JOIN PRODUK_SAMPING p
        ON ps.ID_Produk_Samping = p.ID_Produk_Samping
    LEFT JOIN DETAIL_PENGIRIMAN dp
        ON ps.ID_Produksi_Samping = dp.ID_Produksi_Samping
    GROUP BY
        ps.ID_Produksi_Samping,
        ps.ID_Produk_Samping,
        p.Nama_Produk,
        ps.Tgl_Produksi,
        ps.Jumlah_Pcs,
        ps.Harga_Jual
    ORDER BY
        ps.Tgl_Produksi ASC,
        ps.ID_Produksi_Samping ASC
")->fetchAll(PDO::FETCH_ASSOC);

// ==========================================
// GENERATE ID PANEN OTOMATIS
// ==========================================
$stmtIdPanen = $conn->query("
    SELECT COALESCE(
        MAX(CAST(SUBSTRING(ID_Hasil_Panen FROM 3) AS INTEGER)),
        0
    ) + 1
    FROM HASIL_PANEN
");

$nomorPanen = (int)$stmtIdPanen->fetchColumn();

$idPanenBaru = 'PN' . str_pad($nomorPanen, 3, '0', STR_PAD_LEFT);

// ==========================================
// GENERATE ID PRODUKSI OTOMATIS
// ==========================================
$stmtIdProduksi = $conn->query("
    SELECT COALESCE(
        MAX(CAST(SUBSTRING(ID_Produksi_Samping FROM 3) AS INTEGER)),
        0
    ) + 1
    FROM PRODUKSI_SAMPING
");

$nomorProduksi = (int)$stmtIdProduksi->fetchColumn();

$idProduksiBaru = 'PS' . str_pad($nomorProduksi, 3, '0', STR_PAD_LEFT);
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>Data Pemanenan - Ternak Lele Bayu</title>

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

.subtitle {
    color: #52635a;
    margin-bottom: 22px;
}

.card {
    background: white;
    padding: 25px;
    border-radius: 14px;
    margin-bottom: 22px;
    box-shadow: 0 3px 12px #0000000d;
}

.section-title {
    border-bottom: none;
    padding-bottom: 0;
    margin-bottom: 20px;
}

label {
    display: block;
    color: #34483c;
    font-weight: 600;
    margin-top: 10px;
}

input, select {
    width: 100%;
    padding: 12px;
    margin: 7px 0 15px;
    border: 1px solid #ccd5ce;
    border-radius: 7px;
    font-family: Arial, sans-serif;
    font-size: 14px;
}

input:focus, select:focus {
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

button {
    background: #28734e;
    color: white;
}

button:hover, .btn:hover {
    opacity: 0.85;
}

.btn-edit {
    background: #28734e;
    color: white;
    padding: 7px 12px;
}

.btn-hapus {
    background: #d9534f;
    color: white;
    padding: 7px 12px;
}

.btn-batal {
    background: #777;
    color: white;
    margin-left: 5px;
}

.alert {
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 15px;
}

.success {
    background: #e3f4e8;
    color: #205640;
}

.danger {
    background: #fbe4e4;
    color: #a12626;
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

.harga-otomatis {
    background: #e9f2ec;
    color: #205640;
    border: 1px solid #ccd8cf;
    border-radius: 7px;
    padding: 12px;
    margin: 7px 0 15px;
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

.aksi a {
    margin-right: 4px;
}

.stok {
    font-weight: bold;
    color: #205640;
}

.stok-habis {
    font-weight: bold;
    color: #c0392b;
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

    <h1>Data Pemanenan</h1>
    <p class="subtitle">Sistem Informasi Budidaya Lele Bayu</p>

    <?php if ($pesan): ?>
        <div class="alert success">
            <?= e($pesan) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert danger">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <!-- ==================================
         FORM PEMANENAN LELE
    =================================== -->
    <div class="card">

        <h2 class="section-title">
            <?= $editData ? 'Edit Pemanenan Lele' : 'Tambah Pemanenan Lele' ?>
        </h2>

        <form method="POST">

            <input type="hidden"
                name="aksi"
                value="<?= $editData ? 'update_panen' : 'simpan_panen' ?>">

            <label>ID Panen</label>

            <input type="text"
                name="id_panen"
                value="<?= e($editData['id_hasil_panen'] ?? $idPanenBaru) ?>"
                readonly
                required>

            <div class="info">
                ID Panen dibuat otomatis dengan format PN001, PN002, PN003, dan seterusnya.
            </div>

            <label>Kolam</label>

            <select name="id_kolam" required>
                <option value="">-- Pilih Kolam --</option>

                <?php foreach ($dataKolam as $kolam): ?>
                    <option
                        value="<?= e($kolam['id_kolam']) ?>"
                        <?= ($editData['id_kolam'] ?? '') === $kolam['id_kolam'] ? 'selected' : '' ?>>
                        <?= e($kolam['id_kolam']) ?>
                    </option>
                <?php endforeach; ?>

            </select>

            <label>Berat Lele (Kg)</label>

            <input type="number"
                name="jumlah_kg"
                step="0.01"
                min="0.01"
                placeholder="Contoh: 125.50"
                value="<?= e($editData['jumlah_kg'] ?? '') ?>"
                required>

            <label>Tanggal Panen</label>

            <input type="date"
                name="tgl_panen"
                value="<?= e($editData['tgl_panen'] ?? '') ?>"
                required>

            <button type="submit">
                <?= $editData ? 'Update Pemanenan' : 'Simpan Pemanenan' ?>
            </button>

            <?php if ($editData): ?>
                <a href="pemanenan.php" class="btn btn-batal">Batal</a>
            <?php endif; ?>

        </form>
    </div>

    <!-- ==================================
         TABEL PEMANENAN LELE
    =================================== -->
    <div class="card">

        <h2>Data Pemanenan Lele</h2>

        <div class="table-wrap">

            <table>
                <thead>
                    <tr>
                        <th>No.</th>
                        <th>ID Panen</th>
                        <th>Kolam</th>
                        <th>Tanggal Panen</th>
                        <th>Total Panen (Kg)</th>
                        <th>Sudah Dikirim (Kg)</th>
                        <th>Stok Tersedia (Kg)</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (count($dataPanen) > 0): ?>

                        <?php $no = 1; ?>

                        <?php foreach ($dataPanen as $row): ?>
                            <tr>
                                <td><?= $no++ ?></td>
                                <td><?= e($row['id_hasil_panen']) ?></td>
                                <td><?= e($row['id_kolam']) ?></td>
                                <td><?= date('d-m-Y', strtotime($row['tgl_panen'])) ?></td>

                                <td>
                                    <?= number_format((float)$row['jumlah_kg'], 2, ',', '.') ?>
                                </td>

                                <td>
                                    <?= number_format((float)$row['sudah_dikirim'], 2, ',', '.') ?>
                                </td>

                                <td class="stok">
                                    <?= number_format((float)$row['stok_tersedia'], 2, ',', '.') ?>
                                </td>

                                <td class="aksi">
                                    <a class="btn btn-edit"
                                        href="pemanenan.php?edit_panen=<?= urlencode($row['id_hasil_panen']) ?>">
                                        Edit
                                    </a>

                                    <a class="btn btn-hapus"
                                        href="pemanenan.php?hapus_panen=<?= urlencode($row['id_hasil_panen']) ?>"
                                        onclick="return confirm('Yakin ingin menghapus data panen ini?')">
                                        Hapus
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="8" style="text-align:center;">
                                Belum ada data pemanenan lele.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>
            </table>

        </div>
    </div>

    <!-- ==================================
         FORM PRODUKSI PRODUK SAMPING
    =================================== -->
    <div class="card">

        <h2 class="section-title">
            <?= $editProduksi ? 'Edit Produksi Produk Samping' : 'Tambah Produksi Produk Samping' ?>
        </h2>

        <form method="POST">

            <input type="hidden"
                name="aksi"
                value="<?= $editProduksi ? 'update_produksi' : 'simpan_produksi' ?>">

            <label>ID Produksi</label>

            <input type="text"
                name="id_produksi"
                value="<?= e($editProduksi['id_produksi_samping'] ?? $idProduksiBaru) ?>"
                readonly
                required>

            <div class="info">
                ID Produksi dibuat otomatis dengan format PS001, PS002, PS003, dan seterusnya.
            </div>

            <label>Nama Produk</label>

            <select name="id_produk_samping" id="produkSamping" required>

                <option value="">-- Pilih Produk Samping --</option>

                <?php foreach ($dataProduk as $produk): ?>
                    <option
                        value="<?= e($produk['id_produk_samping']) ?>"
                        <?= ($editProduksi['id_produk_samping'] ?? '') === $produk['id_produk_samping'] ? 'selected' : '' ?>>
                        <?= e($produk['nama_produk']) ?>
                    </option>
                <?php endforeach; ?>

            </select>

            <label>Harga Jual per PCS</label>

            <div class="harga-otomatis" id="hargaOtomatis">
                Pilih produk untuk melihat harga otomatis.
            </div>

            <label>Tanggal Produksi</label>

            <input type="date"
                name="tgl_produksi"
                value="<?= e($editProduksi['tgl_produksi'] ?? '') ?>"
                required>

            <label>Jumlah Produksi (PCS)</label>

            <input type="number"
                name="jumlah_pcs"
                min="1"
                step="1"
                placeholder="Contoh: 100"
                value="<?= e($editProduksi['jumlah_pcs'] ?? '') ?>"
                required>

            <button type="submit">
                <?= $editProduksi ? 'Update Produksi' : 'Simpan Produksi' ?>
            </button>

            <?php if ($editProduksi): ?>
                <a href="pemanenan.php" class="btn btn-batal">Batal</a>
            <?php endif; ?>

        </form>
    </div>

    <!-- ==================================
         TABEL PRODUKSI PRODUK SAMPING
    =================================== -->
    <div class="card">

        <h2>Data Produksi Produk Samping</h2>

        <div class="info">
            Stok tersedia dihitung dari jumlah produksi dikurangi jumlah produk yang sudah dikirim.
        </div>

        <div class="table-wrap">

            <table>

                <thead>
                    <tr>
                        <th>No.</th>
                        <th>ID Produksi</th>
                        <th>Nama Produk</th>
                        <th>Tanggal Produksi</th>
                        <th>Jumlah Produksi (PCS)</th>
                        <th>Sudah Dikirim (PCS)</th>
                        <th>Stok Tersedia (PCS)</th>
                        <th>Harga Jual/PCS</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (count($dataProduksi) > 0): ?>

                        <?php $no = 1; ?>

                        <?php foreach ($dataProduksi as $row): ?>
                            <tr>
                                <td><?= $no++ ?></td>
                                <td><?= e($row['id_produksi_samping']) ?></td>
                                <td><?= e($row['nama_produk']) ?></td>
                                <td><?= date('d-m-Y', strtotime($row['tgl_produksi'])) ?></td>

                                <td>
                                    <?= number_format((int)$row['jumlah_pcs'], 0, ',', '.') ?>
                                </td>

                                <td>
                                    <?= number_format((float)$row['sudah_dikirim'], 0, ',', '.') ?>
                                </td>

                                <td class="<?= (float)$row['stok_tersedia'] > 0 ? 'stok' : 'stok-habis' ?>">
                                    <?= number_format((float)$row['stok_tersedia'], 0, ',', '.') ?>
                                </td>

                                <td>
                                    Rp <?= number_format((float)$row['harga_jual'], 0, ',', '.') ?>
                                </td>

                                <td class="aksi">
                                    <a class="btn btn-edit"
                                        href="pemanenan.php?edit_produksi=<?= urlencode($row['id_produksi_samping']) ?>">
                                        Edit
                                    </a>

                                    <a class="btn btn-hapus"
                                        href="pemanenan.php?hapus_produksi=<?= urlencode($row['id_produksi_samping']) ?>"
                                        onclick="return confirm('Yakin ingin menghapus data produksi ini?')">
                                        Hapus
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="9" style="text-align:center;">
                                Belum ada data produksi produk samping.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>
    </div>

</div>

<script>
// ==========================================
// HARGA OTOMATIS PRODUK SAMPING
// ==========================================
const daftarHarga = {
    "PRD001": 22000,
    "PRD002": 35000,
    "PRD003": 18000,
    "PRD004": 28000,
    "PRD005": 10000
};

const pilihanProduk = document.getElementById('produkSamping');
const tampilanHarga = document.getElementById('hargaOtomatis');

function tampilkanHarga() {

    const idProduk = pilihanProduk.value;
    const harga = daftarHarga[idProduk];

    if (harga !== undefined) {
        tampilanHarga.textContent =
            'Rp ' + harga.toLocaleString('id-ID') + ' / PCS';
    } else {
        tampilanHarga.textContent =
            'Pilih produk untuk melihat harga otomatis.';
    }
}

pilihanProduk.addEventListener('change', tampilkanHarga);
tampilkanHarga();
</script>

</body>
</html>
