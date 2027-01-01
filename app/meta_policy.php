<?php
declare(strict_types=1);

const META_SHOP_PIXEL = '1719750622625367';
const META_TOUCH_TTL = 7 * 86400;

// Fail closed. A request parameter or a Host header alone cannot enable production.
function meta_environment(): string {
    global $config;
    $configured = $config['meta_capi']['environment'] ?? getenv('LHORLOGER_ENV');
    $productionRoot = str_ends_with(str_replace('\\', '/', __DIR__), '/domains/lhorloger.shop/public_html/app');
    if (!$configured && $productionRoot) $configured = 'production';
    if ($configured === 'test' || meta_capi_config()['test_event_code'] !== '') return 'test';
    if ($configured !== 'production' || PHP_SAPI === 'cli-server') return 'unknown';
    if (PHP_SAPI === 'cli') return $productionRoot ? 'production' : 'unknown';
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    return in_array($host, ['lhorloger.shop', 'www.lhorloger.shop'], true) ? 'production' : 'unknown';
}

function meta_choice_allowed(): bool {
    return ($_SERVER['HTTP_SEC_GPC'] ?? '') !== '1' && ($_SERVER['HTTP_DNT'] ?? '') !== '1'
        && ($_COOKIE['lh_measurement'] ?? '') !== 'off';
}

function meta_origin(): string {
    if (!meta_choice_allowed()) return 'declined';
    if (meta_capi_config()['pixel_id'] !== META_SHOP_PIXEL) return 'unknown';
    return meta_environment();
}

function meta_decline_receipt(PDO $pdo, string $ref): void {
    $pdo->prepare("UPDATE orders SET meta_origin='declined', meta_touches=NULL, meta_fbc=NULL, meta_fbp=NULL,
        meta_landing_url=NULL, meta_client_ip=NULL, meta_client_user_agent=NULL WHERE order_ref=? AND meta_origin='production'")->execute([$ref]);
    $pdo->prepare("UPDATE meta_capi_events SET origin='declined', status='review', retry_at=NULL, last_error='Mesure refusée.'
        WHERE order_ref=? AND status <> 'sent' AND origin='production'")->execute([$ref]);
}

function meta_order_allowed(PDO $pdo, string $ref): bool {
    if (meta_environment() !== 'production' || meta_capi_config()['pixel_id'] !== META_SHOP_PIXEL) return false;
    $q = $pdo->prepare("SELECT COUNT(*) AS n, SUM(meta_origin = 'production') AS allowed FROM orders WHERE order_ref = ?");
    $q->execute([$ref]);
    $r = $q->fetch(PDO::FETCH_ASSOC);
    return (int)$r['n'] > 0 && (int)$r['allowed'] === (int)$r['n'];
}

// Keep only campaign labels, never the raw query string, receipt reference or contact details.
function meta_touch(array $query, int $now): array {
    $touch = ['at' => gmdate('Y-m-d H:i:s', $now)];
    foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_content'] as $key) {
        $v = $query[$key] ?? '';
        if (is_string($v) && preg_match('/^[\p{L}0-9_. -]{1,96}$/uD', $v) && !preg_match('/\d{8}|HOR-\d{6}-/i', $v)) {
            $touch[$key] = trim($v);
        }
    }
    $touch['kind'] = !empty($touch['utm_campaign']) || !empty($touch['utm_content']) ? 'campagne'
        : (($touch['utm_source'] ?? '') === 'direct' ? 'directe déclarée' : (count($touch) > 1 ? 'balise' : 'inconnue'));
    return $touch;
}

function meta_touch_history(array $history, array $query, int $now): array {
    foreach (['first','last'] as $slot) {
        $at = strtotime(($history[$slot]['at'] ?? '1970-01-01') . ' UTC');
        if (!$at || $at > $now || $now - $at >= META_TOUCH_TTL) unset($history[$slot]);
    }
    $touch = meta_touch($query, $now);
    $history['first'] ??= $history['last'] ?? $touch;
    if ($touch['kind'] === 'campagne') $history['last'] = $touch;
    return $history;
}

function meta_click_id(string $key, array $input): ?string {
    // The browser cookie can be set after the checkout form was rendered.
    foreach ([$_COOKIE['_'.$key] ?? null, $input['meta_'.$key] ?? null, $_SESSION['meta_'.$key] ?? null] as $v) {
        if (!is_string($v) || strlen($v) > 255) continue;
        if (!preg_match('/^fb\.\d+\.\d{10,13}\.[A-Za-z0-9._-]+$/D', $v)) continue;
        return $v;
    }
    return null;
}

function meta_capi_capture_landing_context(): void {
    if (meta_origin() !== 'production') {
        unset($_SESSION['meta_fbp'], $_SESSION['meta_fbc'], $_SESSION['meta_landing_url'], $_SESSION['meta_touches']);
        return;
    }
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (!in_array($path, ['/', '/index.php', '/product.php', '/catalog.php', '/checkout.php', '/cart.php'], true)) return;
    $now = time();
    $query = ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' ? $_GET : [];
    if (empty($_SESSION['meta_seen']) || $now - $_SESSION['meta_seen'] >= META_TOUCH_TTL) {
        unset($_SESSION['meta_fbp'], $_SESSION['meta_fbc'], $_SESSION['meta_landing_url']);
    }
    $_SESSION['meta_seen'] = $now;
    $_SESSION['meta_touches'] = meta_touch_history($_SESSION['meta_touches'] ?? [], $query, $now);
    $watch = $query['watch'] ?? '';
    $suffix = $path === '/product.php' && is_string($watch) && preg_match('/^[a-z-]{1,60}$/D', $watch)
        ? '?watch=' . $watch : '';
    // Do not reuse legacy raw URLs from an earlier session.
    $landing = 'https://lhorloger.shop' . $path . $suffix;
    if (empty($_SESSION['meta_clean_landing'])) {
        $_SESSION['meta_clean_landing'] = true;
        $_SESSION['meta_landing_url'] = $landing;
    }
    $_SESSION['meta_landing_url'] ??= $landing;
    foreach (['fbp','fbc'] as $key) $_SESSION['meta_'.$key] = meta_click_id($key, []);
}

function meta_capi_order_attribution(array $input): array {
    meta_capi_capture_landing_context();
    $origin = meta_origin();
    // An explicit QA marker can only suppress a signal, never authorize one.
    foreach (['first_name','last_name'] as $field) {
        if ($origin === 'production' && is_string($input[$field] ?? null)
            && strcasecmp(trim($input[$field]), '-test-') === 0) $origin = 'test';
    }
    $allow = $origin === 'production';
    return [
        'origin' => $origin,
        'touches' => $allow ? json_encode($_SESSION['meta_touches'] ?? [], JSON_THROW_ON_ERROR) : null,
        'fbp' => $allow ? meta_click_id('fbp', $input) : null,
        'fbc' => $allow ? meta_click_id('fbc', $input) : null,
        'ip' => $allow ? meta_capi_client_ip() : null,
        'user_agent' => $allow ? (substr(trim((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 500) ?: null) : null,
        'landing_url' => $allow ? ($_SESSION['meta_landing_url'] ?? null) : null,
    ];
}
