<?php
/*
 * Section: Overview (stats, who is clocked in, quick actions)
 * Included by admin/dashboard.php.
 */
$currentlyClockedIn = $pdo->query("
    SELECT e.id, e.name, a.clock_in
    FROM attendance_logs a
    JOIN employees e ON e.id = a.employee_id
    WHERE a.clock_out IS NULL
    ORDER BY a.clock_in ASC
")->fetchAll();
$clockedIn = count($currentlyClockedIn);
$activeEmp = (int)$pdo->query("SELECT COUNT(*) FROM employees WHERE status = 'active'")->fetchColumn();
$dedToday  = (float)$pdo->query("SELECT COALESCE(SUM(amount), 0) FROM deductions WHERE DATE(created_at) = CURDATE()")->fetchColumn();
$currentPayPeriod = weekRange();
$secsWeekStmt = $pdo->prepare("
    SELECT COALESCE(SUM(TIMESTAMPDIFF(SECOND, clock_in, clock_out)), 0)
    FROM attendance_logs
    WHERE clock_out IS NOT NULL AND clock_in >= ? AND clock_in < ?
");
$secsWeekStmt->execute([$currentPayPeriod['startStr'], $currentPayPeriod['endStr']]);
$secsWeek = (int)$secsWeekStmt->fetchColumn();
$today = date('Y-m-d');
$tomorrow = date('Y-m-d', strtotime($today . ' +1 day'));
$lateCutoff = $today . ' 10:00:00';
$selectedAttendanceDate = validDate($_GET['attendance_date'] ?? '', $today);
if ($selectedAttendanceDate > $today) {
    $selectedAttendanceDate = $today;
}
$selectedAttendanceWeek = calendarWeekRange($selectedAttendanceDate);
$previousAttendanceDate = date('Y-m-d', strtotime($selectedAttendanceDate . ' -1 day'));
$nextAttendanceDate = date('Y-m-d', strtotime($selectedAttendanceDate . ' +1 day'));
$selectedAttendanceTomorrow = date('Y-m-d', strtotime($selectedAttendanceDate . ' +1 day'));
$isSelectedAttendanceToday = $selectedAttendanceDate === $today;
$attendanceFlash = getFlash('overview');

$salaryTrendCurrentWeek = weekRange();
$salaryTrendLastWeekDate = validDate($_GET['salary_week'] ?? '', $salaryTrendCurrentWeek['key']);
$salaryTrendLastWeek = weekRange($salaryTrendLastWeekDate);
if ($salaryTrendLastWeek['key'] > $salaryTrendCurrentWeek['key']) {
    $salaryTrendLastWeek = $salaryTrendCurrentWeek;
}
$salaryTrendWeeks = 8;
$salaryTrendFirstWeek = (clone $salaryTrendLastWeek['start'])->modify('-' . ($salaryTrendWeeks - 1) . ' weeks');
$salaryTrendEnd = $salaryTrendLastWeek['endStr'];
$salaryTrendPreviousWeekStart = (clone $salaryTrendLastWeek['start'])->modify('-1 week');
$salaryTrendNextWeekStart = (clone $salaryTrendLastWeek['start'])->modify('+1 week');
$salaryTrendIsCurrent = $salaryTrendLastWeek['key'] === $salaryTrendCurrentWeek['key'];
$salaryTrendRangeLabel = $salaryTrendFirstWeek->format('M j, Y g:i A') . ' - '
    . (clone $salaryTrendLastWeek['end'])->modify('-1 second')->format('M j, Y g:i A');
$salaryTrendPreviousUrl = 'dashboard.php?' . http_build_query([
    'salary_week' => $salaryTrendPreviousWeekStart->format('Y-m-d'),
]) . '#overview';
$salaryTrendNextUrl = 'dashboard.php?' . http_build_query([
    'salary_week' => $salaryTrendNextWeekStart->format('Y-m-d'),
]) . '#overview';
$salaryTrendCurrentUrl = 'dashboard.php#overview';
$salaryTrendWeekStarts = [];
$salaryTrendWeekLabels = [];
$salaryTrendWeekDate = clone $salaryTrendFirstWeek;
for ($weekIndex = 0; $weekIndex < $salaryTrendWeeks; $weekIndex++) {
    $weekEnd = (clone $salaryTrendWeekDate)->modify('+7 days -1 second');
    $salaryTrendWeekStarts[] = $salaryTrendWeekDate->format('Y-m-d');
    $salaryTrendWeekLabels[] = $salaryTrendWeekDate->format('M j gA') . ' - ' . $weekEnd->format('M j gA');
    $salaryTrendWeekDate->modify('+1 week');
}

$salaryEmployees = $pdo->query("
    SELECT id, name, hourly_rate
    FROM employees
    WHERE status = 'active'
    ORDER BY name
")->fetchAll();
$salaryWorkedSeconds = [];
$stmt = $pdo->prepare("
    SELECT employee_id,
           DATE_FORMAT(DATE_SUB(DATE_SUB(clock_in, INTERVAL 8 HOUR), INTERVAL WEEKDAY(DATE_SUB(clock_in, INTERVAL 8 HOUR)) DAY), '%Y-%m-%d') AS week_start,
           SUM(TIMESTAMPDIFF(SECOND, clock_in, clock_out)) AS worked_seconds
    FROM attendance_logs
    WHERE clock_out IS NOT NULL AND clock_in >= ? AND clock_in < ?
    GROUP BY employee_id, week_start
");
$stmt->execute([$salaryTrendFirstWeek->format('Y-m-d H:i:s'), $salaryTrendEnd]);
foreach ($stmt->fetchAll() as $row) {
    $salaryWorkedSeconds[(int)$row['employee_id']][$row['week_start']] = (int)$row['worked_seconds'];
}

$salaryDeductions = [];
$stmt = $pdo->prepare("
    SELECT employee_id,
           DATE_FORMAT(DATE_SUB(DATE_SUB(created_at, INTERVAL 8 HOUR), INTERVAL WEEKDAY(DATE_SUB(created_at, INTERVAL 8 HOUR)) DAY), '%Y-%m-%d') AS week_start,
           SUM(amount) AS total_deductions
    FROM deductions
    WHERE created_at >= ? AND created_at < ?
    GROUP BY employee_id, week_start
");
$stmt->execute([$salaryTrendFirstWeek->format('Y-m-d H:i:s'), $salaryTrendEnd]);
foreach ($stmt->fetchAll() as $row) {
    $salaryDeductions[(int)$row['employee_id']][$row['week_start']] = (float)$row['total_deductions'];
}

$salaryTrendColors = ['#ce2029', '#2563eb', '#16845b', '#a855f7', '#d97706', '#0891b2', '#be185d', '#4b5563'];
$salaryTrendDatasets = [];
foreach ($salaryEmployees as $index => $employee) {
    $employeeId = (int)$employee['id'];
    $employeeWeeklyPay = [];
    foreach ($salaryTrendWeekStarts as $weekStart) {
        $gross = computePay($salaryWorkedSeconds[$employeeId][$weekStart] ?? 0, (float)$employee['hourly_rate']);
        $deductions = $salaryDeductions[$employeeId][$weekStart] ?? 0;
        $employeeWeeklyPay[] = round($gross - $deductions, 2);
    }
    $color = $salaryTrendColors[$index % count($salaryTrendColors)];
    $salaryTrendDatasets[] = [
        'label' => $employee['name'],
        'data' => $employeeWeeklyPay,
        'borderColor' => $color,
        'backgroundColor' => $color,
        'pointBackgroundColor' => $color,
    ];
}
$salaryTrendChartData = json_encode([
    'labels' => $salaryTrendWeekLabels,
    'datasets' => $salaryTrendDatasets,
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

// Keep late statuses in the database, and retain manual absences unless the employee clocked in.
$pdo->prepare("
    DELETE s FROM daily_attendance_status s
    JOIN attendance_logs a ON a.employee_id = s.employee_id
    WHERE s.attendance_date = ?
      AND a.clock_in >= ? AND a.clock_in < ?
      AND a.clock_in < ?
")->execute([$today, $today . ' 00:00:00', $tomorrow . ' 00:00:00', $lateCutoff]);

if (date('H:i:s') >= '10:00:00') {
    $pdo->prepare("
        INSERT INTO daily_attendance_status
            (employee_id, attendance_date, status, marked_by, created_at, updated_at)
        SELECT e.id, ?, 'late', NULL, NOW(), NOW()
        FROM employees e
        JOIN (
            SELECT employee_id, MIN(clock_in) AS first_clock_in
            FROM attendance_logs
            WHERE clock_in >= ? AND clock_in < ?
            GROUP BY employee_id
        ) a ON a.employee_id = e.id
        WHERE e.status = 'active' AND a.first_clock_in >= ?
        ON DUPLICATE KEY UPDATE status = 'late', marked_by = NULL, updated_at = NOW()
    ")->execute([$today, $today . ' 00:00:00', $tomorrow . ' 00:00:00', $lateCutoff]);

    $pdo->prepare("
        INSERT INTO daily_attendance_status
            (employee_id, attendance_date, status, marked_by, created_at, updated_at)
        SELECT e.id, ?, 'late', NULL, NOW(), NOW()
        FROM employees e
        WHERE e.status = 'active'
          AND NOT EXISTS (
              SELECT 1 FROM attendance_logs a
              WHERE a.employee_id = e.id AND a.clock_in >= ? AND a.clock_in < ?
          )
          AND NOT EXISTS (
              SELECT 1 FROM daily_attendance_status s
              WHERE s.employee_id = e.id AND s.attendance_date = ? AND s.status = 'absent'
          )
        ON DUPLICATE KEY UPDATE status = 'late', marked_by = NULL, updated_at = NOW()
    ")->execute([$today, $today . ' 00:00:00', $tomorrow . ' 00:00:00', $today]);
}

$stmt = $pdo->prepare("
    SELECT e.id, e.name, s.status AS saved_status,
           (
               SELECT MIN(a.clock_in)
               FROM attendance_logs a
               WHERE a.employee_id = e.id AND a.clock_in >= ? AND a.clock_in < ?
           ) AS first_clock_in
    FROM employees e
    LEFT JOIN daily_attendance_status s
      ON s.employee_id = e.id AND s.attendance_date = ?
    WHERE e.status = 'active'
    ORDER BY e.name
");
$stmt->execute([
    $selectedAttendanceDate . ' 00:00:00',
    $selectedAttendanceTomorrow . ' 00:00:00',
    $selectedAttendanceDate
]);
$dailyEmployees = $stmt->fetchAll();
$attendanceCounts = ['on_time' => 0, 'late' => 0, 'absent' => 0, 'pending' => 0];
$selectedCutoff = $selectedAttendanceDate . ' 10:00:00';
$pastCutoff = $selectedAttendanceDate < $today || date('H:i:s') >= '10:00:00';
foreach ($dailyEmployees as &$employee) {
    if ($employee['first_clock_in'] !== null) {
        $employee['daily_status'] = $employee['first_clock_in'] >= $selectedCutoff ? 'late' : 'on_time';
    } elseif ($employee['saved_status'] === 'absent') {
        $employee['daily_status'] = 'absent';
    } elseif ($employee['saved_status'] === 'late' || $pastCutoff) {
        $employee['daily_status'] = 'late';
    } else {
        $employee['daily_status'] = 'pending';
    }
    $attendanceCounts[$employee['daily_status']]++;
}
unset($employee);

$absenceOptions = array_filter($dailyEmployees, function ($employee) {
    return $employee['first_clock_in'] === null && $employee['daily_status'] !== 'absent';
});
$attendanceDays = [];
$day = clone $selectedAttendanceWeek['start'];
$lastSelectableDay = min($selectedAttendanceWeek['end']->format('Y-m-d'), $tomorrow);
while ($day->format('Y-m-d') < $lastSelectableDay) {
    $dayValue = $day->format('Y-m-d');
    $attendanceDays[] = [
        'date' => $dayValue,
        'weekday' => $day->format('D'),
        'day' => $day->format('j'),
        'selected' => $dayValue === $selectedAttendanceDate,
        'today' => $dayValue === $today,
    ];
    $day->modify('+1 day');
}
$statusLabels = [
    'on_time' => 'On time',
    'late' => 'Late',
    'absent' => 'Absent',
    'pending' => 'Not yet due',
];
$statusColors = [
    'on_time' => '#2f855a',
    'late' => '#ce2029',
    'absent' => '#7f1d1d',
    'pending' => '#a7adb7',
];
$pieStops = [];
$pieLabels = [];
$pieStart = 0;
foreach ($statusLabels as $key => $label) {
    $count = $attendanceCounts[$key];
    if ($count === 0 || $activeEmp === 0) continue;
    $percentage = $count / $activeEmp * 100;
    $pieEnd = $pieStart + $percentage;
    $pieStops[] = $statusColors[$key] . ' ' . $pieStart . '% ' . $pieEnd . '%';
    $midAngle = (($pieStart + $pieEnd) / 2 * 3.6) - 90;
    $labelRadius = 39;
    $pieLabels[] = [
        'text' => (int)round($percentage) . '%',
        'left' => 50 + cos(deg2rad($midAngle)) * $labelRadius,
        'top' => 50 + sin(deg2rad($midAngle)) * $labelRadius,
        'color' => $key === 'pending' ? '#29313d' : '#fff',
    ];
    $pieStart = $pieEnd;
}
$pieBackground = $pieStops ? 'conic-gradient(' . implode(', ', $pieStops) . ')' : '#e5e7eb';
$secondsUntilCutoff = strtotime($today . ' 10:00:00') - time();

?>

<!-- Overview Section -->
<section id="overview" class="page-section">
    <div class="page-head">
        <span class="eyebrow">Dashboard</span>
        <h1>Overview</h1>
        <p>Welcome, admin! Here is what is happening today.</p>
    </div>

<div class="stats">
    <div class="stat">
        <span class="label">Clocked in now</span>
        <span class="value"><?= $clockedIn ?> <small>/ <?= $activeEmp ?> active</small></span>
    </div>
    <div class="stat">
        <span class="label">Active employees</span>
        <span class="value"><?= $activeEmp ?></span>
    </div>
    <div class="stat">
        <span class="label">Deductions today</span>
        <span class="value red">₱<?= number_format($dedToday, 2) ?></span>
    </div>
    <div class="stat">
        <span class="label">Hours this week</span>
        <span class="value green"><?= number_format($secsWeek / 3600, 2) ?></span>
    </div>
</div>

<?php if ($attendanceFlash): ?>
    <div class="msg <?= htmlspecialchars($attendanceFlash['type']) ?>"><?= htmlspecialchars($attendanceFlash['msg']) ?></div>
<?php endif; ?>

<div class="attendance-overview">
    <div class="panel">
        <div class="panel-head">
            <div>
                <h3>Attendance for <?= htmlspecialchars(date('F j, Y', strtotime($selectedAttendanceDate))) ?></h3>
                <span class="small">Browse past attendance by date. Employees without a clock-in are marked late at 10:00 AM.</span>
            </div>
        </div>
        <div class="attendance-date-controls">
            <a class="attendance-date-step" href="dashboard.php?<?= http_build_query(['attendance_date' => $previousAttendanceDate]) ?>#overview" aria-label="Previous day">&larr;</a>
            <form method="GET" action="dashboard.php#overview">
                <label for="attendance_date">Select date</label>
                <input type="date" name="attendance_date" id="attendance_date" value="<?= htmlspecialchars($selectedAttendanceDate) ?>" max="<?= htmlspecialchars($today) ?>">
                <button type="submit" class="sm">Show day</button>
            </form>
            <?php if ($selectedAttendanceDate < $today): ?>
                <a class="attendance-date-step" href="dashboard.php?<?= http_build_query(['attendance_date' => $nextAttendanceDate]) ?>#overview" aria-label="Next day">&rarr;</a>
            <?php else: ?>
                <span class="attendance-date-step disabled" aria-disabled="true">&rarr;</span>
            <?php endif; ?>
            <a class="btn sm gray attendance-today-link" href="dashboard.php#overview">Today</a>
        </div>
        <div class="attendance-week-label"><?= htmlspecialchars($selectedAttendanceWeek['label']) ?></div>
        <nav class="attendance-day-picker" aria-label="Select an attendance day in this week">
            <?php foreach ($attendanceDays as $attendanceDay):
                $dayUrl = 'dashboard.php?' . http_build_query(['attendance_date' => $attendanceDay['date']]) . '#overview';
            ?>
                <a class="attendance-day-option <?= $attendanceDay['selected'] ? 'selected' : '' ?>"
                   href="<?= htmlspecialchars($dayUrl, ENT_QUOTES) ?>"
                   <?= $attendanceDay['selected'] ? 'aria-current="date"' : '' ?>>
                    <span><?= htmlspecialchars($attendanceDay['weekday']) ?></span>
                    <strong><?= htmlspecialchars($attendanceDay['day']) ?></strong>
                    <?php if ($attendanceDay['today']): ?><small>Today</small><?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="attendance-chart">
            <div class="attendance-pie" role="img"
                 aria-label="Attendance for <?= htmlspecialchars(date('F j, Y', strtotime($selectedAttendanceDate))) ?>: <?php foreach ($statusLabels as $key => $label): ?><?= $attendanceCounts[$key] ?> <?= htmlspecialchars($label) ?> (<?= $activeEmp > 0 ? (int)round($attendanceCounts[$key] / $activeEmp * 100) : 0 ?> percent), <?php endforeach; ?>"
                 style="background: <?= htmlspecialchars($pieBackground, ENT_QUOTES) ?>">
                <div class="attendance-pie-center">
                    <strong><?= $activeEmp ?></strong>
                    <span>active employees</span>
                </div>
                <?php foreach ($pieLabels as $pieLabel): ?>
                    <span class="attendance-pie-label" aria-hidden="true"
                          style="left: <?= number_format($pieLabel['left'], 2, '.', '') ?>%; top: <?= number_format($pieLabel['top'], 2, '.', '') ?>%; color: <?= $pieLabel['color'] ?>"><?= $pieLabel['text'] ?></span>
                <?php endforeach; ?>
            </div>
            <div class="attendance-legend">
                <?php foreach ($statusLabels as $key => $label): ?>
                    <div class="attendance-legend-item">
                        <span class="attendance-legend-label">
                            <span class="attendance-dot" style="background: <?= $statusColors[$key] ?>"></span>
                            <?= htmlspecialchars($label) ?>
                        </span>
                        <strong><?= $attendanceCounts[$key] ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="panel salary-trend-panel">
        <div class="panel-head salary-trend-head">
            <div>
                <h3>Weekly salary comparison</h3>
                <span class="small">Estimated take-home pay by active employee &middot; <?= htmlspecialchars($salaryTrendRangeLabel) ?></span>
            </div>
            <nav class="salary-trend-navigation" aria-label="Salary comparison date range">
                <a class="btn gray sm" href="<?= htmlspecialchars($salaryTrendPreviousUrl, ENT_QUOTES) ?>" aria-label="Previous week">&larr; Previous</a>
                <?php if (!$salaryTrendIsCurrent): ?>
                    <a class="btn gray sm" href="<?= htmlspecialchars($salaryTrendNextUrl, ENT_QUOTES) ?>" aria-label="Next week">Next &rarr;</a>
                    <a class="btn sm" href="<?= htmlspecialchars($salaryTrendCurrentUrl, ENT_QUOTES) ?>">Current weeks</a>
                <?php else: ?>
                    <span class="btn gray sm disabled" aria-disabled="true">Next &rarr;</span>
                    <span class="btn sm disabled" aria-disabled="true">Current weeks</span>
                <?php endif; ?>
            </nav>
        </div>
        <?php if ($salaryEmployees): ?>
            <div class="salary-trend-chart">
                <canvas data-salary-trend
                        data-chart="<?= htmlspecialchars($salaryTrendChartData, ENT_QUOTES, 'UTF-8') ?>"
                        aria-label="Interactive line chart comparing weekly take-home pay for active employees over the displayed date range"
                        role="img"></canvas>
            </div>
            <p class="salary-trend-note">Weeks run oldest to newest from left to right. Hover over a point for the employee’s pay; click an employee name to show or hide their line.</p>
            <p class="salary-trend-status" data-salary-trend-status role="status" aria-live="polite"></p>
        <?php else: ?>
            <div class="panel-body empty">No active employees to compare.</div>
        <?php endif; ?>
    </div>
</div>

<div class="panel">
    <div class="panel-head">
        <div>
            <h3>Mark an employee absent</h3>
            <span class="small">Only active employees who have not clocked in today can be marked absent.</span>
        </div>
    </div>
    <?php if (!$isSelectedAttendanceToday): ?>
        <div class="panel-body empty">Absence marking is only available for today. The selected date is for reviewing past attendance.</div>
    <?php elseif ($absenceOptions): ?>
    <form method="POST" class="panel-body form-row">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="mark_absent">
        <select name="employee_id" aria-label="Employee to mark absent" required>
            <option value="">Select employee</option>
            <?php foreach ($absenceOptions as $employee): ?>
                <option value="<?= (int)$employee['id'] ?>"><?= htmlspecialchars($employee['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="sm">Mark absent</button>
    </form>
    <?php else: ?>
        <div class="panel-body empty">All active employees have clocked in or already have an absence mark.</div>
    <?php endif; ?>
</div>

<div class="panel">
    <div class="panel-head">
        <div>
            <h3>Employee status for <?= htmlspecialchars(date('F j, Y', strtotime($selectedAttendanceDate))) ?></h3>
            <span class="small">Employees are on time if their first clock-in is before 10:00 AM.</span>
        </div>
    </div>
    <?php if ($dailyEmployees): ?>
    <div class="table-wrap">
        <table>
            <tr><th>Employee</th><th>First clock-in</th><th>Status</th><th>Action</th></tr>
            <?php foreach ($dailyEmployees as $employee): ?>
            <tr>
                <td>
                    <div class="emp">
                        <span class="avatar"><?= htmlspecialchars(initials($employee['name'])) ?></span>
                        <?= htmlspecialchars($employee['name']) ?>
                    </div>
                </td>
                <td><?= $employee['first_clock_in'] ? htmlspecialchars(date('g:i A', strtotime($employee['first_clock_in']))) : '&mdash;' ?></td>
                <td><span class="attendance-status <?= htmlspecialchars($employee['daily_status']) ?>"><?= htmlspecialchars($statusLabels[$employee['daily_status']]) ?></span></td>
                <td>
                    <?php if ($isSelectedAttendanceToday && $employee['daily_status'] === 'absent'): ?>
                    <form method="POST" class="inline" onsubmit="return confirm('Remove the absence mark for <?= htmlspecialchars(addslashes($employee['name']), ENT_QUOTES) ?>?');">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="clear_absence">
                        <input type="hidden" name="employee_id" value="<?= (int)$employee['id'] ?>">
                        <button type="submit" class="sm gray">Undo absent</button>
                    </form>
                    <?php else: ?>
                        &mdash;
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>
    <?php else: ?>
        <div class="empty">No active employees to show.</div>
    <?php endif; ?>
</div>

<div class="panel clocked-in-panel">
    <div class="panel-head">
        <div>
            <h3>Clocked in right now</h3>
            <span class="small">Employees currently on shift</span>
        </div>
        <span class="clocked-in-count">
            <span class="clocked-in-indicator"></span>
            <?= $clockedIn ?> clocked in
        </span>
    </div>
    <?php if ($currentlyClockedIn): ?>
    <div class="clocked-in-list">
        <?php foreach ($currentlyClockedIn as $employee): ?>
            <div class="clocked-in-item">
                <span class="avatar"><?= htmlspecialchars(initials($employee['name'])) ?></span>
                <div class="clocked-in-employee">
                    <strong><?= htmlspecialchars($employee['name']) ?></strong>
                    <span><?= empCode($employee['id']) ?></span>
                </div>
                <div class="clocked-in-time">
                    <strong><?= htmlspecialchars(date('g:i A', strtotime($employee['clock_in']))) ?></strong>
                    <span>Clocked in &middot; <?= htmlspecialchars(formatDuration(time() - strtotime($employee['clock_in']))) ?></span>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <?php else: ?>
        <div class="empty">No one is clocked in right now.</div>
    <?php endif; ?>
</div>

</section>

<?php if ($secondsUntilCutoff > 0): ?>
<script>
    window.setTimeout(function () { window.location.reload(); }, <?= (int)$secondsUntilCutoff * 1000 ?>);
</script>
<?php endif; ?>
