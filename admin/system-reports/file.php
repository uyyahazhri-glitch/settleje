<?php
declare(strict_types=1);

/** Sends the proof of one system report (?id=N, optional &download=1) to a logged-in ADMIN only. */

require_once __DIR__ . '/../../includes/role_check.php';
require_once __DIR__ . '/../../includes/customer_admin.php';
require_once __DIR__ . '/../../includes/system_report.php';

require_role('admin');
$id = sr_id_from($_GET['id'] ?? null);
try {
    $report = $id === null ? null : sr_admin_find(db(), $id);
} catch (PDOException $ex) {
    error_log('SettleJe admin system report file error: ' . $ex->getMessage());
    $report = null;
}
if ($report === null) {
    http_response_code(404);
    echo 'File not found.';
    exit;
}
sr_stream_proof($report, ($_GET['download'] ?? '') === '1');
