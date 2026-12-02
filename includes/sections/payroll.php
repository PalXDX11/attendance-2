<?php
/*
 * Section: Payroll summary (weekly)
 * Included by admin/dashboard.php.
 */
date_default_timezone_set('Asia/Manila');

try {
    $week = weekRange(is_string($_GET['start'] ?? null) ? $_GET['start'] : null);
} catch (Exception $e) {
    $week = weekRange();
}

$weekStart = $week['start'];
$prevWeek = $week['prev'];
$nextWeek = $week['next'];
$thisWeek = $week['thisWeek'];
$startStr = $week['startStr'];
$endStr = $week['endStr'];
$label = $week['label'];

$stmt = $pdo->prepare("
    SELECT e.id, e.name, e.hourly_rate, e.status,
        COALESCE((SELECT SUM(TIMESTAMPDIFF(SECOND, a.clock_in, a.clock_out))
                    FROM attendance_logs a
                   WHERE a.employee_id = e.id AND a.clock_out IS NOT NULL
                     AND a.clock_in >= ? AND a.clock_in < ?), 0) AS secs,
        (SELECT COUNT(*) FROM attendance_logs a
          WHERE a.employee_id = e.id AND a.clock_out IS NULL
            AND a.clock_in >= ? AND a.clock_in < ?) AS open_count,
        COALESCE((SELECT SUM(d.amount) FROM deductions d
                   WHERE d.employee_id = e.id
                     AND d.created_at >= ? AND d.created_at < ?), 0) AS ded
    FROM employees e
    ORDER BY e.name
");
$stmt->execute([$startStr, $endStr, $startStr, $endStr, $startStr, $endStr]);
$all = $stmt->fetchAll();

// Show active employees, plus inactive ones only if they have activity this week
$rows = [];
$tot = ['secs' => 0, 'gross' => 0, 'ded' => 0, 'net' => 0];
foreach ($all as $r) {
    if ($r['status'] === 'inactive' && $r['secs'] == 0 && $r['ded'] == 0 && $r['open_count'] == 0) continue;
    $hours = $r['secs'] / 3600;
    $gross = computePay($r['secs'], $r['hourly_rate']);
    $ded   = (float)$r['ded'];
    $net   = $gross - $ded;
    $rows[] = $r + ['hours' => $hours, 'gross' => $gross, 'net' => $net];
    $tot['secs']  += $r['secs'];
    $tot['gross'] += $gross;
    $tot['ded']   += $ded;
    $tot['net']   += $net;
}
?>

<!-- Payroll summary (weekly) Section -->
<section id="payroll" class="page-section">
    <div class="page-head">
        <span class="eyebrow">Payroll</span>
        <h1>Payroll summary (weekly)</h1>
        <p>Hours, gross pay, deductions, and net pay for each weekly pay period.</p>
    </div>

<div class="stats payroll-stats">
    <div class="stat payroll-stat-hours">
        <span class="label">Completed hours</span>
        <span class="value"><?= number_format($tot['secs'] / 3600, 2) ?><small> hrs</small></span>
        <span class="payroll-stat-note">Clocked-out shifts only</span>
    </div>
    <div class="stat">
        <span class="label">Gross payroll</span>
        <span class="value"><?= peso($tot['gross']) ?></span>
        <span class="payroll-stat-note">Before deductions</span>
    </div>
    <div class="stat payroll-stat-deductions">
        <span class="label">Total deductions</span>
        <span class="value"><?= peso($tot['ded']) ?></span>
        <span class="payroll-stat-note">For this payroll week</span>
    </div>
    <div class="stat payroll-stat-net">
        <span class="label">Net payroll</span>
        <span class="value"><?= peso($tot['net']) ?></span>
        <span class="payroll-stat-note"><?= count($rows) ?> employee<?= count($rows) === 1 ? '' : 's' ?> included</span>
    </div>
</div>

<div class="payroll-toolbar">
    <div class="payroll-week-picker">
        <a class="btn gray" href="?start=<?= $prevWeek ?>#payroll" aria-label="View previous week">&larr; Previous</a>
        <div class="payroll-week-label">
            <span class="payroll-week-caption">Pay period</span>
            <strong><?= htmlspecialchars($label) ?></strong>
        </div>
        <a class="btn gray" href="?start=<?= $nextWeek ?>#payroll" aria-label="View next week">Next &rarr;</a>
    </div>
    <div class="payroll-toolbar-actions">
        <a class="btn gray" href="?start=<?= $thisWeek ?>#payroll">This week</a>
        <button type="button" onclick="printPayroll()">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><path d="M6 14h12v8H6z"/></svg>
            Print summary
        </button>
    </div>
</div>

<div class="panel payroll-panel">
    <div class="panel-head payroll-table-head">
        <div>
            <h3>Employee payroll</h3>
            <span class="small">Weekly breakdown of hours, earnings, deductions, and take-home pay.</span>
        </div>
        <span class="payroll-employee-count"><?= count($rows) ?> employee<?= count($rows) === 1 ? '' : 's' ?></span>
    </div>
    <div class="table-wrap payroll-table-wrap">
    <table class="payroll-table">
        <tr>
            <th>Employee</th>
            <th>Total hours</th>
            <th>Rate/hr</th>
            <th>Gross pay</th>
            <th>Deductions</th>
            <th>Net pay</th>
            <th class="no-print">Payslip</th>
        </tr>
        <?php foreach ($rows as $r): ?>
        <tr>
            <td>
                <div class="payroll-employee">
                    <span class="avatar"><?= htmlspecialchars(initials($r['name'])) ?></span>
                    <div>
                        <strong><?= htmlspecialchars($r['name']) ?></strong>
                        <span><?= empCode($r['id']) ?><?php if ($r['status'] === 'inactive'): ?> &middot; Inactive<?php endif; ?></span>
                        <?php if ($r['open_count'] > 0): ?><span class="payroll-open-note"><?= (int)$r['open_count'] ?> open shift<?= (int)$r['open_count'] === 1 ? '' : 's' ?> not included</span><?php endif; ?>
                    </div>
                </div>
            </td>
            <td class="payroll-number"><?= number_format($r['hours'], 2) ?> <span>hrs</span></td>
            <td class="payroll-number"><?= peso($r['hourly_rate']) ?><span>/ hr</span></td>
            <td class="payroll-number"><?= peso($r['gross']) ?></td>
            <td class="payroll-number ded"><?= $r['ded'] > 0 ? '-' . peso($r['ded']) : peso(0) ?></td>
            <td class="payroll-number net <?= $r['net'] < 0 ? 'negative' : '' ?>"><?= peso($r['net']) ?></td>
            <td class="no-print"><a class="btn sm gray" href="payslip.php?employee_id=<?= $r['id'] ?>&amp;start=<?= $weekStart->format('Y-m-d') ?>">View</a></td>
        </tr>
        <?php endforeach; ?>
        <tr class="total">
            <td>TOTAL</td>
            <td class="payroll-number"><?= number_format($tot['secs'] / 3600, 2) ?> <span>hrs</span></td>
            <td></td>
            <td class="payroll-number"><?= peso($tot['gross']) ?></td>
            <td class="payroll-number ded"><?= $tot['ded'] > 0 ? '-' . peso($tot['ded']) : peso(0) ?></td>
            <td class="payroll-number net"><?= peso($tot['net']) ?></td>
            <td class="no-print"></td>
        </tr>
    </table>
    </div>
    <?php if (!$rows): ?>
        <div class="empty payroll-empty">No payroll records for this week. Choose another week or return to the current period.</div>
    <?php endif; ?>
</div>

<div class="payroll-note">
    <strong>How this summary is calculated</strong>
    <span>Each pay period runs Monday at 8:00 AM through the following Monday at 7:59 AM (Manila time). Completed shifts are counted by clock-in time. Deductions are counted by the date they were applied. Open shifts are excluded until clock-out.</span>
</div>

<script>
// Print only the payroll section (the CSS hides the other sections while printing)
function printPayroll() {
    document.body.classList.add('print-payroll');
    window.addEventListener('afterprint', function () {
        document.body.classList.remove('print-payroll');
    }, { once: true });
    window.print();
}
</script>
</section>
