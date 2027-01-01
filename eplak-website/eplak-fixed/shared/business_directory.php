<?php
/* Isolated storage and validation for moderated business listings. */

declare(strict_types=1);

/** Set up independent tables; calling this function is explicit and opt-in. */
function eplakBusinessEnsureTables(PDO $pdo): bool
{
    $sqlite = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    $id = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT AUTO_INCREMENT PRIMARY KEY';
    $suffix = $sqlite ? '' : ' DEFAULT CHARSET=utf8mb4';
    try {
        $pdo->exec('CREATE TABLE IF NOT EXISTS business_listings (
            id ' . $id . ', owner_phone VARCHAR(16) NOT NULL, title VARCHAR(180) NOT NULL,
            category VARCHAR(80) NOT NULL, description TEXT NOT NULL, address VARCHAR(500) NOT NULL,
            contact_phone VARCHAR(30) NOT NULL, latitude DOUBLE NOT NULL, longitude DOUBLE NOT NULL,
            section VARCHAR(20) NOT NULL, review_status VARCHAR(20) NOT NULL DEFAULT \'pending\',
            review_note TEXT NOT NULL, created_at BIGINT NOT NULL, updated_at BIGINT NOT NULL
        )' . $suffix);
        $pdo->exec('CREATE TABLE IF NOT EXISTS business_subscriptions (
            id ' . $id . ', listing_id INTEGER NOT NULL, owner_phone VARCHAR(16) NOT NULL,
            amount_toman BIGINT NOT NULL, duration_days INTEGER NOT NULL,
            payment_instructions TEXT NOT NULL, receipt_reference VARCHAR(150) NOT NULL DEFAULT \'\',
            payment_status VARCHAR(20) NOT NULL DEFAULT \'awaiting_receipt\',
            approved_by INTEGER NULL, approved_at BIGINT NULL, expires_at BIGINT NULL,
            created_at BIGINT NOT NULL, updated_at BIGINT NOT NULL
        )' . $suffix);
        $blob = $sqlite ? 'BLOB' : 'MEDIUMBLOB';
        $pdo->exec('CREATE TABLE IF NOT EXISTS business_images (
            id ' . $id . ', listing_id INTEGER NOT NULL, mime VARCHAR(20) NOT NULL, data ' . $blob . ' NOT NULL
        )' . $suffix);
        $pdo->exec('CREATE TABLE IF NOT EXISTS business_receipts (
            id ' . $id . ', subscription_id INTEGER NOT NULL, mime VARCHAR(20) NOT NULL, data ' . $blob . ' NOT NULL
        )' . $suffix);
        $pdo->exec('CREATE TABLE IF NOT EXISTS business_request_keys (
            request_key VARCHAR(64) NOT NULL PRIMARY KEY, owner_phone VARCHAR(16) NOT NULL,
            listing_id INTEGER NOT NULL, created_at BIGINT NOT NULL
        )' . $suffix);
        $pdo->exec('CREATE TABLE IF NOT EXISTS business_quotes (
            quote_id VARCHAR(64) NOT NULL PRIMARY KEY, owner_phone VARCHAR(16) NOT NULL,
            amount_toman BIGINT NOT NULL, duration_days INTEGER NOT NULL, payment_instructions TEXT NOT NULL,
            created_at BIGINT NOT NULL, consumed INTEGER NOT NULL DEFAULT 0
        )' . $suffix);
        $pdo->exec('CREATE TABLE IF NOT EXISTS business_quote_tiers (
            quote_id VARCHAR(64) NOT NULL PRIMARY KEY, tier VARCHAR(12) NOT NULL, section VARCHAR(20) NOT NULL
        )' . $suffix);
        $pdo->exec('CREATE TABLE IF NOT EXISTS business_subscription_tiers (
            subscription_id INTEGER NOT NULL PRIMARY KEY, tier VARCHAR(12) NOT NULL
        )' . $suffix);
        return true;
    } catch (Throwable $e) {
        error_log('eplak business directory tables: ' . $e->getMessage());
        return false;
    }
}

/** The standard plan is the existing subscription; premium plans are disabled until configured. */
function eplakBusinessPlans(PDO $pdo): array
{
    $instructions = trim((string)eplakAppSetting($pdo, 'business_payment_instructions', ''));
    $result = [];
    foreach (['normal'=>'معمولی', 'vip'=>'VIP', 'cip'=>'CIP'] as $key => $name) {
        $prefix = $key === 'normal' ? 'business_' : 'business_' . $key . '_';
        $amount = (int)eplakAppSetting($pdo, $prefix.'amount_toman', '0');
        $days = (int)eplakAppSetting($pdo, $prefix.'duration_days', '0');
        $result[$key] = ['name'=>$name, 'amount_toman'=>$amount, 'duration_days'=>$days,
            'enabled'=>$instructions !== '' && $amount > 0 && $amount <= 1000000000 && $days > 0 && $days <= 3650];
    }
    return $result;
}

/** A shared catalogue, used by the client and validated on the server. */
function eplakBusinessCategories(): array
{
    $raw = @file_get_contents(dirname(__DIR__) . '/assets/business-categories.json');
    $groups = is_string($raw) ? json_decode($raw, true) : null;
    return is_array($groups) ? $groups : [];
}

/** Validate listing fields independently of transport; never trust a client status or price. */
function eplakBusinessValidateListing(array $input): array
{
    $errors = [];
    $values = [];
    foreach (['title' => 180, 'category' => 80, 'description' => 2000,
              'address' => 500, 'contact_phone' => 30] as $field => $max) {
        $v = $input[$field] ?? '';
        $v = is_string($v) ? trim($v) : '';
        if ($v === '' || !preg_match('//u', $v) || mb_strlen($v, 'UTF-8') > $max || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $v)) {
            $errors[] = $field;
        }
        $values[$field] = $v;
    }
    $allowed = [];
    foreach (eplakBusinessCategories() as $group) {
        if (is_array($group)) foreach ($group as $item) if (is_string($item)) $allowed[] = $item;
    }
    if (!in_array($values['category'], $allowed, true)) $errors[] = 'category';
    foreach (['latitude' => [-90, 90], 'longitude' => [-180, 180]] as $field => $limits) {
        $raw = $input[$field] ?? null;
        $v = is_scalar($raw) && is_numeric($raw) ? (float) $raw : NAN;
        if (!is_finite($v) || $v < $limits[0] || $v > $limits[1]) $errors[] = $field;
        $values[$field] = $v;
    }
    $section = $input['section'] ?? '';
    if (!is_string($section) || !in_array($section, ['showcase', 'ads', 'market'], true)) $errors[] = 'section';
    $values['section'] = $section;
    return ['ok' => !$errors, 'values' => $values, 'errors' => $errors];
}

/** Only explicitly approved content with a currently valid confirmed subscription is public. */
function eplakBusinessIsPublic(array $listing, array $subscription, int $now): bool
{
    return ($listing['review_status'] ?? '') === 'approved'
        && ($subscription['payment_status'] ?? '') === 'approved'
        && (int) ($listing['id'] ?? 0) > 0
        && (int) ($listing['id'] ?? 0) === (int) ($subscription['listing_id'] ?? 0)
        && isset($listing['owner_phone'], $subscription['owner_phone'])
        && hash_equals((string) $listing['owner_phone'], (string) $subscription['owner_phone'])
        && (int) ($subscription['approved_at'] ?? 0) > 0
        && (int) ($subscription['approved_at'] ?? 0) <= $now
        && (int) ($subscription['expires_at'] ?? 0) > $now;
}

/** Validate photo bytes server side. SVG and malformed image payloads are rejected. */
function eplakBusinessDecodePhoto($data): ?array
{
    if (!is_string($data) || strlen($data) > 2800000 || !preg_match('#^data:image/(?:jpeg|png|webp);base64,([A-Za-z0-9+/=]+)$#D', $data, $m)) return null;
    $bytes = base64_decode($m[1], true);
    if ($bytes === false || strlen($bytes) === 0 || strlen($bytes) > 2 * 1024 * 1024) return null;
    $info = @getimagesizefromstring($bytes);
    if (!$info || !in_array($info['mime'] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true)
        || $info[0] < 1 || $info[1] < 1 || $info[0] > 5000 || $info[1] > 5000) return null;
    return ['mime' => $info['mime'], 'data' => $bytes];
}
