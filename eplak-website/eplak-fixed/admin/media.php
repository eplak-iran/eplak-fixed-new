<?php
/* Private upload delivery for authenticated admin pages. */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once dirname(__DIR__) . '/shared/media.php';
require_once dirname(__DIR__) . '/shared/support.php';

$type = strtolower(trim((string) ($_GET['type'] ?? 'report')));
$relative = trim((string) ($_GET['f'] ?? ''));
if ($relative === '' || strpos($relative, '..') !== false || strpos($relative, "\0") !== false) {
    http_response_code(404);
    exit('Not found');
}

if ($type === 'report') {
    eplakRequirePermission('reports.view');
    try {
        $stmt = $pdo->prepare('SELECT report_id FROM report_media WHERE file_path = :path LIMIT 1');
        $stmt->execute([':path' => $relative]);
        $reportId = (int) $stmt->fetchColumn();
    } catch (Throwable $e) {
        $reportId = 0;
    }
    if ($reportId <= 0 || !getScopedReportById($pdo, $reportId, eplakAdminScope($pdo))) {
        http_response_code(404);
        exit('Not found');
    }
    $base = realpath(dirname(__DIR__) . '/uploads/reports');
} elseif ($type === 'support') {
    eplakRequirePermission('support');
    $safe = eplakSupportAttachmentPath($relative);
    if ($safe === null) {
        http_response_code(404);
        exit('Not found');
    }
    try {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM ' . EPLAK_SUPPORT_TABLE . ' WHERE media_path = :path');
        $stmt->execute([':path' => $relative]);
        if ((int) $stmt->fetchColumn() < 1) {
            http_response_code(404);
            exit('Not found');
        }
    } catch (Throwable $e) {
        http_response_code(404);
        exit('Not found');
    }
    $full = $safe;
    $base = null;
} else {
    http_response_code(404);
    exit('Not found');
}

if ($type === 'report') {
    $prefix = 'uploads/reports/';
    if (strpos(str_replace('\\', '/', $relative), $prefix) !== 0 || $base === false) {
        http_response_code(404);
        exit('Not found');
    }
    $full = realpath($base . '/' . substr($relative, strlen($prefix)));
    if ($full === false || strpos($full, $base . DIRECTORY_SEPARATOR) !== 0 || !is_file($full)) {
        http_response_code(404);
        exit('Not found');
    }
}

$mime = 'application/octet-stream';
if (function_exists('finfo_open')) {
    $finfo = @finfo_open(FILEINFO_MIME_TYPE);
    if ($finfo) {
        $detected = (string) @finfo_file($finfo, $full);
        @finfo_close($finfo);
        if ($detected !== '') $mime = $detected;
    }
}
while (ob_get_level() > 0) ob_end_clean();
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($full));
header('Content-Disposition: ' . (preg_match('#^(image|video)/#', $mime) ? 'inline' : 'attachment') . '; filename="' . basename($full) . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');
readfile($full);
exit;
