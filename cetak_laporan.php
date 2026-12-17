<?php
require_once __DIR__ . '/functions.php';

require_login();

$role = current_role();
$userId = current_user_id();

$jenis = $_GET['jenis'] ?? 'pengajuan';
$allowedJenis = ['pengajuan', 'opd', 'verifikasi', 'riwayat', 'pengguna', 'detail'];
if (!in_array($jenis, $allowedJenis, true)) {
    $jenis = 'pengajuan';
}

if ($jenis === 'pengguna' && !in_array($role, ['admin', 'pimpinan'], true)) {
    flash('error', 'Anda tidak memiliki izin mengakses Laporan Data Pengguna.');
    redirect('dashboard.php');
}

$from = $_GET['from'] ?? '';
$to = $_GET['to'] ?? '';
$statusFilter = $_GET['status'] ?? '';
$opdFilter = trim($_GET['opd'] ?? '');

$validFrom = ($from !== '' && valid_date($from)) ? $from : '';
$validTo = ($to !== '' && valid_date($to)) ? $to : '';

$periodeLabel = 'Semua Periode';
if ($validFrom !== '' && $validTo !== '') {
    $periodeLabel = tanggal_surat_id($validFrom) . ' s.d. ' . tanggal_surat_id($validTo);
} elseif ($validFrom !== '') {
    $periodeLabel = 'Mulai ' . tanggal_surat_id($validFrom);
} elseif ($validTo !== '') {
    $periodeLabel = 'Sampai ' . tanggal_surat_id($validTo);
}

$judulLaporan = '';
$subJudul = [];
$orientation = 'landscape';
$rows = [];
$detailData = null;
$detailRiwayat = [];

// ======================================================
// REPORT 1: LAPORAN DAFTAR PENGAJUAN ANGGARAN
// ======================================================
if ($jenis === 'pengajuan') {
    $judulLaporan = 'LAPORAN DAFTAR PENGAJUAN ANGGARAN';
    $subJudul[] = 'Periode: ' . $periodeLabel;

    $where = [];
    $params = [];
    if ($role === 'pegawai') {
        $where[] = 'p.dibuat_oleh = ?';
        $params[] = $userId;
    }
    if ($validFrom !== '') {
        $where[] = 'p.tanggal >= ?';
        $params[] = $validFrom;
    }
    if ($validTo !== '') {
        $where[] = 'p.tanggal <= ?';
        $params[] = $validTo;
    }
    if (in_array($statusFilter, daftar_status(), true)) {
        $where[] = 'p.status = ?';
        $params[] = $statusFilter;
        $subJudul[] = 'Status: ' . $statusFilter;
    }
    if ($opdFilter !== '') {
        $where[] = 'p.perangkat_daerah = ?';
        $params[] = $opdFilter;
        $subJudul[] = 'OPD: ' . $opdFilter;
    }

    $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
    $stmt = $pdo->prepare(
        "SELECT p.kode, p.tanggal, p.perangkat_daerah, p.nama_pengajuan, p.jumlah, p.status, u.nama AS nama_pembuat
         FROM pengajuan p
         LEFT JOIN users u ON p.dibuat_oleh = u.id
         {$whereSql}
         ORDER BY p.tanggal DESC, p.id DESC"
    );
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

// ======================================================
// REPORT 2: LAPORAN REKAPITULASI PER PERANGKAT DAERAH
// ======================================================
} elseif ($jenis === 'opd') {
    $judulLaporan = 'LAPORAN REKAPITULASI ANGGARAN PER PERANGKAT DAERAH (OPD)';
    $subJudul[] = 'Periode: ' . $periodeLabel;

    $where = [];
    $params = [];
    if ($role === 'pegawai') {
        $where[] = 'p.dibuat_oleh = ?';
        $params[] = $userId;
    }
    if ($validFrom !== '') {
        $where[] = 'p.tanggal >= ?';
        $params[] = $validFrom;
    }
    if ($validTo !== '') {
        $where[] = 'p.tanggal <= ?';
        $params[] = $validTo;
    }

    $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
    $stmt = $pdo->prepare(
        "SELECT
            p.perangkat_daerah,
            COUNT(*) AS jml_total,
            COALESCE(SUM(p.jumlah), 0) AS nilai_total,
            SUM(CASE WHEN p.status = 'Disetujui' THEN 1 ELSE 0 END) AS jml_disetujui,
            COALESCE(SUM(CASE WHEN p.status = 'Disetujui' THEN p.jumlah ELSE 0 END), 0) AS nilai_disetujui,
            SUM(CASE WHEN p.status = 'Ditolak' THEN 1 ELSE 0 END) AS jml_ditolak,
            SUM(CASE WHEN p.status IN ('Menunggu','Diproses') THEN 1 ELSE 0 END) AS jml_proses
         FROM pengajuan p
         {$whereSql}
         GROUP BY p.perangkat_daerah
         ORDER BY nilai_total DESC"
    );
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

// ======================================================
// REPORT 3: LAPORAN HASIL VERIFIKASI (DISETUJUI / DITOLAK)
// ======================================================
} elseif ($jenis === 'verifikasi') {
    $judulLaporan = 'LAPORAN HASIL VERIFIKASI PENGAJUAN ANGGARAN';
    $subJudul[] = 'Periode: ' . $periodeLabel;

    $where = [];
    $params = [];
    if ($role === 'pegawai') {
        $where[] = 'p.dibuat_oleh = ?';
        $params[] = $userId;
    }
    if ($validFrom !== '') {
        $where[] = 'p.tanggal >= ?';
        $params[] = $validFrom;
    }
    if ($validTo !== '') {
        $where[] = 'p.tanggal <= ?';
        $params[] = $validTo;
    }
    if (in_array($statusFilter, daftar_status(), true)) {
        $where[] = 'p.status = ?';
        $params[] = $statusFilter;
        $subJudul[] = 'Status: ' . $statusFilter;
    } else {
        $where[] = "p.status IN ('Disetujui', 'Ditolak')";
        $subJudul[] = 'Keputusan: Disetujui & Ditolak';
    }
    if ($opdFilter !== '') {
        $where[] = 'p.perangkat_daerah = ?';
        $params[] = $opdFilter;
        $subJudul[] = 'OPD: ' . $opdFilter;
    }

    $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
    $stmt = $pdo->prepare(
        "SELECT p.kode, p.tanggal, p.perangkat_daerah, p.nama_pengajuan, p.jumlah, p.status, p.catatan, p.updated_at
         FROM pengajuan p
         {$whereSql}
         ORDER BY p.updated_at DESC, p.id DESC"
    );
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

// ======================================================
// REPORT 4: LAPORAN RIWAYAT PERUBAHAN STATUS (AUDIT TRAIL)
// ======================================================
} elseif ($jenis === 'riwayat') {
    $judulLaporan = 'LAPORAN RIWAYAT PERUBAHAN STATUS PENGAJUAN';
    $subJudul[] = 'Periode: ' . $periodeLabel;

    $where = [];
    $params = [];
    if ($role === 'pegawai') {
        $where[] = 'p.dibuat_oleh = ?';
        $params[] = $userId;
    }
    if ($validFrom !== '') {
        $where[] = 'DATE(r.created_at) >= ?';
        $params[] = $validFrom;
    }
    if ($validTo !== '') {
        $where[] = 'DATE(r.created_at) <= ?';
        $params[] = $validTo;
    }
    if (in_array($statusFilter, daftar_status(), true)) {
        $where[] = 'r.status_baru = ?';
        $params[] = $statusFilter;
        $subJudul[] = 'Status Baru: ' . $statusFilter;
    }

    $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
    $stmt = $pdo->prepare(
        "SELECT
            r.created_at,
            p.kode,
            p.perangkat_daerah,
            p.nama_pengajuan,
            r.status_lama,
            r.status_baru,
            r.catatan,
            u.nama AS nama_user
         FROM riwayat_status r
         LEFT JOIN pengajuan p ON r.pengajuan_id = p.id
         LEFT JOIN users u ON r.user_id = u.id
         {$whereSql}
         ORDER BY r.created_at DESC, r.id DESC"
    );
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

// ======================================================
// REPORT 5: LAPORAN DATA PENGGUNA & AKTIVITAS PENGUSUL
// ======================================================
} elseif ($jenis === 'pengguna') {
    $judulLaporan = 'LAPORAN DATA PENGGUNA DAN AKTIVITAS PENGUSUL';
    $roleFilter = $_GET['role_filter'] ?? '';
    $activeFilter = $_GET['active_filter'] ?? '';

    $where = [];
    $params = [];
    if (in_array($roleFilter, ['admin', 'pegawai', 'pimpinan'], true)) {
        $where[] = 'u.role = ?';
        $params[] = $roleFilter;
        $subJudul[] = 'Role: ' . ucfirst($roleFilter);
    }
    if ($activeFilter === '0' || $activeFilter === '1') {
        $where[] = 'u.is_active = ?';
        $params[] = (int) $activeFilter;
        $subJudul[] = 'Status Akun: ' . ($activeFilter === '1' ? 'Aktif' : 'Nonaktif');
    }
    if (empty($subJudul)) {
        $subJudul[] = 'Semua Role & Status Akun';
    }

    $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
    $stmt = $pdo->prepare(
        "SELECT
            u.nama,
            u.username,
            u.bidang,
            u.role,
            u.is_active,
            u.created_at,
            COUNT(p.id) AS jumlah_pengajuan,
            COALESCE(SUM(p.jumlah), 0) AS total_usulan
         FROM users u
         LEFT JOIN pengajuan p ON p.dibuat_oleh = u.id
         {$whereSql}
         GROUP BY u.id, u.nama, u.username, u.bidang, u.role, u.is_active, u.created_at
         ORDER BY u.role ASC, u.nama ASC"
    );
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

// ======================================================
// BONUS: LEMBAR DETAIL PENGAJUAN SATUAN (PORTRAIT)
// ======================================================
} elseif ($jenis === 'detail') {
    $orientation = 'portrait';
    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if (!$id) {
        redirect('data_pengajuan.php');
    }

    $stmt = $pdo->prepare(
        'SELECT p.*, u.nama AS nama_pembuat
         FROM pengajuan p
         LEFT JOIN users u ON p.dibuat_oleh = u.id
         WHERE p.id = ? LIMIT 1'
    );
    $stmt->execute([$id]);
    $detailData = $stmt->fetch();

    if (!$detailData || ($role === 'pegawai' && (int) $detailData['dibuat_oleh'] !== $userId)) {
        flash('error', 'Data pengajuan tidak ditemukan atau tidak memiliki izin.');
        redirect('data_pengajuan.php');
    }

    $judulLaporan = 'LEMBAR MONITORING PENGAJUAN ANGGARAN';
    $subJudul[] = 'Kode Berkas: ' . $detailData['kode'];

    $stmtRw = $pdo->prepare(
        'SELECT r.*, u.nama AS nama_user
         FROM riwayat_status r
         LEFT JOIN users u ON r.user_id = u.id
         WHERE r.pengajuan_id = ?
         ORDER BY r.created_at ASC, r.id ASC'
    );
    $stmtRw->execute([$id]);
    $detailRiwayat = $stmtRw->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($judulLaporan) ?> | BPKAD Kalsel</title>
    <style>
        @page {
            size: A4 <?= $orientation ?>;
            margin: 14mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 20px;
            font-family: "Times New Roman", Georgia, serif;
            color: #0f172a;
            background: #e2e8f0;
        }

        .toolbar {
            max-width: <?= $orientation === 'landscape' ? '1120px' : '820px' ?>;
            margin: 0 auto 16px;
            padding: 12px 16px;
            background: #142b4b;
            color: #fff;
            border-radius: 10px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            font-family: "Segoe UI", Arial, sans-serif;
            font-size: 13px;
        }

        .toolbar-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 14px;
            border-radius: 7px;
            border: none;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            font-family: inherit;
        }

        .btn-print { background: #2563eb; color: #fff; }
        .btn-back { background: #ffffff; color: #142b4b; }

        .sheet {
            max-width: <?= $orientation === 'landscape' ? '1120px' : '820px' ?>;
            margin: 0 auto;
            padding: 28px 34px 36px;
            background: #fff;
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.12);
        }

        .kop-surat {
            display: flex;
            align-items: center;
            gap: 18px;
            padding-bottom: 14px;
            border-bottom: 4px double #0f172a;
            margin-bottom: 20px;
        }

        .kop-logo {
            width: 72px;
            height: 72px;
            object-fit: contain;
            flex-shrink: 0;
        }

        .kop-text {
            flex: 1;
            text-align: center;
            padding-right: 40px;
        }

        .kop-text .instansi-atas {
            font-size: 15px;
            font-weight: 700;
            letter-spacing: 0.6px;
        }

        .kop-text .instansi-utama {
            font-size: 19px;
            font-weight: 900;
            margin: 2px 0 4px;
            letter-spacing: 0.4px;
        }

        .kop-text .alamat {
            font-size: 11.5px;
            color: #334155;
        }

        .report-header {
            text-align: center;
            margin-bottom: 18px;
        }

        .report-header h1 {
            margin: 0 0 6px;
            font-size: 16px;
            font-weight: 700;
            text-decoration: underline;
        }

        .report-header p {
            margin: 0;
            font-size: 12.5px;
            color: #334155;
        }

        table.report-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 12px;
            margin-top: 10px;
        }

        table.report-table th,
        table.report-table td {
            border: 1px solid #334155;
            padding: 7px 8px;
            vertical-align: top;
        }

        table.report-table th {
            background: #e8eef7;
            font-weight: 700;
            text-align: center;
        }

        table.report-table tfoot td {
            background: #f1f5f9;
            font-weight: 700;
        }

        .text-center { text-align: center; }
        .text-right { text-align: right; white-space: nowrap; }
        .nowrap { white-space: nowrap; }

        table.info-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 18px;
            font-size: 13px;
        }

        table.info-table td {
            padding: 6px 8px;
            border-bottom: 1px solid #cbd5e1;
            vertical-align: top;
        }

        table.info-table td.label {
            width: 210px;
            font-weight: 700;
        }

        .signature-wrap {
            margin-top: 34px;
            display: flex;
            justify-content: flex-end;
            page-break-inside: avoid;
        }

        .signature-box {
            width: 290px;
            text-align: center;
            font-size: 13px;
            line-height: 1.5;
        }

        .signature-space {
            height: 68px;
        }

        .signature-name {
            font-weight: 700;
            text-decoration: underline;
        }

        .meta-foot {
            margin-top: 16px;
            font-size: 10.5px;
            color: #64748b;
            font-family: "Segoe UI", Arial, sans-serif;
        }

        @media print {
            body {
                background: #fff;
                padding: 0;
            }
            .toolbar {
                display: none !important;
            }
            .sheet {
                max-width: none;
                box-shadow: none;
                padding: 0;
            }
        }
    </style>
</head>
<body>

<?php
$backMap = [
    'pengajuan' => 'laporan_pengajuan.php',
    'opd' => 'laporan_opd.php',
    'verifikasi' => 'laporan_verifikasi.php',
    'riwayat' => 'laporan_riwayat.php',
    'pengguna' => 'laporan_pengguna.php',
];
$backUrl = ($jenis === 'detail' && $detailData)
    ? 'detail_pengajuan.php?id=' . (int) $detailData['id']
    : ($backMap[$jenis] ?? 'dashboard.php');
?>
<div class="toolbar">
    <div>
        <strong>Pratinjau Cetak Laporan</strong> &mdash; <?= e($judulLaporan) ?>
    </div>
    <div class="toolbar-actions">
        <button type="button" class="btn btn-print" onclick="window.print()">🖨 Cetak / Simpan PDF</button>
        <a href="<?= e($backUrl) ?>" class="btn btn-back">← Kembali</a>
    </div>
</div>

<div class="sheet">
    <div class="kop-surat">
        <img src="assets/img/logo-kalsel.png" alt="Logo Kalsel" class="kop-logo">
        <div class="kop-text">
            <div class="instansi-atas">PEMERINTAH PROVINSI KALIMANTAN SELATAN</div>
            <div class="instansi-utama">BADAN PENGELOLAAN KEUANGAN DAN ASET DAERAH</div>
            <div class="alamat">
                Jl. Raya Dharma Praja, Banjarbaru (Kawasan Perkantoran Pemerintah Provinsi Kalimantan Selatan)<br>
                Laman : https://bpkad.kalselprov.go.id/ , Pos-el : bpkad@kalselprov.go.id
            </div>
        </div>
    </div>

    <div class="report-header">
        <h1><?= e($judulLaporan) ?></h1>
        <p><?= e(implode(' | ', $subJudul)) ?></p>
    </div>

    <?php if ($jenis === 'pengajuan'): ?>
        <?php $grandTotal = 0.0; ?>
        <table class="report-table">
            <thead>
                <tr>
                    <th style="width:36px;">No</th>
                    <th>Kode</th>
                    <th>Tanggal</th>
                    <th>Perangkat Daerah</th>
                    <th>Nama Pengajuan</th>
                    <th>Jumlah Anggaran</th>
                    <th>Status</th>
                    <th>Pengusul</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="8" class="text-center">Tidak ada data pengajuan pada filter yang dipilih.</td></tr>
                <?php else: ?>
                    <?php foreach ($rows as $i => $r): $grandTotal += (float) $r['jumlah']; ?>
                        <tr>
                            <td class="text-center"><?= $i + 1 ?></td>
                            <td class="nowrap"><?= e($r['kode']) ?></td>
                            <td class="text-center nowrap"><?= e(format_tanggal_id($r['tanggal'])) ?></td>
                            <td><?= e($r['perangkat_daerah']) ?></td>
                            <td><?= e($r['nama_pengajuan']) ?></td>
                            <td class="text-right"><?= e(format_rupiah($r['jumlah'])) ?></td>
                            <td class="text-center nowrap"><?= e($r['status']) ?></td>
                            <td><?= e($r['nama_pembuat'] ?? '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="5" class="text-right">TOTAL (<?= count($rows) ?> Pengajuan)</td>
                    <td class="text-right"><?= e(format_rupiah($grandTotal)) ?></td>
                    <td colspan="2"></td>
                </tr>
            </tfoot>
        </table>

    <?php elseif ($jenis === 'opd'): ?>
        <?php
        $sumPengajuan = 0;
        $sumNilai = 0.0;
        $sumDisetujui = 0;
        $sumNilaiDisetujui = 0.0;
        $sumDitolak = 0;
        $sumProses = 0;
        ?>
        <table class="report-table">
            <thead>
                <tr>
                    <th style="width:36px;">No</th>
                    <th>Perangkat Daerah (OPD)</th>
                    <th>Jml Pengajuan</th>
                    <th>Total Nilai Diajukan</th>
                    <th>Menunggu / Diproses</th>
                    <th>Disetujui</th>
                    <th>Total Nilai Disetujui</th>
                    <th>Ditolak</th>
                    <th>% Disetujui</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="9" class="text-center">Tidak ada data rekapitulasi OPD pada periode ini.</td></tr>
                <?php else: ?>
                    <?php foreach ($rows as $i => $r):
                        $jml = (int) $r['jml_total'];
                        $dis = (int) $r['jml_disetujui'];
                        $persen = $jml > 0 ? round(($dis / $jml) * 100, 1) : 0;

                        $sumPengajuan += $jml;
                        $sumNilai += (float) $r['nilai_total'];
                        $sumDisetujui += $dis;
                        $sumNilaiDisetujui += (float) $r['nilai_disetujui'];
                        $sumDitolak += (int) $r['jml_ditolak'];
                        $sumProses += (int) $r['jml_proses'];
                    ?>
                        <tr>
                            <td class="text-center"><?= $i + 1 ?></td>
                            <td><?= e($r['perangkat_daerah']) ?></td>
                            <td class="text-center"><?= $jml ?></td>
                            <td class="text-right"><?= e(format_rupiah($r['nilai_total'])) ?></td>
                            <td class="text-center"><?= (int) $r['jml_proses'] ?></td>
                            <td class="text-center"><?= $dis ?></td>
                            <td class="text-right"><?= e(format_rupiah($r['nilai_disetujui'])) ?></td>
                            <td class="text-center"><?= (int) $r['jml_ditolak'] ?></td>
                            <td class="text-center"><?= $persen ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="2" class="text-right">GRAND TOTAL</td>
                    <td class="text-center"><?= $sumPengajuan ?></td>
                    <td class="text-right"><?= e(format_rupiah($sumNilai)) ?></td>
                    <td class="text-center"><?= $sumProses ?></td>
                    <td class="text-center"><?= $sumDisetujui ?></td>
                    <td class="text-right"><?= e(format_rupiah($sumNilaiDisetujui)) ?></td>
                    <td class="text-center"><?= $sumDitolak ?></td>
                    <td class="text-center"><?= $sumPengajuan > 0 ? round(($sumDisetujui / $sumPengajuan) * 100, 1) : 0 ?>%</td>
                </tr>
            </tfoot>
        </table>

    <?php elseif ($jenis === 'verifikasi'): ?>
        <?php $totalVerifikasi = 0.0; ?>
        <table class="report-table">
            <thead>
                <tr>
                    <th style="width:36px;">No</th>
                    <th>Kode</th>
                    <th>Tanggal</th>
                    <th>Perangkat Daerah</th>
                    <th>Nama Pengajuan</th>
                    <th>Jumlah Anggaran</th>
                    <th>Keputusan</th>
                    <th>Catatan Verifikasi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="8" class="text-center">Belum ada data hasil verifikasi yang sesuai filter.</td></tr>
                <?php else: ?>
                    <?php foreach ($rows as $i => $r): $totalVerifikasi += (float) $r['jumlah']; ?>
                        <tr>
                            <td class="text-center"><?= $i + 1 ?></td>
                            <td class="nowrap"><?= e($r['kode']) ?></td>
                            <td class="text-center nowrap"><?= e(format_tanggal_id($r['tanggal'])) ?></td>
                            <td><?= e($r['perangkat_daerah']) ?></td>
                            <td><?= e($r['nama_pengajuan']) ?></td>
                            <td class="text-right"><?= e(format_rupiah($r['jumlah'])) ?></td>
                            <td class="text-center nowrap"><strong><?= e($r['status']) ?></strong></td>
                            <td><?= e($r['catatan'] ?: '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="5" class="text-right">TOTAL NILAI (<?= count($rows) ?> Berkas)</td>
                    <td class="text-right"><?= e(format_rupiah($totalVerifikasi)) ?></td>
                    <td colspan="2"></td>
                </tr>
            </tfoot>
        </table>

    <?php elseif ($jenis === 'riwayat'): ?>
        <table class="report-table">
            <thead>
                <tr>
                    <th style="width:36px;">No</th>
                    <th>Waktu Perubahan</th>
                    <th>Kode</th>
                    <th>Perangkat Daerah</th>
                    <th>Nama Pengajuan</th>
                    <th>Status Lama</th>
                    <th>Status Baru</th>
                    <th>Catatan</th>
                    <th>Petugas</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="9" class="text-center">Belum ada data riwayat perubahan status.</td></tr>
                <?php else: ?>
                    <?php foreach ($rows as $i => $r): ?>
                        <tr>
                            <td class="text-center"><?= $i + 1 ?></td>
                            <td class="text-center nowrap"><?= e(format_tanggal_id($r['created_at'], true)) ?></td>
                            <td class="nowrap"><?= e($r['kode'] ?? '-') ?></td>
                            <td><?= e($r['perangkat_daerah'] ?? '-') ?></td>
                            <td><?= e($r['nama_pengajuan'] ?? '-') ?></td>
                            <td class="text-center nowrap"><?= e($r['status_lama'] ?: '-') ?></td>
                            <td class="text-center nowrap"><strong><?= e($r['status_baru']) ?></strong></td>
                            <td><?= e($r['catatan'] ?: '-') ?></td>
                            <td><?= e($r['nama_user'] ?? '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="9">Total Catatan Perubahan Status: <?= count($rows) ?> aktivitas</td>
                </tr>
            </tfoot>
        </table>

    <?php elseif ($jenis === 'pengguna'): ?>
        <?php $totalUsulCount = 0; $totalUsulNilai = 0.0; ?>
        <table class="report-table">
            <thead>
                <tr>
                    <th style="width:36px;">No</th>
                    <th>Nama Lengkap</th>
                    <th>Username</th>
                    <th>Bidang / Instansi</th>
                    <th>Role</th>
                    <th>Status Akun</th>
                    <th>Jml Pengajuan</th>
                    <th>Total Nilai Diusulkan</th>
                    <th>Tgl Terdaftar</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="9" class="text-center">Tidak ada data pengguna yang sesuai filter.</td></tr>
                <?php else: ?>
                    <?php foreach ($rows as $i => $r):
                        $totalUsulCount += (int) $r['jumlah_pengajuan'];
                        $totalUsulNilai += (float) $r['total_usulan'];
                    ?>
                        <tr>
                            <td class="text-center"><?= $i + 1 ?></td>
                            <td><?= e($r['nama']) ?></td>
                            <td class="nowrap"><?= e($r['username']) ?></td>
                            <td><?= e($r['bidang'] ?: '-') ?></td>
                            <td class="text-center"><?= e(ucfirst($r['role'])) ?></td>
                            <td class="text-center"><?= $r['is_active'] ? 'Aktif' : 'Nonaktif' ?></td>
                            <td class="text-center"><?= (int) $r['jumlah_pengajuan'] ?></td>
                            <td class="text-right"><?= e(format_rupiah($r['total_usulan'])) ?></td>
                            <td class="text-center nowrap"><?= e(format_tanggal_id($r['created_at'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="6" class="text-right">TOTAL (<?= count($rows) ?> Pengguna)</td>
                    <td class="text-center"><?= $totalUsulCount ?></td>
                    <td class="text-right"><?= e(format_rupiah($totalUsulNilai)) ?></td>
                    <td></td>
                </tr>
            </tfoot>
        </table>

    <?php elseif ($jenis === 'detail' && $detailData): ?>
        <table class="info-table">
            <tr><td class="label">Kode Pengajuan</td><td>: <strong><?= e($detailData['kode']) ?></strong></td></tr>
            <tr><td class="label">Perangkat Daerah (OPD)</td><td>: <?= e($detailData['perangkat_daerah']) ?></td></tr>
            <tr><td class="label">Nama Kegiatan / Pengajuan</td><td>: <?= e($detailData['nama_pengajuan']) ?></td></tr>
            <tr><td class="label">Jumlah Anggaran Diajukan</td><td>: <strong><?= e(format_rupiah($detailData['jumlah'])) ?></strong></td></tr>
            <tr><td class="label">Tanggal Pengajuan</td><td>: <?= e(tanggal_surat_id($detailData['tanggal'])) ?></td></tr>
            <tr><td class="label">Status Terkini</td><td>: <strong><?= e($detailData['status']) ?></strong></td></tr>
            <tr><td class="label">Diajukan Oleh</td><td>: <?= e($detailData['nama_pembuat'] ?? '-') ?></td></tr>
            <tr><td class="label">Catatan Terakhir</td><td>: <?= nl2br(e($detailData['catatan'] ?: '-')) ?></td></tr>
        </table>

        <h3 style="margin: 18px 0 8px; font-size: 14px;">Kronologi Verifikasi &amp; Perubahan Status</h3>
        <table class="report-table">
            <thead>
                <tr>
                    <th style="width:36px;">No</th>
                    <th>Waktu</th>
                    <th>Status Lama</th>
                    <th>Status Baru</th>
                    <th>Catatan</th>
                    <th>Petugas</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($detailRiwayat)): ?>
                    <tr><td colspan="6" class="text-center">Belum ada riwayat perubahan status.</td></tr>
                <?php else: ?>
                    <?php foreach ($detailRiwayat as $i => $rw): ?>
                        <tr>
                            <td class="text-center"><?= $i + 1 ?></td>
                            <td class="text-center nowrap"><?= e(format_tanggal_id($rw['created_at'], true)) ?></td>
                            <td class="text-center"><?= e($rw['status_lama'] ?: '-') ?></td>
                            <td class="text-center"><strong><?= e($rw['status_baru']) ?></strong></td>
                            <td><?= e($rw['catatan'] ?: '-') ?></td>
                            <td><?= e($rw['nama_user'] ?? '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <div class="signature-wrap">
        <div class="signature-box">
            <div>Banjarbaru, <?= e(tanggal_surat_id()) ?></div>
            <div>Mengetahui,</div>
            <div><strong>Kepala BPKAD Provinsi Kalimantan Selatan</strong></div>
            <div class="signature-space"></div>
            <div class="signature-name">H. FATKHAN, S.E., M.M.</div>
            <div>NIP. 19750518 201001 1 001</div>
        </div>
    </div>

    <div class="meta-foot">
        Dicetak oleh: <?= e(current_user_name()) ?> (<?= e(ucfirst($role)) ?>) pada <?= e(format_tanggal_id(date('Y-m-d H:i:s'), true)) ?> WITA
    </div>
</div>

</body>
</html>
