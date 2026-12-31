<?php
declare(strict_types=1);

// Run offline after changing catalogue photos: php tests/build-gallery-previews.php
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__ . '/../app/catalog.php';

$public = dirname(__DIR__) . '/public/';
$photos = [];
foreach (catalog() as $product) {
    foreach ($product['variants'] as $name => $cover) {
        $photos[$cover] = true;
        foreach ($product['variant_galleries'][$name] ?? [] as $photo) {
            $photos[$photo] = true;
        }
    }
}

$bytes = 0;
foreach (array_keys($photos) as $path) {
    $source = imagecreatefromstring(file_get_contents($public . $path));
    if (!$source) throw new RuntimeException("Unreadable image: $path");
    $width = imagesx($source);
    $height = imagesy($source);
    // Allow 3x mobile screens and high-density desktop thumbnails. Never crop.
    $ratio = min(1, 192 / min($width, $height));
    $w = (int) round($width * $ratio);
    $h = (int) round($height * $ratio);
    $preview = imagecreatetruecolor($w, $h);
    imagealphablending($preview, false);
    imagesavealpha($preview, true);
    imagecopyresampled($preview, $source, 0, 0, 0, 0, $w, $h, $width, $height);
    $target = $public . 'assets/previews/' . $path . '.webp';
    if (!is_dir(dirname($target))) mkdir(dirname($target), 0755, true);
    if (!imagewebp($preview, $target, 86) || !getimagesize($target)) {
        throw new RuntimeException("Could not write $target");
    }
    $bytes += filesize($target);
    unset($source, $preview);
}
printf("%d previews, %d bytes\n", count($photos), $bytes);
