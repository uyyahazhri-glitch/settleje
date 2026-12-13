<?php
declare(strict_types=1);

/**
 * Optional command-line tool: runs the subscription expiry sweep right now (the web app already runs it on every
 * authenticated request). Handy for a Windows Task Scheduler / cron job:  php tools/expire_subscriptions.php
 * Expired subscriptions become 'Expired'; runners without a valid subscription become Inactive and Offline.
 * Orders, chats and payments are never changed.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This tool can only be run from the command line.');
}

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/runner_subscription.php';

$r = rs_expire_due(db());
echo 'Subscriptions marked Expired: ' . $r['expired'] . PHP_EOL . 'Runner accounts set Inactive: ' . $r['deactivated'] . PHP_EOL;
