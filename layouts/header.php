<?php

require_once __DIR__ . '/../config/app.php';

$pageTitle = $pageTitle ?? 'Dashboard';

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= htmlspecialchars($pageTitle); ?> | Sehat Medika</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="<?= BASE_URL; ?>/assets/css/dashboard.css">
<!-- SweetAlert2 -->
<link rel="stylesheet" href="<?= BASE_URL; ?>/assets/vendor/sweetalert2/dist/sweetalert2.min.css">
    <?php if (!empty($extraCss)): ?>
        <link rel="stylesheet" href="<?= htmlspecialchars($extraCss); ?>">
    <?php endif; ?>
</head>

<body>

<div class="dashboard-wrapper">