<?php
declare(strict_types=1);

/** Sends the proof of ONE of the logged-in runner's own reports (?report=N, optional &download=1). Nothing else can be requested. */

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/system_report.php';

$user = require_role('runner');
$id   = sr_id_from($_GET['report'] ?? null);
try {
    $report = $id === null ? null : sr_find_own(db(), 'Runner', (int) $user['id'], $id);
} catch (PDOException $ex) {
    error_log('SettleJe runner system report file error: ' . $ex->getMessage());
    $report = null;
}
if ($report === null) {
    http_response_code(404);
    echo 'File not found.';
    exit;
}
sr_stream_proof($report, ($_GET['download'] ?? '') === '1');
