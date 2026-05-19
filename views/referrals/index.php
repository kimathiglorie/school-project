<?php
/**
 * KINORU DIMIS — Referrals (Create & History in one file)
 */
declare(strict_types=1);

requirePermission('view_referral');

$action = sanitize(get('action', 'history'));
$pdo    = getDB();
$errors = [];

// ── CREATE REFERRAL ──────────────────────────────────────────
if ($action === 'create') {
    requirePermission('create_referral');

    $visitId = intGet('visit_id');
    if (!$visitId) {
        setFlash('error', 'Visit ID required to create a referral.');
        redirect(APP_URL . '/index.php?module=referrals&action=history');
    }

    $visitStmt = $pdo->prepare("
        SELECT v.*, CONCAT(p.first_name,' ',p.last_name) AS patient_name,
               p.patient_number, p.gender, p.date_of_birth
        FROM visits v JOIN patients p ON p.id=v.patient_id
        WHERE v.id=:id AND v.is_deleted=0
    ");
    $visitStmt->execute([':id'=>$visitId]);
    $visit = $visitStmt->fetch();
    if (!$visit) {
        setFlash('error','Visit not found.');
        redirect(APP_URL.'/index.php?module=referrals&action=history');
    }

    $facilities = $pdo->query("SELECT * FROM referral_facilities WHERE is_active=1 ORDER BY facility_name")->fetchAll();

    if (isPost()) {
        requireCsrf();

        $facilityId     = intPost('facility_id');
        $urgency        = sanitize(post('urgency','Routine'));
        $reason         = sanitize(post('referral_reason'));
        $clinicalSummary= sanitize(post('clinical_summary'));
        $notes          = sanitize(post('referral_notes'));

        if (!$facilityId)    $errors[] = 'Receiving facility is required.';
        if (empty($reason))  $errors[] = 'Referral reason is required.';

        if (empty($errors)) {
            $pdo->prepare("
                INSERT INTO referrals (visit_id, facility_id, referred_by, urgency,
                    referral_reason, clinical_summary, referral_notes)
                VALUES (:v,:f,:by,:u,:r,:cs,:n)
            ")->execute([
                ':v'  => $visitId,
                ':f'  => $facilityId,
                ':by' => currentStaffId(),
                ':u'  => $urgency,
                ':r'  => $reason,
                ':cs' => $clinicalSummary ?: null,
                ':n'  => $notes ?: null,
            ]);
            $refId = (int)$pdo->lastInsertId();

            // Update visit status
            $pdo->prepare("UPDATE visits SET visit_status='Referred' WHERE id=:id")->execute([':id'=>$visitId]);

            auditLog('INSERT','referrals',$refId,null,['visit_id'=>$visitId,'facility_id'=>$facilityId]);
            activityLog("Created referral for visit {$visit['visit_number']}",'referrals','referrals',$refId);

            setFlash('success','Referral created successfully. Visit status updated to Referred.');
            redirect(APP_URL.'/index.php?module=referrals&action=history');
        }
    }

    $pageTitle    = 'Create Referral';
    $pageSubtitle = 'Refer patient to another facility';
    $activeModule = 'referrals';
    include VIEWS_PATH . '/layouts/header.php';
    include VIEWS_PATH . '/layouts/sidebar.php';
    ?>
    <div class="app-topbar"><?php include VIEWS_PATH . '/layouts/topbar.php'; ?></div>
    <main class="app-main">
    <?= renderFlash() ?>
    <?php if (!empty($errors)): ?>
      <div class="alert alert-danger mb-4">
        <?php foreach($errors as $e): ?><div><?= e($e) ?></div><?php endforeach; ?>
      </div>
    <?php endif; ?>

    <div class="row g-4 justify-content-center">
      <div class="col-lg-8">

        <!-- Patient strip -->
        <div style="background:linear-gradient(135deg,var(--deep-navy),var(--royal-blue));border-radius:var(--radius-md);padding:18px 24px;margin-bottom:20px;color:#fff;display:flex;align-items:center;gap:14px">
          <div style="width:44px;height:44px;border-radius:50%;background:rgba(255,255,255,.2);border:2px solid rgba(255,255,255,.3);display:flex;align-items:center;justify-content:center;font-size:17px;font-weight:700">
            <?= strtoupper(substr($visit['patient_name'],0,1)) ?>
          </div>
          <div>
            <div style="font-weight:800;font-size:16px"><?= e($visit['patient_name']) ?></div>
            <div style="font-size:12px;opacity:.8"><?= e($visit['patient_number']) ?> &bull; <?= e($visit['gender']) ?> &bull; <?= calcAge($visit['date_of_birth']) ?> &bull; Visit: <?= e($visit['visit_number']) ?></div>
          </div>
        </div>

        <form method="POST" class="needs-validation" novalidate>
          <?= csrfField() ?>
          <div class="card mb-4">
            <div class="card-header"><i class="bi bi-signpost-split me-2 text-royal"></i>Referral Details</div>
            <div class="card-body">
              <div class="row g-3">
                <div class="col-md-8">
                  <label class="form-label">Receiving Facility <span class="text-danger">*</span></label>
                  <select class="form-select" name="facility_id" required>
                    <option value="">Select facility…</option>
                    <?php foreach ($facilities as $f): ?>
                      <option value="<?= $f['id'] ?>" <?= (int)post('facility_id')===$f['id']?'selected':'' ?>>
                        <?= e($f['facility_name']) ?> — <?= e($f['facility_type']) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                  <div class="invalid-feedback">Please select a receiving facility.</div>
                </div>
                <div class="col-md-4">
                  <label class="form-label">Urgency</label>
                  <select class="form-select" name="urgency">
                    <option value="Routine"   <?= post('urgency')==='Routine'   ?'selected':'' ?>>Routine</option>
                    <option value="Urgent"    <?= post('urgency')==='Urgent'    ?'selected':'' ?>>Urgent</option>
                    <option value="Emergency" <?= post('urgency')==='Emergency' ?'selected':'' ?>>Emergency</option>
                  </select>
                </div>
                <div class="col-12">
                  <label class="form-label">Referral Reason <span class="text-danger">*</span></label>
                  <textarea class="form-control" name="referral_reason" rows="3" required
                            placeholder="Clinical reason for referral, specific services required…"><?= e(post('referral_reason')) ?></textarea>
                  <div class="invalid-feedback">Referral reason is required.</div>
                </div>
                <div class="col-12">
                  <label class="form-label">Clinical Summary</label>
                  <textarea class="form-control" name="clinical_summary" rows="3"
                            placeholder="Relevant clinical history, examinations done, results available…"><?= e(post('clinical_summary')) ?></textarea>
                </div>
                <div class="col-12">
                  <label class="form-label">Additional Notes</label>
                  <textarea class="form-control" name="referral_notes" rows="2"
                            placeholder="Transport requirements, accompanying documents…"><?= e(post('referral_notes')) ?></textarea>
                </div>
              </div>
            </div>
          </div>
          <div class="d-flex gap-3">
            <button type="submit" class="btn btn-primary px-4">
              <i class="bi bi-send me-2"></i>Create Referral
            </button>
            <a href="<?= APP_URL ?>/index.php?module=referrals&action=history" class="btn btn-outline-secondary">Cancel</a>
          </div>
        </form>
      </div>
    </div>
    </main>
    <?php
    include VIEWS_PATH . '/layouts/footer.php';
    return;
}

// ── REFERRAL HISTORY ─────────────────────────────────────────
$pageTitle    = 'Referrals';
$pageSubtitle = 'Patient referral records';
$activeModule = 'referrals';

$filterStatus   = sanitize(get('status'));
$filterFacility = intGet('facility_id');
$filterFrom     = sanitize(get('date_from', date('Y-m-01')));
$filterTo       = sanitize(get('date_to',   date('Y-m-d')));
$page    = max(1, intGet('page',1));
$perPage = RECORDS_PER_PAGE;

$conditions = ["1=1"];
$params     = [];
if (!empty($filterStatus)) {
    $conditions[] = "r.referral_outcome = :status";
    $params[':status'] = $filterStatus;
}
if ($filterFacility > 0) {
    $conditions[] = "r.facility_id = :fid";
    $params[':fid'] = $filterFacility;
}
if (!empty($filterFrom)) {
    $conditions[] = "DATE(r.referral_date) >= :df";
    $params[':df'] = $filterFrom;
}
if (!empty($filterTo)) {
    $conditions[] = "DATE(r.referral_date) <= :dt";
    $params[':dt'] = $filterTo;
}
$whereClause = implode(' AND ', $conditions);

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM referrals r WHERE {$whereClause}");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
$pag   = paginate($total, $page, $perPage);

$refStmt = $pdo->prepare("
    SELECT r.*, rf.facility_name, rf.facility_type,
           v.visit_number, v.visit_date,
           CONCAT(p.first_name,' ',p.last_name) AS patient_name,
           p.patient_number, p.gender, p.date_of_birth,
           CONCAT(s.first_name,' ',s.last_name) AS referred_by_name
    FROM referrals r
    JOIN referral_facilities rf ON rf.id=r.facility_id
    JOIN visits v ON v.id=r.visit_id
    JOIN patients p ON p.id=v.patient_id
    LEFT JOIN staff s ON s.id=r.referred_by
    WHERE {$whereClause}
    ORDER BY r.referral_date DESC
    LIMIT :lim OFFSET :off
");
foreach ($params as $k => $v) $refStmt->bindValue($k, $v);
$refStmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$refStmt->bindValue(':off', $pag['offset'], PDO::PARAM_INT);
$refStmt->execute();
$referrals = $refStmt->fetchAll();

$facilities = $pdo->query("SELECT id, facility_name FROM referral_facilities WHERE is_active=1 ORDER BY facility_name")->fetchAll();

$baseUrl = APP_URL.'/index.php?module=referrals&action=history&status='.urlencode($filterStatus).'&facility_id='.$filterFacility.'&date_from='.urlencode($filterFrom).'&date_to='.urlencode($filterTo);

include VIEWS_PATH . '/layouts/header.php';
include VIEWS_PATH . '/layouts/sidebar.php';
?>
<div class="app-topbar"><?php include VIEWS_PATH . '/layouts/topbar.php'; ?></div>
<main class="app-main">

<?= renderFlash() ?>

<!-- Filters -->
<div class="card mb-4">
  <div class="card-body">
    <form method="GET" action="<?= APP_URL ?>/index.php">
      <input type="hidden" name="module" value="referrals">
      <input type="hidden" name="action" value="history">
      <div class="row g-3 align-items-end">
        <div class="col-md-3">
          <label class="form-label">Outcome Status</label>
          <select class="form-select" name="status">
            <option value="">All Outcomes</option>
            <?php foreach (['Pending','Admitted','Treated and Discharged','Declined','Follow-up Required','Unknown'] as $st): ?>
              <option value="<?= $st ?>" <?= $filterStatus===$st?'selected':'' ?>><?= $st ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-3">
          <label class="form-label">Facility</label>
          <select class="form-select" name="facility_id">
            <option value="">All Facilities</option>
            <?php foreach ($facilities as $f): ?>
              <option value="<?= $f['id'] ?>" <?= $filterFacility===$f['id']?'selected':'' ?>><?= e($f['facility_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-2">
          <label class="form-label">From</label>
          <input type="date" class="form-control" name="date_from" value="<?= e($filterFrom) ?>">
        </div>
        <div class="col-md-2">
          <label class="form-label">To</label>
          <input type="date" class="form-control" name="date_to" value="<?= e($filterTo) ?>">
        </div>
        <div class="col-md-2 d-flex gap-2">
          <button type="submit" class="btn btn-primary flex-fill"><i class="bi bi-search me-1"></i>Filter</button>
          <a href="<?= APP_URL ?>/index.php?module=referrals&action=history" class="btn btn-outline-secondary"><i class="bi bi-x"></i></a>
        </div>
      </div>
    </form>
  </div>
</div>

<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span><i class="bi bi-signpost-split me-2 text-royal"></i>Referrals (<?= $total ?>)</span>
    <button onclick="window.print()" class="btn btn-outline-secondary btn-sm no-print">
      <i class="bi bi-printer me-1"></i>Print
    </button>
  </div>

  <?php if (empty($referrals)): ?>
    <div class="card-body" style="text-align:center;padding:48px">
      <i class="bi bi-signpost" style="font-size:40px;color:var(--mist-gray);display:block;margin-bottom:12px"></i>
      <p style="color:var(--text-muted)">No referrals found for the selected criteria.</p>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table-kinoru">
        <thead>
          <tr>
            <th>Date</th>
            <th>Patient</th>
            <th>Facility</th>
            <th>Urgency</th>
            <th>Reason</th>
            <th>Referred By</th>
            <th>Outcome</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($referrals as $r):
            $outcomeColor = match($r['referral_outcome']) {
                'Admitted'                => 'success',
                'Treated and Discharged'  => 'info',
                'Declined'                => 'danger',
                'Follow-up Required'      => 'warning',
                'Pending'                 => 'secondary',
                default                   => 'light',
            };
            $urgencyColor = match($r['urgency']) {
                'Emergency' => 'danger', 'Urgent' => 'warning', default => 'secondary'
            };
          ?>
            <tr>
              <td style="font-size:12.5px;white-space:nowrap"><?= formatDate($r['referral_date']) ?></td>
              <td>
                <div style="font-weight:600;font-size:13px"><?= e($r['patient_name']) ?></div>
                <div style="font-size:11px;color:var(--text-muted)"><?= e($r['patient_number']) ?></div>
              </td>
              <td>
                <div style="font-weight:600;font-size:13px"><?= e($r['facility_name']) ?></div>
                <div style="font-size:11px;color:var(--text-muted)"><?= e($r['facility_type']) ?></div>
              </td>
              <td><span class="badge bg-<?= $urgencyColor ?>"><?= e($r['urgency']) ?></span></td>
              <td style="font-size:12.5px;max-width:200px">
                <?= e(mb_substr($r['referral_reason'],0,60)) ?><?= strlen($r['referral_reason'])>60?'…':'' ?>
              </td>
              <td style="font-size:12.5px;color:var(--text-secondary)"><?= e($r['referred_by_name'] ?? '—') ?></td>
              <td><span class="badge bg-<?= $outcomeColor ?>"><?= e($r['referral_outcome']) ?></span></td>
              <td>
                <button type="button" class="btn btn-xs btn-outline-primary"
                        onclick="openReferralDetail(this)"
                        data-id="<?= $r['id'] ?>"
                        data-patient="<?= e($r['patient_name']) ?>"
                        data-facility="<?= e($r['facility_name']) ?>"
                        data-reason="<?= e($r['referral_reason']) ?>"
                        data-summary="<?= e($r['clinical_summary'] ?? '') ?>"
                        data-outcome="<?= e($r['referral_outcome']) ?>"
                        data-notes="<?= e($r['outcome_notes'] ?? '') ?>">
                  <i class="bi bi-eye me-1"></i>View
                </button>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($pag['total_pages'] > 1): ?>
      <div class="card-body border-top d-flex justify-content-between align-items-center py-3">
        <div style="font-size:12.5px;color:var(--text-secondary)">
          Showing <?= $pag['offset']+1 ?>–<?= min($pag['offset']+$perPage,$total) ?> of <?= $total ?>
        </div>
        <?= renderPagination($pag, $baseUrl) ?>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div>

<!-- Referral Detail Modal -->
<div class="modal fade" id="referralDetailModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-signpost-split me-2"></i>Referral Details</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">Patient</label>
            <div id="modal-patient" class="form-control" style="background:var(--soft-white)"></div>
          </div>
          <div class="col-md-6">
            <label class="form-label">Referred To</label>
            <div id="modal-facility" class="form-control" style="background:var(--soft-white)"></div>
          </div>
          <div class="col-12">
            <label class="form-label">Referral Reason</label>
            <div id="modal-reason" class="form-control" style="background:var(--soft-white);min-height:60px;white-space:pre-wrap"></div>
          </div>
          <div class="col-12">
            <label class="form-label">Clinical Summary</label>
            <div id="modal-summary" class="form-control" style="background:var(--soft-white);min-height:60px;white-space:pre-wrap"></div>
          </div>
          <div class="col-md-6">
            <label class="form-label">Current Outcome</label>
            <div id="modal-outcome" class="form-control" style="background:var(--soft-white)"></div>
          </div>
          <div class="col-md-6">
            <label class="form-label">Outcome Notes</label>
            <div id="modal-outcome-notes" class="form-control" style="background:var(--soft-white)"></div>
          </div>
        </div>

        <!-- Update Outcome Form -->
        <hr class="divider-light mt-4">
        <div style="font-family:'Plus Jakarta Sans',sans-serif;font-weight:700;font-size:13px;color:var(--royal-blue);margin-bottom:12px;text-transform:uppercase;letter-spacing:.5px">
          Update Outcome
        </div>
        <form method="POST" action="<?= APP_URL ?>/index.php?module=referrals&action=update_outcome">
          <?= csrfField() ?>
          <input type="hidden" name="referral_id" id="modal-referral-id">
          <div class="row g-3">
            <div class="col-md-5">
              <label class="form-label">Outcome</label>
              <select class="form-select" name="referral_outcome">
                <?php foreach (['Pending','Admitted','Treated and Discharged','Declined','Follow-up Required','Unknown'] as $oc): ?>
                  <option value="<?= $oc ?>"><?= $oc ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-7">
              <label class="form-label">Outcome Notes</label>
              <input type="text" class="form-control" name="outcome_notes" placeholder="Details from receiving facility…">
            </div>
          </div>
          <button type="submit" class="btn btn-primary mt-3">
            <i class="bi bi-check-lg me-2"></i>Update Outcome
          </button>
        </form>
      </div>
    </div>
  </div>
</div>

</main>

<?php
$extraScripts = '<script>
function openReferralDetail(btn) {
  document.getElementById("modal-patient").textContent       = btn.dataset.patient;
  document.getElementById("modal-facility").textContent      = btn.dataset.facility;
  document.getElementById("modal-reason").textContent        = btn.dataset.reason;
  document.getElementById("modal-summary").textContent       = btn.dataset.summary || "—";
  document.getElementById("modal-outcome").textContent       = btn.dataset.outcome;
  document.getElementById("modal-outcome-notes").textContent = btn.dataset.notes || "—";
  document.getElementById("modal-referral-id").value         = btn.dataset.id;
  new bootstrap.Modal(document.getElementById("referralDetailModal")).show();
}
</script>';
include VIEWS_PATH . '/layouts/footer.php';
