<?php
// Shared <head> + opening <body> for the admin pages.
// Set $pageTitle BEFORE including this file.
$pageTitle = $pageTitle ?? 'Admin';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($pageTitle) ?> | Oppa's Samgyeopsal</title>
    <link rel="stylesheet" href="../assets/style.css?v=20261117-employee-table-width">
    <?php if (!empty($loadFaceCapture)): ?>
    <link rel="stylesheet" href="../assets/auth.css?v=20261117-admin-face-enrollment">
    <script defer src="https://cdn.jsdelivr.net/npm/face-api.js@0.22.2/dist/face-api.min.js"></script>
    <script defer src="../assets/camera-capture.js?v=20261117-centered-face-capture"></script>
    <?php endif; ?>
    <link rel="icon" href="../assets/images/oppa%27s%20logo.jpg">
    <script src="../assets/notifications.js?v=20261112-password-notifications-read" defer></script>
    <?php if (!empty($loadSalaryChart)): ?>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js" defer></script>
    <script src="../assets/salary-trend-chart.js?v=20261115-weekly-salary-chart-restored" defer></script>
    <?php endif; ?>
</head>
<body>
