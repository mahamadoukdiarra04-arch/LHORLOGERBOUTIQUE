<?php
declare(strict_types=1);

function catalog(): array {
    $products = [
        'nocturne-chrono' => [
            'sku' => 'T-01', 'name' => 'Nocturne Chrono', 'price' => 52000, 'bracelet' => 'Cuir synthétique brun', 'finish' => 'Noir & brun', 'size' => '46 mm',
            'image' => 'products/nocturne-chrono.jpg', 'description' => 'Un cadran noir profond, des détails dorés et un bracelet en cuir synthétique qui donne immédiatement de la tenue.',
            'story' => 'Le détail qui pose la silhouette.', 'movement' => 'Quartz', 'waterproof' => '30 m',
            'gallery' => ['products/variants/nocturne-noir-brun.jpg','products/nocturne/noir-brun-poignet.webp','products/nocturne/noir-brun-face.webp','products/nocturne/noir-brun-produit.webp','products/nocturne/noir-brun-dos.webp','products/nocturne/noir-brun-style-bureau.webp','products/nocturne/noir-brun-portrait.webp','products/nocturne/noir-brun-gros-plan.webp','products/nocturne/noir-brun-cuir.webp','products/nocturne/noir-brun-homme.webp','products/nocturne/noir-brun-cadran.webp'],
            'variants' => ['Noir & brun' => 'products/variants/nocturne-noir-brun.jpg', 'Noir intense' => 'products/variants/nocturne-noir-noir.jpg'],
            'variant_galleries' => [
                'Noir & brun' => ['products/variants/nocturne-noir-brun.jpg','products/nocturne/noir-brun-poignet.webp','products/nocturne/noir-brun-face.webp','products/nocturne/noir-brun-produit.webp','products/nocturne/noir-brun-dos.webp','products/nocturne/noir-brun-style-bureau.webp','products/nocturne/noir-brun-portrait.webp','products/nocturne/noir-brun-gros-plan.webp','products/nocturne/noir-brun-cuir.webp','products/nocturne/noir-brun-homme.webp','products/nocturne/noir-brun-cadran.webp'],
                'Noir intense' => ['products/variants/nocturne-noir-noir.jpg','products/nocturne/noir-intense-face.webp','products/nocturne/noir-intense-ambiance.webp','products/nocturne/noir-intense-angle.webp'],
            ],
            'specs' => ['Diamètre du cadran' => '46 mm', 'Épaisseur' => '13 mm', 'Mouvement' => 'Quartz', 'Fonctions' => 'Chronographe, calendrier et trois aiguilles', 'Étanchéité annoncée' => '30 m', 'Verre' => 'Verre minéral renforcé', 'Bracelet' => 'Cuir synthétique brun', 'Boucle' => 'Ardillon, acier inoxydable'],
            'features' => [['Un cadran qui se lit d’un regard', 'Repères dorés, compteurs contrastés et grande ouverture circulaire pour une présence immédiate au poignet.'], ['Faite pour suivre le rythme', 'Chronographe, calendrier et trois aiguilles réunissent les fonctions utiles dans une silhouette affirmée.'], ['Une construction qui dure', 'Verre minéral renforcé et étanchéité annoncée à 30 m pour les usages du quotidien.']],
        ],
        'azur-squelette' => [
            'sku' => 'T-02', 'name' => 'Azur Squelette', 'price' => 62000, 'bracelet' => 'Acier bleu', 'finish' => 'Bleu & or', 'size' => '46 mm',
            'image' => 'products/azur-bleu-signature-lifestyle.webp', 'description' => 'Un bleu franc relevé de détails dorés, un boîtier à facettes et un cadran ouvert qui laisse apparaître la mécanique.',
            'story' => 'Une mécanique qui se remarque.', 'movement' => 'Mécanique visible', 'waterproof' => '30 m',
            'gallery' => ['products/azur-bleu-signature-lifestyle.webp','products/azur-squelette-lifestyle.jpg','products/azur-squelette-portrait.jpg','products/azur-bleu-signature-waterproof.webp','products/azur-bleu-signature-back.webp','products/azur-bleu-signature-closeup.webp'],
            'variants' => ['Bleu signature' => 'products/azur-bleu-signature-lifestyle.webp', 'Or squelette' => 'products/variants/azur-or-squelette.jpg', 'Noir squelette' => 'products/variants/azur-noir-squelette.jpg'],
            'variant_galleries' => [
                'Bleu signature' => ['products/azur-bleu-signature-lifestyle.webp','products/azur-squelette-lifestyle.jpg','products/azur-squelette-portrait.jpg','products/azur-bleu-signature-waterproof.webp','products/azur-bleu-signature-back.webp','products/azur-bleu-signature-closeup.webp'],
                'Noir squelette' => ['products/variants/azur-noir-squelette.jpg','products/azur-noir-squelette-wrist.webp','products/azur-noir-squelette-front.webp','products/azur-noir-squelette-back.webp','products/azur-noir-squelette-angle.webp'],
            ],
            'order_preview_images' => ['Bleu signature' => 'products/azur-bleu-signature-order-preview.jpg'],
            'specs' => ['Diamètre du cadran' => '46 mm', 'Épaisseur' => '11 mm', 'Mouvement' => 'Mécanique', 'Boîtier' => 'Octogonal à facettes', 'Cadran' => 'Squelette bleu & or', 'Fond' => 'Transparent', 'Étanchéité annoncée' => '30 m', 'Fermoir' => 'Boucle déployante, acier inoxydable'],
            'features' => [['Le mouvement à ciel ouvert', 'Le cadran squelette laisse apparaître les rouages et le balancier.'], ['Un boîtier qui accroche la lumière', 'Les facettes octogonales, le cadran ouvert et les touches métalliques apportent du relief.'], ['Pensée sous tous les angles', 'Fond transparent, couronne vissée et boucle déployante complètent la construction.']],
        ],
        'eclipse-lunaire' => [
            'sku' => 'T-03', 'name' => 'Éclipse Lunaire', 'price' => 59000, 'bracelet' => 'Cuir brun', 'finish' => 'Acier poli', 'size' => '42,8 mm',
            'image' => 'products/eclipse-lunaire.jpg', 'description' => 'Un cadran argenté, une ouverture mécanique et une phase de lune qui captent la lumière avec retenue.',
            'story' => 'Une allure habillée, éclairée par la lune.', 'movement' => 'Mécanique', 'waterproof' => '20 m',
            'gallery' => ['products/eclipse-lunaire.jpg','products/eclipse-lunaire-angle.jpg','products/eclipse-lunaire-lifestyle.jpg','products/eclipse-lunaire-closeup.jpg','products/eclipse-lunaire-bureau.jpg'],
            'variants' => ['Argent & brun' => 'products/variants/eclipse-argent-brun.jpg', 'Noir & or' => 'products/variants/eclipse-noir-or.jpg', 'Argent & champagne' => 'products/variants/eclipse-argent-champagne.jpg', 'Argent & noir' => 'products/variants/eclipse-argent-noir.jpg', 'Argent & or' => 'products/variants/eclipse-argent-or.jpg', 'Noir intense' => 'products/variants/eclipse-noir-noir.jpg', 'Or & brun' => 'products/variants/eclipse-or-brun.jpg', 'Bleu & or' => 'products/variants/eclipse-bleu-or.jpg'],
            'specs' => ['Diamètre du cadran' => '42,8 mm', 'Épaisseur' => '14 mm', 'Mouvement' => 'Mécanique', 'Cadran' => 'Argenté à phase de lune', 'Indications' => 'Phase de lune, jour, date et mois', 'Luminescence' => 'Repères lumineux', 'Étanchéité annoncée' => '20 m', 'Bracelet' => 'Cuir véritable brun'],
            'features' => [['La lune au centre du regard', 'La phase de lune anime le haut du cadran et donne au modèle sa profondeur singulière.'], ['Une mécanique à contempler', 'L’ouverture à 8 heures et le fond transparent laissent voir le mouvement.'], ['Une montre complète', 'Jour, date, mois, repères lumineux et bracelet assorti, sans alourdir la ligne.']],
        ],
        'carre-heritage' => [
            'sku' => 'T-04', 'name' => 'Carré Héritage', 'price' => 56500, 'bracelet' => 'Cuir brun', 'finish' => 'Noir & brun', 'size' => '47 mm',
            'image' => 'products/carre-heritage/carre-heritage-bureau.webp', 'description' => 'Un boîtier carré noir, un cadran graphique et un bracelet cuir brun pour une présence nette, du bureau aux rendez-vous du soir.',
            'story' => 'Une géométrie qui affirme le style.', 'movement' => 'Quartz', 'waterproof' => '30 m',
            'gallery' => [
                'products/carre-heritage/carre-heritage-etancheite.webp',
                'products/carre-heritage/carre-heritage-original.webp',
                'products/carre-heritage/carre-heritage-fiche-technique.webp',
                'products/carre-heritage/carre-heritage-caracteristiques.webp',
                'products/carre-heritage/carre-heritage-verre.webp',
                'products/carre-heritage/carre-heritage-bureau.webp',
                'products/carre-heritage/carre-heritage-accessoires.webp',
                'products/carre-heritage/carre-heritage-presence.webp',
                'products/carre-heritage/carre-heritage-style.webp',
            ],
            'variants' => ['Noir & brun' => 'products/carre-heritage/carre-heritage-bureau.webp'],
            'variant_galleries' => [
                'Noir & brun' => [
                    'products/carre-heritage/carre-heritage-etancheite.webp',
                    'products/carre-heritage/carre-heritage-original.webp',
                    'products/carre-heritage/carre-heritage-fiche-technique.webp',
                    'products/carre-heritage/carre-heritage-caracteristiques.webp',
                    'products/carre-heritage/carre-heritage-verre.webp',
                    'products/carre-heritage/carre-heritage-bureau.webp',
                    'products/carre-heritage/carre-heritage-accessoires.webp',
                    'products/carre-heritage/carre-heritage-presence.webp',
                    'products/carre-heritage/carre-heritage-style.webp',
                ],
            ],
            'order_preview_images' => ['Noir & brun' => 'products/carre-heritage/carre-heritage-bureau.webp'],
            'specs' => [
                'Dimensions du cadran' => '47 mm',
                'Épaisseur' => '12,5 mm',
                'Mouvement' => 'Quartz',
                'Boîtier' => 'Carré en alliage plaqué',
                'Fonction' => 'Heure et fenêtre de date',
                'Verre' => 'Minéral renforcé',
                'Étanchéité annoncée' => '30 m - usage quotidien',
                'Bracelet' => 'Cuir brun, largeur 24 mm',
                'Boucle' => 'Ardillon métal',
                'Référence' => 'FW-5052-L2',
            ],
            'features' => [
                ['Un carré qui change la silhouette', 'Les lignes arrondies du boîtier et le cadran en relief donnent au poignet une signature immédiatement reconnaissable.'],
                ['La précision au quotidien', 'Le mouvement quartz et la fenêtre de date réunissent les informations essentielles dans une lecture claire.'],
                ['Pensée pour suivre votre rythme', 'Verre minéral renforcé, bracelet cuir et étanchéité annoncée à 30 m accompagnent les usages du quotidien.'],
            ],
        ],
    ];

    // The content of the product pages remains curated here, while the selling
    // price is controlled from the administration panel.
    if (function_exists('db')) {
        try {
            $prices = db()->query('SELECT slug, price_fcfa FROM products')->fetchAll(PDO::FETCH_KEY_PAIR);
            foreach ($prices as $slug => $price) {
                if (isset($products[$slug]) && (int) $price > 0) {
                    $products[$slug]['price'] = (int) $price;
                }
            }
        } catch (Throwable) {
            // Keep the published catalogue available if the database is temporarily unavailable.
        }
    }

    return $products;
}
function product_by_slug(string $slug): ?array { $all = catalog(); return $all[$slug] ?? null; }

/**
 * Return the photo that represents the color actually selected on an order.
 *
 * Older orders may contain harmless differences in spacing or punctuation, so
 * the normalized lookup prevents them from falling back to the generic model
 * photo when the corresponding variant still exists in the catalogue.
 */
function catalog_variant_image(array $catalog, string $slug, ?string $variant): string {
    $product = $catalog[$slug] ?? null;
    $fallback = is_array($product) && !empty($product['image'])
        ? (string) $product['image']
        : 'products/nocturne-chrono.jpg';
    if (!is_array($product)) return $fallback;

    $variant = trim((string) $variant);
    $variants = (array) ($product['variants'] ?? []);
    if ($variant !== '' && isset($variants[$variant]) && trim((string) $variants[$variant]) !== '') {
        return (string) $variants[$variant];
    }

    $normalize = static function (string $value): string {
        $value = mb_strtolower(trim($value), 'UTF-8');
        $value = str_replace([' et ', ' / ', ' - '], ' ', $value);
        return preg_replace('/[^\p{L}\p{N}]+/u', '', $value) ?? '';
    };
    $needle = $normalize($variant);
    if ($needle !== '') {
        foreach ($variants as $name => $image) {
            if ($normalize((string) $name) === $needle && trim((string) $image) !== '') {
                return (string) $image;
            }
        }
    }

    return $fallback;
}

/**
 * Use a compact, immediately recognizable photo on operational order cards
 * and on the delivery sheet. The public sales gallery remains independent.
 */
function catalog_order_preview_image(array $catalog, string $slug, ?string $variant): string {
    $variantImage = catalog_variant_image($catalog, $slug, $variant);
    $product = $catalog[$slug] ?? null;
    if (!is_array($product)) return $variantImage;

    foreach ((array) ($product['variants'] ?? []) as $name => $image) {
        if ((string) $image !== $variantImage) continue;
        $preview = trim((string) (($product['order_preview_images'] ?? [])[$name] ?? ''));
        return $preview !== '' ? $preview : $variantImage;
    }

    return $variantImage;
}

/** Colour-specific details shared by the initial HTML and gallery switches. */
function catalog_details(string $slug, array $product, string $colour): array {
    $bracelet = $product['bracelet'];
    $finish = $product['finish'];
    $description = $product['description'];
    $specs = $product['specs'];
    if ($slug === 'nocturne-chrono') {
        $finish = $colour;
        $bracelet = $specs['Bracelet'] = 'Cuir synthétique ' . ($colour === 'Noir intense' ? 'noir' : 'brun');
        $description = 'Le cadran noir et ses trois compteurs contrastent avec les repères ' . ($colour === 'Noir intense' ? 'argentés' : 'dorés') . '. Bracelet en ' . mb_strtolower($bracelet) . '.';
    } elseif ($slug === 'azur-squelette') {
        [$bracelet, $finish] = match ($colour) {
            'Noir squelette' => ['Acier noir', 'Noir & or'],
            'Or squelette' => ['Acier doré', 'Doré'],
            default => ['Acier bleu', 'Bleu & or'],
        };
        $specs['Cadran'] = 'Squelette · ' . $finish;
        $description = 'Sous le cadran ouvert, les rouages restent visibles. Le boîtier à facettes prolonge les lignes du bracelet en ' . mb_strtolower($bracelet) . '.';
    } elseif ($slug === 'eclipse-lunaire') {
        $finish = $colour;
        $bracelet = $specs['Bracelet'] = match ($colour) {
            'Argent & noir', 'Noir intense', 'Noir & or' => 'Cuir noir',
            default => 'Cuir brun',
        };
        $specs['Cadran'] = 'À phase de lune';
        $description = 'Une ouverture sur le mouvement et une phase de lune donnent du relief au cadran.';
    }
    return compact('bracelet', 'finish', 'description', 'specs');
}
