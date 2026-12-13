<?php
declare(strict_types=1);

/** Serves a subscription image to a logged-in ADMIN only: ?type=proof&id=N (a runner's payment proof) or ?type=qr (the DuitNow QR). */

require_once __DIR__ . '/../../includes/role_check.php';
require_once __DIR__ . '/../../includes/runner_subscription.php';

require_role('admin');
$type = (string) ($_GET['type'] ?? '');

try {
    $pdo = db();
    if ($type === 'qr') {
        rs_stream(rs_instructions($pdo)['duitnow_qr_path']);
    }
    if ($type === 'proof') {
        $id = rs_id($_GET['id'] ?? null);
        if ($id !== null) {
            $st = $pdo->prepare('SELECT payment_proof_path FROM runner_subscriptions WHERE subscription_id = :id LIMIT 1');
            $st->execute([':id' => $id]);
            $path = $st->fetchColumn();
            if (is_string($path) && $path !== '') {
                rs_stream($path);
            }
        }
    }
} catch (PDOException $ex) {
    error_log('SettleJe admin subscription file error: ' . $ex->getMessage());
}
http_response_code(404);
echo 'File not found.';
