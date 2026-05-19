<?php
/**
 * KINORU DIMIS — Reports: Patient Attendance Report
 */
declare(strict_types=1);

requirePermission('view_reports');

$pageTitle    = 'Patient Report';
$pageSubtitle = 'Patient attendance and registration statistics';
$activeModule = 'reports';

$pdo = getDB();

$filterFrom = sanitize(get('date_from', date('Y-m-01')));
$filterTo   = sanitize(get('date_to',   date('Y-m-d')));

// Overall attendance stats
$attendanceStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_visits,
        SUM(CASE WHEN is_return_visit=0 THEN 1 ELSE 0 END) AS new_patients,
        SUM(CASE WHEN is_return_visit=1 THEN 1 ELSE 0 END) AS return_visits,
        SUM(CASE WHEN visit_status='Completed' THEN 1 ELSE 0 END) AS completed,
        SUM(CASE WHEN visit_status='Referred'  THEN 1 ELSE 0 END) AS referred,
        SUM(CASE WHEN visit_status='Cancelled' THEN 1 ELSE 0 END) AS cancelled,
        COUNT(DISTINCT patient_id) AS unique_patients,
        AVG(TIMESTAMPDIFF(MINUTE,arrival_time,COALESCE(completion_time,NOW()))) AS avg_visit_mins
    FROM visits
    WHERE visit_date BETWEEN :df AND :dt AND is_deleted=0
");
$attendanceStmt->execute([':df'=>$filterFrom,':dt'=>$filterTo]);
$attendance = $attendanceStmt->fetch();

// Daily breakdown
$dailyStmt = $pdo->prepare("
    SELECT visit_date,
           COUNT(*) AS total,
           SUM(CASE WHEN is_return_visit=0 THEN 1 ELSE 0 END) AS new_p,
           SUM(CASE WHEN is_return_visit=1 THEN 1 ELSE 0 END) AS return_p,
           SUM(CASE WHEN visit_status='Completed' THEN 1 ELSE 0 END) AS completed,
           SUM(CASE WHEN queue_priority=1 THEN 1 ELSE 0 END) AS emergency
    FROM visits
    WHERE visit_date BETWEEN :df AND :dt AND is_deleted=0
    GROUP BY visit_date
    ORDER BY visit_date ASC
");
$dailyStmt->execute([':df'=>$filterFrom,':dt'=>$filterTo]);
$dailyData = $dailyStmt->fetchAll();

// Gender breakdown across visits
$genderStmt = $pdo->prepare("
    SELECT p.gender, COUNT(DISTINCT v.id) AS cnt
    FROM visits v JOIN patients p ON p.id=v.patient_id
    WHERE v.visit_date BETWEEN :df AND :dt AND v.is_deleted=0
    GROUP BY p.gender
");
$genderStmt->execute([':df'=>$filterFrom,':dt'=>$filterTo]);
$genderData = $genderStmt->fetchAll();

// Age group breakdown
$ageGroupStmt = $pdo->prepare("
    SELECT
        SUM(CASE WHEN TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) < 5  THEN 1 ELSE 0 END) AS under5,
        SUM(CASE WHEN TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) BETWEEN 5 AND 17 THEN 1 ELSE 0 END) AS age5_17,
        SUM(CASE WHEN TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) BETWEEN 18 AND 59 THEN 1 ELSE 0 END) AS adult,
        SUM(CASE WHEN TIMESTAMPDIFF(YEAR,p.date_of_birth,CURDATE()) >= 60 THEN 1 ELSE 0 END) AS elderly
    FROM visits v JOIN patients p ON p.id=v.patient_id
    WHERE v.visit_date BETWEEN :df AND :dt AND v.is_deleted=0
");
$ageGroupStmt->execute([':df'=>$filterFrom,':dt'=>$filterTo]);
$ageGroups = $ageGroupStmt->fetch();

// Visit type breakdown
$visitTypeStmt = $pdo->prepare("
    SELECT visit_type, COUNT(*) AS cnt
    FROM visits
    WHERE visit_date BETWEEN :df AND :dt AND is_deleted=0
    GROUP BY visit_type ORDER BY cnt DESC
");
$visitTypeStmt->execute([':df'=>$filterFrom,':dt'=>$filterTo]);
$visitTypes = $visitTypeStmt->fetchAll();

// Payment mode breakdown
$paymentStmt = $pdo->prepare("
    SELECT payment_mode, COUNT(*) AS cnt
    FROM visits
    WHERE visit_date BETWEEN :df AND :dt AND is_deleted=0
    GROUP BY payment_mode ORDER BY cnt DESC
");
$paymentStmt->execute([':df'=>$filterFrom,':dt'=>$filterTo]);
$paymentModes = $paymentStmt->fetchAll();

// Chart data for daily trend
$chartLabels = array_map(fn($d) => date('d M', strtotime($d['visit_date'])), $dailyData);
$chartNew    = array_map(fn($d) => (int)$d['new_p'], $dailyData);
$chartReturn = array_map(fn($d) => (int)$d['return_p'], $dailyData);

include VIEWS_PATH . '/layouts/header.php';
include VIEWS_PATH . '/layouts/sidebar.php';
?>
<div class="app-topbar"><?php include VIEWS_PATH . '/layouts/topbar.php'; ?></div>
<main class="app-main">

<!-- Controls -->
<div class="card mb-4 no-print">
  <div class="card-body">
    <form method="GET" action="<?= APP_URL ?>/index.php">
      <input type="hidden" name="module" value="reports">
      <input type="hidden" name="action" value="patients">
      <div class="row g-3 align-items-end">
        <div class="col-md-4">
          <label class="form-label">From Date</label>
          <input type="date" class="form-control" name="date_from" value="<?= e($filterFrom) ?>">
        </div>
        <div class="col-md-4">
          <label class="form-label">To Date</label>
          <input type="date" class="form-control" name="date_to" value="<?= e($filterTo) ?>">
        </div>
        <div class="col-md-4 d-flex gap-2">
          <button type="submit" class="btn btn-primary flex-fill">
            <i class="bi bi-people me-1"></i>Generate Report
          </button>
          <button onclick="window.print()" type="button" class="btn btn-outline-secondary">
            <i class="bi bi-printer"></i>
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- Report Header -->
<div style="background:linear-gradient(135deg,var(--deep-navy),var(--royal-blue));border-radius:var(--radius-md);padding:22px 28px;margin-bottom:24px;color:#fff">
  <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:12px">
    <div>
      <div style="font-family:'Plus Jakarta Sans',sans-serif;font-size:20px;font-weight:800">Patient Attendance Report</div>
      <div style="opacity:.8;margin-top:4px"><?= APP_NAME ?> — Meru County Health Services</div>
    </div>
    <div style="text-align:right">
      <div style="font-family:'Plus Jakarta Sans',sans-serif;font-size:16px;font-weight:700">
        <?= date('d M Y',strtotime($filterFrom)) ?> – <?= date('d M Y',strtotime($filterTo)) ?>
      </div>
      <div style="font-size:12px;opacity:.7">Generated: <?= date('d M Y, H:i') ?></div>
    </div>
  </div>
</div>

<!-- Summary Stats -->
<div class="row g-3 mb-4">
  <?php
  $statCards = [
    ['label'=>'Total Visits',    'value'=>number_format((int)$attendance['total_visits']),   'color'=>'bg-grad-navy',   'icon'=>'bi-calendar-check'],
    ['label'=>'Unique Patients', 'value'=>number_format((int)$attendance['unique_patients']),'color'=>'bg-grad-blue',   'icon'=>'bi-people'],
    ['label'=>'New Patients',    'value'=>number_format((int)$attendance['new_patients']),   'color'=>'bg-grad-steel',  'icon'=>'bi-person-plus'],
    ['label'=>'Return Visits',   'value'=>number_format((int)$attendance['return_visits']),  'color'=>'bg-grad-cyan',   'icon'=>'bi-arrow-repeat'],
    ['label'=>'Completed',       'value'=>number_format((int)$attendance['completed']),      'color'=>'bg-grad-teal',   'icon'=>'bi-check-circle'],
    ['label'=>'Referred',        'value'=>number_format((int)$attendance['referred']),       'color'=>'bg-grad-warning','icon'=>'bi-signpost-split'],
  ];
  foreach ($statCards as $sc): ?>
    <div class="col-6 col-md-4 col-xl-2">
      <div class="card stat-card <?= $sc['color'] ?> p-3">
        <div class="stat-icon mb-2"><i class="bi <?= $sc['icon'] ?>" style="color:#fff;font-size:20px"></i></div>
        <div class="stat-value"><?= $sc['value'] ?></div>
        <div class="stat-label"><?= $sc['label'] ?></div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<!-- Charts Row -->
<div class="row g-4 mb-4">
  <!-- Daily Trend -->
  <div class="col-lg-8">
    <div class="card">
      <div class="card-header"><i class="bi bi-graph-up me-2 text-royal"></i>Daily Patient Trend</div>
      <div class="card-body">
        <div class="chart-wrapper" style="height:220px">
          <canvas id="dailyTrendChart"></canvas>
        </div>
      </div>
    </div>
  </div>

  <!-- Breakdowns -->
  <div class="col-lg-4">
    <div class="card mb-3">
      <div class="card-header"><i class="bi bi-gender-ambiguous me-2 text-royal"></i>By Gender</div>
      <div class="card-body">
        <?php
        $gTotal = array_sum(array_column($genderData,'cnt'));
        foreach ($genderData as $gd):
          $pct   = $gTotal>0 ? round(($gd['cnt']/$gTotal)*100) : 0;
          $color = $gd['gender']==='Male' ? 'var(--royal-blue)' : 'var(--dusty-cyan)';
        ?>
          <div style="margin-bottom:10px">
            <div style="display:flex;justify-content:space-between;font-size:13px;margin-bottom:3px">
              <span style="font-weight:600"><?= e($gd['gender']) ?></span>
              <span><?= number_format($gd['cnt']) ?> (<?= $pct ?>%)</span>
            </div>
            <div style="height:7px;border-radius:7px;background:var(--border-light)">
              <div style="height:100%;border-radius:7px;background:<?= $color ?>;width:<?= $pct ?>%"></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><i class="bi bi-people me-2 text-royal"></i>By Age Group</div>
      <div class="card-body">
        <?php
        $ageGroups2 = [
          'Under 5'  => (int)$ageGroups['under5'],
          '5–17 yrs' => (int)$ageGroups['age5_17'],
          '18–59 yrs'=> (int)$ageGroups['adult'],
          '60+ yrs'  => (int)$ageGroups['elderly'],
        ];
        $ageTot = array_sum($ageGroups2);
        $agePalette = ['var(--royal-blue)','var(--steel-blue)','var(--dusty-cyan)','var(--muted-aqua)'];
        $ai = 0;
        foreach ($ageGroups2 as $label => $val):
          $pct = $ageTot>0 ? round(($val/$ageTot)*100) : 0;
          $color = $agePalette[$ai++];
        ?>
          <div style="margin-bottom:10px">
            <div style="display:flex;justify-content:space-between;font-size:13px;margin-bottom:3px">
              <span style="font-weight:600"><?= $label ?></span>
              <span><?= number_format($val) ?> (<?= $pct ?>%)</span>
            </div>
            <div style="height:7px;border-radius:7px;background:var(--border-light)">
              <div style="height:100%;border-radius:7px;background:<?= $color ?>;width:<?= $pct ?>%"></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<!-- Visit Types & Payment -->
<div class="row g-4 mb-4">
  <div class="col-md-6">
    <div class="card">
      <div class="card-header"><i class="bi bi-clipboard me-2 text-royal"></i>Visit Types</div>
      <div class="card-body p-0">
        <table class="table-kinoru" style="font-size:13px">
          <thead>
            <tr><th>Visit Type</th><th style="text-align:center">Count</th><th style="text-align:right">%</th></tr>
          </thead>
          <tbody>
            <?php $vtTotal = array_sum(array_column($visitTypes,'cnt')); ?>
            <?php foreach ($visitTypes as $vt): ?>
              <tr>
                <td style="font-weight:600"><?= e($vt['visit_type']) ?></td>
                <td style="text-align:center"><?= number_format($vt['cnt']) ?></td>
                <td style="text-align:right;color:var(--text-muted)">
                  <?= $vtTotal>0 ? round(($vt['cnt']/$vtTotal)*100) : 0 ?>%
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="col-md-6">
    <div class="card">
      <div class="card-header"><i class="bi bi-credit-card me-2 text-royal"></i>Payment Modes</div>
      <div class="card-body p-0">
        <table class="table-kinoru" style="font-size:13px">
          <thead>
            <tr><th>Payment Mode</th><th style="text-align:center">Count</th><th style="text-align:right">%</th></tr>
          </thead>
          <tbody>
            <?php $pmTotal = array_sum(array_column($paymentModes,'cnt')); ?>
            <?php foreach ($paymentModes as $pm): ?>
              <tr>
                <td style="font-weight:600"><?= e($pm['payment_mode']) ?></td>
                <td style="text-align:center"><?= number_format($pm['cnt']) ?></td>
                <td style="text-align:right;color:var(--text-muted)">
                  <?= $pmTotal>0 ? round(($pm['cnt']/$pmTotal)*100) : 0 ?>%
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- Daily Breakdown Table -->
<?php if (!empty($dailyData)): ?>
<div class="card">
  <div class="card-header"><i class="bi bi-calendar3 me-2 text-royal"></i>Daily Breakdown</div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table-kinoru" style="font-size:13px">
        <thead>
          <tr>
            <th>Date</th>
            <th>Day</th>
            <th style="text-align:center">Total</th>
            <th style="text-align:center">New</th>
            <th style="text-align:center">Return</th>
            <th style="text-align:center">Completed</th>
            <th style="text-align:center">Emergency</th>
          </tr>
        </thead>
        <tbody>
          <?php
          $maxDaily = max(array_column($dailyData,'total'));
          foreach ($dailyData as $day):
            $barPct = $maxDaily>0 ? round(($day['total']/$maxDaily)*50) : 0;
          ?>
            <tr>
              <td style="font-weight:600"><?= formatDate($day['visit_date']) ?></td>
              <td style="color:var(--text-secondary)"><?= date('l',strtotime($day['visit_date'])) ?></td>
              <td style="text-align:center">
                <span style="font-weight:800;font-size:15px;color:var(--royal-blue)"><?= $day['total'] ?></span>
              </td>
              <td style="text-align:center;color:var(--success-acc);font-weight:600"><?= $day['new_p'] ?></td>
              <td style="text-align:center;color:var(--text-secondary)"><?= $day['return_p'] ?></td>
              <td style="text-align:center;color:var(--success-acc)"><?= $day['completed'] ?></td>
              <td style="text-align:center">
                <?php if ($day['emergency'] > 0): ?>
                  <span class="badge bg-danger"><?= $day['emergency'] ?></span>
                <?php else: ?>
                  <span style="color:var(--text-muted)">—</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot>
          <tr style="background:var(--soft-white);font-weight:700">
            <td colspan="2">TOTALS</td>
            <td style="text-align:center"><?= array_sum(array_column($dailyData,'total')) ?></td>
            <td style="text-align:center;color:var(--success-acc)"><?= array_sum(array_column($dailyData,'new_p')) ?></td>
            <td style="text-align:center"><?= array_sum(array_column($dailyData,'return_p')) ?></td>
            <td style="text-align:center"><?= array_sum(array_column($dailyData,'completed')) ?></td>
            <td style="text-align:center"><?= array_sum(array_column($dailyData,'emergency')) ?></td>
          </tr>
        </tfoot>
      </table>
    </div>
  </div>
</div>
<?php endif; ?>

</main>

<?php
$labelsJson  = json_encode($chartLabels);
$newJson     = json_encode($chartNew);
$returnJson  = json_encode($chartReturn);
$extraScripts = <<<JS
<script>
(function(){
  const ctx = document.getElementById('dailyTrendChart');
  if (!ctx) return;
  new Chart(ctx, {
    type: 'bar',
    data: {
      labels: {$labelsJson},
      datasets: [
        {
          label: 'New Patients',
          data: {$newJson},
          backgroundColor: 'rgba(10,65,116,.7)',
          borderRadius: 4,
          borderSkipped: false,
        },
        {
          label: 'Return Visits',
          data: {$returnJson},
          backgroundColor: 'rgba(78,142,162,.5)',
          borderRadius: 4,
          borderSkipped: false,
        }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: { position: 'top', labels: { font: { size: 11 } } }
      },
      scales: {
        x: { stacked: true, ticks: { font: { size: 10 }, maxRotation: 45 }, grid: { display: false } },
        y: { stacked: true, beginAtZero: true, ticks: { font: { size: 11 } }, grid: { color: 'rgba(0,0,0,.05)' } }
      }
    }
  });
})();
</script>
JS;
include VIEWS_PATH . '/layouts/footer.php';
