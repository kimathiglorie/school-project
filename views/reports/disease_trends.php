<?php
/**
 * KINORU DIMIS — Reports: Disease Trends
 */
declare(strict_types=1);

requirePermission('view_reports');

$pageTitle    = 'Disease Trends';
$pageSubtitle = 'Diagnosis frequency analysis by date range';
$activeModule = 'reports';

$pdo = getDB();

$filterFrom = sanitize(get('date_from', date('Y-m-01')));
$filterTo   = sanitize(get('date_to',   date('Y-m-d')));
$groupBy    = sanitize(get('group_by', 'diagnosis')); // 'diagnosis' or 'week'
$top        = max(5, min(20, intGet('top', 10)));

// Top diagnoses
$topDiag = $pdo->prepare("
    SELECT d.diagnosis_description,
           COUNT(*) AS total_cases,
           SUM(CASE WHEN p.gender='Male'   THEN 1 ELSE 0 END) AS male_cases,
           SUM(CASE WHEN p.gender='Female' THEN 1 ELSE 0 END) AS female_cases,
           MIN(v.visit_date) AS first_seen,
           MAX(v.visit_date) AS last_seen,
           SUM(CASE WHEN d.is_chronic=1 THEN 1 ELSE 0 END) AS chronic_cases
    FROM diagnoses d
    JOIN consultations c ON c.id = d.consultation_id
    JOIN visits v ON v.id = c.visit_id
    JOIN patients p ON p.id = v.patient_id
    WHERE v.visit_date BETWEEN :df AND :dt AND d.is_primary = 1
    GROUP BY d.diagnosis_description
    ORDER BY total_cases DESC
    LIMIT :top
");
$topDiag->bindValue(':df',  $filterFrom);
$topDiag->bindValue(':dt',  $filterTo);
$topDiag->bindValue(':top', $top, PDO::PARAM_INT);
$topDiag->execute();
$topDiagnoses = $topDiag->fetchAll();

// Weekly trend for top 5 diagnoses
$top5Names  = array_slice(array_column($topDiagnoses, 'diagnosis_description'), 0, 5);

// Overall totals
$totalsStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_diagnoses,
        COUNT(DISTINCT v.patient_id) AS unique_patients,
        COUNT(DISTINCT d.diagnosis_description) AS unique_conditions,
        SUM(CASE WHEN d.is_chronic=1 THEN 1 ELSE 0 END) AS chronic_count
    FROM diagnoses d
    JOIN consultations c ON c.id=d.consultation_id
    JOIN visits v ON v.id=c.visit_id
    WHERE v.visit_date BETWEEN :df AND :dt AND d.is_primary=1
");
$totalsStmt->execute([':df'=>$filterFrom,':dt'=>$filterTo]);
$totals = $totalsStmt->fetch();

// Gender breakdown across all diagnoses
$genderBreakdown = $pdo->prepare("
    SELECT p.gender, COUNT(*) AS cnt
    FROM diagnoses d
    JOIN consultations c ON c.id=d.consultation_id
    JOIN visits v ON v.id=c.visit_id
    JOIN patients p ON p.id=v.patient_id
    WHERE v.visit_date BETWEEN :df AND :dt AND d.is_primary=1
    GROUP BY p.gender
");
$genderBreakdown->execute([':df'=>$filterFrom,':dt'=>$filterTo]);
$genderData = $genderBreakdown->fetchAll();

// Weekly trend for chart
$weeklyStmt = $pdo->prepare("
    SELECT YEARWEEK(v.visit_date,1) AS yr_week,
           MIN(v.visit_date) AS week_start,
           COUNT(*) AS cases
    FROM diagnoses d
    JOIN consultations c ON c.id=d.consultation_id
    JOIN visits v ON v.id=c.visit_id
    WHERE v.visit_date BETWEEN :df AND :dt AND d.is_primary=1
    GROUP BY YEARWEEK(v.visit_date,1)
    ORDER BY yr_week ASC
");
$weeklyStmt->execute([':df'=>$filterFrom,':dt'=>$filterTo]);
$weeklyData = $weeklyStmt->fetchAll();

$chartWeekLabels = [];
$chartWeekValues = [];
foreach ($weeklyData as $w) {
    $chartWeekLabels[] = date('d M', strtotime($w['week_start']));
    $chartWeekValues[] = (int)$w['cases'];
}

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
      <input type="hidden" name="action" value="disease_trends">
      <div class="row g-3 align-items-end">
        <div class="col-md-3">
          <label class="form-label">From Date</label>
          <input type="date" class="form-control" name="date_from" value="<?= e($filterFrom) ?>">
        </div>
        <div class="col-md-3">
          <label class="form-label">To Date</label>
          <input type="date" class="form-control" name="date_to" value="<?= e($filterTo) ?>">
        </div>
        <div class="col-md-2">
          <label class="form-label">Top N Diagnoses</label>
          <select class="form-select" name="top">
            <?php foreach ([5,10,15,20] as $n): ?>
              <option value="<?= $n ?>" <?= $top===$n?'selected':'' ?>>Top <?= $n ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-2">
          <button type="submit" class="btn btn-primary w-100">
            <i class="bi bi-graph-up me-1"></i>Generate
          </button>
        </div>
        <div class="col-md-2 text-end">
          <button onclick="window.print()" type="button" class="btn btn-outline-secondary w-100">
            <i class="bi bi-printer me-1"></i>Print
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- Report Header -->
<div style="background:linear-gradient(135deg,var(--deep-navy),var(--royal-blue));border-radius:var(--radius-md);padding:24px 28px;margin-bottom:24px;color:#fff">
  <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:12px">
    <div>
      <div style="font-family:'Plus Jakarta Sans',sans-serif;font-size:20px;font-weight:800">Disease Trends Report</div>
      <div style="opacity:.8;margin-top:4px"><?= APP_NAME ?> — Meru County Health Services</div>
    </div>
    <div style="text-align:right">
      <div style="font-family:'Plus Jakarta Sans',sans-serif;font-size:15px;font-weight:700">
        <?= date('d M Y', strtotime($filterFrom)) ?> – <?= date('d M Y', strtotime($filterTo)) ?>
      </div>
      <div style="font-size:12px;opacity:.7">Generated: <?= date('d M Y, H:i') ?></div>
    </div>
  </div>
</div>

<!-- Summary Stats -->
<div class="row g-3 mb-4">
  <?php
  $statCards = [
    ['label'=>'Total Diagnoses',   'value'=>number_format((int)$totals['total_diagnoses']), 'icon'=>'bi-clipboard2-pulse','color'=>'bg-grad-navy'],
    ['label'=>'Unique Patients',   'value'=>number_format((int)$totals['unique_patients']),'icon'=>'bi-people',          'color'=>'bg-grad-blue'],
    ['label'=>'Unique Conditions', 'value'=>number_format((int)$totals['unique_conditions']),'icon'=>'bi-list-check',    'color'=>'bg-grad-steel'],
    ['label'=>'Chronic Cases',     'value'=>number_format((int)$totals['chronic_count']),  'icon'=>'bi-activity',        'color'=>'bg-grad-warning'],
  ];
  foreach ($statCards as $sc): ?>
    <div class="col-6 col-md-3">
      <div class="card stat-card <?= $sc['color'] ?> p-3">
        <div class="stat-icon mb-2"><i class="bi <?= $sc['icon'] ?>" style="color:#fff;font-size:22px"></i></div>
        <div class="stat-value"><?= $sc['value'] ?></div>
        <div class="stat-label"><?= $sc['label'] ?></div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<div class="row g-4 mb-4">

  <!-- Weekly Trend Chart -->
  <?php if (!empty($weeklyData)): ?>
  <div class="col-lg-8">
    <div class="card">
      <div class="card-header"><i class="bi bi-graph-up me-2 text-royal"></i>Weekly Diagnosis Trend</div>
      <div class="card-body">
        <div class="chart-wrapper" style="height:220px">
          <canvas id="weeklyTrendChart"></canvas>
        </div>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <!-- Gender Distribution -->
  <div class="col-lg-4">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-gender-ambiguous me-2 text-royal"></i>Gender Distribution</div>
      <div class="card-body d-flex flex-column justify-content-center">
        <?php
        $gTotal = array_sum(array_column($genderData, 'cnt'));
        foreach ($genderData as $gd):
          $pct = $gTotal > 0 ? round(($gd['cnt'] / $gTotal) * 100) : 0;
          $color = $gd['gender']==='Male' ? 'var(--royal-blue)' : 'var(--dusty-cyan)';
        ?>
          <div style="margin-bottom:16px">
            <div style="display:flex;justify-content:space-between;margin-bottom:4px">
              <span style="font-weight:600;font-size:13px"><?= e($gd['gender']) ?></span>
              <span style="font-weight:700;color:<?= $color ?>"><?= $gd['cnt'] ?> (<?= $pct ?>%)</span>
            </div>
            <div style="height:8px;border-radius:8px;background:var(--border-light)">
              <div style="height:100%;border-radius:8px;background:<?= $color ?>;width:<?= $pct ?>%;transition:.5s"></div>
            </div>
          </div>
        <?php endforeach; ?>
        <div style="text-align:center;margin-top:8px;color:var(--text-muted);font-size:12px">
          Total: <?= number_format($gTotal) ?> diagnoses
        </div>
      </div>
    </div>
  </div>

</div>

<!-- Top Diagnoses Table -->
<div class="card">
  <div class="card-header">
    <i class="bi bi-bar-chart-line me-2 text-royal"></i>
    Top <?= $top ?> Diagnoses — <?= date('d M Y', strtotime($filterFrom)) ?> to <?= date('d M Y', strtotime($filterTo)) ?>
  </div>
  <?php if (empty($topDiagnoses)): ?>
    <div class="card-body" style="text-align:center;padding:48px;color:var(--text-muted)">
      <i class="bi bi-clipboard-x" style="font-size:40px;display:block;margin-bottom:12px;opacity:.4"></i>
      <p>No diagnoses recorded for the selected period.</p>
    </div>
  <?php else: ?>
    <?php $maxCount = max(array_column($topDiagnoses, 'total_cases')); ?>
    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table-kinoru">
          <thead>
            <tr>
              <th style="width:40px">#</th>
              <th>Diagnosis</th>
              <th style="text-align:center">Total Cases</th>
              <th style="text-align:center">Male</th>
              <th style="text-align:center">Female</th>
              <th style="text-align:center">Chronic</th>
              <th>First Seen</th>
              <th>Last Seen</th>
              <th style="min-width:160px">Frequency Bar</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($topDiagnoses as $i => $d):
              $barPct = $maxCount > 0 ? round(($d['total_cases'] / $maxCount) * 100) : 0;
              $barColors = ['var(--royal-blue)','var(--steel-blue)','var(--dusty-cyan)',
                            'var(--muted-aqua)','var(--sky-blue)'];
              $barColor  = $barColors[$i % count($barColors)];
            ?>
              <tr>
                <td>
                  <span style="font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;
                               font-size:16px;color:var(--mist-gray)"><?= $i+1 ?></span>
                </td>
                <td>
                  <div style="font-weight:700;font-size:13.5px"><?= e($d['diagnosis_description']) ?></div>
                </td>
                <td style="text-align:center">
                  <span style="font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:18px;color:var(--royal-blue)">
                    <?= number_format($d['total_cases']) ?>
                  </span>
                </td>
                <td style="text-align:center;font-size:13px;color:var(--royal-blue)"><?= $d['male_cases'] ?></td>
                <td style="text-align:center;font-size:13px;color:var(--dusty-cyan)"><?= $d['female_cases'] ?></td>
                <td style="text-align:center">
                  <?php if ($d['chronic_cases'] > 0): ?>
                    <span class="badge bg-warning text-dark"><?= $d['chronic_cases'] ?></span>
                  <?php else: ?>
                    <span style="color:var(--text-muted)">—</span>
                  <?php endif; ?>
                </td>
                <td style="font-size:12px;color:var(--text-muted)"><?= formatDate($d['first_seen']) ?></td>
                <td style="font-size:12px;color:var(--text-muted)"><?= formatDate($d['last_seen']) ?></td>
                <td>
                  <div style="display:flex;align-items:center;gap:6px">
                    <div style="flex:1;height:8px;border-radius:8px;background:var(--border-light)">
                      <div style="height:100%;border-radius:8px;background:<?= $barColor ?>;width:<?= $barPct ?>%;transition:.5s"></div>
                    </div>
                    <span style="font-size:11px;color:var(--text-muted);white-space:nowrap"><?= $barPct ?>%</span>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>
</div>

</main>

<?php
$weeklyLabelsJson = json_encode($chartWeekLabels);
$weeklyValuesJson = json_encode($chartWeekValues);
$extraScripts = <<<JS
<script>
(function(){
  const ctx = document.getElementById('weeklyTrendChart');
  if (!ctx) return;
  new Chart(ctx, {
    type: 'line',
    data: {
      labels: {$weeklyLabelsJson},
      datasets: [{
        label: 'Cases',
        data: {$weeklyValuesJson},
        borderColor: '#0A4174',
        backgroundColor: 'rgba(10,65,116,.08)',
        borderWidth: 2.5,
        tension: 0.4,
        pointBackgroundColor: '#0A4174',
        pointRadius: 4,
        fill: true,
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: {
        y: { beginAtZero: true, ticks: { font: { size: 11 } }, grid: { color: 'rgba(0,0,0,.05)' } },
        x: { ticks: { font: { size: 11 }, maxRotation: 45 }, grid: { display: false } }
      }
    }
  });
})();
</script>
JS;
include VIEWS_PATH . '/layouts/footer.php';
