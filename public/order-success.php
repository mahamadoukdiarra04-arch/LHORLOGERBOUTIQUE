<?php
require __DIR__ . '/../app/bootstrap.php';
require_once APP_ROOT . '/store_orders.php';
require_once APP_ROOT . '/catalog.php';
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex');
$reference = is_string($_GET['ref'] ?? null) ? $_GET['ref'] : '';
foreach ($_SESSION['receipts'] ?? [] as $key => $saved) {
    if (isset($saved['slot']) && (string)$saved['slot'] === ($_GET['n'] ?? null)) {
        $reference = $key;
        break;
    }
}
$receipt = $_SESSION['receipts'][$reference] ?? null;
if (!$receipt || $receipt['time'] < time() - 86400) redirect('/catalog.php');
if (!isset($receipt['slot'])) {
    $_SESSION['receipt_seq'] = ($_SESSION['receipt_seq'] ?? 0) + 1;
    $receipt['slot'] = $_SESSION['receipts'][$reference]['slot'] = $_SESSION['receipt_seq'];
}
$receiptPath = '/order-success.php?n=' . $receipt['slot'];
if (($_SERVER['QUERY_STRING'] ?? '') !== 'n=' . $receipt['slot']) redirect($receiptPath);
$isFreshOrder = $receipt['fresh'];
$_SESSION['receipts'][$reference]['fresh'] = false;
$lines = [];
$errors = [];
$message = '';
try {
    $pdo = db();
    $lines = store_receipt_lines($pdo, $reference);
    if (!$lines) redirect('/catalog.php');
    $values = ['phone' => $lines[0]['phone'], 'district' => $lines[0]['district']];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        $values = ['phone' => trim((string) ($_POST['phone'] ?? '')), 'district' => trim((string) ($_POST['district'] ?? ''))];
        $errors = array_intersect_key(store_contact_errors($values), $values);
        if (!$errors) {
            $phone = store_phone($values['phone']);
            if ($phone !== $receipt['phone'] || $values['district'] !== $receipt['district']) {
                store_correct($pdo, $reference, $receipt, $phone, $values['district']);
                $_SESSION['receipts'][$reference] = array_replace($receipt, [
                    'phone' => $phone, 'district' => $values['district'], 'fresh' => false, 'edits' => ($receipt['edits'] ?? 0) + 1,
                ]);
                flash('contact_saved', 'Vos coordonnées ont été mises à jour.');
            }
            redirect($receiptPath);
        }
    }
} catch (Throwable) {
    $message = 'Votre commande est enregistrée. Modification indisponible pour le moment. Ne passez pas une nouvelle commande.';
}
$leadValue = array_sum(array_map(fn($row) => $row['quantity'] * $row['unit_price_fcfa'], $lines));
$pageTitle = 'Merci pour votre commande · L’Horloger';
require APP_ROOT . '/templates/store-header.php';
?>
<main class="container delivery-page receipt">
  <h1>Commande reçue</h1>
  <p class="receipt-ref"><?= e($reference) ?><?php if ($lines): ?> · <?= $lines[0]['status'] === 'À confirmer' ? 'En attente d’appel' : e($lines[0]['status']) ?><?php endif; ?></p>
  <?php if ($message): ?><p class="flash flash-error" role="alert"><?= e($message) ?></p><?php endif; ?>
  <?php if ($saved = flash('contact_saved')): ?><p class="flash flash-success" role="status"><?= e($saved) ?></p><?php endif; ?>
  <?php if ($lines): $customer = $lines[0]; $catalog = catalog(); ?>
    <p>Merci, <?= e($customer['customer_first_name']) ?>.
    <?php if ($customer['status'] === 'À confirmer'): ?>Nous vous appellerons au <strong>+223 •• •• <?= e(chunk_split(substr($customer['phone'], -4), 2, ' ')) ?></strong>pour convenir de la livraison à <strong><?= e($customer['district']) ?></strong>.<?php endif; ?></p>
    <section class="delivery-summary" aria-label="Votre commande">
    <?php foreach ($lines as $row): ?>
      <div class="delivery-item"><img src="<?= e(url('/' . catalog_variant_image($catalog, $row['slug'], $row['variant']))) ?>" alt="">
        <div><strong><?= e($row['product_name']) ?></strong><span><?= e($row['variant']) ?> × <?= (int) $row['quantity'] ?></span></div>
      </div>
    <?php endforeach; ?>
      <p>Livraison offerte à Bamako</p>
      <div class="delivery-total"><?= in_array($customer['status'], ['Annulée', 'Livrée'], true) ? 'Total' : 'À payer à la réception' ?> <strong><?= money($leadValue) ?></strong></div>
    </section>
    <?php if (store_can_correct($lines, $receipt)): ?>
      <details class="receipt-edit" <?= $errors || $message ? 'open' : '' ?>>
        <summary class="button">Vérifier mes coordonnées</summary>
        <form method="post" class="checkout-form" data-store-form>
          <?= csrf_field() ?>
          <?php require APP_ROOT . '/templates/delivery-contact.php'; ?>
          <button class="button" type="submit">Enregistrer la correction</button>
        </form>
      </details>
    <?php endif; ?>
  <?php endif; ?>
  <a class="text-link" href="<?= e(url('/catalog.php')) ?>">Retour aux montres</a>
</main>
<?php if ($isFreshOrder && $lines): ?>
<?php if (!empty($receipt['basket'])): ?><script>document.addEventListener('DOMContentLoaded',()=>LHorlogerCart.write([]));</script><?php endif; ?>
<?php if ($metaEnabled): ?>
<script>if(typeof fbq==='function')fbq('track','Lead',{currency:'XOF',value:<?= $leadValue ?>,content_type:'product'},{eventID:<?= json_encode(meta_capi_event_id($reference, 'lead')) ?>});</script>
<?php endif; ?>
<?php endif; ?>
<?php require APP_ROOT . '/templates/store-footer.php'; ?>
