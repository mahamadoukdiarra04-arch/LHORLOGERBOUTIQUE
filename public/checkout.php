<?php
require __DIR__ . '/../app/bootstrap.php';
require_once APP_ROOT . '/catalog.php';
require_once APP_ROOT . '/store_orders.php';

$post = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($post) {
    csrf_token();
    verify_csrf();
}
$catalog = catalog();
if ($post) {
    $lines = json_decode((string) ($_POST['cart'] ?? ''), true);
    if (isset($_POST['colour']) && is_array($lines) && array_is_list($lines)) {
        foreach ($lines as $i => $line) {
            if (!is_array($line)) redirect('/catalog.php');
            $lines[$i]['variant'] = $_POST['colour'][$i] ?? $line['variant'] ?? '';
        }
    }
} else {
    $lines = json_decode((string) ($_GET['basket'] ?? ''), true) ?? [['slug' => $_GET['product'] ?? '', 'variant' => $_GET['variant'] ?? '', 'quantity' => $_GET['quantity'] ?? 1]];
}
$validated = store_lines(is_array($lines) && array_is_list($lines) ? $lines : [], $catalog);
if (!$validated) redirect('/catalog.php');
$total = array_sum(array_map(fn($line) => $line['product']['price'] * $line['quantity'], $validated));
$cart = array_map(fn($line) => array_diff_key($line, ['product' => true]), $validated);
$values = [];
foreach (['first_name', 'last_name', 'phone', 'district'] as $key) $values[$key] = trim((string) ($_POST[$key] ?? ''));
$errors = $post ? store_contact_errors($values) : [];
$message = '';
if ($post && !$errors) {
    ['first_name' => $first, 'last_name' => $last, 'district' => $district] = $values;
    $phone = store_phone($values['phone']);
    if ((int) ($_POST['total'] ?? 0) !== $total) {
        $message = 'Le prix a changé. Vérifiez le nouveau total avant de commander.';
    } else {
        try {
            $attribution = meta_capi_order_attribution($_POST);
            $pdo = db(); ensure_meta_capi_schema($pdo);
            // MySQL DDL must finish before the order transaction begins.
            $pushReady = false;
            try { require_once APP_ROOT . '/push.php'; push_schema($pdo); $pushReady = true; }
            catch (Throwable) { error_log('LHorloger: préparation push indisponible.'); }
            $lock = store_phone_lock($pdo, $phone);
            try {
                $pdo->beginTransaction();
                if (store_duplicate($pdo, $phone, $validated)) {
                    $pdo->rollBack();
                    $message = 'Vous avez déjà passé cette commande dans les dernières 24 h. Nous la traitons déjà. Pas besoin de la renvoyer.';
                } else {
                    $exists = $pdo->prepare('SELECT 1 FROM orders WHERE order_ref = ? LIMIT 1');
                    do {
                        $ref = 'HOR-' . date('ymd') . '-' . random_int(100000, 999999);
                        $exists->execute([$ref]);
                    } while ($exists->fetchColumn());
                    $find = $pdo->prepare('SELECT id FROM products WHERE slug = ?');
                    $insert = $pdo->prepare('INSERT INTO orders (order_ref, customer_first_name, customer_last_name, phone, district, product_id, product_name, variant, quantity, unit_price_fcfa, meta_fbc, meta_fbp, meta_client_ip, meta_client_user_agent, meta_landing_url, meta_origin, meta_touches) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                    foreach ($validated as $line) {
                        $find->execute([$line['slug']]); $id = $find->fetchColumn();
                        if (!$id) throw new RuntimeException('Produit indisponible.');
                        $p = $line['product'];
                        $insert->execute([$ref, $first, $last, $phone, $district, $id, $p['name'], $line['variant'], $line['quantity'], $p['price'], $attribution['fbc'], $attribution['fbp'], $attribution['ip'], $attribution['user_agent'], $attribution['landing_url'], $attribution['origin'], $attribution['touches']]);
                    }
                    // Queue with the order transaction: one event per order, not per item.
                    try { if ($pushReady) push_queue_order($pdo, $ref); }
                    catch (Throwable $pushException) { error_log('LHorloger: mise en file push indisponible.'); }
                    $pdo->commit();
                }
            } finally {
                if ($pdo->inTransaction()) $pdo->rollBack();
                store_unlock($pdo, $lock);
            }
            if ($message === '') {
                try { meta_capi_queue_order_event($pdo, $ref, 'lead'); } catch (Throwable) { error_log('L’Horloger: signal Meta Lead différé.'); }
                $_SESSION['receipts'] = array_slice($_SESSION['receipts'] ?? [], -4, null, true);
                $_SESSION['receipts'][$ref] = ['origin' => $attribution['origin'], 'time' => time(), 'phone' => $phone, 'district' => $district, 'fresh' => true, 'basket' => isset($_GET['basket'])];
                $_SESSION['receipt_seq'] = ($_SESSION['receipt_seq'] ?? 0) + 1;
                $_SESSION['receipts'][$ref]['slot'] = $_SESSION['receipt_seq'];
                redirect('/order-success.php?n=' . $_SESSION['receipt_seq']);
            }
        } catch (Throwable $exception) {
            $message = 'Envoi interrompu. Réessayez : nous vérifierons si votre commande est déjà enregistrée.';
            error_log('LHorloger: checkout ' . get_class($exception) . ' ' . $exception->getCode());
        }
    }
}
$pageTitle = 'Votre livraison · L’Horloger';
require APP_ROOT . '/templates/store-header.php';
?>
<main class="container delivery-page">
  <h1>Votre livraison</h1>
  <?php if ($message): ?><p class="flash flash-error" role="alert" tabindex="-1" autofocus><?= e($message) ?></p><?php endif; ?>
  <form class="delivery-checkout" method="post" data-store-form>
    <?= csrf_field() ?>
    <input type="hidden" name="cart" value="<?= e(json_encode($cart)) ?>">
    <input type="hidden" name="total" value="<?= $total ?>">
    <input type="hidden" name="meta_fbp" id="checkout-meta-fbp"><input type="hidden" name="meta_fbc" id="checkout-meta-fbc">
    <section class="delivery-summary" aria-label="Votre commande">
      <?php foreach ($validated as $i => $line): $item = $line['product']; ?>
        <div class="delivery-item">
          <img src="<?= e(url('/' . $item['variants'][$line['variant']])) ?>" alt="">
          <div><strong><?= e($item['name']) ?></strong>
            <span><span data-summary-colour><?= e($line['variant']) ?></span> × <?= $line['quantity'] ?> · Coffret inclus</span>
          </div>
          <?php if (count($item['variants']) > 1): ?>
          <details><summary>Modifier</summary>
            <label>Couleur
              <select name="colour[<?= $i ?>]">
              <?php foreach ($item['variants'] as $name => $image): ?>
                <option data-image="<?= e(url('/' . $image)) ?>" <?= $name === $line['variant'] ? 'selected' : '' ?>><?= e($name) ?></option>
              <?php endforeach; ?>
              </select>
            </label>
          </details>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
      <p>Livraison offerte à Bamako</p>
      <div class="delivery-total">À payer à la réception <strong><?= money($total) ?></strong></div>
    </section>
    <div class="checkout-form">
      <div class="form-row">
      <?php foreach (['first_name' => 'Prénom', 'last_name' => 'Nom'] as $field => $label): ?>
        <label><?= $label ?><input name="<?= $field ?>" value="<?= e($values[$field]) ?>" minlength="2" maxlength="100" autocomplete="<?= $field === 'first_name' ? 'given-name' : 'family-name' ?>" required <?= array_key_first($errors) === $field ? 'autofocus' : '' ?>>
        <?php if (isset($errors[$field])): ?><small role="alert"><?= e($errors[$field]) ?></small><?php endif; ?></label>
      <?php endforeach; ?>
      </div>
      <?php require APP_ROOT . '/templates/delivery-contact.php'; ?>
      <p>Nous vous appellerons pour fixer le créneau de livraison.</p>
      <button class="button" type="submit">Commander · <?= money($total) ?></button>
    </div>
  </form>
</main>
<script>
const readCookie=name=>document.cookie.split('; ').find(row=>row.startsWith(name+'='))?.split('=').slice(1).join('=')||'';document.getElementById('checkout-meta-fbp').value=readCookie('_fbp');document.getElementById('checkout-meta-fbc').value=readCookie('_fbc');if(typeof fbq==='function')fbq('track','InitiateCheckout',{currency:'XOF',value:<?= (int) $total ?>,content_type:'product',content_ids:<?= json_encode(array_map(static fn(array $line): string => (string) $line['product']['sku'], $validated), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>});
</script>
<?php require APP_ROOT . '/templates/store-footer.php'; ?>
