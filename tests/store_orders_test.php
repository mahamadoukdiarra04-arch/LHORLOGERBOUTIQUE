<?php
declare(strict_types=1);
require __DIR__ . '/../app/store_orders.php';
require __DIR__ . '/../app/catalog.php';
function store_expect(bool $condition, string $label): void {
    if (!$condition) throw new RuntimeException($label);
    echo "PASS: $label\n";
}
foreach (['70 12 34 56', '0022370123456', '+223 70-12-34-56', "70\u{202F}12 34 56"] as $value) {
    store_expect(store_phone($value) === '+22370123456', 'Normalized Mali phone');
}
foreach (['123', '1234567', '000000000', '+22570123456', '70abc123456'] as $value) {
    store_expect(store_phone($value) === null, 'Invalid phone rejected');
}
$catalog = catalog();
foreach ($catalog as $slug => $product) {
    foreach ($product['variants'] as $name => $image) {
        $line = store_lines([['slug' => $slug, 'variant' => $name]], $catalog);
        store_expect($line[0]['variant'] === $name && is_file(__DIR__ . '/../public/' . $image), "$slug $name");
    }
}
$black = catalog_details('nocturne-chrono', $catalog['nocturne-chrono'], 'Noir intense');
store_expect($black['bracelet'] === 'Cuir synthétique noir' && !str_contains(json_encode($black), 'brun'), 'Black strap is consistent');
if (getenv('LHORLOGER_QUICK_TEST') !== '1') exit;
$dsn = 'mysql:host=127.0.0.1;port=3308;dbname=lhorloger_quick_test;charset=utf8mb4';
$pdo = new PDO($dsn, 'root', '', [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$other = new PDO($dsn, 'root', '');
$number = '+223' . random_int(70000000,79999999);
$lock = store_phone_lock($pdo, $number);
$probe = $other->prepare('SELECT GET_LOCK(?, 0)');
$probe->execute([$lock]);
store_expect((int) $probe->fetchColumn() === 0, 'Simultaneous submission serialized');
store_unlock($pdo, $lock);
$ref = 'QA-' . bin2hex(random_bytes(6));
$pdo->beginTransaction();
try {
    $pdo->prepare("INSERT INTO orders(order_ref,customer_first_name,customer_last_name,phone,district,product_id,product_name,variant,quantity,unit_price_fcfa)
        SELECT ?, 'QA', 'Local', ?, 'QA', id, name, 'Noir intense', 1, price_fcfa FROM products WHERE slug='nocturne-chrono'")
        ->execute([$ref, substr($number, 4)]);
    $lines = store_receipt_lines($pdo, $ref);
    store_expect(count($lines) === 1 && store_duplicate($pdo, $number, $lines), 'Same selection blocked despite different phone formatting');
    $receipt = ['phone' => $lines[0]['phone'], 'district' => 'QA', 'time' => time()];
    store_expect(store_can_correct($lines, $receipt) && !store_can_correct($lines, array_replace($receipt, ['time' => time() - 1801])), 'Correction window');
    foreach (['variant' => 'Noir & brun', 'slug' => 'azur-squelette'] as $key => $value) {
        store_expect(!store_duplicate($pdo, $number, [array_replace($lines[0], [$key => $value])]), "Different $key allowed");
    }
    foreach (['Confirmée' => true, 'En livraison' => true, 'Livrée' => false, 'Annulée' => false] as $state => $blocked) {
        $pdo->prepare('UPDATE orders SET status=? WHERE order_ref=?')->execute([$state, $ref]);
        store_expect(store_duplicate($pdo, $number, $lines) === $blocked, "Status $state");
        store_expect(!store_can_correct(store_receipt_lines($pdo, $ref), $receipt), 'Status locks correction');
    }
    $pdo->prepare("UPDATE orders SET status='À confirmer', created_at=NOW()-INTERVAL 25 HOUR WHERE order_ref=?")->execute([$ref]);
    store_expect(!store_duplicate($pdo, $number, $lines), 'New purchase after 24 hours allowed');
} finally { $pdo->rollBack(); }
