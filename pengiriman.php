
<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/db.php';

$pesan = '';
$edit = null;
$detailEdit = [];

function e($v) {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

/* =====================================================
   FUNGSI SIMPAN DETAIL DAN VALIDASI STOK
===================================================== */
function simpanDetailPengiriman($conn, $id, $idPO, $sumberData, $excludeId = null) {

    $stmt = $conn->prepare("
        SELECT ID_PO FROM PEMESANAN
        WHERE ID_PO = ? FOR UPDATE
    ");
    $stmt->execute([$idPO]);

    if (!$stmt->fetch()) {
        throw new Exception('Data pemesanan tidak ditemukan.');
    }

    $stmtDetail = $conn->prepare("
        INSERT INTO DETAIL_PENGIRIMAN
        (ID_Pengiriman, No_Item, ID_Produk_Samping,
         ID_Hasil_Panen, ID_Produksi_Samping, Jumlah)
        VALUES (?, ?, ?, ?, ?, ?)
    ");

    $nomor = 1;
    $pemakaian = [];

    foreach (($sumberData['sumber'] ?? []) as $i => $sumber) {

        $referensi = trim($sumberData['referensi'][$i] ?? '');
        $produkInput = trim($sumberData['produk_id'][$i] ?? '');
        $jumlahInput = $sumberData['jumlah'][$i] ?? '';

        if ($sumber === '' || $referensi === '' || $jumlahInput === '') {
            continue;
        }

        if (!is_numeric($jumlahInput) || (float)$jumlahInput <= 0) {
            throw new Exception('Jumlah barang harus lebih dari 0.');
        }

        $jumlah = (float)$jumlahInput;
        $produk = null;
        $panen = null;
        $produksi = null;

        /* PENGIRIMAN LELE */
        if ($sumber === 'panen') {

            $panen = $referensi;
            $kunciPesanan = 'lele';

            $stmt = $conn->prepare("
                SELECT Jumlah_Kg
                FROM HASIL_PANEN
                WHERE ID_Hasil_Panen = ?
                FOR UPDATE
            ");
            $stmt->execute([$panen]);
            $dataPanen = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$dataPanen) {
                throw new Exception("ID Panen {$panen} tidak ditemukan.");
            }

            $sql = "
                SELECT COALESCE(SUM(Jumlah),0)
                FROM DETAIL_PENGIRIMAN
                WHERE ID_Hasil_Panen = ?
            ";
            $params = [$panen];

            if ($excludeId !== null) {
                $sql .= " AND ID_Pengiriman <> ?";
                $params[] = $excludeId;
            }

            $stmt = $conn->prepare($sql);
            $stmt->execute($params);

            $sudahDikirim = (float)$stmt->fetchColumn();
            $sudahDalamForm = $pemakaian['panen_' . $panen] ?? 0;

            $sisaPanen = (float)$dataPanen['jumlah_kg']
                - $sudahDikirim
                - $sudahDalamForm;

            if ($jumlah > $sisaPanen + 0.000001) {
                throw new Exception(
                    "Stok panen {$panen} hanya tersisa " .
                    number_format(max($sisaPanen, 0), 2, ',', '.') . ' kg.'
                );
            }

            $pemakaian['panen_' . $panen] = $sudahDalamForm + $jumlah;

        /* PENGIRIMAN PRODUK SAMPING */
        } elseif ($sumber === 'produk') {

            if ($jumlah != (int)$jumlah) {
                throw new Exception('Jumlah produk samping harus bilangan bulat PCS.');
            }

            if ($produkInput === '') {
                throw new Exception('Produk samping tidak ditemukan.');
            }

            $produk = $produkInput;
            $produksi = $referensi;

            $stmt = $conn->prepare("
                SELECT ID_Produksi_Samping, ID_Produk_Samping, Jumlah_Pcs
                FROM PRODUKSI_SAMPING
                WHERE ID_Produksi_Samping = ?
                AND ID_Produk_Samping = ?
                FOR UPDATE
            ");
            $stmt->execute([$produksi, $produk]);
            $dataProduksi = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$dataProduksi) {
                throw new Exception('Batch produksi tidak ditemukan atau tidak sesuai produk.');
            }

            $sql = "
                SELECT COALESCE(SUM(Jumlah),0)
                FROM DETAIL_PENGIRIMAN
                WHERE ID_Produksi_Samping = ?
            ";
            $params = [$produksi];

            if ($excludeId !== null) {
                $sql .= " AND ID_Pengiriman <> ?";
                $params[] = $excludeId;
            }

            $stmt = $conn->prepare($sql);
            $stmt->execute($params);

            $sudahDikirim = (float)$stmt->fetchColumn();
            $sudahDalamForm = $pemakaian['produksi_' . $produksi] ?? 0;

            $sisaBatch = (int)$dataProduksi['jumlah_pcs']
                - $sudahDikirim
                - $sudahDalamForm;

            if ($jumlah > $sisaBatch) {
                throw new Exception(
                    "Stok batch {$produksi} hanya tersisa " .
                    number_format(max($sisaBatch, 0), 0, ',', '.') . ' PCS.'
                );
            }

            $pemakaian['produksi_' . $produksi] = $sudahDalamForm + $jumlah;
            $kunciPesanan = 'produk_' . $produk;

        } else {
            throw new Exception('Jenis produk tidak valid.');
        }

        /* VALIDASI JUMLAH PESANAN PO */
        if ($sumber === 'panen') {

            $stmtPesanan = $conn->prepare("
                SELECT COALESCE(SUM(Jumlah_Kg),0)
                FROM DETAIL_PEMESANAN
                WHERE ID_PO = ?
                AND ID_Produk_Samping IS NULL
            ");
            $stmtPesanan->execute([$idPO]);

            $sqlTerkirim = "
                SELECT COALESCE(SUM(d.Jumlah),0)
                FROM DETAIL_PENGIRIMAN d
                JOIN PENGIRIMAN p ON d.ID_Pengiriman = p.ID_Pengiriman
                WHERE p.ID_PO = ?
                AND d.ID_Hasil_Panen IS NOT NULL
            ";
            $paramsTerkirim = [$idPO];

        } else {

            $stmtPesanan = $conn->prepare("
                SELECT COALESCE(SUM(Jumlah_Kg),0)
                FROM DETAIL_PEMESANAN
                WHERE ID_PO = ?
                AND ID_Produk_Samping = ?
            ");
            $stmtPesanan->execute([$idPO, $produk]);

            $sqlTerkirim = "
                SELECT COALESCE(SUM(d.Jumlah),0)
                FROM DETAIL_PENGIRIMAN d
                JOIN PENGIRIMAN p ON d.ID_Pengiriman = p.ID_Pengiriman
                WHERE p.ID_PO = ?
                AND d.ID_Produk_Samping = ?
            ";
            $paramsTerkirim = [$idPO, $produk];
        }

        if ($excludeId !== null) {
            $sqlTerkirim .= " AND d.ID_Pengiriman <> ?";
            $paramsTerkirim[] = $excludeId;
        }

        $stmtTerkirim = $conn->prepare($sqlTerkirim);
        $stmtTerkirim->execute($paramsTerkirim);

        $jumlahPesanan = (float)$stmtPesanan->fetchColumn();
        $sudahDikirimPO = (float)$stmtTerkirim->fetchColumn();
        $pemakaianPO = $pemakaian[$kunciPesanan] ?? 0;

        $sisaPesanan = $jumlahPesanan - $sudahDikirimPO - $pemakaianPO;

        if ($jumlahPesanan <= 0) {
            throw new Exception('Barang tidak terdapat dalam pesanan PO ' . $idPO . '.');
        }

        if ($jumlah > $sisaPesanan + 0.000001) {
            $satuan = $sumber === 'panen' ? 'kg' : 'pcs';

            throw new Exception(
                'Pengiriman melebihi sisa pesanan. Sisa pesanan hanya ' .
                number_format(max($sisaPesanan, 0), 2, ',', '.') . ' ' . $satuan . '.'
            );
        }

        $pemakaian[$kunciPesanan] = $pemakaianPO + $jumlah;

        $stmtDetail->execute([
            $id,
            $nomor,
            $produk,
            $panen,
            $produksi,
            $jumlah
        ]);

        $nomor++;
    }

    if ($nomor === 1) {
        throw new Exception('Minimal harus ada satu detail barang.');
    }
}

/* =====================================================
   TAMBAH PENGIRIMAN
===================================================== */
if (isset($_POST['simpan'])) {
    try {
        $conn->beginTransaction();

        $id = trim($_POST['id_pengiriman'] ?? '');
        $idPO = trim($_POST['id_po'] ?? '');
        $tanggal = $_POST['tanggal'] ?? '';

        if ($id === '' || $idPO === '' || $tanggal === '') {
            throw new Exception('Data pengiriman wajib diisi.');
        }

        $stmt = $conn->prepare("
            INSERT INTO PENGIRIMAN
            (ID_Pengiriman, ID_PO, Tgl_Pengiriman)
            VALUES (?, ?, ?)
        ");
        $stmt->execute([$id, $idPO, $tanggal]);

        simpanDetailPengiriman($conn, $id, $idPO, [
            'sumber' => $_POST['sumber'] ?? [],
            'referensi' => $_POST['referensi'] ?? [],
            'produk_id' => $_POST['produk_id'] ?? [],
            'jumlah' => $_POST['jumlah'] ?? []
        ]);

        $conn->commit();
        header('Location: pengiriman.php?status=tambah');
        exit;

    } catch (Exception $ex) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }

        $pesan = 'Gagal menyimpan pengiriman: ' . $ex->getMessage();
    }
}

/* =====================================================
   UPDATE PENGIRIMAN
===================================================== */
if (isset($_POST['update'])) {
    try {
        $conn->beginTransaction();

        $id = $_POST['id_pengiriman'] ?? '';
        $tanggal = $_POST['tanggal'] ?? '';

        if ($id === '' || $tanggal === '') {
            throw new Exception('Data pengiriman wajib diisi.');
        }

        $stmt = $conn->prepare("
            SELECT ID_PO
            FROM PENGIRIMAN
            WHERE ID_Pengiriman = ?
            FOR UPDATE
        ");
        $stmt->execute([$id]);
        $idPO = $stmt->fetchColumn();

        if (!$idPO) {
            throw new Exception('Data pengiriman tidak ditemukan.');
        }

        $stmt = $conn->prepare("
            UPDATE PENGIRIMAN
            SET Tgl_Pengiriman = ?
            WHERE ID_Pengiriman = ?
        ");
        $stmt->execute([$tanggal, $id]);

        $stmt = $conn->prepare("
            DELETE FROM DETAIL_PENGIRIMAN
            WHERE ID_Pengiriman = ?
        ");
        $stmt->execute([$id]);

        simpanDetailPengiriman($conn, $id, $idPO, [
            'sumber' => $_POST['sumber'] ?? [],
            'referensi' => $_POST['referensi'] ?? [],
            'produk_id' => $_POST['produk_id'] ?? [],
            'jumlah' => $_POST['jumlah'] ?? []
        ], $id);

        $conn->commit();
        header('Location: pengiriman.php?status=update');
        exit;

    } catch (Exception $ex) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }

        $pesan = 'Gagal memperbarui pengiriman: ' . $ex->getMessage();
    }
}

/* =====================================================
   HAPUS PENGIRIMAN
===================================================== */
if (isset($_POST['hapus'])) {
    try {
        $conn->beginTransaction();

        $id = $_POST['id_pengiriman'] ?? '';

        $stmt = $conn->prepare("
            SELECT ID_PO
            FROM PENGIRIMAN
            WHERE ID_Pengiriman = ?
            FOR UPDATE
        ");
        $stmt->execute([$id]);
        $idPO = $stmt->fetchColumn();

        if (!$idPO) {
            throw new Exception('Data pengiriman tidak ditemukan.');
        }

        $stmt = $conn->prepare("
            SELECT ID_PO FROM PEMESANAN
            WHERE ID_PO = ? FOR UPDATE
        ");
        $stmt->execute([$idPO]);

        $stmt = $conn->prepare("
            DELETE FROM DETAIL_PENGIRIMAN
            WHERE ID_Pengiriman = ?
        ");
        $stmt->execute([$id]);

        $stmt = $conn->prepare("
            DELETE FROM PENGIRIMAN
            WHERE ID_Pengiriman = ?
        ");
        $stmt->execute([$id]);

        $conn->commit();
        header('Location: pengiriman.php?status=hapus');
        exit;

    } catch (Exception $ex) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }

        $pesan = 'Pengiriman tidak dapat dihapus: ' . $ex->getMessage();
    }
}

/* =====================================================
   DATA EDIT
===================================================== */
if (isset($_GET['edit'])) {
    $stmt = $conn->prepare("
        SELECT * FROM PENGIRIMAN
        WHERE ID_Pengiriman = ?
    ");
    $stmt->execute([$_GET['edit']]);
    $edit = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($edit) {
        $stmt = $conn->prepare("
            SELECT * FROM DETAIL_PENGIRIMAN
            WHERE ID_Pengiriman = ?
            ORDER BY No_Item
        ");
        $stmt->execute([$edit['id_pengiriman']]);
        $detailEdit = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

/* =====================================================
   NOTIFIKASI
===================================================== */
if (isset($_GET['status'])) {
    if ($_GET['status'] === 'tambah') {
        $pesan = 'Pengiriman berhasil ditambahkan.';
    } elseif ($_GET['status'] === 'update') {
        $pesan = 'Pengiriman berhasil diperbarui.';
    } elseif ($_GET['status'] === 'hapus') {
        $pesan = 'Pengiriman berhasil dihapus. Stok panen dan stok produksi telah diperbarui.';
    }
}

/* =====================================================
   DATA PANEN DAN STOK TERSEDIA
===================================================== */
$sqlPanen = "
    SELECT
        hp.ID_Hasil_Panen,
        hp.ID_Kolam,
        hp.Tgl_Panen,
        hp.Jumlah_Kg,
        GREATEST(hp.Jumlah_Kg - COALESCE(SUM(dp.Jumlah),0),0) AS Sisa_Kg
    FROM HASIL_PANEN hp
    LEFT JOIN DETAIL_PENGIRIMAN dp
        ON hp.ID_Hasil_Panen = dp.ID_Hasil_Panen
";

if ($edit) {
    $sqlPanen .= " AND dp.ID_Pengiriman <> " . $conn->quote($edit['id_pengiriman']);
}

$sqlPanen .= "
    GROUP BY hp.ID_Hasil_Panen, hp.ID_Kolam,
             hp.Tgl_Panen, hp.Jumlah_Kg
    ORDER BY hp.Tgl_Panen DESC, hp.ID_Hasil_Panen
";

$panen = $conn->query($sqlPanen)->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   DATA BATCH PRODUKSI DAN STOK TERSEDIA
===================================================== */
$sqlBatch = "
    SELECT
        ps.ID_Produksi_Samping,
        ps.ID_Produk_Samping,
        p.Nama_Produk,
        ps.Tgl_Produksi,
        ps.Jumlah_Pcs,
        ps.Harga_Jual,
        GREATEST(ps.Jumlah_Pcs - COALESCE(SUM(dp.Jumlah),0),0) AS Sisa_Pcs
    FROM PRODUKSI_SAMPING ps
    JOIN PRODUK_SAMPING p
        ON ps.ID_Produk_Samping = p.ID_Produk_Samping
    LEFT JOIN DETAIL_PENGIRIMAN dp
        ON ps.ID_Produksi_Samping = dp.ID_Produksi_Samping
";

if ($edit) {
    $sqlBatch .= " AND dp.ID_Pengiriman <> " . $conn->quote($edit['id_pengiriman']);
}

$sqlBatch .= "
    GROUP BY ps.ID_Produksi_Samping, ps.ID_Produk_Samping,
             p.Nama_Produk, ps.Tgl_Produksi,
             ps.Jumlah_Pcs, ps.Harga_Jual
    ORDER BY ps.Tgl_Produksi ASC, ps.ID_Produksi_Samping ASC
";

$batchProduksi = $conn->query($sqlBatch)->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   PO YANG MASIH MEMILIKI SISA PESANAN
===================================================== */
$sqlPO = "
    SELECT p.ID_PO, p.ID_Pelanggan, pl.Nama
    FROM PEMESANAN p
    JOIN PELANGGAN pl ON p.ID_Pelanggan = pl.ID_Pelanggan
    WHERE (
        COALESCE((
            SELECT SUM(dp.Jumlah_Kg)
            FROM DETAIL_PEMESANAN dp
            WHERE dp.ID_PO = p.ID_PO
            AND dp.ID_Produk_Samping IS NULL
        ),0) >
        COALESCE((
            SELECT SUM(d.Jumlah)
            FROM PENGIRIMAN pg
            JOIN DETAIL_PENGIRIMAN d ON pg.ID_Pengiriman = d.ID_Pengiriman
            WHERE pg.ID_PO = p.ID_PO
            AND d.ID_Hasil_Panen IS NOT NULL
            " . ($edit ? "AND pg.ID_Pengiriman <> " . $conn->quote($edit['id_pengiriman']) : "") . "
        ),0)

        OR EXISTS (
            SELECT dp.ID_Produk_Samping
            FROM DETAIL_PEMESANAN dp
            WHERE dp.ID_PO = p.ID_PO
            AND dp.ID_Produk_Samping IS NOT NULL
            GROUP BY dp.ID_Produk_Samping
            HAVING SUM(dp.Jumlah_Kg) >
                COALESCE((
                    SELECT SUM(d.Jumlah)
                    FROM PENGIRIMAN pg
                    JOIN DETAIL_PENGIRIMAN d ON pg.ID_Pengiriman = d.ID_Pengiriman
                    WHERE pg.ID_PO = p.ID_PO
                    AND d.ID_Produk_Samping = dp.ID_Produk_Samping
                    " . ($edit ? "AND pg.ID_Pengiriman <> " . $conn->quote($edit['id_pengiriman']) : "") . "
                ),0)
        )
";

if ($edit) {
    $sqlPO .= " OR p.ID_PO = " . $conn->quote($edit['id_po']);
}

$sqlPO .= ") ORDER BY p.ID_PO";

$pemesanan = $conn->query($sqlPO)->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   KATALOG BARANG PESANAN PER PO
===================================================== */
$katalogPO = [];

foreach ($pemesanan as $po) {
    $idPO = $po['id_po'];

    $exclude = ($edit && $edit['id_po'] === $idPO)
        ? $edit['id_pengiriman']
        : null;

    $st = $conn->prepare("
        SELECT COALESCE(SUM(Jumlah_Kg),0)
        FROM DETAIL_PEMESANAN
        WHERE ID_PO = ?
        AND ID_Produk_Samping IS NULL
    ");
    $st->execute([$idPO]);
    $pesanLele = (float)$st->fetchColumn();

    $sqlKirimLele = "
        SELECT COALESCE(SUM(d.Jumlah),0)
        FROM DETAIL_PENGIRIMAN d
        JOIN PENGIRIMAN pg ON d.ID_Pengiriman = pg.ID_Pengiriman
        WHERE pg.ID_PO = ?
        AND d.ID_Hasil_Panen IS NOT NULL
    ";

    if ($exclude) {
        $sqlKirimLele .= " AND d.ID_Pengiriman <> ?";
    }

    $st = $conn->prepare($sqlKirimLele);

    if ($exclude) {
        $st->execute([$idPO, $exclude]);
    } else {
        $st->execute([$idPO]);
    }

    $kirimLele = (float)$st->fetchColumn();
    $items = [];

    if ($pesanLele > 0) {
        $items[] = [
            'type' => 'lele',
            'id' => '',
            'name' => 'Lele Segar',
            'ordered' => $pesanLele,
            'shipped' => $kirimLele,
            'remaining' => max($pesanLele - $kirimLele, 0),
            'unit' => 'kg'
        ];
    }

    $st = $conn->prepare("
        SELECT
            dp.ID_Produk_Samping,
            ps.Nama_Produk,
            SUM(dp.Jumlah_Kg) AS dipesan
        FROM DETAIL_PEMESANAN dp
        JOIN PRODUK_SAMPING ps
            ON dp.ID_Produk_Samping = ps.ID_Produk_Samping
        WHERE dp.ID_PO = ?
        AND dp.ID_Produk_Samping IS NOT NULL
        GROUP BY dp.ID_Produk_Samping, ps.Nama_Produk
        ORDER BY ps.Nama_Produk
    ");
    $st->execute([$idPO]);

    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $item) {
        $sqlKirim = "
            SELECT COALESCE(SUM(d.Jumlah),0)
            FROM DETAIL_PENGIRIMAN d
            JOIN PENGIRIMAN pg ON d.ID_Pengiriman = pg.ID_Pengiriman
            WHERE pg.ID_PO = ?
            AND d.ID_Produk_Samping = ?
        ";

        if ($exclude) {
            $sqlKirim .= " AND d.ID_Pengiriman <> ?";
        }

        $st2 = $conn->prepare($sqlKirim);

        if ($exclude) {
            $st2->execute([$idPO, $item['id_produk_samping'], $exclude]);
        } else {
            $st2->execute([$idPO, $item['id_produk_samping']]);
        }

        $terkirim = (float)$st2->fetchColumn();
        $dipesan = (float)$item['dipesan'];

        $items[] = [
            'type' => 'produk',
            'id' => $item['id_produk_samping'],
            'name' => $item['nama_produk'],
            'ordered' => $dipesan,
            'shipped' => $terkirim,
            'remaining' => max($dipesan - $terkirim, 0),
            'unit' => 'pcs'
        ];
    }

    $katalogPO[$idPO] = $items;
}

/* =====================================================
   DETAIL PENGIRIMAN UNTUK EDIT
===================================================== */
$detailEditJS = [];

foreach ($detailEdit as $d) {
    $detailEditJS[] = [
        'type' => !empty($d['id_produk_samping']) ? 'produk' : 'lele',
        'ref' => !empty($d['id_produk_samping'])
            ? $d['id_produk_samping']
            : $d['id_hasil_panen'],
        'batch' => $d['id_produksi_samping'] ?? '',
        'qty' => (float)$d['jumlah']
    ];
}

/* =====================================================
   DAFTAR PENGIRIMAN
===================================================== */
$data = $conn->query("
    SELECT
        p.ID_Pengiriman,
        p.ID_PO,
        p.Tgl_Pengiriman,
        pl.Nama AS Nama_Pelanggan,
        COUNT(d.No_Item) AS Jumlah_Item,

        COALESCE(SUM(d.Jumlah) FILTER (
            WHERE d.ID_Hasil_Panen IS NOT NULL
        ),0) AS Total_Lele,

        COALESCE(SUM(d.Jumlah) FILTER (
            WHERE d.ID_Produk_Samping IS NOT NULL
        ),0) AS Total_Produk_Samping,

        STRING_AGG(
            CASE
                WHEN d.ID_Hasil_Panen IS NOT NULL THEN
                    CONCAT(
                        'Lele - ', d.ID_Hasil_Panen, ': ',
                        TO_CHAR(d.Jumlah,'FM999999990.00'), ' kg'
                    )
                WHEN d.ID_Produk_Samping IS NOT NULL THEN
                    CONCAT(
                        ps.Nama_Produk, ' (',
                        COALESCE(d.ID_Produksi_Samping, 'Batch lama'),
                        '): ',
                        TO_CHAR(d.Jumlah,'FM999999990'), ' pcs'
                    )
            END,
            E'\n' ORDER BY d.No_Item
        ) AS Detail_Barang

    FROM PENGIRIMAN p
    JOIN PEMESANAN po ON p.ID_PO = po.ID_PO
    JOIN PELANGGAN pl ON po.ID_Pelanggan = pl.ID_Pelanggan
    LEFT JOIN DETAIL_PENGIRIMAN d ON p.ID_Pengiriman = d.ID_Pengiriman
    LEFT JOIN PRODUK_SAMPING ps ON d.ID_Produk_Samping = ps.ID_Produk_Samping

    GROUP BY p.ID_Pengiriman, p.ID_PO, p.Tgl_Pengiriman, pl.Nama
    ORDER BY p.Tgl_Pengiriman DESC
")->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Data Pengiriman - Ternak Lele Bayu</title>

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
    max-width: 1200px;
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

input[readonly] {
    background: #edf3ef;
    color: #205640;
    font-weight: 600;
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
    opacity: .85;
}

.alert {
    background: #e3f4e8;
    color: #205640;
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 15px;
    line-height: 1.6;
}

.error {
    background: #fbe4e4;
    color: #a12626;
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 15px;
    line-height: 1.6;
}

/* LAYOUT FORM SESUAI SCREENSHOT */
.detail-row {
    display: grid;
    grid-template-columns: 1.2fr 1.5fr 1fr;
    gap: 12px;
    align-items: start;
    border-bottom: 1px solid #e5e9e6;
    padding-bottom: 12px;
    margin-bottom: 12px;
}

.detail-row > div {
    min-width: 0;
}

.detail-row label {
    margin-top: 10px;
    margin-bottom: 7px;
}

.detail-row input,
.detail-row select {
    margin-top: 7px;
}

.item-label {
    font-weight: 700;
    color: #205640;
    margin-top: 10px;
}

.item-sub {
    font-size: 13px;
    color: #68766d;
    margin: 4px 0 8px;
    line-height: 1.5;
}

.batch-note {
    font-size: 12px;
    color: #52635a;
    margin-top: 4px;
    line-height: 1.4;
}

.table-wrapper {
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

.detail-text {
    white-space: pre-line;
    line-height: 1.8;
    min-width: 190px;
}

.actions {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
}

.empty-note {
    color: #a12626;
    background: #fff1f1;
    padding: 12px;
    border-radius: 7px;
}

@media(max-width:768px) {
    body {
        padding: 15px;
    }

    .card {
        padding: 16px;
        overflow-x: auto;
    }

    table {
        min-width: 1000px;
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

<h1>Data Pengiriman</h1>
<p>Sistem Informasi Budidaya Lele Bayu</p>

<?php if ($pesan): ?>
<div class="<?= (strpos($pesan, 'Gagal') === 0 || strpos($pesan, 'tidak dapat') !== false) ? 'error' : 'alert' ?>">
    <?= e($pesan) ?>
</div>
<?php endif; ?>

<div class="card">

<h2><?= $edit ? 'Edit Pengiriman' : 'Tambah Pengiriman' ?></h2>

<form method="POST" id="formPengiriman">

<label>ID Pengiriman</label>
<input
    type="text"
    name="id_pengiriman"
    value="<?= e($edit['id_pengiriman'] ?? '') ?>"
    placeholder="Contoh: SHP2026006"
    required
    <?= $edit ? 'readonly' : '' ?>
>

<label>ID Pemesanan</label>
<select name="id_po" id="id_po" required <?= $edit ? 'disabled' : '' ?>>
    <option value="">-- Pilih Pemesanan --</option>

    <?php foreach ($pemesanan as $p): ?>
    <option
        value="<?= e($p['id_po']) ?>"
        <?= ($edit['id_po'] ?? '') == $p['id_po'] ? 'selected' : '' ?>
    >
        <?= e($p['id_po']) ?> - <?= e($p['nama']) ?>
    </option>
    <?php endforeach; ?>
</select>

<?php if ($edit): ?>
<input type="hidden" name="id_po" value="<?= e($edit['id_po']) ?>">
<?php endif; ?>

<label>Tanggal Pengiriman</label>
<input
    type="date"
    name="tanggal"
    value="<?= e($edit['tgl_pengiriman'] ?? date('Y-m-d')) ?>"
    required
>

<h3>Barang Pesanan</h3>

<div id="detail-container">
    <p class="item-sub">Pilih ID Pemesanan untuk menampilkan barang yang harus dikirim.</p>
</div>

<br>

<?php if ($edit): ?>
    <button class="primary" name="update" type="submit">Update Pengiriman</button>
    <a href="pengiriman.php" class="btn cancel">Batal</a>
<?php else: ?>
    <button class="primary" name="simpan" type="submit">Simpan Pengiriman</button>
<?php endif; ?>

</form>
</div>

<div class="card">

<h2>Daftar Pengiriman</h2>

<div class="table-wrapper">
<table>
<thead>
<tr>
    <th>ID Pengiriman</th>
    <th>ID PO</th>
    <th>Nama Pelanggan</th>
    <th>Tanggal Pengiriman</th>
    <th>Detail Barang</th>
    <th>Total Lele</th>
    <th>Total Hasil Samping</th>
    <th>Aksi</th>
</tr>
</thead>

<tbody>

<?php foreach ($data as $row): ?>
<tr>
    <td><?= e($row['id_pengiriman']) ?></td>
    <td><?= e($row['id_po']) ?></td>
    <td><?= e($row['nama_pelanggan']) ?></td>
    <td><?= e($row['tgl_pengiriman']) ?></td>
    <td class="detail-text"><?= e($row['detail_barang'] ?? '-') ?></td>

    <td>
        <strong>
            <?= number_format((float)$row['total_lele'], 2, ',', '.') ?> kg
        </strong>
    </td>

    <td>
        <strong>
            <?= number_format((float)$row['total_produk_samping'], 0, ',', '.') ?> pcs
        </strong>
    </td>

    <td>
        <div class="actions">
            <a
                class="btn edit"
                href="pengiriman.php?edit=<?= urlencode($row['id_pengiriman']) ?>"
            >Edit</a>

            <form
                method="POST"
                onsubmit="return confirm('Yakin ingin menghapus pengiriman ini?')"
            >
                <input
                    type="hidden"
                    name="id_pengiriman"
                    value="<?= e($row['id_pengiriman']) ?>"
                >
                <button class="delete" name="hapus" type="submit">Hapus</button>
            </form>
        </div>
    </td>
</tr>
<?php endforeach; ?>

<?php if (!$data): ?>
<tr>
    <td colspan="8" style="text-align:center">Belum ada data pengiriman.</td>
</tr>
<?php endif; ?>

</tbody>
</table>
</div>
</div>

<a href="index.php">Kembali ke Dashboard</a>

</div>

<script>
const katalogPO = <?= json_encode(
    $katalogPO,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
) ?>;

const pilihanPanen = <?= json_encode(
    array_map(
        fn($p) => [
            'id' => $p['id_hasil_panen'],
            'kolam' => $p['id_kolam'],
            'tanggal' => $p['tgl_panen'],
            'sisa' => (float)$p['sisa_kg']
        ],
        $panen
    ),
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
) ?>;

const pilihanBatch = <?= json_encode(
    array_map(
        fn($b) => [
            'id' => $b['id_produksi_samping'],
            'produk' => $b['id_produk_samping'],
            'nama' => $b['nama_produk'],
            'tanggal' => $b['tgl_produksi'],
            'sisa' => (float)$b['sisa_pcs'],
            'harga' => (float)$b['harga_jual']
        ],
        $batchProduksi
    ),
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
) ?>;

const detailEdit = <?= json_encode(
    $detailEditJS,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
) ?>;

const selectPO = document.getElementById('id_po');
const container = document.getElementById('detail-container');
const isEdit = <?= $edit ? 'true' : 'false' ?>;

function escapeHtml(value) {
    return String(value).replace(/[&<>"']/g, ch => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    }[ch]));
}

/* BARIS LELE */
function buatBarisLele(item, existing = null) {
    const row = document.createElement('div');
    row.className = 'detail-row';

    const info = document.createElement('div');

    info.innerHTML = `
        <div class="item-label">Lele Segar</div>
        <div class="item-sub">
            Dipesan: ${Number(item.ordered).toLocaleString('id-ID')} kg ·
            Sudah dikirim: ${Number(item.shipped).toLocaleString('id-ID')} kg ·
            Sisa pesanan: ${Number(item.remaining).toLocaleString('id-ID')} kg
        </div>
    `;

    const panenWrap = document.createElement('div');

    const labelPanen = document.createElement('label');
    labelPanen.textContent = 'Ambil dari hasil panen / kolam';
    panenWrap.appendChild(labelPanen);

    const select = document.createElement('select');
    select.name = 'referensi[]';
    select.required = true;
    select.innerHTML = '<option value="">-- Pilih ID Panen --</option>';

    pilihanPanen
        .filter(p => Number(p.sisa) > 0 || (existing && existing.ref === p.id))
        .forEach(p => {
            const opt = document.createElement('option');
            opt.value = p.id;
            opt.textContent =
                `${p.id} - Kolam ${p.kolam} (sisa stok ${
                    Number(p.sisa).toLocaleString('id-ID', {
                        minimumFractionDigits: 2,
                        maximumFractionDigits: 2
                    })
                } kg)`;

            if (existing && existing.ref === p.id) {
                opt.selected = true;
            }

            select.appendChild(opt);
        });

    panenWrap.appendChild(select);

    const qtyWrap = document.createElement('div');

    const qtyLabel = document.createElement('label');
    qtyLabel.textContent = 'Jumlah dikirim (kg)';
    qtyWrap.appendChild(qtyLabel);

    const qty = document.createElement('input');
    qty.type = 'number';
    qty.name = 'jumlah[]';
    qty.min = '0.01';
    qty.step = '0.01';
    qty.required = true;
    qty.value = existing ? existing.qty : (isEdit ? '' : item.remaining);
    qty.placeholder = 'Jumlah kg';

    qtyWrap.appendChild(qty);

    const source = document.createElement('input');
    source.type = 'hidden';
    source.name = 'sumber[]';
    source.value = 'panen';

    const produkId = document.createElement('input');
    produkId.type = 'hidden';
    produkId.name = 'produk_id[]';
    produkId.value = '';

    row.append(info, panenWrap, qtyWrap, source, produkId);

    return row;
}

/* BARIS PRODUK SAMPING */
function buatBarisProduk(item, existing = null) {
    const row = document.createElement('div');
    row.className = 'detail-row';

    const info = document.createElement('div');

    info.innerHTML = `
        <div class="item-label">${escapeHtml(item.name)}</div>
        <div class="item-sub">
            Dipesan: ${Number(item.ordered).toLocaleString('id-ID')} pcs ·
            Sudah dikirim: ${Number(item.shipped).toLocaleString('id-ID')} pcs ·
            Sisa pesanan: ${Number(item.remaining).toLocaleString('id-ID')} pcs
        </div>
    `;

    const batchWrap = document.createElement('div');

    const batchLabel = document.createElement('label');
    batchLabel.textContent = 'Pilih batch produksi';
    batchWrap.appendChild(batchLabel);

    const selectBatch = document.createElement('select');
    selectBatch.name = 'referensi[]';
    selectBatch.required = true;
    selectBatch.innerHTML = '<option value="">-- Pilih ID Produksi --</option>';

    const batchTersedia = pilihanBatch.filter(b =>
        b.produk === item.id &&
        (Number(b.sisa) > 0 || (existing && existing.batch === b.id))
    );

    batchTersedia.forEach(b => {
        const opt = document.createElement('option');
        opt.value = b.id;
        opt.textContent =
            `${b.id} - Produksi ${b.tanggal} - Stok ${Number(b.sisa).toLocaleString('id-ID')} PCS`;

        if (existing && existing.batch === b.id) {
            opt.selected = true;
        }

        selectBatch.appendChild(opt);
    });

    if (batchTersedia.length === 0) {
        selectBatch.innerHTML =
            '<option value="">-- Stok produksi belum tersedia --</option>';
    }

    batchWrap.appendChild(selectBatch);

    const note = document.createElement('div');
    note.className = 'batch-note';
    note.textContent = batchTersedia.length
        ? 'Stok batch akan diperiksa kembali saat disimpan.'
        : 'Tambahkan produksi produk ini terlebih dahulu di menu Pemanenan.';

    batchWrap.appendChild(note);

    const qtyWrap = document.createElement('div');

    const qtyLabel = document.createElement('label');
    qtyLabel.textContent = 'Jumlah dikirim (PCS)';
    qtyWrap.appendChild(qtyLabel);

    const qty = document.createElement('input');
    qty.type = 'number';
    qty.name = 'jumlah[]';
    qty.min = '1';
    qty.step = '1';
    qty.required = true;
    qty.value = existing ? existing.qty : (isEdit ? '' : item.remaining);
    qty.placeholder = 'Jumlah PCS';

    qtyWrap.appendChild(qty);

    const productSource = document.createElement('input');
    productSource.type = 'hidden';
    productSource.name = 'sumber[]';
    productSource.value = 'produk';

    const productId = document.createElement('input');
    productId.type = 'hidden';
    productId.name = 'produk_id[]';
    productId.value = item.id;

    row.append(info, batchWrap, qtyWrap, productSource, productId);

    return row;
}

/* TAMPILKAN BARANG SESUAI PO */
function tampilkanBarang(idPO) {
    container.innerHTML = '';

    if (!idPO || !katalogPO[idPO]) {
        container.innerHTML =
            '<p class="item-sub">Pilih ID Pemesanan untuk menampilkan barang yang harus dikirim.</p>';
        return;
    }

    const items = katalogPO[idPO];

    if (!items.length) {
        container.innerHTML =
            '<div class="empty-note">Semua barang pada PO ini sudah selesai dikirim.</div>';
        return;
    }

    const lele = items.find(x => x.type === 'lele');
    const produk = items.filter(x => x.type === 'produk');

    if (isEdit) {
        const leleDetails = detailEdit.filter(x => x.type === 'lele');

        if (lele && leleDetails.length) {
            leleDetails.forEach(d => {
                container.appendChild(buatBarisLele(lele, d));
            });
        }

        produk.forEach(item => {
            const existing = detailEdit.filter(
                x => x.type === 'produk' && x.ref === item.id
            );

            existing.forEach(d => {
                container.appendChild(buatBarisProduk(item, d));
            });
        });

    } else {
        if (lele) {
            container.appendChild(buatBarisLele(lele));
        }

        produk.forEach(item => {
            container.appendChild(buatBarisProduk(item));
        });
    }

    if (!container.children.length) {
        container.innerHTML =
            '<div class="empty-note">Tidak ada detail pengiriman yang dapat ditampilkan.</div>';
    }
}

if (selectPO) {
    selectPO.addEventListener('change', () => {
        tampilkanBarang(selectPO.value);
    });
}

if (isEdit) {
    tampilkanBarang(selectPO.value);
}
</script>

</body>
</html>
