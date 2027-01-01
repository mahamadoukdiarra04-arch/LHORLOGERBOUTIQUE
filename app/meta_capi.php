<?php
declare(strict_types=1);
require_once __DIR__ . '/meta_event_facts.php';
require_once __DIR__ . '/meta_policy.php';

/**
 * Meta Conversions API is intentionally kept behind an outbox.  A temporary
 * Meta/network outage must never prevent a cash-on-delivery order from being
 * recorded or a closer from confirming it.
 */
function meta_capi_config(): array {
    global $config;
    $settings = (array) ($config['meta_capi'] ?? []);
    return [
        'pixel_id' => trim((string) ($settings['pixel_id'] ?? '1719750622625367')),
        'access_token' => trim((string) ($settings['access_token'] ?? '')),
        'api_version' => trim((string) ($settings['api_version'] ?? 'v25.0')) ?: 'v25.0',
        'test_event_code' => trim((string) ($settings['test_event_code'] ?? '')),
    ];
}

function meta_capi_is_configured(): bool {
    $settings = meta_capi_config();
    return meta_environment() === 'production'
        && $settings['pixel_id'] === META_SHOP_PIXEL
        && preg_match('/^v[0-9]{1,3}\\.[0-9]+$/D', $settings['api_version'])
        && $settings['access_token'] !== ''
        && !str_contains($settings['access_token'], 'PASTE_');
}

function meta_capi_column_exists(PDO $pdo, string $table, string $column): bool {
    // MariaDB does not allow a placeholder in SHOW COLUMNS ... LIKE. Querying
    // information_schema keeps this schema check portable and parameterised.
    $statement = $pdo->prepare(
        'SELECT 1 FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
         LIMIT 1'
    );
    $statement->execute([$table, $column]);
    return (bool) $statement->fetch();
}

function ensure_meta_capi_schema(PDO $pdo): void {
    static $ready = false;
    if ($ready) return;
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS meta_capi_events (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            order_ref VARCHAR(32) NOT NULL,
            event_key VARCHAR(40) NOT NULL,
            event_name VARCHAR(80) NOT NULL,
            event_id VARCHAR(120) NOT NULL,
            value_fcfa BIGINT UNSIGNED NULL,
            occurred_at DATETIME NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            last_attempt_at DATETIME NULL,
            delivered_at DATETIME NULL,
            last_http_status SMALLINT UNSIGNED NULL,
            last_error VARCHAR(1000) NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_meta_capi_order_event (order_ref, event_key),
            INDEX idx_meta_capi_status_created (status, created_at),
            INDEX idx_meta_capi_order_ref (order_ref)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $columns = [
        'meta_origin' => "VARCHAR(16) NOT NULL DEFAULT 'unknown'",
        'meta_touches' => 'TEXT NULL',
        'meta_fbc' => 'VARCHAR(255) NULL AFTER delivered_at',
        'meta_fbp' => 'VARCHAR(255) NULL AFTER meta_fbc',
        'meta_client_ip' => 'VARCHAR(45) NULL AFTER meta_fbp',
        'meta_client_user_agent' => 'VARCHAR(500) NULL AFTER meta_client_ip',
        'meta_landing_url' => 'VARCHAR(2048) NULL AFTER meta_client_user_agent',
    ];
    foreach ($columns as $column => $definition) {
        if (!meta_capi_column_exists($pdo, 'orders', $column)) {
            $pdo->exec('ALTER TABLE orders ADD COLUMN `' . $column . '` ' . $definition);
        }
    }
    foreach (['origin' => "VARCHAR(16) NOT NULL DEFAULT 'unknown'", 'retry_at' => 'DATETIME NULL', 'failure_kind' => 'VARCHAR(20) NULL'] as $name => $type) {
        if (!meta_capi_column_exists($pdo, 'meta_capi_events', $name)) {
            $pdo->exec("ALTER TABLE meta_capi_events ADD COLUMN `$name` $type");
        }
    }
    if ($pdo->query("SELECT 1 FROM meta_capi_events WHERE origin <> 'production' AND status IN ('pending','failed','unverified') LIMIT 1")->fetchColumn()) {
        $pdo->exec("UPDATE meta_capi_events SET status='review',last_error='Provenance non vérifiée.' WHERE origin <> 'production' AND status IN ('pending','failed','unverified')");
    }
    $ready = true;
}

function meta_capi_event_id(string $orderRef, string $eventKey): string {
    return 'hor:' . preg_replace('/[^A-Za-z0-9-]/', '', $orderRef) . ':' . $eventKey;
}

function meta_capi_event_name(string $eventKey): string {
    return match ($eventKey) {
        'lead' => 'Lead',
        'confirmed' => 'ConfirmedOrder',
        'purchase' => 'Purchase',
        default => throw new InvalidArgumentException('Évènement Meta invalide.'),
    };
}

/**
 * Keep the visitor address when the site is served through Hostinger's CDN or
 * another reverse proxy. Meta expects the IP in clear text; it must never be
 * hashed. Invalid header values are ignored rather than being sent to Meta.
 */
function meta_capi_client_ip(): ?string {
    $candidates = [
        $_SERVER['HTTP_CF_CONNECTING_IP'] ?? null,
        $_SERVER['HTTP_X_FORWARDED_FOR'] ?? null,
        $_SERVER['REMOTE_ADDR'] ?? null,
    ];
    foreach ($candidates as $candidate) {
        $ip = trim(explode(',', (string) $candidate)[0]);
        if (filter_var($ip, FILTER_VALIDATE_IP)) return $ip;
    }
    return null;
}

function meta_capi_queue_order_event(PDO $pdo, string $orderRef, string $eventKey, ?int $valueFcfa = null, bool $dispatch = true): void {
    ensure_meta_capi_schema($pdo);
    if (!meta_order_allowed($pdo, $orderRef)) throw new RuntimeException('Origine non autorisée.');
    $eventName = meta_capi_event_name($eventKey);
    $facts = meta_capi_event_facts($pdo, $orderRef, $eventKey);
    if (!$facts) throw new RuntimeException('Date métier ou encaissement non vérifiable. Aucun évènement créé.');
    if (!meta_capi_is_recent($facts['occurred_at'])) throw new RuntimeException('Date réelle hors délai de 7 jours.');
    $valueFcfa = $facts['value_fcfa'] ?? $valueFcfa;
    $statement = $pdo->prepare(
        'INSERT INTO meta_capi_events (order_ref, event_key, event_name, event_id, value_fcfa, occurred_at, origin)
         VALUES (?, ?, ?, ?, ?, ?, "production")
         ON DUPLICATE KEY UPDATE order_ref=VALUES(order_ref)'
    );
    $statement->execute([$orderRef, $eventKey, $eventName, meta_capi_event_id($orderRef, $eventKey), $valueFcfa, $facts['occurred_at']]);
    if ($dispatch && meta_capi_is_configured()) meta_capi_dispatch_pending($pdo, 4);
}

function meta_capi_hash(?string $value): ?string {
    $normalized = mb_strtolower(trim((string) $value), 'UTF-8');
    return $normalized === '' ? null : hash('sha256', $normalized);
}

function meta_capi_phone(?string $phone): ?string {
    $digits = preg_replace('/\D+/', '', (string) $phone);
    if ($digits === '') return null;
    if (strlen($digits) === 8) $digits = '223' . $digits;
    return hash('sha256', $digits);
}

function meta_capi_payload_for_event(PDO $pdo, array $event): array {
    $orders = $pdo->prepare(
        'SELECT o.*, p.sku FROM orders o JOIN products p ON p.id = o.product_id WHERE o.order_ref = ? ORDER BY o.id ASC'
    );
    $orders->execute([$event['order_ref']]);
    $lines = $orders->fetchAll();
    if ($lines === []) throw new RuntimeException('Commande Meta introuvable.');
    $first = $lines[0];
    $contents = [];
    $total = 0;
    foreach ($lines as $line) {
        $quantity = max(1, (int) $line['quantity']);
        $unitPrice = max(0, (int) $line['unit_price_fcfa']);
        $total += $quantity * $unitPrice;
        $contents[] = [
            'id' => (string) $line['sku'],
            'quantity' => $quantity,
            'item_price' => $unitPrice,
        ];
    }
    $userData = array_filter([
        'fn' => meta_capi_hash((string) $first['customer_first_name']),
        'ln' => meta_capi_hash((string) $first['customer_last_name']),
        'ph' => meta_capi_phone((string) $first['phone']),
        'external_id' => meta_capi_hash((string) $event['order_ref']),
        'fbp' => $first['meta_fbp'] ?: null,
        'fbc' => $first['meta_fbc'] ?: null,
        'client_ip_address' => $first['meta_client_ip'] ?: null,
        'client_user_agent' => $first['meta_client_user_agent'] ?: null,
    ], static fn (mixed $value): bool => $value !== null && $value !== '');
    $value = $event['value_fcfa'] !== null ? (int) $event['value_fcfa'] : $total;
    return [
        'event_name' => (string) $event['event_name'],
        'event_time' => meta_capi_timestamp((string) $event['occurred_at']),
        'event_id' => (string) $event['event_id'],
        'action_source' => 'website',
        'event_source_url' => $first['meta_landing_url'] ?: 'https://lhorloger.shop/',
        'user_data' => $userData,
        'custom_data' => [
            'currency' => 'XOF', 'value' => $value, 'content_type' => 'product',
            'content_ids' => array_map(static fn (array $content): string => $content['id'], $contents),
            'contents' => $contents,
        ],
    ];
}

function meta_mask_ref(string $ref): string {
    return '•••' . substr($ref, -4);
}

function meta_response_kind(int $http, ?array $body): string {
    if ($http >= 200 && $http < 300 && empty($body['error']) && (int)($body['events_received'] ?? 0) === 1) return 'accepted';
    if ($http === 0 || $http === 408 || ($http >= 200 && $http < 300)) return 'ambiguous';
    if ($http === 429 || $http >= 500 || !empty($body['error']['is_transient'])) return 'temporary';
    return 'permanent';
}

function meta_post_event(array $event): array {
    if (!meta_capi_is_configured()) throw new RuntimeException('Destination indisponible.');
    $settings = meta_capi_config();
    $body = json_encode(['data' => [$event]], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $curl = curl_init('https://graph.facebook.com/' . $settings['api_version'] . '/' . META_SHOP_PIXEL . '/events');
    curl_setopt_array($curl, [
        CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $settings['access_token']],
        CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 6,
    ]);
    $response = curl_exec($curl);
    $http = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    $decoded = is_string($response) ? json_decode($response, true) : null;
    return [$http, meta_response_kind($http, is_array($decoded) ? $decoded : null)];
}

const META_RETRY_DELAYS = [300, 1800, 7200, 21600, 43200];

function meta_capi_dispatch_pending(PDO $pdo, int $limit = 20, ?string $onlyEventKey = null): int {
    ensure_meta_capi_schema($pdo);
    if (!meta_capi_is_configured() || $pdo->inTransaction()) return 0;
    if (!(int) $pdo->query("SELECT GET_LOCK('lhorloger_meta_dispatch', 0)")->fetchColumn()) return 0;
    try {
        $limit = max(1, min(50, $limit));
        $filter = $onlyEventKey === null ? '' : ' AND event_key = ' . $pdo->quote($onlyEventKey);
        $events = $pdo->query("SELECT * FROM meta_capi_events WHERE status IN ('pending', 'failed')
            AND origin='production' AND (retry_at IS NULL OR retry_at <= UTC_TIMESTAMP())" . $filter .
            " ORDER BY id ASC LIMIT " . $limit)->fetchAll();
        $delivered = 0;
        $hold = $pdo->prepare("UPDATE meta_capi_events SET status=?, last_error=?, retry_at=NULL WHERE id=? AND status IN ('pending','failed')");
        foreach ($events as $event) {
            $id = $event['id'];
            $attempt = (int)$event['attempts'];
            if (!meta_order_allowed($pdo, $event['order_ref'])) {
                $hold->execute(['review', 'Origine non autorisée.', $id]);
                continue;
            }
            try {
                $facts = meta_capi_event_facts($pdo, $event['order_ref'], $event['event_key']);
                if (!$facts || $facts['occurred_at'] !== $event['occurred_at']
                    || ($event['event_key'] === 'purchase' && (int)$event['value_fcfa'] !== $facts['value_fcfa'])) {
                    $hold->execute(['unverified', 'Fait métier absent ou modifié.', $id]);
                    continue;
                }
                if (!meta_capi_is_recent($event['occurred_at'])) {
                    $hold->execute(['expired', 'Date hors délai.', $id]);
                    continue;
                }
                $payload = meta_capi_payload_for_event($pdo, $event);
            } catch (Throwable) {
                $hold->execute(['review', 'Vérification nécessaire.', $id]);
                continue;
            }
            if ($attempt > count(META_RETRY_DELAYS)) {
                $hold->execute(['blocked', 'Limite atteinte.', $id]);
                continue;
            }
            // Reserve the attempt before I/O. A lost response cannot create a hot retry loop.
            $retry = isset(META_RETRY_DELAYS[$attempt]) ? gmdate('Y-m-d H:i:s', time()+META_RETRY_DELAYS[$attempt]) : null;
            $reserve = $pdo->prepare("UPDATE meta_capi_events SET attempts=attempts+1,last_attempt_at=UTC_TIMESTAMP(),
                status=?,retry_at=?,failure_kind='ambiguous',last_error='Réponse non confirmée.'
                WHERE id=? AND origin='production' AND status IN ('pending','failed') AND attempts=?");
            $reserve->execute([$retry ? 'failed' : 'blocked', $retry, $id, $attempt]);
            if (!$reserve->rowCount()) continue;
            try {
                [$http, $kind] = meta_post_event($payload);
            } catch (Throwable) {
                [$http, $kind] = [0, 'ambiguous'];
            }
            $ok = $kind === 'accepted';
            $state = $ok ? 'sent' : (($kind === 'permanent' || !$retry) ? 'blocked' : 'failed');
            $message = match ($kind) {
                'accepted' => null, 'permanent' => 'Rejet définitif.',
                'temporary' => 'Indisponibilité temporaire.', default => 'Réponse non confirmée.',
            };
            $update = $pdo->prepare("UPDATE meta_capi_events SET status=?, delivered_at=?, last_http_status=?, last_error=?, failure_kind=?, retry_at=? WHERE id=? AND origin='production'");
            $update->execute([$state, $ok ? gmdate('Y-m-d H:i:s') : null, $http ?: null, $message,
                $ok ? null : $kind, $state === 'failed' ? $retry : null, $id]);
            if ($ok) $delivered++;
        }
        return $delivered;
    } finally { $pdo->query("SELECT RELEASE_LOCK('lhorloger_meta_dispatch')"); }
}
