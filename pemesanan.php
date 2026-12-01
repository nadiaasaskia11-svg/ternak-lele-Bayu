
<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/db.php';

$pesan = '';
$edit = null;
$detailEdit = [];

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

// SIMPAN DETAIL PESANAN
function simpanDetailPesanan($conn, $id, $data) {
    $stmtDetail = $conn->prepare("
        INSERT INTO DETAIL_PEMESANAN
        (
            ID_PO,
            No_Item,
            Ukuran_Lele,
            Jumlah_Kg,
            ID_Hasil_Panen,
            ID_Produk_Samping
        )
        VALUES (?, ?, ?, ?, NULL, ?)
    ");

    $nomor = 1;

    foreach (($data['sumber'] ?? []) as $i => $sumber) {
        $referensi = $data['referensi'][$i] ?? '';
        $jumlah = $data['jumlah'][$i] ?? '';

        if ($sumber === '' || $jumlah === '') {
            continue;
        }

        if (!is_numeric($jumlah) || (float)$jumlah <= 0) {
            throw new Exception('Jumlah barang harus lebih dari 0.');
        }

        if ($sumber === 'panen') {
            // Pesanan lele tidak menentukan ID Panen.
            $produk = null;
            $ukuran = null;

        } elseif ($sumber === 'produk') {
            if ($referensi === '') {
                throw new Exception('Silakan pilih nama produk hasil samping.');
            }

            if ((float)$jumlah != (int)$jumlah) {
                throw new Exception('Jumlah hasil samping harus bilangan bulat PCS.');
            }

            $produk = $referensi;
            $ukuran = null;

        } else {
            throw new Exception('Jenis produk tidak valid.');
        }

        $stmtDetail->execute([
            $id,
            $nomor,
            $ukuran,
            $jumlah,
            $produk
        ]);

        $nomor++;
    }

    if ($nomor === 1) {
        throw new Exception('Minimal harus ada satu detail barang.');
    }
}

// SIMPAN PEMESANAN BARU
if (isset($_POST['simpan'])) {
    try {
        $conn->beginTransaction();

        $id = trim($_POST['id_po'] ?? '');
        $tanggal = $_POST['tanggal'] ?? '';
        $pelangganId = $_POST['pelanggan'] ?? '';

        if ($id === '' || $tanggal === '' || $pelangganId === '') {
            throw new Exception('Semua data pemesanan wajib diisi.');
        }

        $stmt = $conn->prepare("
            INSERT INTO PEMESANAN
            (ID_PO, Tgl_Pemesanan, ID_Pelanggan)
            VALUES (?, ?, ?)
        ");

        $stmt->execute([$id, $tanggal, $pelangganId]);

        simpanDetailPesanan($conn, $id, [
            'sumber' => $_POST['sumber'] ?? [],
            'referensi' => $_POST['referensi'] ?? [],
            'jumlah' => $_POST['jumlah'] ?? []
        ]);

        $conn->commit();

        header('Location: pemesanan.php?status=tambah');
        exit;

    } catch (Exception $ex) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }

        $pesan = 'Gagal menyimpan: ' . $ex->getMessage();
    }
}

// UPDATE PEMESANAN
if (isset($_POST['update'])) {
    try {
        $conn->beginTransaction();

        $id = $_POST['id_po'];

        // Pesanan yang sudah memiliki pengiriman tidak boleh diubah.
        $stmtCek = $conn->prepare("
            SELECT COUNT(*)
            FROM PENGIRIMAN
            WHERE ID_PO = ?
        ");
        $stmtCek->execute([$id]);

        if ((int)$stmtCek->fetchColumn() > 0) {
            throw new Exception(
                'Pemesanan tidak dapat diubah karena sudah memiliki riwayat pengiriman.'
            );
        }

        $stmt = $conn->prepare("
            UPDATE PEMESANAN
            SET Tgl_Pemesanan = ?, ID_Pelanggan = ?
            WHERE ID_PO = ?
        ");

        $stmt->execute([
            $_POST['tanggal'],
            $_POST['pelanggan'],
            $id
        ]);

        $stmt = $conn->prepare("
            DELETE FROM DETAIL_PEMESANAN
            WHERE ID_PO = ?
        ");
        $stmt->execute([$id]);

        simpanDetailPesanan($conn, $id, [
            'sumber' => $_POST['sumber'] ?? [],
            'referensi' => $_POST['referensi'] ?? [],
            'jumlah' => $_POST['jumlah'] ?? []
        ]);

        $conn->commit();

        header('Location: pemesanan.php?status=update');
        exit;

    } catch (Exception $ex) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }

        $pesan = 'Gagal memperbarui: ' . $ex->getMessage();
    }
}

// HAPUS PEMESANAN
if (isset($_POST['hapus'])) {
    try {
        $stmt = $conn->prepare("
            DELETE FROM PEMESANAN
            WHERE ID_PO = ?
        ");

        $stmt->execute([$_POST['id_po']]);

        $pesan = 'Pemesanan berhasil dihapus!';

    } catch (PDOException $ex) {
        $pesan = 'Pemesanan tidak dapat dihapus karena masih memiliki relasi transaksi lain.';
    }
}

// DATA EDIT
if (isset($_GET['edit'])) {
    $stmt = $conn->prepare("
        SELECT *
        FROM PEMESANAN
        WHERE ID_PO = ?
    ");

    $stmt->execute([$_GET['edit']]);
    $edit = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($edit) {
        $stmt = $conn->prepare("
            SELECT *
            FROM DETAIL_PEMESANAN
            WHERE ID_PO = ?
            ORDER BY No_Item
        ");

        $stmt->execute([$edit['id_po']]);
        $detailEdit = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

// NOTIFIKASI
if (isset($_GET['status'])) {
    if ($_GET['status'] === 'tambah') {
        $pesan = 'Pemesanan berhasil ditambahkan!';
    } elseif ($_GET['status'] === 'update') {
        $pesan = 'Pemesanan berhasil diperbarui!';
    }
}

// DATA PELANGGAN
$pelanggan = $conn->query("
    SELECT ID_Pelanggan, Nama, Kategori
    FROM PELANGGAN
    ORDER BY Nama
")->fetchAll(PDO::FETCH_ASSOC);

// DATA PRODUK SAMPING
$produk = $conn->query("
    SELECT ID_Produk_Samping, Nama_Produk
    FROM PRODUK_SAMPING
    ORDER BY Nama_Produk
")->fetchAll(PDO::FETCH_ASSOC);

// DAFTAR PEMESANAN DAN STATUS OTOMATIS
$data = $conn->query("
    SELECT
        p.ID_PO,
        p.Tgl_Pemesanan,
        pl.Nama,

        COALESCE((
            SELECT SUM(d.Jumlah_Kg)
            FROM DETAIL_PEMESANAN d
            WHERE d.ID_PO = p.ID_PO
              AND d.ID_Produk_Samping IS NULL
        ), 0) AS Total_Lele,

        COALESCE((
            SELECT SUM(d.Jumlah_Kg)
            FROM DETAIL_PEMESANAN d
            WHERE d.ID_PO = p.ID_PO
              AND d.ID_Produk_Samping IS NOT NULL
        ), 0) AS Total_Produk_Samping,

        CASE
            WHEN NOT EXISTS (
                SELECT 1
                FROM PENGIRIMAN pg
                WHERE pg.ID_PO = p.ID_PO
            )
            THEN 'Belum Dikirim'

            WHEN
                COALESCE((
                    SELECT SUM(d.Jumlah_Kg)
                    FROM DETAIL_PEMESANAN d
                    WHERE d.ID_PO = p.ID_PO
                      AND d.ID_Produk_Samping IS NULL
                ), 0)
                <=
                COALESCE((
                    SELECT SUM(d.Jumlah)
                    FROM PENGIRIMAN pg
                    JOIN DETAIL_PENGIRIMAN d
                        ON pg.ID_Pengiriman = d.ID_Pengiriman
                    WHERE pg.ID_PO = p.ID_PO
                      AND d.ID_Hasil_Panen IS NOT NULL
                ), 0) + 0.000001

                AND NOT EXISTS (
                    SELECT 1
                    FROM (
                        SELECT
                            ID_Produk_Samping,
                            SUM(Jumlah_Kg) AS Total_Pesan
                        FROM DETAIL_PEMESANAN
                        WHERE ID_PO = p.ID_PO
                          AND ID_Produk_Samping IS NOT NULL
                        GROUP BY ID_Produk_Samping
                    ) pesanan

                    WHERE pesanan.Total_Pesan >
                        COALESCE((
                            SELECT SUM(d.Jumlah)
                            FROM PENGIRIMAN pg
                            JOIN DETAIL_PENGIRIMAN d
                                ON pg.ID_Pengiriman = d.ID_Pengiriman
                            WHERE pg.ID_PO = p.ID_PO
                              AND d.ID_Produk_Samping = pesanan.ID_Produk_Samping
                        ), 0) + 0.000001
                )

            THEN 'Selesai'

            ELSE 'Dalam Proses'

        END AS Status_Pengiriman

    FROM PEMESANAN p

    JOIN PELANGGAN pl
        ON p.ID_Pelanggan = pl.ID_Pelanggan

    ORDER BY p.Tgl_Pemesanan DESC, p.ID_PO
")->fetchAll(PDO::FETCH_ASSOC);

// DETAIL PESANAN UNTUK DAFTAR
$detailData = $conn->query("
    SELECT
        d.ID_PO,
        d.No_Item,
        d.Jumlah_Kg,
        d.ID_Produk_Samping,
        ps.Nama_Produk

    FROM DETAIL_PEMESANAN d

    LEFT JOIN PRODUK_SAMPING ps
        ON d.ID_Produk_Samping = ps.ID_Produk_Samping

    ORDER BY d.ID_PO, d.No_Item
")->fetchAll(PDO::FETCH_ASSOC);

$detailPerPO = [];

foreach ($detailData as $d) {
    if ($d['id_produk_samping'] !== null) {
        $namaDetail = $d['nama_produk']
            . ': '
            . number_format((float)$d['jumlah_kg'], 0, ',', '.')
            . ' pcs';
    } else {
        $namaDetail = 'Lele: '
            . number_format((float)$d['jumlah_kg'], 2, ',', '.')
            . ' kg';
    }

    $detailPerPO[$d['id_po']][] = $namaDetail;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>Data Pemesanan - Ternak Lele Bayu</title>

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

.primary {
    background: #28734e;
    color: white;
}

.edit {
    background: #e7a83e;
    color: white;
}

.delete, .remove-detail {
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
}

.detail-row {
    display: grid;
    grid-template-columns: 1fr 2fr 1fr auto;
    gap: 12px;
    align-items: end;
    border-bottom: 1px solid #e5e9e6;
    padding-bottom: 12px;
    margin-bottom: 12px;
}

.remove-detail {
    margin-bottom: 15px;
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

.detail-text {
    white-space: pre-line;
    line-height: 1.8;
    min-width: 180px;
}

.actions {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
}

.status {
    display: inline-block;
    padding: 7px 11px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 700;
    white-space: nowrap;
}

.status-belum {
    background: #eeeeee;
    color: #555555;
}

.status-proses {
    background: #fff0cf;
    color: #946000;
}

.status-selesai {
    background: #dff3e5;
    color: #205640;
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
        min-width: 1150px;
    }

    .detail-row {
        grid-template-columns: 1fr;
    }
}
</style>
</head>

<body>

<?php include 'menu.php'; ?>

<div class="container">

<h1>Data Pemesanan</h1>
<p>Sistem Informasi Budidaya Lele Bayu</p>

<?php if ($pesan): ?>
<div class="<?= strpos($pesan, 'Gagal') === 0 || strpos($pesan, 'tidak dapat') !== false ? 'error' : 'alert' ?>">
    <?= e($pesan) ?>
</div>
<?php endif; ?>

<div class="card">

<h2><?= $edit ? 'Edit Pemesanan' : 'Tambah Pemesanan' ?></h2>

<form method="POST">

<label>ID Pemesanan</label>
<input
    type="text"
    name="id_po"
    value="<?= e($edit['id_po'] ?? '') ?>"
    placeholder="Contoh: PO2026007"
    required
    <?= $edit ? 'readonly' : '' ?>
>

<label>Tanggal Pemesanan</label>
<input
    type="date"
    name="tanggal"
    value="<?= e($edit['tgl_pemesanan'] ?? date('Y-m-d')) ?>"
    required
>

<label>Pelanggan</label>
<select name="pelanggan" required>
    <option value="">-- Pilih Pelanggan --</option>

    <?php foreach ($pelanggan as $pl): ?>
    <option
        value="<?= e($pl['id_pelanggan']) ?>"
        <?= ($edit['id_pelanggan'] ?? '') == $pl['id_pelanggan'] ? 'selected' : '' ?>
    >
        <?= e($pl['nama']) ?> (<?= e($pl['kategori']) ?>)
    </option>
    <?php endforeach; ?>
</select>

<h3>Detail Pesanan</h3>

<div id="detail-container">

<?php
$baris = $edit ? $detailEdit : [[
    'id_produk_samping' => '',
    'jumlah_kg' => ''
]];

foreach ($baris as $d):

    $sumber = !empty($d['id_produk_samping']) ? 'produk' : 'panen';
    $referensi = $d['id_produk_samping'] ?? '';

    $step = $sumber === 'produk' ? '1' : '0.01';
    $min = $sumber === 'produk' ? '1' : '0.01';
?>

<div class="detail-row">

    <div>
        <label>Jenis Produk</label>
        <select name="sumber[]" onchange="ubahReferensi(this)" required>
            <option value="">Pilih Jenis</option>
            <option value="panen" <?= $sumber === 'panen' ? 'selected' : '' ?>>Lele</option>
            <option value="produk" <?= $sumber === 'produk' ? 'selected' : '' ?>>Hasil Samping</option>
        </select>
    </div>

    <div class="product-field" style="<?= $sumber === 'produk' ? '' : 'display:none;' ?>">
        <label>Nama Produk</label>
        <select name="referensi[]" <?= $sumber === 'produk' ? 'required' : '' ?>>
            <option value="">Pilih produk</option>

            <?php if ($sumber === 'produk'): ?>
                <?php foreach ($produk as $pr): ?>
                <option
                    value="<?= e($pr['id_produk_samping']) ?>"
                    <?= $referensi == $pr['id_produk_samping'] ? 'selected' : '' ?>
                >
                    <?= e($pr['nama_produk']) ?>
                </option>
                <?php endforeach; ?>
            <?php endif; ?>
        </select>
    </div>

    <div>
        <label>Jumlah (<span class="satuan"><?= $sumber === 'produk' ? 'PCS' : 'Kg' ?></span>)</label>
        <input
            type="number"
            name="jumlah[]"
            min="<?= $min ?>"
            step="<?= $step ?>"
            value="<?= e($d['jumlah_kg']) ?>"
            placeholder="<?= $sumber === 'produk' ? 'Contoh: 10' : 'Contoh: 12.50' ?>"
            required
        >
    </div>

    <button type="button" class="remove-detail" onclick="hapusDetail(this)">
        Hapus
    </button>

</div>

<?php endforeach; ?>

</div>

<button type="button" class="edit" onclick="tambahDetail()">
    + Tambah Detail
</button>

<br><br>

<?php if ($edit): ?>
    <button class="primary" name="update" type="submit">
        Update Pemesanan
    </button>

    <a class="btn cancel" href="pemesanan.php">Batal</a>
<?php else: ?>
    <button class="primary" name="simpan" type="submit">
        Simpan Pemesanan
    </button>
<?php endif; ?>

</form>
</div>

<div class="card">

<h2>Daftar Pemesanan</h2>

<table>

<thead>
<tr>
    <th>ID PO</th>
    <th>Tanggal</th>
    <th>Pelanggan</th>
    <th>Detail Pesanan</th>
    <th>Total Lele</th>
    <th>Total Hasil Samping</th>
    <th>Status Pengiriman</th>
    <th>Aksi</th>
</tr>
</thead>

<tbody>

<?php foreach ($data as $row): ?>

<?php
$statusClass = 'status-belum';

if ($row['status_pengiriman'] === 'Dalam Proses') {
    $statusClass = 'status-proses';
} elseif ($row['status_pengiriman'] === 'Selesai') {
    $statusClass = 'status-selesai';
}
?>

<tr>
    <td><?= e($row['id_po']) ?></td>
    <td><?= e($row['tgl_pemesanan']) ?></td>
    <td><?= e($row['nama']) ?></td>

    <td class="detail-text">
        <?= e(implode("\n", $detailPerPO[$row['id_po']] ?? ['Belum ada detail'])) ?>
    </td>

    <td>
        <?= number_format((float)$row['total_lele'], 2, ',', '.') ?> kg
    </td>

    <td>
        <?= number_format((float)$row['total_produk_samping'], 0, ',', '.') ?> pcs
    </td>

    <td>
        <span class="status <?= $statusClass ?>">
            <?= e($row['status_pengiriman']) ?>
        </span>
    </td>

    <td>
        <div class="actions">

            <a
                class="btn edit"
                href="pemesanan.php?edit=<?= urlencode($row['id_po']) ?>"
            >
                Edit
            </a>

            <form
                method="POST"
                onsubmit="return confirm('Yakin ingin menghapus pemesanan ini?')"
            >
                <input
                    type="hidden"
                    name="id_po"
                    value="<?= e($row['id_po']) ?>"
                >

                <button class="delete" name="hapus" type="submit">
                    Hapus
                </button>
            </form>

        </div>
    </td>
</tr>

<?php endforeach; ?>

<?php if (count($data) === 0): ?>
<tr>
    <td colspan="8" style="text-align:center;">
        Belum ada data pemesanan.
    </td>
</tr>
<?php endif; ?>

</tbody>
</table>
</div>

<a href="index.php">Kembali ke Dashboard</a>

</div>

<script>
const pilihanProduk = <?= json_encode(
    array_map(
        fn($p) => [
            'id' => $p['id_produk_samping'],
            'nama' => $p['nama_produk']
        ],
        $produk
    ),
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
) ?>;

// UBAH JENIS PRODUK
function ubahReferensi(select) {
    const baris = select.closest('.detail-row');
    const fieldProduk = baris.querySelector('.product-field');
    const referensi = baris.querySelector('[name="referensi[]"]');
    const jumlah = baris.querySelector('[name="jumlah[]"]');
    const satuan = baris.querySelector('.satuan');

    const isProduk = select.value === 'produk';

    fieldProduk.style.display = isProduk ? '' : 'none';

    referensi.required = isProduk;
    referensi.innerHTML = '<option value="">Pilih produk</option>';

    if (isProduk) {
        pilihanProduk.forEach(item => {
            const option = document.createElement('option');
            option.value = item.id;
            option.textContent = item.nama;
            referensi.appendChild(option);
        });

        satuan.textContent = 'PCS';
        jumlah.step = '1';
        jumlah.min = '1';
        jumlah.placeholder = 'Contoh: 10';

    } else {
        satuan.textContent = 'Kg';
        jumlah.step = '0.01';
        jumlah.min = '0.01';
        jumlah.placeholder = 'Contoh: 12.50';
    }

    referensi.value = '';
    jumlah.value = '';
}

// TAMBAH DETAIL
function tambahDetail() {
    const container = document.getElementById('detail-container');
    const div = document.createElement('div');

    div.className = 'detail-row';

    div.innerHTML = `
        <div>
            <label>Jenis Produk</label>
            <select name="sumber[]" onchange="ubahReferensi(this)" required>
                <option value="">Pilih Jenis</option>
                <option value="panen">Lele</option>
                <option value="produk">Hasil Samping</option>
            </select>
        </div>

        <div class="product-field" style="display:none;">
            <label>Nama Produk</label>
            <select name="referensi[]">
                <option value="">Pilih produk</option>
            </select>
        </div>

        <div>
            <label>Jumlah (<span class="satuan">Kg</span>)</label>
            <input
                type="number"
                name="jumlah[]"
                min="0.01"
                step="0.01"
                placeholder="Contoh: 12.50"
                required
            >
        </div>

        <button
            type="button"
            class="remove-detail"
            onclick="hapusDetail(this)"
        >
            Hapus
        </button>
    `;

    container.appendChild(div);
}

// HAPUS DETAIL
function hapusDetail(button) {
    const container = document.getElementById('detail-container');

    if (container.children.length <= 1) {
        alert('Minimal harus ada satu detail barang.');
        return;
    }

    button.closest('.detail-row').remove();
}
</script>

</body>
</html>
