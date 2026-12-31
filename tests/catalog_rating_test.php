<?php
declare(strict_types=1);

require __DIR__ . '/../app/catalog.php';

$catalog = catalog();
foreach ($catalog as $slug => $product) {
    if (isset($product['rating']) || isset($product['review_count'])) {
        throw new RuntimeException("Avis sans source vérifiable : {$slug}.");
    }
}
echo "catalog_rating_test: OK\n";
