<?php
/*
 * Sidebar + top bar for the admin pages (the part after <body>). Include head.php BEFORE this file.
 * Before including this file, set:
 *   $pageTitle  - big title of the page
 *   $active     - which sidebar item starts highlighted (overview, live, attendance, deductions, employees, registrations, admins, payroll)
 *   $eyebrow    - small label above the title (optional)
 *   $subtitle   - small text under the title (optional)
 *   $navBase    - set to 'dashboard.php' on pages other than the dashboard, so sidebar links go there
 */
date_default_timezone_set('Asia/Manila');

require_once __DIR__ . '/functions.php';

$pageTitle = $pageTitle ?? 'Admin';
$active    = $active ?? '';
$eyebrow   = $eyebrow ?? '';
$subtitle  = $subtitle ?? '';
$navBase   = $navBase ?? '';
$showHead  = $showHead ?? true;   // false = the page prints its own headings (dashboard)

// How many registrations wait for the admin (shown as a badge in the sidebar)
$pendingRegs = 0;
if (isset($pdo)) {
    try {
        $pendingRegs = (int)$pdo->query("SELECT COUNT(*) FROM registrations WHERE status = 'pending'")->fetchColumn();
    } catch (Exception $e) {
        $pendingRegs = 0;   // table not created yet (migration not run)
    }
}
$passwordResetHistory = $pdo->query("
    SELECT a.id, a.created_at, u.username, u.role, e.name AS employee_name
    FROM audit_logs a
    JOIN users u ON u.id = a.user_id
    LEFT JOIN employees e ON e.id = u.employee_id
    WHERE a.action = 'reset_password'
    ORDER BY a.created_at DESC, a.id DESC
    LIMIT 20
")->fetchAll();
$currentAdminStmt = $pdo->prepare("SELECT username FROM users WHERE id = ? AND role = 'admin'");
$currentAdminStmt->execute([(int)$_SESSION['user_id']]);
$currentAdminUsername = $currentAdminStmt->fetchColumn();
$currentAdminUsername = is_string($currentAdminUsername) ? $currentAdminUsername : 'admin';
$lastReadStmt = $pdo->prepare("
    SELECT details
    FROM audit_logs
    WHERE user_id = ? AND action = 'read_password_notifications'
    ORDER BY id DESC
    LIMIT 1
");
$lastReadStmt->execute([(int)$_SESSION['user_id']]);
$lastReadDetails = $lastReadStmt->fetchColumn();
$passwordNotificationsReadThrough = 0;
if (is_string($lastReadDetails) && preg_match('/^through_id=(\d+)$/', $lastReadDetails, $match)) {
    $passwordNotificationsReadThrough = (int)$match[1];
}
$unreadPasswordNotifications = array_values(array_filter($passwordResetHistory, static function ($notification) use ($passwordNotificationsReadThrough) {
    return (int)$notification['id'] > $passwordNotificationsReadThrough;
}));
$latestPasswordNotificationId = $passwordResetHistory ? (int)$passwordResetHistory[0]['id'] : 0;

// key => [label, link, svg icon shapes]
$nav = [
    'overview' => ['Overview', '#overview',
        '<rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/>'],
    'live' => ['Live attendance', '#live',
        '<path d="M3 7V5a2 2 0 0 1 2-2h2"/><path d="M17 3h2a2 2 0 0 1 2 2v2"/><path d="M21 17v2a2 2 0 0 1-2 2h-2"/><path d="M7 21H5a2 2 0 0 1-2-2v-2"/><path d="M8 14s1.5 2 4 2 4-2 4-2"/><path d="M9 9h.01"/><path d="M15 9h.01"/>'],
    'attendance' => ['Attendance management', '#attendance',
        '<path d="M8 2v4"/><path d="M16 2v4"/><rect width="18" height="18" x="3" y="4" rx="2"/><path d="M3 10h18"/><path d="m9 16 2 2 4-4"/>'],
    'deductions' => ['Authorized deductions', '#deductions',
        '<circle cx="12" cy="12" r="10"/><path d="M8 12h8"/>'],
    'employees' => ['Employees', '#employees',
        '<path d="M18 21a8 8 0 0 0-16 0"/><circle cx="10" cy="8" r="5"/><path d="M22 20c0-3.37-2-6.5-4-8a5 5 0 0 0-.45-8.3"/>'],
    'registrations' => ['Registrations', '#registrations',
        '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="m16 11 2 2 4-4"/>'],
    'admins' => ['Admin accounts', '#admins',
        '<path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z"/><path d="M5 21a7 7 0 0 1 14 0"/><path d="M19 8h4"/><path d="M21 6v4"/>'],
    'payroll' => ['Payroll summary', '#payroll',
        '<rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18"/><circle cx="16" cy="14.5" r="1"/>'],
];
?>
<div class="app">

    <aside class="sidebar">
        <div class="sb-brand">
            <img class="brand-mark logo-image" src="../assets/images/oppa%27s%20logo.jpg" alt="Oppa's Samgyeopsal logo">
            <div>
                <strong>Oppa's Samgyeopsal</strong>
                <span>People operations</span>
            </div>
        </div>

        <div class="sb-label">Workspace</div>
        <nav class="sb-nav">
            <?php foreach ($nav as $key => $item): ?>
                <a href="<?= $navBase . $item[1] ?>" class="<?= $key === $active ? 'active' : '' ?>">
                    <svg class="icon" viewBox="0 0 24 24"><?= $item[2] ?></svg>
                    <?= $item[0] ?>
                    <?php if ($key === 'registrations' && $pendingRegs > 0): ?><span class="nav-badge"><?= $pendingRegs ?></span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="sb-user">
            <span class="avatar"><?= htmlspecialchars(initials($currentAdminUsername)) ?></span>
            <div>
                <strong><?= htmlspecialchars($currentAdminUsername) ?></strong>
                <span>Administrator</span>
            </div>
            <a href="../logout.php">Logout</a>
        </div>
    </aside>

    <div class="main">
        <div class="page-top">
            <span class="portal-label">
                <img src="../assets/images/icons/layout-dashboard.svg" alt="">
                Attendance &amp; Payroll Portal
            </span>
            <div class="page-top-actions">
                <span class="date-pill">
                    <svg class="icon" viewBox="0 0 24 24"><rect width="18" height="18" x="3" y="4" rx="2"/><path d="M16 2v4"/><path d="M8 2v4"/><path d="M3 10h18"/><path d="M8 14h.01"/><path d="M12 14h.01"/><path d="M16 14h.01"/><path d="M8 18h.01"/><path d="M12 18h.01"/><path d="M16 18h.01"/></svg>
                    <?= date('M j, Y') ?>
                </span>
                <details class="notification-menu" data-notification-menu data-read-url="../notifications_read.php" data-csrf="<?= htmlspecialchars(csrfToken(), ENT_QUOTES) ?>" data-through-id="<?= $latestPasswordNotificationId ?>">
                    <summary aria-label="Password security notifications" title="Password security notifications">
                        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/></svg>
                        <?php if ($unreadPasswordNotifications): ?><span class="notification-badge" data-notification-badge><?= count($unreadPasswordNotifications) ?></span><?php endif; ?>
                    </summary>
                    <div class="notification-dropdown">
                        <strong>Password security history</strong>
                        <p class="notification-error" data-notification-error role="status" hidden></p>
                        <?php if ($passwordResetHistory): ?>
                            <?php foreach ($passwordResetHistory as $resetEvent): ?>
                                <div class="notification-item">
                                    <span><strong><?= htmlspecialchars($resetEvent['employee_name'] ?: $resetEvent['username']) ?></strong> (<?= htmlspecialchars($resetEvent['username']) ?>)</span>
                                    <span><?= htmlspecialchars(ucfirst($resetEvent['role'])) ?> password changed</span>
                                    <time datetime="<?= htmlspecialchars(date('c', strtotime($resetEvent['created_at']))) ?>"><?= htmlspecialchars(date('M j, Y g:i A', strtotime($resetEvent['created_at']))) ?></time>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="notification-empty">No password changes have been recorded.</p>
                        <?php endif; ?>
                    </div>
                </details>
                <details class="quick-actions-menu">
                    <summary aria-label="Open quick actions">
                        Quick actions
                        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                    </summary>
                    <nav class="quick-actions-dropdown" aria-label="Quick actions">
                        <?php foreach ($nav as $item): ?>
                            <a href="<?= $navBase . $item[1] ?>"><?= htmlspecialchars($item[0]) ?></a>
                        <?php endforeach; ?>
                    </nav>
                </details>
            </div>
        </div>

        <div class="content">
            <?php if ($showHead): ?>
            <div class="page-head">
                <?php if ($eyebrow): ?><span class="eyebrow"><?= htmlspecialchars($eyebrow) ?></span><?php endif; ?>
                <h1><?= htmlspecialchars($pageTitle) ?></h1>
                <?php if ($subtitle): ?><p><?= htmlspecialchars($subtitle) ?></p><?php endif; ?>
            </div>
            <?php endif; ?>