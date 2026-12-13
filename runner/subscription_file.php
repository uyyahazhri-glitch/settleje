<?php
declare(strict_types=1);

/**
 * Serves subscription images to a logged-in runner only (uploads/ is closed to direct web access).
 *   ?type=proof&id=N : the runner's OWN payment proof for subscription N (another runner's id gives 404)
 *   ?type=qr         : the DuitNow QR the admin configured
 */

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/runner_subscription.php';

$user     = require_role('runner');
$runnerId = (int) $user['id'];
$type     = (string) ($_GET['type'] ?? '');

try {
    $pdo = db();
    if ($type === 'qr') {
        rs_stream(rs_instructions($pdo)['duitnow_qr_path']);
    }
    if ($type === 'proof') {
        $id = rs_id($_GET['id'] ?? null);
        if ($id !== null) {
            $st = $pdo->prepare('SELECT payment_proof_path FROM runner_subscriptions WHERE subscription_id = :id AND runner_id = :r LIMIT 1');
            $st->execute([':id' => $id, ':r' => $runnerId]);          // the runner id comes from the session
            $path = $st->fetchColumn();
            if (is_string($path) && $path !== '') {
                rs_stream($path);
            }
        }
    }
} catch (PDOException $ex) {
    error_log('SettleJe subscription file error: ' . $ex->getMessage());
}
http_response_code(404);
echo 'File not found.';
