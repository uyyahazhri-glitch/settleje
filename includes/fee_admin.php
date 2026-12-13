<?php
declare(strict_types=1);

/**
 * Admin > Delivery Fee Management.
 *
 * The existing SettleJe model (see settleje_database.sql) is a fixed fee per order, chosen by delivery category:
 *   delivery_fee_settings : one row per category ('Campus', 'Out-Campus'), column fee_amount  (the CURRENT rate)
 *   orders                : delivery_fee is a snapshot copied from the rate when the order is placed (the CHARGED fee)
 * This file only changes the current rate. It never touches orders, so existing orders keep the fee they were charged.
 * Every query uses PDO prepared statements.
 */

require_once __DIR__ . '/order_admin.php';     // order_money(), customer_format_date() and the other admin helpers

const FEE_CATEGORIES = ['Campus', 'Out-Campus'];   // delivery_fee_settings.delivery_category / orders.delivery_category
const FEE_MAX_CENTS  = 99999;                      // RM 999.99 upper limit accepted by the form

/** Current configured rates, one entry per category: ['fee' => '3.00'|null, 'updated_at', 'updated_by']. */
function fee_current_settings(PDO $pdo): array
{
    $out = array_fill_keys(FEE_CATEGORIES, ['fee' => null, 'updated_at' => null, 'updated_by' => null]);
    $rows = $pdo->query(
        'SELECT s.delivery_category, s.fee_amount, s.updated_at, a.name AS updated_by
         FROM delivery_fee_settings s LEFT JOIN admins a ON a.admin_id = s.updated_by_admin_id'
    )->fetchAll();
    foreach ($rows as $row) {
        if (isset($out[$row['delivery_category']])) {
            $out[$row['delivery_category']] = [
                'fee' => number_format((float) $row['fee_amount'], 2, '.', ''),
                'updated_at' => $row['updated_at'],
                'updated_by' => $row['updated_by'],
            ];
        }
    }
    return $out;
}

/**
 * The trusted rate for a new order of the given category, as a "3.00" string, or null if it is not configured.
 * Order placement must call this on the server and store the result in orders.delivery_fee; it must never use a
 * fee sent by the browser.
 */
function fee_rate_for_category(PDO $pdo, string $category): ?string
{
    if (!in_array($category, FEE_CATEGORIES, true)) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT fee_amount FROM delivery_fee_settings WHERE delivery_category = :c LIMIT 1');
    $stmt->execute([':c' => $category]);
    $value = $stmt->fetchColumn();
    return $value === false ? null : number_format((float) $value, 2, '.', '');
}

/**
 * Validates one typed amount. Returns [errorMessage|null, cents|null].
 * Accepts digits with an optional dot and 1-2 decimals ("3", "3.5", "3.50"). Rejects empty, negative, letters,
 * more than 2 decimals, exponent forms, thousands separators and anything above RM 999.99.
 */
function fee_parse_amount(string $raw): array
{
    $v = trim($raw);
    if ($v === '') {
        return ['Please enter a fee amount.', null];
    }
    if (!preg_match('/^[0-9]{1,6}(\.[0-9]{1,2})?$/D', $v)) {
        return ['Enter a valid amount in RM using numbers only, with at most 2 decimals (for example 3.00).', null];
    }
    $cents = (int) round(((float) $v) * 100);
    if ($cents > FEE_MAX_CENTS) {
        return ['The fee cannot be more than RM 999.99.', null];
    }
    return [null, $cents];
}

/**
 * Saves the submitted rates. $input = ['Campus' => '3.00', 'Out-Campus' => '5'].
 * Returns ['ok', 'errors' (by category), 'general', 'changed' (list of categories whose rate changed)].
 * Nothing is saved unless every field is valid. Only delivery_fee_settings is written.
 */
function fee_update_settings(PDO $pdo, array $input, int $adminId): array
{
    $errors = [];
    $cents  = [];
    foreach (FEE_CATEGORIES as $cat) {
        [$err, $c] = fee_parse_amount((string) ($input[$cat] ?? ''));
        if ($err !== null) {
            $errors[$cat] = $err;
        } else {
            $cents[$cat] = $c;
        }
    }
    if ($errors) {
        return ['ok' => false, 'errors' => $errors, 'general' => null, 'changed' => []];
    }

    try {
        $current = fee_current_settings($pdo);
        $changed = [];
        $pdo->beginTransaction();
        foreach (FEE_CATEGORIES as $cat) {
            $new = number_format($cents[$cat] / 100, 2, '.', '');
            if ($current[$cat]['fee'] === $new) {
                continue;                                   // unchanged: leave the row (and "updated by") alone
            }
            if ($current[$cat]['fee'] === null) {
                $stmt = $pdo->prepare('INSERT INTO delivery_fee_settings (delivery_category, fee_amount, updated_by_admin_id) VALUES (:c, :f, :a)');
            } else {
                $stmt = $pdo->prepare('UPDATE delivery_fee_settings SET fee_amount = :f, updated_by_admin_id = :a WHERE delivery_category = :c');
            }
            $stmt->execute([':c' => $cat, ':f' => $new, ':a' => $adminId]);
            $changed[] = $cat;
        }
        $pdo->commit();
        return ['ok' => true, 'errors' => [], 'general' => null, 'changed' => $changed];
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('SettleJe delivery fee update error: ' . $ex->getMessage());
        return ['ok' => false, 'errors' => [], 'general' => 'Unable to save the delivery fees right now. Please try again.', 'changed' => []];
    }
}

/**
 * Fees already CHARGED on orders (orders.delivery_fee snapshots), separate from the configured rates.
 * Returns ['total' => [...], 'completed_sum' => float, 'by_category' => [cat => [...]]]. Each order is counted once.
 */
function fee_charged_stats(PDO $pdo): array
{
    $row = $pdo->query(
        "SELECT COUNT(*) AS n, COALESCE(SUM(delivery_fee), 0) AS total_fee, COALESCE(AVG(delivery_fee), 0) AS avg_fee,
                COALESCE(SUM(CASE WHEN order_status = 'Completed' THEN delivery_fee ELSE 0 END), 0) AS completed_fee,
                COALESCE(SUM(CASE WHEN order_status = 'Completed' THEN 1 ELSE 0 END), 0) AS completed_n
         FROM orders"
    )->fetch();

    $by = array_fill_keys(FEE_CATEGORIES, ['n' => 0, 'sum' => 0.0, 'avg' => 0.0, 'min' => null, 'max' => null]);
    $cat = $pdo->query(
        'SELECT delivery_category, COUNT(*) AS n, SUM(delivery_fee) AS s, AVG(delivery_fee) AS a, MIN(delivery_fee) AS lo, MAX(delivery_fee) AS hi
         FROM orders GROUP BY delivery_category'
    )->fetchAll();
    foreach ($cat as $c) {
        if (isset($by[$c['delivery_category']])) {
            $by[$c['delivery_category']] = ['n' => (int) $c['n'], 'sum' => (float) $c['s'], 'avg' => (float) $c['a'],
                                            'min' => (float) $c['lo'], 'max' => (float) $c['hi']];
        }
    }
    return [
        'orders'        => (int) $row['n'],
        'total'         => (float) $row['total_fee'],
        'avg'           => (float) $row['avg_fee'],
        'completed_sum' => (float) $row['completed_fee'],
        'completed_n'   => (int) $row['completed_n'],
        'by_category'   => $by,
    ];
}
