<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/auth.php';

$conn = $GLOBALS['conn'];
wajibRole('admin');

$keyword        = trim($_GET['keyword'] ?? '');
$tanggalMulai   = trim($_GET['tanggal_mulai'] ?? '');
$tanggalSelesai = trim($_GET['tanggal_selesai'] ?? '');
$statusFilter   = trim($_GET['status'] ?? '');

$hasDateFilter = ($tanggalMulai !== '' && $tanggalSelesai !== '');
$allowedStatus = ['menunggu', 'dikonfirmasi', 'selesai', 'batal', 'ditolak'];

function rupiah($angka)
{
    return 'Rp ' . number_format((float) $angka, 0, ',', '.');
}

function ambilJumlahPrepared(mysqli $conn, string $sql, string $types = '', array $params = []): int
{
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        return 0;
    }
    if ($types !== '' && !empty($params)) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $row = $res ? mysqli_fetch_assoc($res) : null;
    mysqli_stmt_close($stmt);

    return (int) ($row['total'] ?? 0);
}

// RINGKASAN DATA MASTER
$totalPasien = ambilJumlahPrepared($conn, "SELECT COUNT(*) AS total FROM pasien");
$totalDokter = ambilJumlahPrepared($conn, "SELECT COUNT(*) AS total FROM dokter");
$totalObat   = ambilJumlahPrepared($conn, "SELECT COUNT(*) AS total FROM obat");
$totalResep  = ambilJumlahPrepared($conn, "SELECT COUNT(*) AS total FROM resep_obat");

if ($hasDateFilter) {
    $totalPemeriksaan = ambilJumlahPrepared(
        $conn,
        "SELECT COUNT(*) AS total
         FROM pemeriksaan_awal pa
         INNER JOIN janji_temu j ON pa.janji_temu_id = j.id
         WHERE DATE(j.tanggal_kunjungan) BETWEEN ? AND ?",
        "ss",
        [$tanggalMulai, $tanggalSelesai]
    );
} else {
    $totalPemeriksaan = ambilJumlahPrepared($conn, "SELECT COUNT(*) AS total FROM pemeriksaan_awal");
}

// KEUANGAN (biaya_pemeriksaan & biaya_obat dari pembayaran)
$sqlKeuangan = "
    SELECT
        COALESCE(SUM(pb.biaya_pemeriksaan), 0) AS pemeriksaan,
        COALESCE(SUM(pb.biaya_obat), 0) AS obat
    FROM pembayaran pb
";
$paramsKeuangan = [];
$typesKeuangan  = '';

if ($hasDateFilter) {
    $sqlKeuangan .= "
        INNER JOIN janji_temu j ON pb.janji_temu_id = j.id
        WHERE DATE(j.tanggal_kunjungan) BETWEEN ? AND ?
    ";
    $paramsKeuangan = [$tanggalMulai, $tanggalSelesai];
    $typesKeuangan  = 'ss';
}

$stmtKeuangan = mysqli_prepare($conn, $sqlKeuangan);
$totalBiayaPemeriksaan = 0.0;
$totalBiayaObat        = 0.0;
if ($stmtKeuangan) {
    if ($typesKeuangan !== '') {
        mysqli_stmt_bind_param($stmtKeuangan, $typesKeuangan, ...$paramsKeuangan);
    }
    mysqli_stmt_execute($stmtKeuangan);
    $resKeuangan = mysqli_stmt_get_result($stmtKeuangan);
    if ($resKeuangan && ($dk = mysqli_fetch_assoc($resKeuangan))) {
        $totalBiayaPemeriksaan = (float) ($dk['pemeriksaan'] ?? 0);
        $totalBiayaObat        = (float) ($dk['obat'] ?? 0);
    }
    mysqli_stmt_close($stmtKeuangan);
}
$totalPendapatan = $totalBiayaPemeriksaan + $totalBiayaObat;

// DATA REKAP AKTIVITAS KUNJUNGAN
$queryRekap = "
    SELECT
        j.id,
        j.tanggal_kunjungan,
        j.jam_kunjungan,
        j.status,
        u.nama AS nama_pasien,
        d.nama_dokter,
        pb.biaya_pemeriksaan,
        pb.biaya_obat,
        (COALESCE(pb.biaya_pemeriksaan, 0) + COALESCE(pb.biaya_obat, 0)) AS total_biaya
    FROM janji_temu j
    INNER JOIN pasien ps ON j.pasien_id = ps.id
    INNER JOIN users u ON ps.user_id = u.id
    INNER JOIN dokter d ON j.dokter_id = d.id
    LEFT JOIN pembayaran pb ON pb.janji_temu_id = j.id
    WHERE 1=1
";

$paramsRekap = [];
$typesRekap  = '';

if ($keyword !== '') {
    $queryRekap .= " AND (u.nama LIKE ? OR d.nama_dokter LIKE ?)";
    $cari = '%' . $keyword . '%';
    $paramsRekap[] = $cari;
    $paramsRekap[] = $cari;
    $typesRekap .= 'ss';
}

if ($hasDateFilter) {
    $queryRekap .= " AND DATE(j.tanggal_kunjungan) BETWEEN ? AND ?";
    $paramsRekap[] = $tanggalMulai;
    $paramsRekap[] = $tanggalSelesai;
    $typesRekap .= 'ss';
} elseif ($tanggalMulai !== '') {
    $queryRekap .= " AND DATE(j.tanggal_kunjungan) >= ?";
    $paramsRekap[] = $tanggalMulai;
    $typesRekap .= 's';
} elseif ($tanggalSelesai !== '') {
    $queryRekap .= " AND DATE(j.tanggal_kunjungan) <= ?";
    $paramsRekap[] = $tanggalSelesai;
    $typesRekap .= 's';
}

if ($statusFilter !== '' && in_array($statusFilter, $allowedStatus, true)) {
    $queryRekap .= " AND j.status = ?";
    $paramsRekap[] = $statusFilter;
    $typesRekap .= 's';
}

$queryRekap .= " ORDER BY j.tanggal_kunjungan DESC, j.jam_kunjungan DESC, j.id DESC";

$stmtRekap = mysqli_prepare($conn, $queryRekap);
$rekapRows = [];
if ($stmtRekap) {
    if ($typesRekap !== '') {
        mysqli_stmt_bind_param($stmtRekap, $typesRekap, ...$paramsRekap);
    }
    mysqli_stmt_execute($stmtRekap);
    $resRekap = mysqli_stmt_get_result($stmtRekap);
    while ($resRekap && ($r = mysqli_fetch_assoc($resRekap))) {
        $rekapRows[] = $r;
    }
    mysqli_stmt_close($stmtRekap);
}

$totalBarisPeriksa = 0.0;
$totalBarisObat    = 0.0;
$totalBarisSemua   = 0.0;
foreach ($rekapRows as $item) {
    $totalBarisPeriksa += (float) ($item['biaya_pemeriksaan'] ?? 0);
    $totalBarisObat    += (float) ($item['biaya_obat'] ?? 0);
    $totalBarisSemua   += (float) ($item['total_biaya'] ?? 0);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <style>
        body {
            font-family: Arial, sans-serif;
            font-size: 12px;
            color: #111;
            margin: 24px;
        }
        .kop {
            text-align: center;
            border-bottom: 2px solid #111;
            padding-bottom: 10px;
            margin-bottom: 14px;
        }
        .kop h2 {
            margin: 0 0 4px;
            font-size: 18px;
        }
        .kop p {
            margin: 0;
            font-size: 12px;
        }
        .info-filter,
        .ringkasan-box {
            margin-bottom: 12px;
            font-size: 11.5px;
        }
        .ringkasan-box {
            border: 1px solid #333;
            padding: 8px 10px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        th, td {
            border: 1px solid #333;
            padding: 6px 8px;
        }
        th {
            background: #f2f2f2;
            text-align: left;
        }
        tr {
            break-inside: avoid;
        }
        .text-right {
            text-align: right;
        }
        .text-center {
            text-align: center;
        }
        .ttd {
            margin-top: 28px;
            display: flex;
            justify-content: flex-end;
            break-inside: avoid;
        }
        .ttd-box {
            width: 220px;
            text-align: center;
        }
        .aksi-cetak {
            margin-bottom: 16px;
        }
        .aksi-cetak button,
        .aksi-cetak a {
            display: inline-block;
            padding: 6px 12px;
            font-size: 12px;
            text-decoration: none;
            border: 1px solid #333;
            background: #f8f9fa;
            color: #111;
            cursor: pointer;
            margin-right: 6px;
        }
        @media print {
            .aksi-cetak {
                display: none !important;
            }
            body {
                margin: 0;
            }
        }
    </style>
</head>
<body onload="window.print()">

    <div class="aksi-cetak">
        <button type="button" onclick="window.print()">Cetak Ulang</button>
        <a href="index.php">Kembali</a>
    </div>

    <div class="kop">
        <h2>SEHAT MEDIKA</h2>
        <p>Laporan Keseluruhan Aktivitas &amp; Keuangan Klinik</p>
    </div>

    <div class="info-filter">
        <strong>Periode:</strong>
        <?= $tanggalMulai !== '' ? htmlspecialchars(date('d-m-Y', strtotime($tanggalMulai))) : 'Semua'; ?>
        s/d
        <?= $tanggalSelesai !== '' ? htmlspecialchars(date('d-m-Y', strtotime($tanggalSelesai))) : 'Semua'; ?>
        |
        <strong>Status:</strong>
        <?= $statusFilter !== '' ? htmlspecialchars(ucwords(str_replace('_', ' ', $statusFilter))) : 'Semua Status'; ?>
        <?php if ($keyword !== ''): ?>
            | <strong>Kata Kunci:</strong> <?= htmlspecialchars($keyword); ?>
        <?php endif; ?>
    </div>

    <div class="ringkasan-box">
        <strong>Ringkasan Klinik:</strong>
        Pasien: <?= number_format($totalPasien, 0, ',', '.'); ?> |
        Dokter: <?= number_format($totalDokter, 0, ',', '.'); ?> |
        Obat: <?= number_format($totalObat, 0, ',', '.'); ?> |
        Resep: <?= number_format($totalResep, 0, ',', '.'); ?> |
        Pemeriksaan Awal: <?= number_format($totalPemeriksaan, 0, ',', '.'); ?> |
        Total Pendapatan: <?= htmlspecialchars(rupiah($totalPendapatan)); ?>
    </div>

    <table>
        <thead>
            <tr>
                <th class="text-center" width="5%">No</th>
                <th>Pasien</th>
                <th>Dokter</th>
                <th>Tanggal</th>
                <th>Jam</th>
                <th class="text-right">Biaya Periksa</th>
                <th class="text-right">Biaya Obat</th>
                <th class="text-right">Total</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($rekapRows)): ?>
                <?php $no = 1; ?>
                <?php foreach ($rekapRows as $row): ?>
                    <tr>
                        <td class="text-center"><?= $no++; ?></td>
                        <td><?= htmlspecialchars($row['nama_pasien'] ?? '-'); ?></td>
                        <td><?= htmlspecialchars($row['nama_dokter'] ?? '-'); ?></td>
                        <td><?= !empty($row['tanggal_kunjungan']) ? htmlspecialchars(date('d-m-Y', strtotime($row['tanggal_kunjungan']))) : '-'; ?></td>
                        <td><?= !empty($row['jam_kunjungan']) ? htmlspecialchars(substr((string) $row['jam_kunjungan'], 0, 5)) . ' WIB' : '-'; ?></td>
                        <td class="text-right"><?= htmlspecialchars(rupiah($row['biaya_pemeriksaan'] ?? 0)); ?></td>
                        <td class="text-right"><?= htmlspecialchars(rupiah($row['biaya_obat'] ?? 0)); ?></td>
                        <td class="text-right"><?= htmlspecialchars(rupiah($row['total_biaya'] ?? 0)); ?></td>
                        <td><?= htmlspecialchars(ucwords(str_replace('_', ' ', $row['status'] ?? 'menunggu'))); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="9" class="text-center">Tidak ada data kunjungan untuk filter yang dipilih.</td>
                </tr>
            <?php endif; ?>
        </tbody>
        <?php if (!empty($rekapRows)): ?>
            <tfoot>
                <tr>
                    <th colspan="5" class="text-right">Total Keseluruhan</th>
                    <th class="text-right"><?= htmlspecialchars(rupiah($totalBarisPeriksa)); ?></th>
                    <th class="text-right"><?= htmlspecialchars(rupiah($totalBarisObat)); ?></th>
                    <th class="text-right"><?= htmlspecialchars(rupiah($totalBarisSemua)); ?></th>
                    <th></th>
                </tr>
            </tfoot>
        <?php endif; ?>
    </table>

    <div class="ttd">
        <div class="ttd-box">
            <p>Tanggal Cetak: <?= date('d-m-Y'); ?></p>
            <p>Admin Klinik,</p>
            <br><br><br>
            <p><strong>( ______________________ )</strong></p>
        </div>
    </div>

</body>
</html>