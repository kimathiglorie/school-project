<?php
/**
 * KINORU DIMIS — Global Utility Functions
 */

declare(strict_types=1);

// ============================================================
// OUTPUT / SECURITY
// ============================================================

function e(mixed $val): string {
    return htmlspecialchars((string)$val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function sanitize(string $val): string {
    return trim(strip_tags($val));
}

function jsonResponse(array $data, int $statusCode = 200): never {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// ============================================================
// FLASH MESSAGES
// ============================================================

function setFlash(string $type, string $message): void {
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function getFlash(): array {
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flashes;
}

function renderFlash(): string {
    $html    = '';
    $flashes = getFlash();
    foreach ($flashes as $flash) {
        $type = match($flash['type']) {
            'success' => 'success',
            'error'   => 'danger',
            'warning' => 'warning',
            default   => 'info',
        };
        $html .= '<div class="alert alert-' . $type . ' alert-dismissible fade show shadow-sm" role="alert">'
               . '<i class="bi bi-' . ($type === 'danger' ? 'exclamation-triangle' : ($type === 'success' ? 'check-circle' : 'info-circle')) . ' me-2"></i>'
               . e($flash['message'])
               . '<button type="button" class="btn-close" data-bs-dismiss="alert"></button>'
               . '</div>';
    }
    return $html;
}

// ============================================================
// DATE / TIME
// ============================================================

function formatDate(?string $date, string $format = DATE_FORMAT_DISPLAY): string {
    if (!$date) return '—';
    try {
        return (new DateTime($date))->format($format);
    } catch (Exception) {
        return '—';
    }
}

function formatDateTime(?string $dt): string {
    return formatDate($dt, DATE_FORMAT_DATETIME);
}

function calcAge(?string $dob): string {
    if (!$dob) return '—';
    try {
        $diff = (new DateTime($dob))->diff(new DateTime());
        if ($diff->y > 0) return $diff->y . ' yr' . ($diff->y > 1 ? 's' : '');
        if ($diff->m > 0) return $diff->m . ' mo';
        return $diff->d . ' day' . ($diff->d !== 1 ? 's' : '');
    } catch (Exception) {
        return '—';
    }
}

function minutesAgo(?string $datetime): string {
    if (!$datetime) return '—';
    $mins = (int)round((time() - strtotime($datetime)) / 60);
    if ($mins < 1)   return 'Just now';
    if ($mins < 60)  return $mins . ' min ago';
    $hrs = (int)floor($mins / 60);
    if ($hrs < 24)   return $hrs . ' hr ago';
    return formatDate($datetime);
}

function waitingDuration(?string $arrivalTime): string {
    if (!$arrivalTime) return '—';
    $mins = (int)round((time() - strtotime($arrivalTime)) / 60);
    if ($mins < 60) return $mins . ' min';
    $hrs = floor($mins / 60);
    $rem = $mins % 60;
    return $hrs . 'h ' . $rem . 'm';
}

// ============================================================
// ID GENERATORS
// ============================================================

function generatePatientNumber(): string {
    $year = date('Y');
    $pdo  = getDB();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM patients WHERE patient_number LIKE :p FOR UPDATE");
        $stmt->execute([':p' => "KIN/{$year}/%"]);
        $count  = (int)$stmt->fetchColumn() + 1;
        $number = sprintf('KIN/%s/%05d', $year, $count);
        $pdo->commit();
        return $number;
    } catch (Exception $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function generateVisitNumber(): string {
    $date = date('Ymd');
    $pdo  = getDB();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM visits WHERE visit_date = CURDATE() FOR UPDATE");
        $stmt->execute();
        $count  = (int)$stmt->fetchColumn() + 1;
        $number = sprintf('KIN/V/%s/%04d', $date, $count);
        $pdo->commit();
        return $number;
    } catch (Exception $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function nextQueueNumber(): int {
    $stmt = getDB()->prepare("SELECT COALESCE(MAX(queue_number),0)+1 FROM visits WHERE visit_date=CURDATE()");
    $stmt->execute();
    return (int)$stmt->fetchColumn();
}

// ============================================================
// PAGINATION
// ============================================================

function paginate(int $total, int $page, int $perPage = RECORDS_PER_PAGE): array {
    $totalPages = (int)ceil($total / $perPage);
    $page       = max(1, min($page, $totalPages ?: 1));
    $offset     = ($page - 1) * $perPage;
    return [
        'total'       => $total,
        'per_page'    => $perPage,
        'current'     => $page,
        'total_pages' => $totalPages,
        'offset'      => $offset,
        'has_prev'    => $page > 1,
        'has_next'    => $page < $totalPages,
    ];
}

function renderPagination(array $pag, string $baseUrl): string {
    if ($pag['total_pages'] <= 1) return '';
    $html = '<nav><ul class="pagination pagination-sm mb-0">';
    $html .= '<li class="page-item ' . (!$pag['has_prev'] ? 'disabled' : '') . '">'
           . '<a class="page-link" href="' . $baseUrl . '&page=' . ($pag['current'] - 1) . '">«</a></li>';
    for ($i = max(1, $pag['current'] - 2); $i <= min($pag['total_pages'], $pag['current'] + 2); $i++) {
        $html .= '<li class="page-item ' . ($i === $pag['current'] ? 'active' : '') . '">'
               . '<a class="page-link" href="' . $baseUrl . '&page=' . $i . '">' . $i . '</a></li>';
    }
    $html .= '<li class="page-item ' . (!$pag['has_next'] ? 'disabled' : '') . '">'
           . '<a class="page-link" href="' . $baseUrl . '&page=' . ($pag['current'] + 1) . '">»</a></li>';
    $html .= '</ul></nav>';
    return $html;
}

// ============================================================
// BADGES / STATUS RENDERING
// ============================================================

function statusBadge(string $status): string {
    $colors = STATUS_BADGE_COLORS;
    $color  = $colors[$status] ?? 'secondary';
    return '<span class="badge bg-' . $color . ' status-badge">' . e($status) . '</span>';
}

function priorityBadge(int $priority): string {
    $labels = QUEUE_PRIORITIES;
    $colors = PRIORITY_BADGE_COLORS;
    $label  = $labels[$priority]  ?? 'Normal';
    $color  = $colors[$priority]  ?? 'secondary';
    return '<span class="badge bg-' . $color . '">' . e($label) . '</span>';
}

// ============================================================
// NOTIFICATIONS
// ============================================================

function getUnreadNotificationCount(): int {
    if (empty($_SESSION['staff_id'])) return 0;
    $stmt = getDB()->prepare("
        SELECT COUNT(*) FROM notifications
        WHERE receiver_id = :sid AND is_read = 0
    ");
    $stmt->execute([':sid' => $_SESSION['staff_id']]);
    return (int)$stmt->fetchColumn();
}

function sendNotification(
    ?int   $senderId,
    int    $receiverId,
    string $type,
    string $message,
    ?string $refTable = null,
    ?int    $refId    = null
): void {
    getDB()->prepare("
        INSERT INTO notifications
            (sender_id, receiver_id, notification_type, reference_table, reference_id, message)
        VALUES (:sid, :rid, :type, :rt, :ri, :msg)
    ")->execute([
        ':sid'  => $senderId,
        ':rid'  => $receiverId,
        ':type' => $type,
        ':rt'   => $refTable,
        ':ri'   => $refId,
        ':msg'  => mb_substr($message, 0, 1000),
    ]);
}

// ============================================================
// MISC
// ============================================================

function redirect(string $url): never {
    header('Location: ' . $url);
    exit;
}

function isPost(): bool {
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

function isGet(): bool {
    return $_SERVER['REQUEST_METHOD'] === 'GET';
}

function post(string $key, mixed $default = ''): mixed {
    return $_POST[$key] ?? $default;
}

function get(string $key, mixed $default = ''): mixed {
    return $_GET[$key] ?? $default;
}

function intPost(string $key, int $default = 0): int {
    return (int)($_POST[$key] ?? $default);
}

function intGet(string $key, int $default = 0): int {
    return (int)($_GET[$key] ?? $default);
}

function renderView(string $path, array $data = []): void {
    extract($data, EXTR_SKIP);
    require VIEWS_PATH . '/' . ltrim($path, '/');
}
