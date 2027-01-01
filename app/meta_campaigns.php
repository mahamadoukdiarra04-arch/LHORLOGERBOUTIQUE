<?php
declare(strict_types=1);

// Cohort by order date, settlement as of now. Never count a basket once per item.
function meta_campaign_report(PDO $pdo, string $from, string $until): array {
    $q = $pdo->prepare("SELECT o.order_ref, MIN(o.created_at) AS placed, MAX(o.meta_touches) AS touches,
        GROUP_CONCAT(DISTINCT o.status ORDER BY o.status SEPARATOR ' / ') AS states, SUM(COALESCE(p.net,0)) AS received,
        MIN(o.status='Livrée' AND o.delivered_at IS NOT NULL AND p.net IS NOT NULL AND p.net=o.quantity*o.unit_price_fcfa AND p.refunds=0) AS settled
        FROM orders o LEFT JOIN (
            SELECT a.order_id, SUM(a.effect_sign * CAST(a.amount_fcfa AS SIGNED) *
                IF(a.treatment='product_refund',-1,1)) AS net, SUM(a.treatment='product_refund') AS refunds
            FROM accounting_allocations a JOIN accounting_operations op ON op.id=a.operation_id
            WHERE op.status='confirmed' AND op.reversal_of_id IS NULL AND a.amount_fcfa>0
            AND ((a.treatment='product_revenue' AND op.nature='receipt') OR a.treatment='product_refund')
            AND NOT EXISTS (SELECT 1 FROM accounting_operations r WHERE r.reversal_of_id=op.id AND r.status='confirmed')
            GROUP BY a.order_id
        ) p ON p.order_id=o.id
        GROUP BY o.order_ref HAVING MIN(o.meta_origin='production')=1 AND placed>=? AND placed<?
        ORDER BY placed DESC, o.order_ref");
    $q->execute([$from, $until]);
    $orders = $groups = [];
    foreach ($q as $row) {
        $contacts = json_decode($row['touches'] ?? '', true);
        $row['first'] = $contacts['first'] ?? [];
        $row['last'] = $contacts['last'] ?? [];
        $age = strtotime($row['placed'].' UTC') - strtotime(($row['last']['at'] ?? '1970-01-01').' UTC');
        $row['credited'] = $row['settled'] && $row['received'] > 0 && $age >= 0 && $age < META_TOUCH_TTL
            && ($row['last']['kind'] ?? '') === 'campagne';
        if ($row['credited']) {
            $label = implode(' · ', array_map(static fn($k) => $row['last'][$k] ?? '—', ['utm_source','utm_medium','utm_campaign','utm_content']));
            $groups[$label] ??= ['sales'=>0,'total'=>0];
            $groups[$label]['sales']++;
            $groups[$label]['total'] += (int)$row['received'];
        }
        $orders[] = $row;
    }
    return [$orders, $groups];
}
