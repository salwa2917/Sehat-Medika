
<?php
require_once __DIR__ . '/../config/database.php';

$conn = $GLOBALS['conn'];

// Data akun admin
$nama = "Administrator";
$email = "admin@sehatmedika.com";
$password = password_hash("admin12345", PASSWORD_DEFAULT);
$role = "admin";

// Cek apakah email sudah digunakan
$cek = mysqli_prepare(
    $conn,
    "SELECT id FROM users WHERE email = ?"
);

mysqli_stmt_bind_param($cek, "s", $email);
mysqli_stmt_execute($cek);
$hasil = mysqli_stmt_get_result($cek);

if (mysqli_num_rows($hasil) > 0) {
    echo "Akun admin sudah tersedia!";
} else {

    $query = mysqli_prepare(
        $conn,
        "INSERT INTO users (nama, email, password, role)
         VALUES (?, ?, ?, ?)"
    );

    mysqli_stmt_bind_param(
        $query,
        "ssss",
        $nama,
        $email,
        $password,
        $role
    );

    if (mysqli_stmt_execute($query)) {
        echo "Akun admin berhasil dibuat!<br>";
        echo "Email: " . htmlspecialchars($email) . "<br>";
        echo "Password: admin12345";
    } else {
        echo "Gagal membuat akun admin: " . mysqli_error($conn);
    }
}
?>
