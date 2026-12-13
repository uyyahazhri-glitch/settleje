<?php
declare(strict_types=1);

/**
 * Customer > Create Order -> Review Order Summary -> Confirm Order.
 *
 * Nothing is written to the database until Confirm Order. The form answers are kept in the customer's own PHP session
 * (the "draft"), so Back / editing never loses them and never creates an order.
 *
 * What is stored, using ONLY the existing tables (no database change):
 *   orders       customer_id, runner_id (the selected runner), delivery_location, delivery_category,
 *                item_cost = 0.00 ("entered after the runner accepts"), delivery_fee = the trusted fee from
 *                delivery_fee_settings (never a value from the browser), order_status = 'Pending' (= waiting for the runner).
 *   order_items  item_name, quantity, item_details. orders has no pickup / instructions columns, so those are saved as
 *                labelled lines inside item_details ("Pickup location: ...", "Instructions: ...").
 *   orders.payment_preference ('QR' | 'Cash', NULL on older orders): only what the customer SAYS they prefer, chosen on the
 *                Review Order Summary. It is NOT a payment: no payments row is created and nothing is marked Paid.
 *                (Needs add_payment_preference.sql once - the only database change.)
 *   order_messages  one server-written notice "[[sys:pref]]" in the new order's chat, so the runner sees the preference.
 *   No payments row is created here (the runner creates it inside the Chatbox), and no status or payment value is invented.
 */

require_once __DIR__ . '/customer_runners.php';   // selection helpers, cr_find_runner(), cr_revalidate_selection()
require_once __DIR__ . '/fee_admin.php';          // fee_rate_for_category(), FEE_CATEGORIES

const CO_MAX_ITEM_NAME    = 150;
const CO_MAX_PICKUP       = 150;
const CO_MAX_DELIVERY     = 255;     // orders.delivery_location is VARCHAR(255)
const CO_MAX_DETAILS      = 500;
const CO_MAX_INSTRUCTIONS = 300;
const CO_MAX_QUANTITY     = 99;
/** Payment preference values (stored in orders.payment_preference) and the names shown to people. */
const CO_PAYMENT_METHODS  = ['QR' => 'QR Code', 'Cash' => 'Cash'];

/* ------------------------------------------------------------------ */
/* Draft (session)                                                    */
/* ------------------------------------------------------------------ */

function co_empty_fields(): array
{
    return ['delivery_category' => '', 'item_name' => '', 'item_details' => '', 'quantity' => '1', 'pickup_location' => '', 'delivery_location' => '', 'instructions' => ''];
}

/** The customer's saved form answers, or null. A draft that belongs to another customer is ignored. */
function co_draft(int $customerId): ?array
{
    $d = $_SESSION['order_draft'] ?? null;
    if (!is_array($d) || (int) ($d['customer_id'] ?? 0) !== $customerId || !is_array($d['fields'] ?? null)) {
        return null;
    }
    return $d;
}

function co_save_draft(int $customerId, array $fields): void
{
    $keep = co_draft($customerId)['payment'] ?? null;               // editing the order keeps the payment choice already made
    $_SESSION['order_draft'] = ['customer_id' => $customerId, 'fields' => $fields, 'nonce' => bin2hex(random_bytes(16))]
        + ($keep !== null ? ['payment' => $keep] : []);
}

/** The payment preference chosen so far for this customer's draft ('QR' | 'Cash'), or null when none. */
function co_payment_get(int $customerId): ?string
{
    $p = co_draft($customerId)['payment'] ?? null;
    return is_string($p) && isset(CO_PAYMENT_METHODS[$p]) ? $p : null;
}

/** Whitelist check: returns 'QR' / 'Cash', or null for anything else (missing, empty, unknown, array). */
function co_payment_clean($value): ?string
{
    return is_string($value) && isset(CO_PAYMENT_METHODS[$value]) ? $value : null;
}

function co_payment_set(int $customerId, string $method): void
{
    if (co_draft($customerId) !== null && isset(CO_PAYMENT_METHODS[$method])) {
        $_SESSION['order_draft']['payment'] = $method;
    }
}

function co_clear_draft(): void
{
    unset($_SESSION['order_draft']);
}

/* ------------------------------------------------------------------ */
/* Validation                                                         */
/* ------------------------------------------------------------------ */

/** Trims and collapses whitespace; null when the text contains control characters or is not valid UTF-8. */
function co_line($raw): ?string
{
    if (!is_string($raw)) {
        return '';
    }
    $t = preg_replace('/\s+/u', ' ', $raw);
    if ($t === null || preg_match('/\p{C}/u', $t)) {
        return null;
    }
    return trim($t);
}

/** Returns [cleanFields, errors]. $errors is keyed by field name; empty means valid. */
function co_validate(array $in): array
{
    $f = co_empty_fields();
    $err = [];

    $cat = is_string($in['delivery_category'] ?? null) ? $in['delivery_category'] : '';
    if (!in_array($cat, FEE_CATEGORIES, true)) {
        $err['delivery_category'] = 'Please choose a delivery category (Campus or Out-Campus).';
    } else {
        $f['delivery_category'] = $cat;
    }

    $text = [
        'item_name'         => ['Item name',          CO_MAX_ITEM_NAME,    true,  'Please enter the item you want delivered.'],
        'item_details'      => ['Item description',   CO_MAX_DETAILS,      false, ''],
        'pickup_location'   => ['Pickup location',    CO_MAX_PICKUP,       true,  'Please enter where the runner should pick the item up.'],
        'delivery_location' => ['Delivery location',  CO_MAX_DELIVERY,     true,  'Please enter where the item should be delivered.'],
        'instructions'      => ['Additional instructions', CO_MAX_INSTRUCTIONS, false, ''],
    ];
    foreach ($text as $key => [$label, $max, $required, $emptyMsg]) {
        $v = co_line($in[$key] ?? '');
        if ($v === null) {
            $err[$key] = $label . ' contains characters that are not allowed.';
        } elseif ($v === '' && $required) {
            $err[$key] = $emptyMsg;
        } elseif (mb_strlen($v) > $max) {
            $err[$key] = $label . ' must be ' . $max . ' characters or fewer.';
        }
        $f[$key] = $v ?? '';
    }

    $q = is_string($in['quantity'] ?? null) ? trim($in['quantity']) : '';
    if ($q === '' || !ctype_digit($q) || strlen($q) > 3 || (int) $q < 1 || (int) $q > CO_MAX_QUANTITY) {
        $err['quantity'] = 'Quantity must be a whole number from 1 to ' . CO_MAX_QUANTITY . '.';
        $f['quantity'] = is_string($in['quantity'] ?? null) ? mb_substr(trim($in['quantity']), 0, 10) : '';
    } else {
        $f['quantity'] = (string) (int) $q;
    }
    return [$f, $err];
}

/** item_details text as stored: labelled lines (see the file comment). */
function co_pack_details(array $f): string
{
    $lines = ['Pickup location: ' . $f['pickup_location']];
    if ($f['item_details'] !== '') {
        $lines[] = 'Details: ' . $f['item_details'];
    }
    if ($f['instructions'] !== '') {
        $lines[] = 'Instructions: ' . $f['instructions'];
    }
    return implode("\n", $lines);
}

/** Reads the labelled lines back for display: ['pickup' => , 'details' => , 'instructions' => ] (missing = ''). */
function co_unpack_details(?string $text): array
{
    $out = ['pickup' => '', 'details' => '', 'instructions' => ''];
    foreach (preg_split('/\r?\n/', (string) $text) as $line) {
        if (str_starts_with($line, 'Pickup location: ')) {
            $out['pickup'] = substr($line, 17);
        } elseif (str_starts_with($line, 'Details: ')) {
            $out['details'] = substr($line, 9);
        } elseif (str_starts_with($line, 'Instructions: ')) {
            $out['instructions'] = substr($line, 14);
        }
    }
    return $out;
}

/* ------------------------------------------------------------------ */
/* Pricing + creating the order                                       */
/* ------------------------------------------------------------------ */

/**
 * Payment summary for the review page. The delivery fee is the CURRENT value from delivery_fee_settings (Delivery Fee
 * Management). The item cost is not known yet - it is entered after the runner accepts - so it is RM 0.00 now and the
 * total is the delivery fee only. Returns null when no fee is configured for the category.
 */
function co_pricing(PDO $pdo, string $category): ?array
{
    $fee = fee_rate_for_category($pdo, $category);
    if ($fee === null) {
        return null;
    }
    return ['item_cost' => '0.00', 'delivery_fee' => $fee, 'total' => number_format((float) $fee, 2, '.', '')];
}

/**
 * Saves the order. Everything is re-validated here; nothing from the browser is trusted for the runner, fee or total.
 * One transaction: the runner row is locked and re-checked (Active + Online), then orders + order_items are inserted.
 * Returns ['id' => orderId|null, 'error' => string, 'fee_changed' => bool].
 */
function co_create_order(PDO $pdo, int $customerId, int $runnerId, array $fields, string $shownFee, ?string $payment = null): array
{
    if (co_payment_clean($payment) === null) {
        return ['id' => null, 'error' => 'Please select a payment method (QR Code or Cash) before confirming your order.', 'fee_changed' => false, 'need_payment' => true];
    }
    [$f, $errors] = co_validate($fields);
    if ($errors) {
        return ['id' => null, 'error' => 'Some order details are not valid. Please check your order again.', 'fee_changed' => false];
    }
    $pricing = co_pricing($pdo, $f['delivery_category']);
    if ($pricing === null) {
        return ['id' => null, 'error' => 'The delivery fee for this category is not available right now. Please try again later.', 'fee_changed' => false];
    }
    if ($shownFee !== $pricing['delivery_fee']) {
        return ['id' => null, 'error' => 'The delivery fee changed from RM ' . $shownFee . ' to RM ' . $pricing['delivery_fee'] . '. Please review your order again.', 'fee_changed' => true];
    }

    $pdo->beginTransaction();
    try {
        $lock = $pdo->prepare("SELECT runner_id FROM runners WHERE runner_id = :id AND account_status = 'Active' AND availability = 'Online' AND " . rs_sql_valid('runners') . " LIMIT 1 FOR UPDATE");
        $lock->execute([':id' => $runnerId]);
        if ($lock->fetchColumn() === false) {
            $pdo->rollBack();
            return ['id' => null, 'error' => 'Your selected runner is no longer available. Please select another runner.', 'fee_changed' => false];
        }
        $pdo->prepare(
            'INSERT INTO orders (customer_id, runner_id, delivery_location, delivery_category, item_cost, delivery_fee, payment_preference)
             VALUES (:c, :r, :loc, :cat, :cost, :fee, :pay)'
        )->execute([':c' => $customerId, ':r' => $runnerId, ':loc' => $f['delivery_location'], ':cat' => $f['delivery_category'], ':cost' => $pricing['item_cost'], ':fee' => $pricing['delivery_fee'], ':pay' => $payment]);
        $orderId = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO order_items (order_id, item_name, item_details, quantity) VALUES (:o, :n, :d, :q)')
            ->execute([':o' => $orderId, ':n' => $f['item_name'], ':d' => co_pack_details($f), ':q' => (int) $f['quantity']]);
        // The preference notice for the order's chat. Written once, in the same transaction as the order, so a refresh
        // or a second click can never add another. It is sent in the customer's name; the marker is server-only
        // (typed text can never contain "[[").
        $pdo->prepare("INSERT INTO order_messages (order_id, sender_role, sender_customer_id, sender_runner_id, message_text) VALUES (:o, 'Customer', :c, NULL, :t)")
            ->execute([':o' => $orderId, ':c' => $customerId, ':t' => "[[sys:pref]]\nPayment Method: " . CO_PAYMENT_METHODS[$payment]]);
        $pdo->commit();
        return ['id' => $orderId, 'error' => '', 'fee_changed' => false];
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}

/** The customer's own phone + email, shown (read-only) on the form as the contact details the runner can use. */
function co_contact(PDO $pdo, int $customerId): array
{
    $stmt = $pdo->prepare('SELECT name, phone_number, email FROM customers WHERE customer_id = :id LIMIT 1');
    $stmt->execute([':id' => $customerId]);
    return $stmt->fetch() ?: ['name' => '', 'phone_number' => '', 'email' => ''];
}
