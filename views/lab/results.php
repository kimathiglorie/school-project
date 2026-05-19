<?php
/**
 * KINORU DIMIS — Lab Results Entry
 */
declare(strict_types=1);

requirePermission('enter_lab_results');

$pageTitle    = 'Lab Results';
$pageSubtitle = 'Enter and submit laboratory test results';
$activeModule = 'lab';

$pdo     = getDB();
$errors  = [];
$visitId = intGet('visit_id');

// Pending lab requests
$whereClause = "lr.status IN ('Pending','In Progress')";
$params = [];
if ($visitId > 0) {
    $whereClause .= " AND lr.visit_id = :vid";
    $params[':vid'] = $visitId;
}

$requestsStmt = $pdo->prepare("
    SELECT lr.id AS request_id, lr.visit_id, lr.urgency, lr.clinical_info,
           lr.status AS request_status, lr.requested_at,
           v.visit_number, v.visit_date,
           CONCAT(p.first_name,' ',p.last_name) AS patient_name, p.patient_number,
           p.gender, p.date_of_birth,
           CONCAT(s.first_name,' ',s.last_name) AS requested_by_name
    FROM lab_requests lr
    JOIN visits v ON v.id = lr.visit_id
    JOIN patients p ON p.id = v.patient_id
    LEFT JOIN staff s ON s.id = lr.requested_by
    WHERE {$whereClause}
    ORDER BY FIELD(lr.urgency,'Stat','Urgent','Routine'), lr.requested_at ASC
");
$requestsStmt->execute($params);
$labRequests = $requestsStmt->fetchAll();

// Load items for a specific request (via AJAX or direct)
$activeRequestId = intGet('request_id');
$activeRequest   = null;
$requestItems    = [];

if ($activeRequestId > 0) {
    $arStmt = $pdo->prepare("
        SELECT lr.*, v.visit_number,
               CONCAT(p.first_name,' ',p.last_name) AS patient_name,
               p.patient_number, p.gender, p.date_of_birth
        FROM lab_requests lr
        JOIN visits v ON v.id = lr.visit_id
        JOIN patients p ON p.id = v.patient_id
        WHERE lr.id = :id
    ");
    $arStmt->execute([':id'=>$activeRequestId]);
    $activeRequest = $arStmt->fetch();

    if ($activeRequest) {
        $itemsStmt = $pdo->prepare("
            SELECT lri.*, ltt.test_name, ltt.test_code, ltt.units,
                   ltt.low_normal, ltt.high_normal, ltt.result_type,
                   ltc.category_name
            FROM lab_request_items lri
            JOIN lab_test_types ltt ON ltt.id = lri.test_type_id
            JOIN lab_test_categories ltc ON ltc.id = ltt.category_id
            WHERE lri.lab_request_id = :rid AND lri.item_status != 'Cancelled'
            ORDER BY ltc.category_name, ltt.test_name
        ");
        $itemsStmt->execute([':rid'=>$activeRequestId]);
        $requestItems = $itemsStmt->fetchAll();

        // Mark as In Progress
        if ($activeRequest['status'] === 'Pending') {
            $pdo->prepare("UPDATE lab_requests SET status='In Progress' WHERE id=:id")->execute([':id'=>$activeRequestId]);
        }
    }
}

if (isPost() && $activeRequestId > 0) {
    requireCsrf();

    $resultValues  = post('result_value', []);
    $resultNumerics= post('result_numeric', []);
    $resultComments= post('result_comment', []);
    $isCriticals   = post('is_critical', []);
    $isAbnormals   = post('is_abnormal', []);
    $itemIds       = post('item_id', []);

    if (empty($itemIds)) {
        $errors[] = 'No test items found.';
    } else {
        try {
            $pdo->beginTransaction();

            // Create result header
            $pdo->prepare("INSERT INTO lab_results (lab_request_id, performed_by) VALUES (:rid,:by)")
                ->execute([':rid'=>$activeRequestId,':by'=>currentStaffId()]);
            $resultId = (int)$pdo->lastInsertId();

            $hasCritical = false;

            foreach ($itemIds as $idx => $itemId) {
                $itemId    = (int)$itemId;
                $resVal    = sanitize($resultValues[$idx] ?? '');
                $resNum    = is_numeric($resultNumerics[$idx] ?? '') ? (float)$resultNumerics[$idx] : null;
                $comment   = sanitize($resultComments[$idx] ?? '');
                $isCrit    = isset($isCriticals[$idx]) ? 1 : 0;
                $isAbnorm  = isset($isAbnormals[$idx]) ? 1 : 0;

                if (empty($resVal) && $resNum === null) continue;

                if ($isCrit) $hasCritical = true;

                $pdo->prepare("
                    INSERT INTO lab_result_items
                        (lab_result_id, lab_request_item_id, result_value,
                         result_numeric, is_abnormal, is_critical, comments)
                    VALUES (:rid, :iid, :rv, :rn, :abn, :crit, :com)
                ")->execute([
                    ':rid'  => $resultId,
                    ':iid'  => $itemId,
                    ':rv'   => $resVal,
                    ':rn'   => $resNum,
                    ':abn'  => $isAbnorm,
                    ':crit' => $isCrit,
                    ':com'  => $comment ?: null,
                ]);

                // Mark item as completed
                $pdo->prepare("UPDATE lab_request_items SET item_status='Completed' WHERE id=:id")->execute([':id'=>$itemId]);
            }

            // Mark request as completed
            $pdo->prepare("UPDATE lab_requests SET status='Completed' WHERE id=:id")->execute([':id'=>$activeRequestId]);

            // Update visit status → Pharmacy (if no more pending labs)
            $pendingStmt = $pdo->prepare("SELECT COUNT(*) FROM lab_requests WHERE visit_id=:vid AND status IN ('Pending','In Progress')");
            $pendingStmt->execute([':vid'=>$activeRequest['visit_id']]);
            if ((int)$pendingStmt->fetchColumn() === 0) {
                // Check if prescription exists
                $rxChk = $pdo->prepare("SELECT id FROM prescriptions WHERE visit_id=:vid AND prescription_status IN ('Pending','Partially Dispensed') LIMIT 1");
                $rxChk->execute([':vid'=>$activeRequest['visit_id']]);
                if ($rxChk->fetch()) {
                    $pdo->prepare("UPDATE visits SET visit_status='Pharmacy',pharmacy_time=NOW() WHERE id=:id")->execute([':id'=>$activeRequest['visit_id']]);
                } else {
                    $pdo->prepare("UPDATE visits SET visit_status='Waiting' WHERE id=:id")->execute([':id'=>$activeRequest['visit_id']]);
                }
            }

            // Send critical alert notification to clinicians
            if ($hasCritical) {
                $clinicStmt = $pdo->query("SELECT s.id FROM staff s JOIN users u ON u.staff_id=s.id JOIN roles r ON r.id=u.role_id WHERE r.role_name='Clinical Officer' AND u.account_status='Active'");
                foreach ($clinicStmt->fetchAll() as $clinician) {
                    sendNotification(
                        currentStaffId(), $clinician['id'], 'urgent_lab_result',
                        "⚠ CRITICAL lab result recorded for visit {$activeRequest['visit_number']}. Immediate review required.",
                        'lab_results', $resultId
                    );
                }
            }

            $pdo->commit();
            auditLog('INSERT','lab_results',$resultId,null,['request_id'=>$activeRequestId]);
            activityLog("Entered lab results for request ID {$activeRequestId}",'lab','lab_requests',$activeRequestId);

            setFlash('success','Lab results submitted successfully.' . ($hasCritical ? ' <strong>⚠ Critical results flagged — clinician notified.</strong>' : ''));
            redirect(APP_URL.'/index.php?module=lab&action=results');

        } catch (Exception $e) {
            $pdo->rollBack();
            $errors[] = 'Error saving results: '.$e->getMessage();
        }
    }
}

include VIEWS_PATH . '/layouts/header.php';
include VIEWS_PATH . '/layouts/sidebar.php';
?>
<div class="app-topbar"><?php include VIEWS_PATH . '/layouts/topbar.php'; ?></div>
<main class="app-main">

<?= renderFlash() ?>
<?php if (!empty($errors)): ?>
  <div class="alert alert-danger mb-3">
    <?php foreach($errors as $e): ?><div><?= e($e) ?></div><?php endforeach; ?>
  </div>
<?php endif; ?>

<div class="row g-4">

  <!-- ── Pending Requests List ── -->
  <div class="col-lg-4">
    <div class="card">
      <div class="card-header">
        <i class="bi bi-flask me-2 text-royal"></i>Pending Lab Requests
        <span class="badge bg-warning text-dark ms-1"><?= count($labRequests) ?></span>
      </div>
      <?php if (empty($labRequests)): ?>
        <div class="card-body" style="text-align:center;padding:40px">
          <i class="bi bi-check2-all" style="font-size:36px;color:var(--success-acc);display:block;margin-bottom:10px"></i>
          <p style="color:var(--text-muted);font-size:13px">No pending lab requests.</p>
        </div>
      <?php else: ?>
        <div style="overflow-y:auto;max-height:70vh">
          <?php foreach ($labRequests as $req):
            $urgencyColor = match($req['urgency']) { 'Stat'=>'danger','Urgent'=>'warning',default=>'secondary' };
            $isActive = $activeRequestId === (int)$req['request_id'];
          ?>
            <a href="?module=lab&action=results&request_id=<?= $req['request_id'] ?>"
               class="text-decoration-none"
               style="display:block;padding:14px 16px;border-bottom:1px solid var(--border-light);
                      transition:var(--transition);
                      background:<?= $isActive ? 'rgba(10,65,116,.06)' : 'transparent' ?>;
                      border-left:3px solid <?= $isActive ? 'var(--royal-blue)' : 'transparent' ?>">
              <div style="display:flex;justify-content:space-between;align-items:flex-start">
                <div style="flex:1">
                  <div style="font-weight:700;font-size:13px;color:var(--deep-navy)"><?= e($req['patient_name']) ?></div>
                  <div style="font-size:11px;color:var(--text-muted)"><?= e($req['patient_number']) ?> &bull; <?= e($req['visit_number']) ?></div>
                  <?php if ($req['clinical_info']): ?>
                    <div style="font-size:11.5px;color:var(--text-secondary);margin-top:3px"><?= e(mb_substr($req['clinical_info'],0,50)) ?></div>
                  <?php endif; ?>
                </div>
                <div style="text-align:right">
                  <span class="badge bg-<?= $urgencyColor ?>"><?= e($req['urgency']) ?></span>
                  <div style="font-size:10px;color:var(--text-muted);margin-top:3px"><?= minutesAgo($req['requested_at']) ?></div>
                </div>
              </div>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- ── Result Entry Form ── -->
  <div class="col-lg-8">
    <?php if ($activeRequest && !empty($requestItems)): ?>

      <div class="card mb-3">
        <div class="card-header d-flex justify-content-between align-items-center">
          <span><i class="bi bi-clipboard2-check me-2 text-royal"></i>Enter Results — <?= e($activeRequest['visit_number']) ?></span>
          <span class="badge bg-<?= $activeRequest['urgency']==='Stat'?'danger':($activeRequest['urgency']==='Urgent'?'warning':'secondary') ?>">
            <?= e($activeRequest['urgency']) ?>
          </span>
        </div>
        <div class="card-body" style="padding:12px 16px;background:var(--soft-white);border-bottom:1px solid var(--border-light)">
          <div style="display:flex;gap:20px;flex-wrap:wrap">
            <span style="font-size:13px"><strong>Patient:</strong> <?= e($activeRequest['patient_name']) ?></span>
            <span style="font-size:13px"><strong>Gender:</strong> <?= e($activeRequest['gender']) ?></span>
            <span style="font-size:13px"><strong>Age:</strong> <?= calcAge($activeRequest['date_of_birth']) ?></span>
            <?php if ($activeRequest['clinical_info']): ?>
              <span style="font-size:13px"><strong>Clinical Info:</strong> <?= e($activeRequest['clinical_info']) ?></span>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <form method="POST">
        <?= csrfField() ?>
        <div class="card">
          <div class="card-header"><i class="bi bi-list-check me-2 text-royal"></i>Test Results</div>
          <div class="card-body p-0">
            <div class="table-responsive">
              <table class="table-kinoru" style="font-size:13px">
                <thead>
                  <tr>
                    <th>Test</th>
                    <th>Result</th>
                    <th>Numeric</th>
                    <th>Ref. Range</th>
                    <th style="width:80px;text-align:center">Abnormal</th>
                    <th style="width:80px;text-align:center">Critical</th>
                    <th>Comment</th>
                  </tr>
                </thead>
                <tbody>
                  <?php $currentCat=''; foreach ($requestItems as $item): ?>
                    <?php if ($item['category_name'] !== $currentCat):
                        $currentCat = $item['category_name']; ?>
                      <tr style="background:var(--soft-white)">
                        <td colspan="7" style="font-weight:700;font-size:11px;text-transform:uppercase;letter-spacing:.6px;color:var(--text-secondary);padding:8px 16px">
                          <?= e($currentCat) ?>
                        </td>
                      </tr>
                    <?php endif; ?>
                    <tr>
                      <td>
                        <input type="hidden" name="item_id[]" value="<?= $item['id'] ?>">
                        <div style="font-weight:600"><?= e($item['test_name']) ?></div>
                        <?php if ($item['test_code']): ?>
                          <div style="font-size:10.5px;color:var(--text-muted)"><?= e($item['test_code']) ?></div>
                        <?php endif; ?>
                      </td>
                      <td>
                        <?php if ($item['result_type']==='Positive/Negative'): ?>
                          <select class="form-select form-select-sm" name="result_value[]" style="width:120px">
                            <option value="">—</option>
                            <option value="Negative">Negative</option>
                            <option value="Positive">Positive</option>
                          </select>
                        <?php else: ?>
                          <input type="text" class="form-control form-control-sm" name="result_value[]"
                                 placeholder="Enter result" style="width:140px">
                        <?php endif; ?>
                      </td>
                      <td>
                        <?php if ($item['result_type']==='Numeric'): ?>
                          <input type="number" step="0.001" class="form-control form-control-sm" name="result_numeric[]"
                                 style="width:90px" placeholder="Value">
                        <?php else: ?>
                          <input type="hidden" name="result_numeric[]" value="">
                        <?php endif; ?>
                      </td>
                      <td style="font-size:12px;color:var(--text-secondary)">
                        <?php if ($item['low_normal'] || $item['high_normal']): ?>
                          <?= $item['low_normal']??'' ?> – <?= $item['high_normal']??'' ?>
                          <?= $item['units'] ? ' '.$item['units'] : '' ?>
                        <?php else: ?> — <?php endif; ?>
                      </td>
                      <td style="text-align:center">
                        <input type="checkbox" class="form-check-input" name="is_abnormal[<?= $item['id'] ?>]" value="1">
                      </td>
                      <td style="text-align:center">
                        <input type="checkbox" class="form-check-input border-danger" name="is_critical[<?= $item['id'] ?>]"
                               value="1" style="border-color:var(--critical)">
                      </td>
                      <td>
                        <input type="text" class="form-control form-control-sm" name="result_comment[]"
                               placeholder="Comment…" style="width:140px">
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
          <div class="card-body border-top d-flex gap-3 align-items-center">
            <div class="alert alert-warning mb-0 py-2 px-3 flex-fill" style="font-size:12.5px">
              <i class="bi bi-exclamation-triangle me-1"></i>
              Check <strong>Critical</strong> for any result requiring immediate clinician attention. A notification will be sent automatically.
            </div>
            <button type="submit" class="btn btn-success px-4">
              <i class="bi bi-check-lg me-2"></i>Submit Results
            </button>
          </div>
        </div>
      </form>

    <?php elseif ($activeRequestId > 0 && !$activeRequest): ?>
      <div class="card">
        <div class="card-body" style="text-align:center;padding:48px">
          <i class="bi bi-exclamation-circle" style="font-size:36px;color:var(--critical);display:block;margin-bottom:10px"></i>
          <p style="color:var(--text-muted)">Lab request not found or already completed.</p>
        </div>
      </div>
    <?php else: ?>
      <div class="card">
        <div class="card-body" style="text-align:center;padding:60px 20px">
          <i class="bi bi-flask" style="font-size:52px;color:var(--mist-gray);display:block;margin-bottom:14px"></i>
          <h5 style="color:var(--text-secondary)">Select a Lab Request</h5>
          <p style="color:var(--text-muted);font-size:13px">Choose a pending request from the list on the left to enter results.</p>
        </div>
      </div>
    <?php endif; ?>
  </div>

</div>

</main>
<?php include VIEWS_PATH . '/layouts/footer.php'; ?>
