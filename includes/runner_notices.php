<?php
declare(strict_types=1);

/**
 * Runner notifications shared by EVERY Runner Module page (the bell in the top bar) and the Dashboard list.
 * The existing runner notices (runner_dash_notifications) are unchanged (same text, same rules); System Report notices are
 * added to them.
 *
 * Read / unread:
 *   - an existing notice is READ only when runner_notice_reads holds a row (this runner, md5 of the notice's CURRENT text).
 *     Clicking a notice (runner/notice_read.php) saves just that one; opening a page or the panel writes nothing. If the
 *     situation changes (1 pending request becomes 2, "ends in 5 days" becomes "4 days") the text changes, so it is a new,
 *     UNREAD notice again;
 *   - a System Report notice is read when the runner opens that report (state lives on the report itself).
 * Every query is limited to the runner id from the session. If the table has not been created yet, every notice simply
 * counts as unread and nothing breaks.
 */

require_once __DIR__ . '/runner_dashboard.php';
require_once __DIR__ . '/system_report.php';

/** All notices of one runner: existing notices first, then System Report notices (['href', 'read', ...]). */
function runner_all_notices(PDO $pdo, int $runnerId, ?array $profile, array $stats, ?array $sub): array
{
    $notices = runner_dash_notifications($profile, $stats, $sub);
    $saved = [];
    try {
        $st = $pdo->prepare('SELECT notice_hash FROM runner_notice_reads WHERE runner_id = :id');
        $st->execute([':id' => $runnerId]);
        foreach ($st->fetchAll() as $row) {
            $saved[(string) $row['notice_hash']] = true;
        }
    } catch (PDOException $ex) {
        error_log('SettleJe runner notice reads unavailable (run add_runner_notice_reads.sql?): ' . $ex->getMessage());
    }
    foreach ($notices as &$n) {
        $n['hash'] = md5($n['text']);
        $n['read'] = isset($saved[$n['hash']]);
    }
    unset($n);
    try {
        foreach (sr_user_notices($pdo, 'Runner', $runnerId, 'runner/system_report_view.php') as $n) {
            $notices[] = $n;
        }
    } catch (PDOException $ex) {
        error_log('SettleJe runner report notices unavailable (run add_system_reports.sql?): ' . $ex->getMessage());
    }
    return $notices;
}

function runner_unread_count(array $notices): int
{
    return count(array_filter($notices, static fn (array $n): bool => !($n['read'] ?? false)));
}

/** Bell number for the top bar of any runner page. Never throws: a database problem just shows no badge. */
function runner_bell_count(int $runnerId): int
{
    try {
        $pdo = db();
        return runner_unread_count(runner_all_notices(
            $pdo, $runnerId, runner_dash_profile($pdo, $runnerId), runner_dash_stats($pdo, $runnerId), runner_dash_subscription($pdo, $runnerId)
        ));
    } catch (Throwable $ex) {
        error_log('SettleJe runner bell count error: ' . $ex->getMessage());
        return 0;
    }
}

/**
 * Marks ONE of the runner's own current notices as read. $hash must be the hash of one of that runner's notices right now
 * (System Report notices are read by opening the report, so they are not accepted here); otherwise nothing is written and
 * false is returned. Returns true when the notice is read afterwards.
 */
function runner_mark_notice_read(PDO $pdo, int $runnerId, $hash): bool
{
    if (!is_string($hash) || !preg_match('/^[0-9a-f]{32}$/', $hash)) {
        return false;
    }
    $target = null;
    foreach (runner_all_notices($pdo, $runnerId, runner_dash_profile($pdo, $runnerId), runner_dash_stats($pdo, $runnerId), runner_dash_subscription($pdo, $runnerId)) as $n) {
        if (!isset($n['href']) && hash_equals($n['hash'], $hash)) {
            $target = $n;
            break;
        }
    }
    if ($target === null) {
        return false;
    }
    if ($target['read']) {
        return true;                      // already read: nothing to change
    }
    try {
        $pdo->prepare('INSERT INTO runner_notice_reads (runner_id, notice_hash) VALUES (:r, :h)')->execute([':r' => $runnerId, ':h' => $hash]);
    } catch (PDOException $ex) {
        if ($ex->getCode() === '23000') {  // a parallel click already saved it
            return true;
        }
        throw $ex;
    }
    return true;
}

/** Unread count for one runner right now (used by the notice_read endpoint to answer after a click). */
function runner_current_unread(PDO $pdo, int $runnerId): int
{
    return runner_unread_count(runner_all_notices($pdo, $runnerId, runner_dash_profile($pdo, $runnerId), runner_dash_stats($pdo, $runnerId), runner_dash_subscription($pdo, $runnerId)));
}
