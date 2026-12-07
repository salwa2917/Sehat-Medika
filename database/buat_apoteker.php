<?php
ini_set('display_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/../config/database.php';

$conn = $GLOBALS['conn'];

$nama = "Apoteker";
$email = "apoteker@sehatmedika.com";
$passwordPlain = "apoteker12345";
$passwordHash = password_hash($passwordPlain, PASSWORD_DEFAULT);
$role = "apoteker";

$cek = mysqli_prepare($conn, "SELECT id FROM users WHERE email = ? LIMIT 1");
if (!$cek) {
    die("Error SELECT: " . mysqli_error($conn));
}

mysqli_stmt_bind_param($cek, "s", $email);
mysqli_stmt_execute($cek);
$hasil = mysqli_stmt_get_result($cek);
$existing = $hasil ? mysqli_fetch_assoc($hasil) : null;

if ($hasil) {
    mysqli_free_result($hasil);
}
mysqli_stmt_close($cek);

if ($existing) {
    $idUser = (int) $existing['id'];
    $upd = mysqli_prepare(
        $conn,
        "UPDATE users SET nama = ?, password = ?, role = ? WHERE id = ?"
    );
    if (!$upd) {
        die("Error UPDATE: " . mysqli_error($conn));
    }
    mysqli_stmt_bind_param($upd, "sssi", $nama, $passwordHash, $role, $idUser);
    if (!mysqli_stmt_execute($upd)) {
        die("Gagal execute UPDATE: " . mysqli_stmt_error($upd));
    }
    mysqli_stmt_close($upd);

    echo "Akun apoteker berhasil diperbarui!<br>";
} else {
    $ins = mysqli_prepare(
        $conn,
        "INSERT INTO users (nama, email, password, role) VALUES (?, ?, ?, ?)"
    );
    if (!$ins) {
        die("Error INSERT: " . mysqli_error($conn));
    }
    mysqli_stmt_bind_param($ins, "ssss", $nama, $email, $passwordHash, $role);
    if (!mysqli_stmt_execute($ins)) {
        die("Gagal execute INSERT: " . mysqli_stmt_error($ins));
    }
    mysqli_stmt_close($ins);

    echo "Akun apoteker berhasil dibuat!<br>";
}

echo "Email: <strong>" . htmlspecialchars($email) . "</strong><br>";
echo "Password: <strong>" . htmlspecialchars($passwordPlain) . "</strong><br>";
echo "Role: <strong>" . htmlspecialchars($role) . "</strong>";