<?php
const STORE_PRODUCT_PAGE = true;
require __DIR__ . '/../app/bootstrap.php';
require_once APP_ROOT . '/catalog.php';
$slug = (string) ($_GET['watch'] ?? '');
$product = product_by_slug($slug);
if (!$product) { http_response_code(404); exit('Montre introuvable.'); }
$selected = (string) ($_GET['variant'] ?? '');
if (!isset($product['variants'][$selected])) $selected = array_key_first($product['variants']);
$details = catalog_details($slug, $product, $selected);
// Previews are built offline. New catalogue entries still work before the next build.
function preview_url(string $path): string {
    $preview = '/assets/previews/' . ltrim($path, '/') . '.webp';
    return is_file(__DIR__ . $preview) ? url($preview) : url($path);
}
$variantGalleryUrls = [];
$variantPreviews = [];
foreach ((array) ($product['variants'] ?? []) as $variantName => $variantImage) {
    $variantGallery = array_values(array_filter(
        (array) (($product['variant_galleries'] ?? [])[$variantName] ?? [$variantImage]),
        static fn (mixed $image): bool => is_string($image) && trim($image) !== ''
    ));
    if ($variantGallery === []) {
        $variantGallery = [(string) $variantImage];
    }
    $variantGallery = array_values(array_unique($variantGallery));
    $variantPreviews[$variantName] = array_map('preview_url', $variantGallery);
    $variantGalleryUrls[$variantName] = array_map(
        static fn (string $image): string => url('/' . ltrim($image, '/')),
        $variantGallery
    );
}
$gallery = $variantGalleryUrls[$selected];
$priorityImage = $gallery[0];
$pageTitle = $product['name'] . ' · L’Horloger';
require APP_ROOT . '/templates/store-header.php';
?>
<main class="container product-page">
  <section class="product-layout">
    <div class="product-gallery">
      <div class="gallery-main">
        <img data-gallery-main src="<?= e($gallery[0]) ?>" alt="<?= e($product['name'] . ' · ' . $selected) ?>" fetchpriority="high">
      </div>
      <div class="gallery-thumbs" data-gallery-thumbs>
        <?php foreach ($gallery as $index => $image): ?>
          <button type="button" data-gallery-thumb="<?= e($image) ?>" data-gallery-alt="<?= e($product['name']) ?>, vue <?= $index + 1 ?>" aria-label="Afficher la vue <?= $index + 1 ?> de <?= e($product['name']) ?>">
            <img src="<?= e($variantPreviews[$selected][$index]) ?>" alt="" loading="lazy" fetchpriority="low" decoding="async">
          </button>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="product-info">
      <p class="eyebrow"><?= e($product['sku']) ?> · L’Horloger</p>
      <h1><?= e($product['name']) ?></h1>
      <span class="price"><?= money($product['price']) ?></span>
      <form id="buy-watch" action="<?= e(url('/checkout.php')) ?>" method="get">
        <input type="hidden" name="product" value="<?= e($slug) ?>">
        <fieldset class="watch-colours">
          <legend>Couleur</legend>
          <div class="colour-options">
          <?php foreach ($product['variants'] as $name => $image): ?>
            <label class="colour-option">
              <input type="radio" name="variant" value="<?= e($name) ?>" data-variant-image="<?= e(url('/' . $image)) ?>" data-variant-gallery="<?= e(json_encode($variantGalleryUrls[$name])) ?>" data-variant-previews="<?= e(json_encode($variantPreviews[$name])) ?>" data-details="<?= e(json_encode(catalog_details($slug, $product, $name))) ?>" data-variant-alt="<?= e($product['name'] . ' · ' . $name) ?>" <?= $name === $selected ? 'checked' : '' ?>>
              <img src="<?= e(preview_url($image)) ?>" alt="" decoding="async" fetchpriority="low">
              <span><?= e($name) ?></span>
            </label>
          <?php endforeach; ?>
          </div>
        </fieldset>
        <input type="hidden" name="quantity" value="1">
        <button class="button buy-primary" type="submit">Commander · <?= money($product['price']) ?></button>
      </form>
      <div class="purchase-note"><strong>Coffret inclus · Livraison offerte à Bamako</strong><br>Paiement à la réception. Nous vous appelons pour fixer le créneau de livraison.</div>
      <p class="product-description" data-detail="description"><?= e($details['description']) ?></p>
      <dl class="product-specs">
        <div><dt>Bracelet</dt><dd data-detail="bracelet"><?= e($details['bracelet']) ?></dd></div>
        <div><dt>Finition</dt><dd data-detail="finish"><?= e($details['finish']) ?></dd></div>
        <div><dt>Diamètre</dt><dd><?= e($product['size']) ?></dd></div>
        <div><dt>Mouvement</dt><dd><?= e($product['movement']) ?></dd></div>
      </dl>
    </div>
  </section>
  <section class="benefit-row">
    <div><b><?= e($product['waterproof']) ?></b><span>Étanchéité annoncée</span></div>
    <div><b><?= e($product['movement']) ?></b><span>Mouvement</span></div>
    <div><b><?= e($product['size']) ?></b><span>Présence au poignet</span></div>
  </section>
  <section class="section" style="padding-top:15px">
    <div class="section-head"><div><p class="eyebrow">L’essentiel</p><h2><?= e($product['story']) ?></h2></div></div>
    <div class="feature-grid"><?php foreach ($product['features'] as [$title, $copy]): ?><article><h3><?= e($title) ?></h3><p><?= e($copy) ?></p></article><?php endforeach; ?></div>
  </section>
  <section class="section" style="padding-top:15px">
    <p class="eyebrow">Fiche technique</p>
    <div class="product-specs"><?php foreach ($details['specs'] as $label => $value): ?><div><dt><?= e($label) ?></dt><dd data-spec="<?= e($label) ?>"><?= e($value) ?></dd></div><?php endforeach; ?></div>
  </section>
  <div class="buy-reminder" hidden>
    <span data-selected-variant-label><?= e($selected) ?></span>
    <button type="submit" form="buy-watch" class="button">Commander · <?= money($product['price']) ?></button>
  </div>
</main>
<script>if(typeof fbq==='function')fbq('track','ViewContent',{content_ids:[<?= json_encode((string) $product['sku']) ?>],content_name:<?= json_encode($product['name'], JSON_UNESCAPED_UNICODE) ?>,content_type:'product',currency:'XOF',value:<?= (int) $product['price'] ?>});</script>
<?php require APP_ROOT . '/templates/store-footer.php'; ?>
