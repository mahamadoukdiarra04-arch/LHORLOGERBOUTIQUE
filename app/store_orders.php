<?php
declare(strict_types=1);

function store_phone(string $raw): ?string {
    $digits = preg_replace('/[\s.\p{Z}()-]+/u', '', $raw);
    if (!preg_match('/^(?:(?:\+|00)?223)?([0-9]{8})$/D', $digits ?? '', $parts)) return null;
    return '+223' . $parts[1];
}

function store_contact_errors(array $data): array {
    $errors = [];
    foreach (['first_name' => 'prénom', 'last_name' => 'nom', 'phone' => 'téléphone', 'district' => 'quartier'] as $key => $label) {
        $value = trim((string) ($data[$key] ?? ''));
        if ($key === 'phone') {
            if (!store_phone($value)) $errors[$key] = 'Vérifiez les 8 chiffres de votre numéro.';
        } elseif (mb_strlen($value) < 2 || mb_strlen($value) > ($key === 'district' ? 150 : 100)) {
            $errors[$key] = "Vérifiez votre $label.";
        }
    }
    return $errors;
}

function store_lines(array $lines, array $catalog): array {
    $items = [];
    foreach ($lines as $line) {
        $slug = $line['slug'] ?? '';
        $variant = $line['variant'] ?? '';
        $qty = filter_var($line['quantity'] ?? 1, FILTER_VALIDATE_INT);
        if (!is_string($slug) || !is_string($variant) || !isset($catalog[$slug]['variants'][$variant]) || $qty < 1 || $qty > 10) return [];
        $items[] = ['slug' => $slug, 'product' => $catalog[$slug], 'variant' => $variant, 'quantity' => $qty];
    }
    return $items;
}

function store_selection(array $lines): array {
    $keys = [];
    foreach ($lines as $line) $keys[] = $line['slug'] . ':' . $line['variant'];
    sort($keys, SORT_STRING);
    return array_values(array_unique($keys));
}

// A per-number lock also serializes requests from different sessions/devices.
// Acquire BEFORE starting the transaction, so even a waiting request sees the commit.
function store_phone_lock(PDO $pdo, string $phone): string {
    $lock = 'lh:checkout:' . substr(hash('sha256', $phone), 0, 48);
    $get = $pdo->prepare('SELECT GET_LOCK(?, 5)');
    $get->execute([$lock]);
    if ((int) $get->fetchColumn() !== 1) throw new RuntimeException('Commande en cours.');
    return $lock;
}
function store_unlock(PDO $pdo, string $lock): void {
    $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);
}

function store_duplicate(PDO $pdo, string $phone, array $lines, string $except = ''): bool {
    $query = $pdo->prepare("SELECT o.phone, o.order_ref, o.variant, p.slug
        FROM orders o JOIN products p ON p.id = o.product_id
        WHERE o.created_at >= NOW() - INTERVAL 24 HOUR
        AND o.status IN ('À confirmer', 'Confirmée', 'En livraison') AND o.order_ref <> ?");
    $query->execute([$except]);
    $groups = [];
    foreach ($query as $row) {
        if (store_phone($row['phone']) === $phone) $groups[$row['order_ref']][] = $row;
    }
    $selection = store_selection($lines);
    foreach ($groups as $group) if (store_selection($group) === $selection) return true;
    return false;
}

function store_receipt_lines(PDO $pdo, string $reference, bool $lock = false): array {
    $query = $pdo->prepare('SELECT o.id, o.customer_first_name, o.customer_last_name, o.phone, o.district, o.quantity,
        o.unit_price_fcfa, o.product_name, o.variant, o.status, p.slug FROM orders o
        JOIN products p ON p.id = o.product_id WHERE o.order_ref = ? ORDER BY o.id' . ($lock ? ' FOR UPDATE' : ''));
    $query->execute([$reference]);
    return $query->fetchAll();
}

function store_can_correct(array $lines, array $receipt): bool {
    if (!$lines || ($receipt['time'] ?? 0) < time() - 1800 || ($receipt['edits'] ?? 0) >= 3) return false;
    foreach ($lines as $line) {
        if ($line['status'] !== 'À confirmer' || $line['phone'] !== $receipt['phone'] || $line['district'] !== $receipt['district']) return false;
    }
    return true;
}

function store_correct(PDO $pdo, string $ref, array $receipt, string $phone, string $district): void {
    $pushReady = false;
    try { require_once APP_ROOT . '/push.php'; push_schema($pdo); $pushReady = true; }
    catch (Throwable) { error_log('LHorloger: push indisponible.'); }
    $lock = store_phone_lock($pdo, $phone);
    try {
        $pdo->beginTransaction();
        $lines = store_receipt_lines($pdo, $ref, true);
        if (!store_can_correct($lines, $receipt) || store_duplicate($pdo, $phone, $lines, $ref)) {
            throw new RuntimeException('Correction indisponible.');
        }
        $pdo->prepare('UPDATE orders SET phone = ?, district = ? WHERE order_ref = ?')->execute([$phone, $district, $ref]);
        $log = $pdo->prepare("INSERT INTO admin_events (event_type, message, order_id, actor) VALUES ('contact_updated', ?, ?, 'Client')");
        foreach ($lines as $line) $log->execute(["Coordonnées corrigées par le client · $ref", $line['id']]);
        if ($pushReady) {
            try { push_queue_contact_update($pdo, $ref); }
            catch (Throwable) { error_log('LHorloger: notification de correction indisponible.'); }
        }
        $pdo->commit();
    } finally {
        if ($pdo->inTransaction()) $pdo->rollBack();
        store_unlock($pdo, $lock);
    }
}
