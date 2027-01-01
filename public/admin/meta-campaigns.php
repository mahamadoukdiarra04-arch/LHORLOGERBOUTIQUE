<?php
require __DIR__ . '/../../app/bootstrap.php';
require_manager();
header('Cache-Control: no-store');
require_once APP_ROOT . '/meta_campaigns.php';
$pdo = db();
ensure_meta_capi_schema($pdo);
ensure_accounting_schema();
$from = $_GET['from'] ?? gmdate('Y-m-d', time()-29*86400);
$to = $_GET['to'] ?? gmdate('Y-m-d');
foreach ([$from,$to] as $day) {
    if (!is_string($day) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D',$day) || gmdate('Y-m-d',strtotime($day.' UTC')) !== $day) {
        redirect('/admin/meta-campaigns.php');
    }
}
if ($from > $to) [$from,$to] = [$to,$from];
[$orders,$groups] = meta_campaign_report($pdo,$from,gmdate('Y-m-d',strtotime($to.' +1 day UTC')));
$pages = max(1,(int)ceil(count($orders)/25));
$page = min($pages,max(1,(int)($_GET['page'] ?? 1)));
$adminPageTitle = 'Ventes par annonce';
require APP_ROOT . '/templates/admin-header.php';
?>
<header class="admin-page-head"><div><p class="admin-kicker">Meta · Attribution interne</p><h1>Ventes par annonce</h1></div><a class="text-link" href="/admin/meta-capi.php">Signaux Meta</a></header>
<section class="admin-panel">
<p>Commandes web avec mesure autorisée, par date de dépôt (UTC). Une vente livrée et soldée est attribuée une seule fois à la dernière campagne identifiée dans la même session, moins de sept jours avant la commande. Hors remboursements. Ce calcul est indépendant de Meta.</p>
<form style="display:flex;flex-wrap:wrap;align-items:end;gap:1rem">
<label>Du <input type="date" required name="from" value="<?= e($from) ?>"></label>
<label>Au <input type="date" required name="to" value="<?= e($to) ?>"></label>
<button class="admin-button">Filtrer</button>
</form>
<h2>Source · support · campagne · contenu</h2>
<?php if (!$groups): ?><p>Aucune vente attribuée sur cette période.</p><?php endif; ?>
<?php foreach ($groups as $label=>$group): ?>
<p style="overflow-wrap:anywhere"><?= e($label) ?> : <strong><?= $group['sales'] ?> vente(s) · <?= money($group['total']) ?></strong></p>
<?php endforeach; ?>
</section>
<section class="admin-panel">
<h2><?= count($orders) ?> commande(s) · Page <?= $page ?> / <?= $pages ?></h2>
<?php foreach (array_slice($orders,25*($page-1),25) as $row): ?>
<article style="padding:1rem 0;border-bottom:1px solid #ccd8e2;overflow-wrap:anywhere">
<strong><?= e(meta_mask_ref($row['order_ref'])) ?> · <?= e($row['placed']) ?> · <?= e($row['states']) ?></strong>
<p>Net encaissé : <?= money((int)$row['received']) ?> · <?= $row['credited'] ? 'Vente attribuée' : 'Non attribuée' ?></p>
<?php foreach (['first'=>'Premier contact','last'=>'Dernière campagne'] as $slot=>$title): $touch=$row[$slot]; ?>
<p><strong><?= $title ?></strong> · <?= e($touch['at'] ?? '—') ?> · <?= e($touch['kind'] ?? 'inconnue') ?><br>
<?php foreach (['utm_source','utm_medium','utm_campaign','utm_content'] as $key): ?>
<span><?= $key ?> : <?= e($touch[$key] ?? '—') ?></span>
<?php endforeach; ?></p>
<?php endforeach; ?>
</article>
<?php endforeach; ?>
<?php foreach ([$page-1=>'Précédente',$page+1=>'Suivante'] as $n=>$label): if ($n<1 || $n>$pages) continue; ?>
<a class="admin-button" href="?<?= e(http_build_query(['from'=>$from,'to'=>$to,'page'=>$n])) ?>"><?= $label ?></a>
<?php endforeach; ?>
</section>
<?php require APP_ROOT . '/templates/admin-footer.php'; ?>
