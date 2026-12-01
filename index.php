
<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/db.php';

// ===============================
// RINGKASAN DATA UMUM
// ===============================

$totalPelanggan = $conn->query("
    SELECT COUNT(*) FROM PELANGGAN
")->fetchColumn();

$totalPesanan = $conn->query("
    SELECT COUNT(*) FROM PEMESANAN
")->fetchColumn();

$totalPengiriman = $conn->query("
    SELECT COUNT(*) FROM PENGIRIMAN
")->fetchColumn();

$totalTagihan = $conn->query("
    SELECT COUNT(*) FROM TAGIHAN_PEMBAYARAN
")->fetchColumn();


// ===============================
// RINGKASAN KEUANGAN
// ===============================

// Total uang yang sudah diterima
$totalPenghasilan = $conn->query("
    SELECT COALESCE(SUM(Jumlah_Dibayar), 0)
    FROM TAGIHAN_PEMBAYARAN
")->fetchColumn();

// Total sisa tagihan pelanggan
$tagihanBelumDibayar = $conn->query("
    SELECT COALESCE(
        SUM(GREATEST(Jumlah_Tagihan - Jumlah_Dibayar, 0)),
        0
    )
    FROM TAGIHAN_PEMBAYARAN
")->fetchColumn();

// Total nilai seluruh tagihan
$totalNilaiPenjualan = $conn->query("
    SELECT COALESCE(SUM(Jumlah_Tagihan), 0)
    FROM TAGIHAN_PEMBAYARAN
")->fetchColumn();


// ===============================
// RINGKASAN PENJUALAN
// ===============================

// Lele yang sudah benar-benar dikirim (kg)
$leleTerjual = $conn->query("
    SELECT COALESCE(SUM(Jumlah), 0)
    FROM DETAIL_PENGIRIMAN
    WHERE ID_Hasil_Panen IS NOT NULL
")->fetchColumn();

// Produk samping yang sudah dikirim (pcs)
$produkSampingTerjual = $conn->query("
    SELECT COALESCE(SUM(Jumlah), 0)
    FROM DETAIL_PENGIRIMAN
    WHERE ID_Produk_Samping IS NOT NULL
")->fetchColumn();


// ===============================
// RINGKASAN HASIL PANEN
// ===============================

// Total seluruh hasil panen
$totalHasilPanen = $conn->query("
    SELECT COALESCE(SUM(Jumlah_Kg), 0)
    FROM HASIL_PANEN
")->fetchColumn();

// Stok lele tersedia = hasil panen - lele yang sudah dikirim
$stokLeleTersedia = max(
    (float)$totalHasilPanen - (float)$leleTerjual,
    0
);


// ===============================
// STATUS PESANAN
// ===============================

// Menghitung PO yang seluruh barangnya sudah dikirim
$pesananSelesai = $conn->query("
    SELECT COUNT(*)
    FROM PEMESANAN p
    WHERE EXISTS (
        SELECT 1
        FROM PENGIRIMAN pg
        WHERE pg.ID_PO = p.ID_PO
    )
    AND NOT EXISTS (
        SELECT 1
        FROM DETAIL_PEMESANAN d
        WHERE d.ID_PO = p.ID_PO
        AND (
            (
                d.ID_Produk_Samping IS NULL
                AND (
                    SELECT COALESCE(SUM(dp.Jumlah), 0)
                    FROM DETAIL_PENGIRIMAN dp
                    JOIN PENGIRIMAN pg2
                        ON dp.ID_Pengiriman = pg2.ID_Pengiriman
                    WHERE pg2.ID_PO = p.ID_PO
                    AND dp.ID_Hasil_Panen IS NOT NULL
                ) < (
                    SELECT COALESCE(SUM(d2.Jumlah_Kg), 0)
                    FROM DETAIL_PEMESANAN d2
                    WHERE d2.ID_PO = p.ID_PO
                    AND d2.ID_Produk_Samping IS NULL
                )
            )
            OR
            (
                d.ID_Produk_Samping IS NOT NULL
                AND (
                    SELECT COALESCE(SUM(dp.Jumlah), 0)
                    FROM DETAIL_PENGIRIMAN dp
                    JOIN PENGIRIMAN pg2
                        ON dp.ID_Pengiriman = pg2.ID_Pengiriman
                    WHERE pg2.ID_PO = p.ID_PO
                    AND dp.ID_Produk_Samping = d.ID_Produk_Samping
                ) < (
                    SELECT COALESCE(SUM(d2.Jumlah_Kg), 0)
                    FROM DETAIL_PEMESANAN d2
                    WHERE d2.ID_PO = p.ID_PO
                    AND d2.ID_Produk_Samping = d.ID_Produk_Samping
                )
            )
        )
    )
")->fetchColumn();

// PO yang sudah mulai dikirim tetapi belum selesai
$pesananDalamProses = $conn->query("
    SELECT COUNT(*)
    FROM PEMESANAN p
    WHERE EXISTS (
        SELECT 1
        FROM PENGIRIMAN pg
        WHERE pg.ID_PO = p.ID_PO
    )
    AND p.ID_PO NOT IN (
        SELECT p2.ID_PO
        FROM PEMESANAN p2
        WHERE EXISTS (
            SELECT 1
            FROM PENGIRIMAN pg
            WHERE pg.ID_PO = p2.ID_PO
        )
        AND NOT EXISTS (
            SELECT 1
            FROM DETAIL_PEMESANAN d
            WHERE d.ID_PO = p2.ID_PO
            AND (
                (
                    d.ID_Produk_Samping IS NULL
                    AND (
                        SELECT COALESCE(SUM(dp.Jumlah), 0)
                        FROM DETAIL_PENGIRIMAN dp
                        JOIN PENGIRIMAN pg2
                            ON dp.ID_Pengiriman = pg2.ID_Pengiriman
                        WHERE pg2.ID_PO = p2.ID_PO
                        AND dp.ID_Hasil_Panen IS NOT NULL
                    ) < (
                        SELECT COALESCE(SUM(d2.Jumlah_Kg), 0)
                        FROM DETAIL_PEMESANAN d2
                        WHERE d2.ID_PO = p2.ID_PO
                        AND d2.ID_Produk_Samping IS NULL
                    )
                )
                OR
                (
                    d.ID_Produk_Samping IS NOT NULL
                    AND (
                        SELECT COALESCE(SUM(dp.Jumlah), 0)
                        FROM DETAIL_PENGIRIMAN dp
                        JOIN PENGIRIMAN pg2
                            ON dp.ID_Pengiriman = pg2.ID_Pengiriman
                        WHERE pg2.ID_PO = p2.ID_PO
                        AND dp.ID_Produk_Samping = d.ID_Produk_Samping
                    ) < (
                        SELECT COALESCE(SUM(d2.Jumlah_Kg), 0)
                        FROM DETAIL_PEMESANAN d2
                        WHERE d2.ID_PO = p2.ID_PO
                        AND d2.ID_Produk_Samping = d.ID_Produk_Samping
                    )
                )
            )
        )
    )
")->fetchColumn();


// ===============================
// PEMESANAN TERBARU
// ===============================

$pesananTerbaru = $conn->query("
    SELECT
        p.ID_PO,
        p.Tgl_Pemesanan,
        pl.Nama
    FROM PEMESANAN p
    JOIN PELANGGAN pl
        ON p.ID_Pelanggan = pl.ID_Pelanggan
    ORDER BY p.Tgl_Pemesanan DESC
    LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);


// ===============================
// FORMAT TAMPILAN
// ===============================

function rupiah($angka) {
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

function angka($nilai, $desimal = 2) {
    return number_format((float)$nilai, $desimal, ',', '.');
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dashboard - Ternak Lele Bayu</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: #f3f6f4;
    color: #26352d;
}

.sidebar {
    position: fixed;
    width: 230px;
    height: 100vh;
    background: #20583e;
    color: white;
    padding: 25px 18px;
}

.sidebar h2 {
    font-size: 21px;
}

.sidebar a {
    display: block;
    color: white;
    text-decoration: none;
    padding: 13px;
    margin: 7px 0;
    border-radius: 7px;
}

.sidebar a:hover,
.active {
    background: #367b58;
}

main {
    margin-left: 230px;
    padding: 35px;
}

h1 {
    color: #205640;
    margin-bottom: 8px;
}

.subtitle {
    color: #68766d;
    margin-bottom: 25px;
}

.section-title {
    color: #205640;
    font-size: 21px;
    margin: 30px 0 15px;
}

.cards {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 18px;
    margin-bottom: 20px;
}

.card {
    background: white;
    padding: 22px;
    border-radius: 12px;
    box-shadow: 0 2px 10px #0000000d;
    min-width: 0;
}

.card p {
    color: #68766d;
    font-size: 14px;
    margin: 0 0 13px;
}

.number {
    font-size: 27px;
    font-weight: bold;
    color: #26724b;
    overflow-wrap: anywhere;
}

.unit {
    font-size: 13px;
    color: #68766d;
    margin-top: 7px;
}

.table-card {
    background: white;
    padding: 22px;
    border-radius: 12px;
    box-shadow: 0 2px 10px #0000000d;
    margin-top: 25px;
}

.table-card h2 {
    color: #205640;
    font-size: 20px;
    margin-top: 0;
}

.table-wrapper {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
}

th, td {
    text-align: left;
    padding: 13px;
    border-bottom: 1px solid #e5e9e6;
}

th {
    background: #e9f2ec;
    color: #205640;
}

tr:hover td {
    background: #f8faf8;
}

@media(max-width: 1100px) {
    .cards {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media(max-width: 800px) {
    .sidebar {
        position: relative;
        width: 100%;
        height: auto;
    }

    main {
        margin-left: 0;
        padding: 18px;
    }
}

@media(max-width: 480px) {
    .cards {
        grid-template-columns: 1fr;
    }

    .number {
        font-size: 25px;
    }
}
</style>
</head>

<body>

<div class="sidebar">
    <h2>🐟 Ternak Lele Bayu</h2>
    <p>Sistem Informasi Budidaya</p>
    <hr>

    <a href="index.php" class="active">Dashboard</a>
    <a href="pelanggan.php">Data Pelanggan</a>
    <a href="pemanenan.php">Pemanenan</a>
    <a href="pemesanan.php">Data Pemesanan</a>
    <a href="tagihan.php">Tagihan Pembayaran</a>
    <a href="pengiriman.php">Data Pengiriman</a>
    <a href="logout.php">Logout</a>
</div>

<main>

    <h1>Dashboard</h1>
    <p class="subtitle">
        Selamat datang di Sistem Informasi Budidaya Lele Bayu.
    </p>

    <h2 class="section-title">Ringkasan Keuangan</h2>

    <div class="cards">

        <div class="card">
            <p>Total Penghasilan</p>
            <div class="number"><?= rupiah($totalPenghasilan) ?></div>
            <div class="unit">Uang yang sudah diterima</div>
        </div>

        <div class="card">
            <p>Tagihan Belum Dibayar</p>
            <div class="number"><?= rupiah($tagihanBelumDibayar) ?></div>
            <div class="unit">Sisa pembayaran pelanggan</div>
        </div>

        <div class="card">
            <p>Total Nilai Penjualan</p>
            <div class="number"><?= rupiah($totalNilaiPenjualan) ?></div>
            <div class="unit">Total nilai seluruh tagihan</div>
        </div>

        <div class="card">
            <p>Total Tagihan</p>
            <div class="number"><?= (int)$totalTagihan ?></div>
            <div class="unit">Tagihan yang tercatat</div>
        </div>

    </div>


    <h2 class="section-title">Ringkasan Penjualan</h2>

    <div class="cards">

        <div class="card">
            <p>Lele Terjual</p>
            <div class="number"><?= angka($leleTerjual) ?></div>
            <div class="unit">Kilogram (kg) sudah dikirim</div>
        </div>

        <div class="card">
            <p>Produk Samping Terjual</p>
            <div class="number"><?= angka($produkSampingTerjual, 0) ?></div>
            <div class="unit">Pcs sudah dikirim</div>
        </div>

        <div class="card">
            <p>Total Pemesanan</p>
            <div class="number"><?= (int)$totalPesanan ?></div>
            <div class="unit">PO yang sudah tercatat</div>
        </div>

        <div class="card">
            <p>Total Pengiriman</p>
            <div class="number"><?= (int)$totalPengiriman ?></div>
            <div class="unit">Transaksi pengiriman</div>
        </div>

    </div>


    <h2 class="section-title">Ringkasan Hasil Panen</h2>

    <div class="cards">

        <div class="card">
            <p>Total Hasil Panen</p>
            <div class="number"><?= angka($totalHasilPanen) ?></div>
            <div class="unit">Kilogram (kg)</div>
        </div>

        <div class="card">
            <p>Stok Lele Tersedia</p>
            <div class="number"><?= angka($stokLeleTersedia) ?></div>
            <div class="unit">Kilogram (kg) belum dikirim</div>
        </div>

        <div class="card">
            <p>Pesanan Selesai</p>
            <div class="number"><?= (int)$pesananSelesai ?></div>
            <div class="unit">Seluruh barang sudah dikirim</div>
        </div>

        <div class="card">
            <p>Pesanan Dalam Proses</p>
            <div class="number"><?= (int)$pesananDalamProses ?></div>
            <div class="unit">Sudah dikirim sebagian</div>
        </div>

    </div>


    <div class="table-card">

        <h2>Riwayat Pemesanan Terbaru</h2>

        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>ID Pemesanan</th>
                        <th>Nama Pelanggan</th>
                        <th>Tanggal Pemesanan</th>
                    </tr>
                </thead>

                <tbody>

                <?php foreach ($pesananTerbaru as $p): ?>
                    <tr>
                        <td><?= htmlspecialchars($p['id_po']) ?></td>
                        <td><?= htmlspecialchars($p['nama']) ?></td>
                        <td>
                            <?= htmlspecialchars(
                                date('d-m-Y', strtotime($p['tgl_pemesanan']))
                            ) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php if (count($pesananTerbaru) === 0): ?>
                    <tr>
                        <td colspan="3" style="text-align:center;">
                            Belum ada data pemesanan.
                        </td>
                    </tr>
                <?php endif; ?>

                </tbody>
            </table>
        </div>

    </div>

</main>

</body>
</html>
