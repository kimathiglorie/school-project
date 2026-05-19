<?php
/**
 * KINORU DIMIS — Daily Report
 */
declare(strict_types=1);

requirePermission('view_reports');

$pageTitle    = 'Daily Patient Report';
$pageSubtitle = 'Summary of today\'s dispensary activity';
$activeModule = 'reports';

$pdo = getDB();

$reportDate = sanitize(get('date', date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $reportDate)) {
    $reportDate = date('Y-m-d');
}

// ── Core visit stats ──
$visitStats = $pdo->prepare("
    SELECT
        COUNT(*) AS total_visits,
        SUM(CASE WHEN is_return_visit=0 THEN 1 ELSE 0 END) AS new_patients,
        SUM(CASE WHEN is_return_visit=1 THEN 1 ELSE 0 END) AS return_patients,
        SUM(CASE WHEN visit_status='Completed' THEN 1 ELSE 0 END) AS completed,
        SUM(CASE WHEN visit_status='Referred'  THEN 1 ELSE 0 END) AS referred,
        SUM(CASE WHEN visit_status='Cancelled' THEN 1 ELSE 0 END) AS cancelled,
        SUM(CASE WHEN queue_priority=1 THEN 1 ELSE 0 END) AS emergency,
        SUM(CASE WHEN queue_priority=2 THEN 1 ELSE 0 END) AS maternal,
        SUM(CASE WHEN queue_priority=3 THEN 1 ELSE 0 END) AS child_under5,
        SUM(CASE WHEN queue_priority=4 THEN 1 ELSE 0 END) AS elderly,
        SUM(CASE WHEN queue_priority=5 THEN 1 ELSE 0 END) AS normal,
        SUM(CASE WHEN gender='Male'   THEN 1 ELSE 0 END) AS male,
        SUM(CASE WHEN gender='Female' THEN 1 ELSE 0 END) AS female,
        AVG(TIMESTAMPDIFF(MINUTE, arrival_time, COALESCE(completion_time,NOW()))) AS avg_duration_mins
    FROM visits v
    JOIN patients p ON p.id=v.patient_id
    WHERE v.visit_date=:d AND v.is_deleted=0
");
$visitStats->execute([':d'=>$reportDate]);
$vs = $visitStats->fetch();

// ── Visit type breakdown ──
$visitTypes = $pdo->prepare("SELECT visit_type, COUNT(*) AS cnt FROM visits WHERE visit_date=:d AND is_deleted=0 GROUP BY visit_type ORDER BY cnt DESC");
$visitTypes->execute([':d'=>$reportDate]);
$visitTypes = $visitTypes->fetchAll();

// ── Hourly distribution ──
$hourly = $pdo->prepare("SELECT HOUR(arrival_time) AS hr, COUNT(*) AS cnt FROM visits WHERE visit_date=:d AND is_deleted=0 GROUP BY HOUR(arrival_time) ORDER BY hr");
$hourly->execute([':d'=>$reportDate]);
$hourlyData = array_fill(0, 24, 0);
foreach ($hourly->fetchAll() as $row) $hourlyData[(int)$row['hr']] = (int)$row['cnt'];

// ── Top diagnoses ──
$topDiag = $pdo->prepare("
    SELECT d.diagnosis_description, COUNT(*) AS cnt
    FROM diagnoses d
    JOIN consultations c ON c.id=d.consultation_id
    JOIN visits v ON v.id=c.visit_id
    WHERE v.visit_date=:d AND d.is_primary=1
    GROUP BY d.diagnosis_description
    ORDER BY cnt DESC LIMIT 10
");
$topDiag->execute([':d'=>$reportDate]);
$topDiagnoses = $topDiag->fetchAll();

// ── Lab tests performed ──
$labStats = $pdo->prepare("
    SELECT COUNT(DISTINCT lr.id) AS total_requests,
           COUNT(lri.id) AS total_tests,
           SUM(CASE WHEN lresi.is_critical=1 THEN 1 ELSE 0 END) AS critical_results
    FROM lab_requests lr
    LEFT JOIN lab_request_items lri ON lri.lab_request_id=lr.id
    LEFT JOIN lab_result_items lresi ON lresi.lab_request_item_id=lri.id
    JOIN visits v ON v.id=lr.visit_id
    WHERE v.visit_date=:d
");
$labStats->execute([':d'=>$reportDate]);
$labS = $labStats->fetch();

// ── Prescriptions & dispensing ──
$rxStats = $pdo->prepare("
    SELECT COUNT(DISTINCT pr.id) AS total_prescriptions,
           COUNT(pi2.id) AS total_items,
           SUM(pi2.quantity_dispensed) AS total_dispensed
    FROM prescriptions pr
    LEFT JOIN prescription_items pi2 ON pi2.prescription_id=pr.id
    JOIN visits v ON v.id=pr.visit_id
    WHERE v.visit_date=:d
");
$rxStats->execute([':d'=>$reportDate]);
$rxS = $rxStats->fetch();

// ── Staff performance ──
$staffStats = $pdo->prepare("
    SELECT CONCAT(s.first_name,' ',s.last_name) AS staff_name,
           r.role_name,
           COUNT(DISTINCT c.id) AS consultations
    FROM consultations c
    JOIN staff s ON s.id=c.clinician_id
    JOIN users u ON u.staff_id=s.id
    JOIN roles r ON r.id=u.role_id
    JOIN visits v ON v.id=c.visit_id
    WHERE v.visit_date=:d
    GROUP BY s.id
    ORDER BY consultations DESC
");
$staffStats->execute([':d'=>$reportDate]);
$staffPerf = $staffStats->fetchAll();

include VIEWS_PATH . '/layouts/header.php';
include VIEWS_PATH . '/layouts/sidebar.php';
?>
<div class="app-topbar"><?php include VIEWS_PATH . '/layouts/topbar.php'; ?></div>
<main class="app-main">

<!-- Report Header Controls -->
<div class="card mb-4 no-print">
  <div class="card-body">
    <form method="GET" action="<?= APP_URL ?>/index.php" class="row g-3 align-items-end">
      <input type="hidden" name="module" value="reports">
      <input type="hidden" name="action" value="daily">
      <div class="col-md-4">
        <label class="form-label">Report Date</label>
        <input type="date" class="form-control" name="date" value="<?= e($reportDate) ?>" max="<?= date('Y-m-d') ?>">
      </div>
      <div class="col-md-3">
        <button type="submit" class="btn btn-primary">
          <i class="bi bi-calendar-check me-1"></i>Generate Report
        </button>
      </div>
      <div class="col-md-5 text-end">
        <button type="button" onclick="window.print()" class="btn btn-outline-secondary">
          <i class="bi bi-printer me-1"></i>Print Report
        </button>
        <a href="<?= APP_URL ?>/index.php?module=reports&action=daily&date=<?= $reportDate ?>&export=csv"
           class="btn btn-outline-success ms-2">
          <i class="bi bi-file-earmark-spreadsheet me-1"></i>Export CSV
        </a>
      </div>
    </form>
  </div>
</div>

<!-- ── Report Header (prints) ── -->
<div style="background:linear-gradient(135deg,var(--deep-navy),var(--royal-blue));border-radius:var(--radius-md);padding:28px 32px;margin-bottom:24px;color:#fff">
  <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:16px">
    <div>
      <div style="font-family:'Plus Jakarta Sans',sans-serif;font-size:22px;font-weight:800">
        Daily Patient Report
      </div>
      <div style="font-size:15px;opacity:.8;margin-top:4px">
        <?= APP_NAME ?> — Meru County Health Services
      </div>
    </div>
    <div style="text-align:right">
      <div style="font-family:'Plus Jakarta Sans',sans-serif;font-size:28px;font-weight:800">
        <?= date('d M Y', strtotime($reportDate)) ?>
      </div>
      <div style="font-size:12px;opacity:.7">Generated: <?= date('d M Y, H:i') ?></div>
    </div>
  </div>
</div>

<!-- ── Core Stats ── -->
<div class="row g-3 mb-4">
  <?php
  $coreStats = [
    ['label'=>'Total Visits',    'value'=>(int)$vs['total_visits'],   'icon'=>'bi-calendar-check','color'=>'bg-grad-navy'],
    ['label'=>'New Patients',    'value'=>(int)$vs['new_patients'],   'icon'=>'bi-person-plus',   'color'=>'bg-grad-blue'],
    ['label'=>'Return Patients', 'value'=>(int)$vs['return_patients'],'icon'=>'bi-arrow-repeat',  'color'=>'bg-grad-steel'],
    ['label'=>'Completed',       'value'=>(int)$vs['completed'],      'icon'=>'bi-check-circle',  'color'=>'bg-grad-teal'],
    ['label'=>'Referred',        'value'=>(int)$vs['referred'],       'icon'=>'bi-signpost-split','color'=>'bg-grad-cyan'],
    ['label'=>'Emergencies',     'value'=>(int)$vs['emergency'],      'icon'=>'bi-exclamation-triangle','color'=>(int)$vs['emergency']>0?'bg-grad-danger':'bg-grad-teal'],
  ];
  foreach ($coreStats as $cs): ?>
    <div class="col-6 col-md-4 col-xl-2">
      <div class="card stat-card <?= $cs['color'] ?> p-3">
        <div class="stat-icon mb-2"><i class="bi <?= $cs['icon'] ?>" style="color:#fff;font-size:20px"></i></div>
        <div class="stat-value"><?= $cs['value'] ?></div>
        <div class="stat-label"><?= $cs['label'] ?></div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<div class="row g-4 mb-4">

  <!-- ── Patient Demographics ── -->
  <div class="col-md-6 col-xl-3">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-people me-2 text-royal"></i>Demographics</div>
      <div class="card-body">
        <?php
        $demo = [
          'Male Patients'     => (int)$vs['male'],
          'Female Patients'   => (int)$vs['female'],
          'Emergency'         => (int)$vs['emergency'],
          'Maternal'          => (int)$vs['maternal'],
          'Child Under 5'     => (int)$vs['child_under5'],
          'Elderly'           => (int)$vs['elderly'],
          'Normal Priority'   => (int)$vs['normal'],
        ];
        foreach ($demo as $label => $val): ?>
          <div class="info-row">
            <span class="info-label"><?= $label ?></span>
            <span class="info-value" style="font-weight:700"><?= $val ?></span>
          </div>
        <?php endforeach; ?>
        <?php if ((float)$vs['avg_duration_mins'] > 0): ?>
          <div class="info-row">
            <span class="info-label">Avg. Duration</span>
            <span class="info-value"><?= round((float)$vs['avg_duration_mins']) ?> mins</span>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- ── Visit Types ── -->
  <div class="col-md-6 col-xl-3">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-clipboard me-2 text-royal"></i>Visit Types</div>
      <div class="card-body">
        <?php foreach ($visitTypes as $vt): ?>
          <div class="info-row">
            <span class="info-label"><?= e($vt['visit_type']) ?></span>
            <span class="info-value">
              <?= $vt['cnt'] ?>
              <small style="color:var(--text-muted);font-size:11px">
                (<?= (int)$vs['total_visits']>0 ? round(($vt['cnt']/(int)$vs['total_visits'])*100).'%' : '0%' ?>)
              </small>
            </span>
          </div>
        <?php endforeach; ?>
        <?php if (empty($visitTypes)): ?>
          <p style="color:var(--text-muted);font-size:13px;text-align:center">No visits recorded.</p>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- ── Lab & Pharmacy ── -->
  <div class="col-md-6 col-xl-3">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-flask me-2 text-royal"></i>Laboratory</div>
      <div class="card-body">
        <div class="info-row"><span class="info-label">Lab Requests</span><span class="info-value"><?= (int)$labS['total_requests'] ?></span></div>
        <div class="info-row"><span class="info-label">Tests Performed</span><span class="info-value"><?= (int)$labS['total_tests'] ?></span></div>
        <div class="info-row">
          <span class="info-label">Critical Results</span>
          <span class="info-value" style="<?= (int)$labS['critical_results']>0?'color:var(--critical);font-weight:700':'' ?>">
            <?= (int)$labS['critical_results'] ?>
          </span>
        </div>
        <hr class="divider-light">
        <div style="font-weight:700;color:var(--royal-blue);font-family:'Plus Jakarta Sans',sans-serif;font-size:12px;text-transform:uppercase;letter-spacing:.5px;margin-bottom:8px">Pharmacy</div>
        <div class="info-row"><span class="info-label">Prescriptions</span><span class="info-value"><?= (int)$rxS['total_prescriptions'] ?></span></div>
        <div class="info-row"><span class="info-label">Items Dispensed</span><span class="info-value"><?= (int)$rxS['total_items'] ?></span></div>
        <div class="info-row"><span class="info-label">Total Units Out</span><span class="info-value"><?= (int)$rxS['total_dispensed'] ?></span></div>
      </div>
    </div>
  </div>

  <!-- ── Staff Performance ── -->
  <div class="col-md-6 col-xl-3">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-people-gear me-2 text-royal"></i>Staff Performance</div>
      <div class="card-body">
        <?php if (empty($staffPerf)): ?>
          <p style="color:var(--text-muted);font-size:13px;text-align:center">No consultations today.</p>
        <?php else: ?>
          <?php foreach ($staffPerf as $sp): ?>
            <div class="info-row">
              <div>
                <div class="info-label" style="font-size:13px;color:var(--text-primary)"><?= e($sp['staff_name']) ?></div>
                <div style="font-size:11px;color:var(--text-muted)"><?= e($sp['role_name']) ?></div>
              </div>
              <span class="badge bg-light text-dark" style="font-size:13px"><?= $sp['consultations'] ?> seen</span>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>

</div>

<!-- ── Hourly Chart ── -->
<div class="row g-4 mb-4">
  <div class="col-lg-8">
    <div class="card">
      <div class="card-header"><i class="bi bi-bar-chart me-2 text-royal"></i>Patient Arrival by Hour</div>
      <div class="card-body">
        <div class="chart-wrapper" style="height:200px">
          <canvas id="hourlyChart"></canvas>
        </div>
      </div>
    </div>
  </div>

  <!-- Top Diagnoses -->
  <div class="col-lg-4">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-clipboard2-pulse me-2 text-royal"></i>Top Diagnoses</div>
      <div class="card-body p-0">
        <?php if (empty($topDiagnoses)): ?>
          <div style="text-align:center;padding:32px;color:var(--text-muted);font-size:13px">No diagnoses recorded.</div>
        <?php else: ?>
          <?php $maxCnt = max(array_column($topDiagnoses,'cnt')); ?>
          <?php foreach ($topDiagnoses as $i => $d): ?>
            <div style="padding:9px 16px;border-bottom:1px solid var(--border-light)">
              <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px">
                <span style="font-size:13px;font-weight:600;flex:1;overflow:hidden;white-space:nowrap;text-overflow:ellipsis">
                  <?= e($d['diagnosis_description']) ?>
                </span>
                <span class="badge bg-light text-dark ms-2"><?= $d['cnt'] ?></span>
              </div>
              <div style="height:4px;border-radius:4px;background:var(--border-light)">
                <div style="height:100%;border-radius:4px;background:var(--royal-blue);width:<?= round(($d['cnt']/$maxCnt)*100) ?>%"></div>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

</main>

<?php
$hourlyJson = json_encode(array_values($hourlyData));
$hourlyLabels = json_encode(array_map(fn($h) => sprintf('%02d:00',$h), range(0,23)));

$extraScripts = <<<JS
<script>
(function(){
  const ctx = document.getElementById('hourlyChart');
  if (!ctx) return;
  new Chart(ctx, {
    type: 'bar',
    data: {
      labels: {$hourlyLabels},
      datasets: [{
        label: 'Patients',
        data: {$hourlyJson},
        backgroundColor: 'rgba(10,65,116,.15)',
        borderColor: '#0A4174',
        borderWidth: 1.5,
        borderRadius: 4,
        borderSkipped: false,
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display:false } },
      scales: {
        y: { beginAtZero:true, ticks:{ stepSize:1, font:{size:11} }, grid:{ color:'rgba(0,0,0,.05)' } },
        x: { ticks:{ font:{size:10}, maxRotation:45 }, grid:{ display:false } }
      }
    }
  });
})();
</script>
JS;

include VIEWS_PATH . '/layouts/footer.php';
