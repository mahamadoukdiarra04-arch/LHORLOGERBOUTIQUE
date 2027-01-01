<?php
require __DIR__ . '/../app/bootstrap.php';
header('Cache-Control: private, no-store');
$pageTitle = 'Mesure publicitaire · L’Horloger';
$disableMeasurement = true;
$forced = ($_SERVER['HTTP_SEC_GPC'] ?? '') === '1' || ($_SERVER['HTTP_DNT'] ?? '') === '1';
$error = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $choice = !$forced && ($_POST['choice'] ?? '') === 'on' ? 'on' : 'off';
    setcookie('lh_measurement', $choice, ['expires'=>time()+180*86400, 'path'=>'/', 'secure'=>true, 'httponly'=>true, 'samesite'=>'Lax']);
    $_COOKIE['lh_measurement'] = $choice;
    if ($choice === 'off') {
        meta_capi_capture_landing_context();
        foreach (['_fbp','_fbc'] as $name) {
            setcookie($name, '', time()-86400, '/');
            setcookie($name, '', time()-86400, '/', 'lhorloger.shop', true);
        }
        foreach ($_SESSION['receipts'] ?? [] as $ref => $saved) {
            $_SESSION['receipts'][$ref]['origin'] = 'declined';
            try {
                $pdo = db();
                ensure_meta_capi_schema($pdo);
                meta_decline_receipt($pdo, $ref);
            } catch (Throwable) { $error = true; }
        }
    }
    if (!$error) redirect('/measurement.php');
}
require APP_ROOT . '/templates/store-header.php';
?>
<main class="container delivery-page">
  <h1>Mesure publicitaire</h1>
  <p>Nous utilisons le Pixel et l’API de Meta pour relier nos publicités aux visites, demandes, confirmations et achats réglés. Cela peut inclure des identifiants de navigation, votre adresse IP et vos coordonnées hachées.</p>
  <p>La mesure est <strong><?= meta_choice_allowed() ? 'autorisée' : 'désactivée' ?></strong> sur ce navigateur. Votre choix n’empêche pas de commander. Il ne retire pas les données déjà envoyées.</p>
  <?php if ($error): ?><p role="alert">Le refus est enregistré sur ce navigateur. Pour bloquer les envois restants des reçus de cette session, réessayez.</p><?php endif; ?>
  <?php if ($forced): ?><p>Votre navigateur demande de ne pas vous suivre.</p><?php endif; ?>
  <form method="post"><?= csrf_field() ?>
    <button class="button" name="choice" value="off">Refuser la mesure</button>
    <?php if (!$forced): ?><button class="text-link" name="choice" value="on">Autoriser la mesure</button><?php endif; ?>
  </form>
  <a class="text-link" href="<?= e(url('/catalog.php')) ?>">Retour à la collection</a>
</main>
<?php require APP_ROOT . '/templates/store-footer.php'; ?>
