
<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/db.php';

$pesan = '';
$hargaPerKg = 25000;

// MENGAMBIL DATA PESANAN DAN MENGHITUNG TOTAL TAGIHAN
function ambilDataPesanan($conn, $id_po) {
    global $hargaPerKg;

    $stmt = $conn->prepare("
        SELECT
            p.ID_PO,
            p.Tgl_Pemesanan,

            COALESCE(SUM(
                CASE
                    WHEN d.ID_Produk_Samping IS NULL
                    THEN d.Jumlah_Kg
                    ELSE 0
                END
            ), 0) AS total_kg_lele,

            COALESCE(SUM(
                CASE
                    WHEN d.ID_Produk_Samping IS NOT NULL
                    THEN d.Jumlah_Kg
                    ELSE 0
                END
            ), 0) AS total_pcs_samping,

            COALESCE(SUM(
                CASE
                    WHEN d.ID_Produk_Samping IS NULL
                    THEN d.Jumlah_Kg * ?
                    ELSE d.Jumlah_Kg * COALESCE(ps.Harga_Jual, 0)
                END
            ), 0) AS total_tagihan

        FROM PEMESANAN p

        LEFT JOIN DETAIL_PEMESANAN d
            ON p.ID_PO = d.ID_PO

        LEFT JOIN PRODUK_SAMPING ps
            ON d.ID_Produk_Samping = ps.ID_Produk_Samping

        WHERE p.ID_PO = ?

        GROUP BY p.ID_PO, p.Tgl_Pemesanan
    ");

    $stmt->execute([$hargaPerKg, $id_po]);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}

// MENGHITUNG JATUH TEMPO
function hitungJatuhTempo($tanggal) {
    $date = new DateTime($tanggal);
    $hari = (int) $date->format('d');

    $date->modify('first day of next month');

    $hariTerakhir = (int) $date->format('t');

    $date->setDate(
        (int) $date->format('Y'),
        (int) $date->format('m'),
        min($hari, $hariTerakhir)
    );

    return $date->format('Y-m-d');
}

// MENENTUKAN STATUS PEMBAYARAN OTOMATIS
function tentukanStatus($total, $dibayar, $jatuhTempo) {
    $sisa = max($total - $dibayar, 0);

    if ($sisa <= 0) {
        return 'Lunas';
    }

    if (date('Y-m-d') > $jatuhTempo) {
        return 'Menunggak';
    }

    return 'Belum Lunas';
}

// VALIDASI TANGGAL PEMBAYARAN
function validasiTanggal($tanggal) {
    if (empty($tanggal)) {
        throw new Exception("Tanggal pembayaran wajib diisi.");
    }

    $date = DateTime::createFromFormat('Y-m-d', $tanggal);

    if (!$date || $date->format('Y-m-d') !== $tanggal) {
        throw new Exception("Tanggal pembayaran tidak valid.");
    }

    if ($tanggal > date('Y-m-d')) {
        throw new Exception("Tanggal pembayaran tidak boleh melebihi hari ini.");
    }
}

// SIMPAN PEMBAYARAN BARU ATAU CICILAN BERIKUTNYA
if (isset($_POST['simpan'])) {
    try {
        $idPO = $_POST['id_po'] ?? '';

        if (empty($idPO)) {
            throw new Exception("Silakan pilih ID Pemesanan.");
        }

        $conn->beginTransaction();

        $pesanan = ambilDataPesanan($conn, $idPO);

        if (!$pesanan || $pesanan['total_tagihan'] <= 0) {
            throw new Exception("Pesanan tidak ditemukan atau belum memiliki detail.");
        }

        $totalTagihan = (float) $pesanan['total_tagihan'];

        $pembayaranBaru = $_POST['pembayaran_baru'] ?? 0;

        if (!is_numeric($pembayaranBaru) || $pembayaranBaru < 0) {
            throw new Exception("Jumlah pembayaran tidak valid.");
        }

        $pembayaranBaru = (float) $pembayaranBaru;

        // CEK TAGIHAN YANG SUDAH ADA
        $cek = $conn->prepare("
            SELECT *
            FROM TAGIHAN_PEMBAYARAN
            WHERE ID_PO = ?
            FOR UPDATE
        ");

        $cek->execute([$idPO]);
        $tagihanLama = $cek->fetch(PDO::FETCH_ASSOC);

        $jatuhTempo = hitungJatuhTempo($pesanan['tgl_pemesanan']);

        if ($tagihanLama) {

            // UPDATE TAGIHAN LAMA
            $totalDibayarLama = (float) $tagihanLama['jumlah_dibayar'];

            $sisaLama = max(
                (float) $tagihanLama['jumlah_tagihan'] - $totalDibayarLama,
                0
            );

            if ($pembayaranBaru > $sisaLama) {
                throw new Exception(
                    "Pembayaran melebihi sisa tagihan Rp " .
                    number_format($sisaLama, 0, ',', '.')
                );
            }

            if ($pembayaranBaru > 0) {
                validasiTanggal($_POST['tgl_pembayaran'] ?? '');
            }

            $totalDibayarBaru = $totalDibayarLama + $pembayaranBaru;

            $tanggalPembayaran = $pembayaranBaru > 0
                ? $_POST['tgl_pembayaran']
                : $tagihanLama['tgl_pembayaran'];

            $status = tentukanStatus(
                $totalTagihan,
                $totalDibayarBaru,
                $jatuhTempo
            );

            $stmt = $conn->prepare("
                UPDATE TAGIHAN_PEMBAYARAN
                SET
                    Jumlah_Tagihan = ?,
                    Jumlah_Dibayar = ?,
                    Tgl_Pembayaran = ?,
                    Tgl_Jatuh_Tempo = ?,
                    Status_Pembayaran = ?
                WHERE ID_PO = ?
            ");

            $stmt->execute([
                $totalTagihan,
                $totalDibayarBaru,
                $tanggalPembayaran,
                $jatuhTempo,
                $status,
                $idPO
            ]);

            $pesan = "Pembayaran berhasil ditambahkan ke tagihan " .
                $tagihanLama['id_tagihan'] . "!";

        } else {

            // MEMBUAT TAGIHAN BARU
            $idTagihan = trim($_POST['id_tagihan'] ?? '');

            if (empty($idTagihan)) {
                throw new Exception("ID Tagihan wajib diisi.");
            }

            if ($pembayaranBaru > $totalTagihan) {
                throw new Exception("Pembayaran tidak boleh melebihi total tagihan.");
            }

            $tanggalPembayaran = null;

            if ($pembayaranBaru > 0) {
                validasiTanggal($_POST['tgl_pembayaran'] ?? '');
                $tanggalPembayaran = $_POST['tgl_pembayaran'];
            }

            $status = tentukanStatus(
                $totalTagihan,
                $pembayaranBaru,
                $jatuhTempo
            );

            $stmt = $conn->prepare("
                INSERT INTO TAGIHAN_PEMBAYARAN
                (
                    ID_Tagihan,
                    ID_PO,
                    Jumlah_Tagihan,
                    Jumlah_Dibayar,
                    Tgl_Pembayaran,
                    Tgl_Jatuh_Tempo,
                    Status_Pembayaran
                )
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $idTagihan,
                $idPO,
                $totalTagihan,
                $pembayaranBaru,
                $tanggalPembayaran,
                $jatuhTempo,
                $status
            ]);

            $pesan = "Tagihan baru berhasil ditambahkan!";
        }

        $conn->commit();

    } catch (PDOException $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }

        $pesan = "Gagal menyimpan pembayaran: " . $e->getMessage();

    } catch (Exception $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }

        $pesan = $e->getMessage();
    }
}

// HAPUS TAGIHAN
if (isset($_POST['hapus'])) {
    try {
        $stmt = $conn->prepare("
            DELETE FROM TAGIHAN_PEMBAYARAN
            WHERE ID_Tagihan = ?
        ");

        $stmt->execute([$_POST['id_tagihan']]);

        $pesan = "Tagihan berhasil dihapus!";

    } catch (PDOException $e) {
        $pesan = "Tagihan tidak dapat dihapus karena terkait data lain.";
    }
}

// SEMUA PO DAN DATA TAGIHANNYA
$pemesanan = $conn->query("
    SELECT
        p.ID_PO,
        p.Tgl_Pemesanan,

        COALESCE(SUM(
            CASE
                WHEN d.ID_Produk_Samping IS NULL
                THEN d.Jumlah_Kg
                ELSE 0
            END
        ), 0) AS total_kg_lele,

        COALESCE(SUM(
            CASE
                WHEN d.ID_Produk_Samping IS NOT NULL
                THEN d.Jumlah_Kg
                ELSE 0
            END
        ), 0) AS total_pcs_samping,

        COALESCE(SUM(
            CASE
                WHEN d.ID_Produk_Samping IS NULL
                THEN d.Jumlah_Kg * 25000
                ELSE d.Jumlah_Kg * COALESCE(ps.Harga_Jual, 0)
            END
        ), 0) AS total_tagihan,

        t.ID_Tagihan,
        t.Jumlah_Dibayar,
        t.Tgl_Pembayaran

    FROM PEMESANAN p

    LEFT JOIN DETAIL_PEMESANAN d
        ON p.ID_PO = d.ID_PO

    LEFT JOIN PRODUK_SAMPING ps
        ON d.ID_Produk_Samping = ps.ID_Produk_Samping

    LEFT JOIN TAGIHAN_PEMBAYARAN t
        ON p.ID_PO = t.ID_PO

    GROUP BY
        p.ID_PO,
        p.Tgl_Pemesanan,
        t.ID_Tagihan,
        t.Jumlah_Dibayar,
        t.Tgl_Pembayaran

    ORDER BY p.ID_PO
")->fetchAll(PDO::FETCH_ASSOC);

// DAFTAR TAGIHAN
$data = $conn->query("
    SELECT
        t.*,
        p.Tgl_Pemesanan,
        (t.Jumlah_Tagihan - t.Jumlah_Dibayar) AS sisa_tagihan

    FROM TAGIHAN_PEMBAYARAN t

    JOIN PEMESANAN p
        ON t.ID_PO = p.ID_PO

    ORDER BY t.Tgl_Jatuh_Tempo DESC
")->fetchAll(PDO::FETCH_ASSOC);

// FUNGSI KEAMANAN OUTPUT
function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Tagihan Pembayaran</title>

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
    max-width: 1150px;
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

.delete {
    background: #d9534f;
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

.info {
    background: #e9f2ec;
    color: #205640;
    padding: 16px;
    border-radius: 7px;
    margin-bottom: 15px;
    font-size: 14px;
    line-height: 1.8;
}

.ringkasan {
    background: #f7faf8;
    border: 1px solid #e1e9e3;
    padding: 18px;
    border-radius: 8px;
    margin-bottom: 18px;
    line-height: 1.9;
    color: #34483c;
}

.ringkasan strong {
    color: #205640;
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
    white-space: nowrap;
}

th {
    background: #e9f2ec;
    color: #205640;
    font-weight: 700;
}

tr:hover td {
    background: #f8faf8;
}

.status {
    font-weight: 600;
    color: #205640;
}

@media (max-width: 768px) {
    body {
        padding: 15px;
    }

    .card {
        padding: 16px;
    }

    table {
        min-width: 950px;
    }
}
</style>
</head>

<body>

<?php include 'menu.php'; ?>

<div class="container">

<h1>Tagihan Pembayaran</h1>
<p>Sistem Informasi Budidaya Lele Bayu</p>

<?php if ($pesan): ?>
<p class="alert"><?= e($pesan) ?></p>
<?php endif; ?>

<div class="card">

<h2>Tambah Tagihan / Pembayaran</h2>

<div class="info">
    <strong>Ketentuan Perhitungan Tagihan</strong><br><br>

    <strong>1. Lele Segar</strong><br>
    • Rp25.000/kg<br><br>

    <strong>2. Produk Samping</strong><br>
    • Lele Bumbu Kuning Vacuum: Rp22.000/pcs<br>
    • Abon Lele Pedas Manis (250g): Rp35.000/pcs<br>
    • Kerupuk Kulit Lele (200g): Rp18.000/pcs<br>
    • Lele Asap Fillet (500g): Rp28.000/pcs<br>
    • Pupuk Organik Cair Air Kolam: Rp10.000/pcs<br><br>

    Pembayaran berikutnya otomatis ditambahkan ke tagihan yang sudah ada.
    Tidak perlu membuat tagihan baru untuk cicilan.
</div>

<form method="POST" id="formTagihan">

<label>ID Pemesanan</label>

<select name="id_po" id="id_po" required>
    <option value="">-- Pilih ID Pemesanan --</option>

    <?php foreach ($pemesanan as $p): ?>
    <option
        value="<?= e($p['id_po']) ?>"
        data-tanggal="<?= e($p['tgl_pemesanan']) ?>"
        data-total="<?= e($p['total_tagihan']) ?>"
        data-lele="<?= e($p['total_kg_lele']) ?>"
        data-samping="<?= e($p['total_pcs_samping']) ?>"
        data-invoice="<?= e($p['id_tagihan'] ?? '') ?>"
        data-dibayar="<?= e($p['jumlah_dibayar'] ?? 0) ?>"
    >
        <?= e($p['id_po']) ?>
        (Lele: <?= number_format($p['total_kg_lele'], 2, ',', '.') ?> kg,
        Produk samping: <?= number_format($p['total_pcs_samping'], 0, ',', '.') ?> PCS)
        <?= $p['id_tagihan']
            ? '- Sudah Ada Tagihan ' . e($p['id_tagihan'])
            : '- Belum Ada Tagihan' ?>
    </option>
    <?php endforeach; ?>

</select>

<label>ID Tagihan</label>
<input
    type="text"
    name="id_tagihan"
    id="id_tagihan"
    placeholder="Contoh: INV2026007"
>

<div class="ringkasan" id="ringkasan">
    Pilih ID Pemesanan untuk melihat ringkasan tagihan.
</div>

<label>Jumlah Pembayaran Baru (Rp)</label>
<input
    type="number"
    name="pembayaran_baru"
    id="pembayaran_baru"
    min="0"
    step="0.01"
    value="0"
    placeholder="Masukkan nominal pembayaran baru"
    required
>

<label>Tanggal Pembayaran</label>
<input
    type="date"
    name="tgl_pembayaran"
    id="tgl_pembayaran"
>

<label>Tanggal Jatuh Tempo</label>
<input
    type="date"
    id="jatuh_tempo"
    readonly
>

<button class="primary" name="simpan">
    Simpan Pembayaran
</button>

</form>
</div>

<div class="card">

<h2>Daftar Tagihan</h2>

<div class="table-wrapper">
<table>
<thead>
<tr>
    <th>ID Tagihan</th>
    <th>ID PO</th>
    <th>Total Tagihan</th>
    <th>Total Dibayar</th>
    <th>Sisa Tagihan</th>
    <th>Tanggal Pembayaran</th>
    <th>Jatuh Tempo</th>
    <th>Status</th>
    <th>Aksi</th>
</tr>
</thead>

<tbody>

<?php foreach ($data as $row): ?>

<tr>
    <td><?= e($row['id_tagihan']) ?></td>
    <td><?= e($row['id_po']) ?></td>

    <td>
        Rp <?= number_format($row['jumlah_tagihan'], 0, ',', '.') ?>
    </td>

    <td>
        Rp <?= number_format($row['jumlah_dibayar'], 0, ',', '.') ?>
    </td>

    <td>
        <strong>
            Rp <?= number_format($row['sisa_tagihan'], 0, ',', '.') ?>
        </strong>
    </td>

    <td>
        <?= $row['tgl_pembayaran']
            ? e(date('d-m-Y', strtotime($row['tgl_pembayaran'])))
            : '-' ?>
    </td>

    <td>
        <?= e(date('d-m-Y', strtotime($row['tgl_jatuh_tempo']))) ?>
    </td>

    <td class="status"><?= e($row['status_pembayaran']) ?></td>

    <td>
        <form method="POST"
            onsubmit="return confirm('Yakin ingin menghapus tagihan?')">

            <input
                type="hidden"
                name="id_tagihan"
                value="<?= e($row['id_tagihan']) ?>"
            >

            <button class="delete" name="hapus">
                Hapus
            </button>
        </form>
    </td>
</tr>

<?php endforeach; ?>

<?php if (count($data) === 0): ?>
<tr>
    <td colspan="9" style="text-align:center;">
        Belum ada data tagihan.
    </td>
</tr>
<?php endif; ?>

</tbody>
</table>
</div>
</div>

<a href="index.php">Kembali ke Dashboard</a>

</div>

<script>
const pilihanPO = document.getElementById('id_po');
const inputInvoice = document.getElementById('id_tagihan');
const inputPembayaran = document.getElementById('pembayaran_baru');
const inputTanggal = document.getElementById('tgl_pembayaran');
const inputJatuhTempo = document.getElementById('jatuh_tempo');
const ringkasan = document.getElementById('ringkasan');

let sisaMaksimal = 0;

function formatRupiah(angka) {
    return new Intl.NumberFormat('id-ID', {
        maximumFractionDigits: 0
    }).format(angka);
}

function hitungJatuhTempo(tanggalPesanan) {
    const tanggal = new Date(tanggalPesanan + 'T00:00:00');
    const hari = tanggal.getDate();

    tanggal.setDate(1);
    tanggal.setMonth(tanggal.getMonth() + 1);

    const hariTerakhir = new Date(
        tanggal.getFullYear(),
        tanggal.getMonth() + 1,
        0
    ).getDate();

    tanggal.setDate(Math.min(hari, hariTerakhir));

    const tahun = tanggal.getFullYear();
    const bulan = String(tanggal.getMonth() + 1).padStart(2, '0');
    const hariAkhir = String(tanggal.getDate()).padStart(2, '0');

    return `${tahun}-${bulan}-${hariAkhir}`;
}

function pilihPO() {
    if (!pilihanPO.value) {
        inputInvoice.value = '';
        inputInvoice.readOnly = false;
        inputPembayaran.value = 0;
        inputTanggal.value = '';
        inputJatuhTempo.value = '';

        ringkasan.innerHTML =
            'Pilih ID Pemesanan untuk melihat ringkasan tagihan.';

        sisaMaksimal = 0;
        return;
    }

    const pilihan = pilihanPO.options[pilihanPO.selectedIndex];

    const total = parseFloat(pilihan.dataset.total) || 0;
    const dibayar = parseFloat(pilihan.dataset.dibayar) || 0;

    const lele = parseFloat(pilihan.dataset.lele) || 0;
    const samping = parseFloat(pilihan.dataset.samping) || 0;

    const invoice = pilihan.dataset.invoice || '';
    const tanggalPesanan = pilihan.dataset.tanggal;

    const sisa = Math.max(total - dibayar, 0);

    sisaMaksimal = sisa;

    inputPembayaran.value = 0;

    if (invoice !== '') {
        inputInvoice.value = invoice;
        inputInvoice.readOnly = true;

        ringkasan.innerHTML = `
            <strong>Tagihan sudah tersedia: ${invoice}</strong><br>
            Total Lele: ${lele.toLocaleString('id-ID')} kg<br>
            Total Produk Samping: ${samping.toLocaleString('id-ID')} PCS<br>
            Total Tagihan: Rp ${formatRupiah(total)}<br>
            Sudah Dibayar: Rp ${formatRupiah(dibayar)}<br>
            <strong>Sisa Tagihan: Rp ${formatRupiah(sisa)}</strong><br><br>
            Masukkan pembayaran baru untuk memperbarui tagihan ini.
        `;

    } else {
        inputInvoice.value = '';
        inputInvoice.readOnly = false;

        ringkasan.innerHTML = `
            <strong>PO belum memiliki tagihan</strong><br>
            Total Lele: ${lele.toLocaleString('id-ID')} kg<br>
            Total Produk Samping: ${samping.toLocaleString('id-ID')} PCS<br>
            Total Tagihan: Rp ${formatRupiah(total)}<br>
            Sudah Dibayar: Rp 0<br>
            <strong>Sisa Tagihan: Rp ${formatRupiah(sisa)}</strong><br><br>
            Masukkan ID Tagihan untuk membuat tagihan baru.
        `;
    }

    inputJatuhTempo.value = hitungJatuhTempo(tanggalPesanan);
}

pilihanPO.addEventListener('change', pilihPO);

document.getElementById('formTagihan').addEventListener('submit', function(event) {
    const pembayaran = parseFloat(inputPembayaran.value) || 0;

    if (pembayaran > sisaMaksimal) {
        event.preventDefault();
        alert('Pembayaran melebihi sisa tagihan!');
        return;
    }

    if (pembayaran > 0 && !inputTanggal.value) {
        event.preventDefault();
        alert('Silakan isi tanggal pembayaran!');
        return;
    }

    if (pembayaran === 0 && !inputInvoice.value) {
        event.preventDefault();
        alert('ID Tagihan wajib diisi untuk membuat tagihan baru.');
    }
});
</script>

</body>
</html>
