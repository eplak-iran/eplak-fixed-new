<?php
/* Citizen card tiers and server-authoritative reward-code storage. */

function eplakCitizenRewardDefaultTiers(): array
{
    return [
        ['key' => 'bronze',   'min' => 0,  'max' => 9,  'name' => 'همیار شهر',      'reward' => 'کارت خوش‌آمدگویی'],
        ['key' => 'silver',   'min' => 10, 'max' => 19, 'name' => 'شهروندیار',      'reward' => 'مکان تفریحی رایگان'],
        ['key' => 'gold',     'min' => 20, 'max' => 29, 'name' => 'شهروند طلایی',  'reward' => 'خدمات شهری رایگان'],
        ['key' => 'diamond',  'min' => 30, 'max' => 39, 'name' => 'سفیر شهر',       'reward' => '۱۵٪ تخفیف عوارض'],
        ['key' => 'emerald',  'min' => 40, 'max' => 49, 'name' => 'افتخار شهر',    'reward' => '۲۵٪ تخفیف عوارض'],
        ['key' => 'imperial', 'min' => 50, 'max' => 55, 'name' => 'نگین ایران',    'reward' => '۵۰٪ تخفیف عوارض'],
    ];
}

/** نام و متنِ پاداش قابل مدیریت‌اند؛ کلیدها و آستانه‌های امتیاز ثابت می‌مانند. */
function eplakCitizenRewardTiers(): array
{
    $tiers = eplakCitizenRewardDefaultTiers();
    $pdo = $GLOBALS['pdo'] ?? null;
    if (!$pdo instanceof PDO || !function_exists('eplakAppSetting')) return $tiers;
    $saved = json_decode((string) eplakAppSetting($pdo, 'citizen_reward_tiers', ''), true);
    if (!is_array($saved)) return $tiers;
    foreach ($tiers as &$tier) {
        $candidate = $saved[$tier['key']] ?? null;
        if (!is_array($candidate)) continue;
        foreach (['name', 'reward'] as $field) {
            if (isset($candidate[$field]) && is_string($candidate[$field])) {
                $value = trim(strip_tags($candidate[$field]));
                if ($value !== '') $tier[$field] = mb_substr($value, 0, $field === 'name' ? 100 : 160, 'UTF-8');
            }
        }
    }
    unset($tier);
    return $tiers;
}

function eplakCitizenRewardPromotions(): array
{
    $pdo = $GLOBALS['pdo'] ?? null;
    if (!$pdo instanceof PDO || !function_exists('eplakAppSetting')) return [];
    $items = json_decode((string) eplakAppSetting($pdo, 'citizen_reward_promotions', '[]'), true);
    if (!is_array($items)) return [];
    $out = [];
    foreach (array_slice($items, 0, 20) as $item) {
        if (!is_array($item)) continue;
        $title = trim(strip_tags((string) ($item['title'] ?? '')));
        $description = trim(strip_tags((string) ($item['description'] ?? '')));
        $discount = trim(strip_tags((string) ($item['discount'] ?? '')));
        if ($title === '' || $description === '') continue;
        $out[] = [
            'title' => mb_substr($title, 0, 100, 'UTF-8'),
            'description' => mb_substr($description, 0, 240, 'UTF-8'),
            'discount' => mb_substr($discount, 0, 60, 'UTF-8'),
        ];
    }
    return $out;
}

function eplakCitizenRewardTierForPoints(int $points): array
{
    $points = max(0, $points);
    $selected = eplakCitizenRewardTiers()[0];
    foreach (eplakCitizenRewardTiers() as $tier) {
        if ($points >= $tier['min']) {
            $selected = $tier;
        } else {
            break;
        }
    }
    return $selected;
}

function eplakCitizenRewardHighestClaimedTier(PDO $pdo, string $phone): ?array
{
    $stmt = $pdo->prepare('SELECT tier_key, MAX(redeemed_at) AS last_redeemed_at FROM citizen_reward_codes WHERE phone = :phone AND redeemed_at IS NOT NULL GROUP BY tier_key');
    $stmt->execute([':phone' => $phone]);
    $rankByKey = [];
    foreach (eplakCitizenRewardTiers() as $tier) {
        $rankByKey[$tier['key']] = $tier;
    }
    $highest = null;
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $tier = $rankByKey[(string) ($row['tier_key'] ?? '')] ?? null;
        if ($tier !== null && ($highest === null || (int) $tier['min'] > (int) $highest['min'])) {
            $highest = $tier + ['redeemed_at' => (int) ($row['last_redeemed_at'] ?? 0)];
        }
    }
    return $highest;
}

function eplakCitizenRewardBuildCode(PDO $pdo, string $phone, int $issuedAt, string $seed): string
{
    if (!preg_match('/^[a-f0-9]{64}$/i', $seed) || !function_exists('eplakUserMediaSecret')) {
        throw new RuntimeException('ساخت کد امنِ کارت ممکن نشد.');
    }
    $mediaSecret = hex2bin(eplakUserMediaSecret($pdo));
    if ($mediaSecret === false) {
        throw new RuntimeException('کلید امنِ سرور معتبر نیست.');
    }
    /* Domain-separated HMAC keeps the recoverable code secret out of the DB.
       Only the random seed, a one-way hash, and the issue timestamp are stored. */
    $key = hash_hmac('sha256', 'eplak-citizen-reward-code-v1', $mediaSecret, true);
    $digest = hash_hmac('sha256', $phone . "\n" . $issuedAt . "\n" . strtolower($seed), $key);
    $number = (int) (hexdec(substr($digest, 0, 15)) % 1000000000000);
    return str_pad((string) $number, 12, '0', STR_PAD_LEFT);
}

function eplakCitizenRewardActiveCode(PDO $pdo, string $phone, ?int $now = null): ?array
{
    $now = $now ?? time();
    $stmt = $pdo->prepare('SELECT code_hash, code_seed, tier_key, points, issued_at, expires_at FROM citizen_reward_codes WHERE phone = :phone AND redeemed_at IS NULL AND invalidated_at IS NULL AND expires_at >= :now ORDER BY issued_at DESC, id DESC LIMIT 1');
    $stmt->execute([':phone' => $phone, ':now' => $now]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row || !preg_match('/^[a-f0-9]{64}$/i', (string) ($row['code_seed'] ?? ''))) {
        return null;
    }
    $code = eplakCitizenRewardBuildCode($pdo, $phone, (int) $row['issued_at'], (string) $row['code_seed']);
    if (!hash_equals((string) $row['code_hash'], hash('sha256', $code))) {
        return null;
    }
    return [
        'code' => $code,
        'tier_key' => (string) $row['tier_key'],
        'points' => (int) $row['points'],
        'issued_at' => (int) $row['issued_at'],
        'expires_at' => (int) $row['expires_at'],
    ];
}

function eplakCitizenRewardEnsureSchema(PDO $pdo): void
{
    if (eplakIsSqlite($pdo)) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS citizen_reward_codes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            phone VARCHAR(20) NOT NULL,
            code_hash CHAR(64) NOT NULL UNIQUE,
            code_seed CHAR(64) NOT NULL DEFAULT '',
            tier_key VARCHAR(20) NOT NULL,
            points INTEGER NOT NULL,
            issued_at BIGINT NOT NULL,
            expires_at BIGINT NOT NULL,
            redeemed_at BIGINT NULL,
            invalidated_at BIGINT NULL
        )");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_citizen_reward_phone_issued ON citizen_reward_codes(phone, issued_at)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_citizen_reward_expiry ON citizen_reward_codes(expires_at, redeemed_at, invalidated_at)');
        $pdo->exec("CREATE TABLE IF NOT EXISTS citizen_reward_redeem_attempts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            ip_hash CHAR(64) NOT NULL,
            attempted_at BIGINT NOT NULL
        )");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_citizen_reward_attempt_ip_time ON citizen_reward_redeem_attempts(ip_hash, attempted_at)');
        if (!eplakEnsureColumn($pdo, 'citizen_reward_codes', 'code_seed', "CHAR(64) NOT NULL DEFAULT ''")) {
            throw new RuntimeException('ساخت ستون امنِ کد کارت ممکن نشد.');
        }
        return;
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS citizen_reward_codes (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        phone VARCHAR(20) NOT NULL,
        code_hash CHAR(64) NOT NULL UNIQUE,
        code_seed CHAR(64) NOT NULL DEFAULT '',
        tier_key VARCHAR(20) NOT NULL,
        points INT UNSIGNED NOT NULL,
        issued_at BIGINT NOT NULL,
        expires_at BIGINT NOT NULL,
        redeemed_at BIGINT NULL,
        invalidated_at BIGINT NULL,
        KEY idx_citizen_reward_phone_issued (phone, issued_at),
        KEY idx_citizen_reward_expiry (expires_at, redeemed_at, invalidated_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS citizen_reward_redeem_attempts (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        ip_hash CHAR(64) NOT NULL,
        attempted_at BIGINT NOT NULL,
        KEY idx_citizen_reward_attempt_ip_time (ip_hash, attempted_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    if (!eplakEnsureColumn($pdo, 'citizen_reward_codes', 'code_seed', "CHAR(64) NOT NULL DEFAULT ''")) {
        throw new RuntimeException('ساخت ستون امنِ کد کارت ممکن نشد.');
    }
}

function eplakCitizenRewardPoints(PDO $pdo, string $phone): int
{
    $stmt = $pdo->prepare('SELECT status, COUNT(*) AS total FROM reports WHERE user_phone = :phone GROUP BY status');
    $stmt->execute([':phone' => $phone]);
    $points = 0;
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if (function_exists('eplakReportStatusKey')) {
            $isDone = eplakReportStatusKey((string) ($row['status'] ?? '')) === 'done';
        } else {
            $isDone = in_array(trim((string) ($row['status'] ?? '')), ['done', 'انجام شد', 'انجام‌شده', 'تکمیل شده'], true);
        }
        if ($isDone) {
            $points += (int) ($row['total'] ?? 0);
        }
    }
    return max(0, $points);
}

function eplakCitizenRewardAdminCodeSettingKey(): string
{
    return 'citizen_reward_admin_code_hash';
}

/** کد مستر فقط از پنل مدیر ساخته/چرخانده می‌شود؛ مقدارِ خام فقط همین پاسخِ پنل را می‌بیند. */
function eplakCitizenRewardGenerateAdminCode(PDO $pdo): string
{
    eplakCitizenRewardEnsureSchema($pdo);
    $oldHash = eplakAppSetting($pdo, eplakCitizenRewardAdminCodeSettingKey(), '');
    do {
        $code = '';
        for ($i = 0; $i < 12; $i++) $code .= (string) random_int(0, 9);
        $check = $pdo->prepare('SELECT id FROM citizen_reward_codes WHERE code_hash = :hash LIMIT 1');
        $check->execute([':hash' => hash('sha256', $code)]);
        $collision = (bool) $check->fetchColumn()
            || (is_string($oldHash) && $oldHash !== '' && password_verify($code, $oldHash));
    } while ($collision);

    $hash = password_hash($code, PASSWORD_DEFAULT);
    if (!is_string($hash) || $hash === '') throw new RuntimeException('ساخت کد امنِ مدیر ممکن نشد.');
    eplakSetAppSetting($pdo, eplakCitizenRewardAdminCodeSettingKey(), $hash);
    $stored = eplakAppSetting($pdo, eplakCitizenRewardAdminCodeSettingKey(), '');
    if (!is_string($stored) || !password_verify($code, $stored)) {
        throw new RuntimeException('ذخیره‌ی کد مدیر در دیتابیس انجام نشد.');
    }
    return $code;
}

/** کد ثابتِ مدیر فقط در سرور با hash بررسی می‌شود و هرگز در فایل‌های عمومی/کلاینت نمی‌رود. */
function eplakCitizenRewardIsAdminCode(PDO $pdo, string $code): bool
{
    if (!preg_match('/^\\d{12}$/', $code)) return false;
    $hash = eplakAppSetting($pdo, eplakCitizenRewardAdminCodeSettingKey(), '');
    return is_string($hash) && $hash !== '' && password_verify($code, $hash);
}

function eplakCitizenRewardNormalizeCode(string $raw): string
{
    $raw = trim($raw);
    $raw = strtr($raw, [
        '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
        '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
    ]);
    return preg_replace('/\D+/', '', $raw) ?? '';
}
