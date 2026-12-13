<?php
declare(strict_types=1);

/**
 * Customer notifications: shared by EVERY Customer Module page (the bell in the top bar) and the Dashboard list.
 *
 * The notices themselves are still calculated by cust_dash_notifications() (text and rules unchanged). This file only
 * adds the read / unread state, saved in customer_notice_reads (one row per customer + notice key):
 *   - a notice is READ only when its saved hash equals the hash of its CURRENT text;
 *   - so clicking a notice marks just that one as read, and if the situation changes later (e.g. 1 pending order
 *     becomes 2) the text changes and the notice is UNREAD again;
 *   - opening a page or the notification panel never writes anything.
 * Every query is limited to the logged-in customer's id (from the session) and uses prepared statements.
 * If the table has not been created yet, every notice simply counts as unread and nothing breaks.
 */

require_once __DIR__ . '/customer_dashboard.php';
require_once __DIR__ . '/system_report.php';      // System Report notices (their read state lives on the report itself)

function cn_hash(string $text): string
{
    return md5($text);
}

/** The customer's current notices, each with 'key', 'type', 'text', 'hash' and 'read' (bool). */
function cn_list(PDO $pdo, int $customerId): array
{
    $notices = cust_dash_notifications(cust_dash_profile($pdo, $customerId), cust_dash_stats($pdo, $customerId));
    $saved = [];
    try {
        $stmt = $pdo->prepare('SELECT notice_key, notice_hash FROM customer_notice_reads WHERE customer_id = :id');
        $stmt->execute([':id' => $customerId]);
        foreach ($stmt->fetchAll() as $row) {
            $saved[(string) $row['notice_key']] = (string) $row['notice_hash'];
        }
    } catch (PDOException $ex) {
        error_log('SettleJe notice reads unavailable (run add_notice_reads.sql?): ' . $ex->getMessage());
    }
    foreach ($notices as &$n) {
        $n['hash'] = cn_hash($n['text']);
        $n['read'] = isset($saved[$n['key']]) && hash_equals($saved[$n['key']], $n['hash']);
    }
    unset($n);
    // System Report notices (Under Review / Resolved): clickable, read when the customer opens that report.
    try {
        foreach (sr_user_notices($pdo, 'Customer', $customerId, 'customer/system_report_view.php') as $rn) {
            $rn['hash'] = cn_hash($rn['text']);
            $notices[] = $rn;
        }
    } catch (PDOException $ex) {
        error_log('SettleJe customer report notices unavailable (run add_system_reports.sql?): ' . $ex->getMessage());
    }
    return $notices;
}

function cn_unread_count(array $notices): int
{
    return count(array_filter($notices, static fn (array $n): bool => !$n['read']));
}

/** Bell number for the top bar of any customer page. Never throws: a database problem just shows no badge. */
function cn_bell_count(int $customerId): int
{
    try {
        return cn_unread_count(cn_list(db(), $customerId));
    } catch (Throwable $ex) {
        error_log('SettleJe bell count error: ' . $ex->getMessage());
        return 0;
    }
}

/**
 * Marks ONE of the customer's own current notices as read. $key must be one of that customer's notices right now,
 * otherwise nothing is written and false is returned. Returns true when the notice is read afterwards.
 */
function cn_mark_read(PDO $pdo, int $customerId, string $key): bool
{
    $target = null;
    foreach (cn_list($pdo, $customerId) as $n) {
        if ($n['key'] === $key && !isset($n['href'])) {          // report notices are read by opening the report, not here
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
    $pdo->beginTransaction();
    try {
        $del = $pdo->prepare('DELETE FROM customer_notice_reads WHERE customer_id = :c AND notice_key = :k');
        $del->execute([':c' => $customerId, ':k' => $key]);
        $ins = $pdo->prepare('INSERT INTO customer_notice_reads (customer_id, notice_key, notice_hash) VALUES (:c, :k, :h)');
        $ins->execute([':c' => $customerId, ':k' => $key, ':h' => $target['hash']]);
        $pdo->commit();
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($ex->getCode() === '23000') {  // a parallel click already saved it
            return true;
        }
        throw $ex;
    }
    return true;
}
