<?php
/**
 * Membentuk peta kode awalan (prefix) antrean per spesialisasi secara dinamis
 * berdasarkan data di tabel `spesialisasi` (tetap aman jika spesialisasi di-CRUD).
 */
function bangunPetaKodeSpesialisasi(mysqli $conn): array
{
    $petaKode = [];
    $kodeTerpakai = [];

    $res = mysqli_query(
        $conn,
        "SELECT id, nama_spesialisasi
         FROM spesialisasi
         ORDER BY id ASC"
    );

    if (!$res) {
        return $petaKode;
    }

    while ($row = mysqli_fetch_assoc($res)) {
        $spId = (int) ($row['id'] ?? 0);
        $nama = trim((string) ($row['nama_spesialisasi'] ?? ''));
        $namaLower = mb_strtolower($nama);

        // Bersihkan awalan umum seperti "dokter", "spesialis", "poli"
        $bersih = preg_replace('/\b(dokter|spesialis|poli|klinik)\b/iu', '', $nama);
        $bersih = preg_replace('/[^a-zA-Z0-9\s]/', ' ', (string) $bersih);
        $bersih = trim(preg_replace('/\s+/', ' ', (string) $bersih));

        $kandidat = [];
        if (str_contains($namaLower, 'umum')) {
            $kandidat[] = 'AD';
            $kandidat[] = 'AU';
        }

        $hurufSaja = preg_replace('/[^A-Za-z]/', '', strtoupper($bersih !== '' ? $bersih : $nama));
        $hurufPertama = ($hurufSaja !== '' && $hurufSaja !== null) ? substr($hurufSaja, 0, 1) : 'U';
        $kandidat[] = 'A' . $hurufPertama;

        for ($i = 1; $i < strlen((string) $hurufSaja); $i++) {
            $kandidat[] = 'A' . substr((string) $hurufSaja, $i, 1);
        }

        $kandidat[] = 'A' . (($spId % 26) > 0 ? chr(64 + ($spId % 26)) : 'Z');

        $kodeTerpilih = 'AU';
        foreach ($kandidat as $kd) {
            if (!in_array($kd, $kodeTerpakai, true)) {
                $kodeTerpilih = $kd;
                break;
            }
        }

        if (in_array($kodeTerpilih, $kodeTerpakai, true)) {
            $kodeTerpilih = $kodeTerpilih . '-' . $spId;
        }

        $kodeTerpakai[] = $kodeTerpilih;
        $petaKode[$spId] = $kodeTerpilih;
    }

    return $petaKode;
}

/**
 * Mengambil ikon Bootstrap Icons khusus fitur pemeriksaan awal.
 */
function ikonPemeriksaanAwal(): string
{
    return 'bi-clipboard2-pulse';
}

/**
 * Mengambil satu ikon Bootstrap Icons yang seragam untuk semua spesialisasi.
 */
function ikonSpesialisasi(?string $namaSpesialisasi): string
{
    return 'bi-hospital';
}

/**
 * Menghitung nomor urut harian per spesialisasi (atau per dokter jika spesialisasi kosong)
 * berdasarkan jam kunjungan dan ID janji temu.
 */
function hitungNomorUrutAntreanHarian(
    mysqli $conn,
    string $tanggalKunjungan,
    ?int $spesialisasiId,
    int $dokterId,
    string $jamKunjungan,
    int $janjiId
): int {
    $jamNorm = strlen($jamKunjungan) === 5 ? $jamKunjungan . ':00' : $jamKunjungan;

    if ($spesialisasiId !== null && $spesialisasiId > 0) {
        $sql = "
            SELECT COUNT(*) AS urutan
            FROM janji_temu jt
            INNER JOIN dokter d ON d.id = jt.dokter_id
            WHERE jt.tanggal_kunjungan = ?
              AND d.spesialisasi_id = ?
              AND jt.status NOT IN ('ditolak', 'dibatalkan')
              AND (
                  jt.jam_kunjungan < ?
                  OR (jt.jam_kunjungan = ? AND jt.id <= ?)
              )
        ";
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) {
            return 1;
        }
        mysqli_stmt_bind_param($stmt, "sissi", $tanggalKunjungan, $spesialisasiId, $jamNorm, $jamNorm, $janjiId);
    } else {
        $sql = "
            SELECT COUNT(*) AS urutan
            FROM janji_temu jt
            INNER JOIN dokter d ON d.id = jt.dokter_id
            WHERE jt.tanggal_kunjungan = ?
              AND d.spesialisasi_id IS NULL
              AND jt.dokter_id = ?
              AND jt.status NOT IN ('ditolak', 'dibatalkan')
              AND (
                  jt.jam_kunjungan < ?
                  OR (jt.jam_kunjungan = ? AND jt.id <= ?)
              )
        ";
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) {
            return 1;
        }
        mysqli_stmt_bind_param($stmt, "sissi", $tanggalKunjungan, $dokterId, $jamNorm, $jamNorm, $janjiId);
    }

    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    $urutan = (int) ($row['urutan'] ?? 1);
    return $urutan > 0 ? $urutan : 1;
}

/**
 * Menghasilkan label nomor antrean lengkap seperti AD-01 atau AG-01.
 */
function formatKodeAntrean(
    mysqli $conn,
    string $tanggalKunjungan,
    ?int $spesialisasiId,
    ?string $namaSpesialisasi,
    int $dokterId,
    string $jamKunjungan,
    int $janjiId,
    array $petaKode = []
): string {
    if (empty($petaKode)) {
        $petaKode = bangunPetaKodeSpesialisasi($conn);
    }

    if ($spesialisasiId !== null && $spesialisasiId > 0 && isset($petaKode[$spesialisasiId])) {
        $prefix = $petaKode[$spesialisasiId];
    } else {
        $namaLower = mb_strtolower(trim((string) $namaSpesialisasi));
        if (str_contains($namaLower, 'umum')) {
            $prefix = 'AD';
        } elseif (str_contains($namaLower, 'gigi')) {
            $prefix = 'AG';
        } else {
            $huruf = preg_replace('/[^A-Za-z]/', '', strtoupper((string) $namaSpesialisasi));
            $prefix = 'A' . (($huruf !== '' && $huruf !== null) ? substr($huruf, 0, 1) : 'U');
        }
    }

    $urut = hitungNomorUrutAntreanHarian(
        $conn,
        $tanggalKunjungan,
        $spesialisasiId,
        $dokterId,
        $jamKunjungan,
        $janjiId
    );

    return $prefix . '-' . str_pad((string) $urut, 2, '0', STR_PAD_LEFT);
}