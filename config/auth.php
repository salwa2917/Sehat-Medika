<?php

require_once __DIR__ . '/app.php';
require_once __DIR__ . '/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function daftarRole(): array
{
    return [
        'admin',
        'dokter',
        'apoteker',
        'pasien'
    ];
}

function halamanDashboard(string $role): string
{
    $halaman = [
        'admin'    => '/admin/dashboard.php',
        'dokter'   => '/dokter/dashboard.php',
        'apoteker' => '/apoteker/dashboard.php',
        'pasien'   => '/pasien/dashboard.php'
    ];

    return $halaman[$role] ?? '/auth/login.php';
}

function redirectDashboard(string $role): never
{
    if (!in_array($role, daftarRole(), true)) {
        header('Location: ' . BASE_URL . '/auth/login.php');
        exit;
    }

    header('Location: ' . BASE_URL . halamanDashboard($role));
    exit;
}

function wajibLogin(): void
{
    if (!isset($_SESSION['user_id'])) {
        header('Location: ' . BASE_URL . '/auth/login.php');
        exit;
    }

    if (!isset($_SESSION['role'])) {
        $_SESSION = [];
        session_destroy();

        header('Location: ' . BASE_URL . '/auth/login.php');
        exit;
    }
}

function wajibRole(string $role): void
{
    wajibLogin();

    if (($_SESSION['role'] ?? '') !== $role) {
        $_SESSION['flash_error'] = 'Anda tidak memiliki akses.';
        redirectDashboard((string) ($_SESSION['role'] ?? ''));
    }
}

function sudahLogin(): bool
{
    return isset($_SESSION['user_id'])
        && isset($_SESSION['role'])
        && in_array($_SESSION['role'], daftarRole(), true);
}