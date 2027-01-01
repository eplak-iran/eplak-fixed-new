<?php
/*
 * API کارت شهروندی.
 * GET  ?action=status  (Bearer session) → امتیاز از گزارش‌های نهایی «انجام شد».
 * POST ?action=issue   (Bearer session) → کد ۱۲ رقمی ثابت و یک‌بارمصرف تا ۲۴ ساعت.
 * POST ?action=verify  (بدون نشست) → اعتبارسنجی بدون مصرف؛ POST ?action=consume → مصرف پس از دانلود.
 * هیچ امتیاز، شماره تلفن، یا سطحی از کلاینت برای تعیین صلاحیت پذیرفته نمی‌شود.
 */
require_once __DIR__ . '/_common.php';
require_once __DIR__ . '/../shared/media.php';
require_once __DIR__ . '/../shared/citizen_rewards.php';

eplakApiHeaders();

function eplakRewardStatusPayload(PDO $pdo, string $phone): array
{
    $points = eplakCitizenRewardPoints($pdo, $phone);
    $tier = eplakCitizenRewardTierForPoints($points);
    $next = null;
    foreach (eplakCitizenRewardTiers() as $candidate) {
        if ($candidate['min'] > $points) {
            $next = $candidate;
            break;
        }
    }
    $claimedTier = eplakCitizenRewardHighestClaimedTier($pdo, $phone);
    $activeCode = eplakCitizenRewardActiveCode($pdo, $phone);
    $claimedMin = $claimedTier ? (int) $claimedTier['min'] : -1;
    $activeTier = $activeCode ? eplakCitizenRewardTierForPoints((int) $activeCode['points']) : null;
    if ($activeTier !== null && (int) $activeTier['min'] <= $claimedMin) {
        $activeCode = null;
        $activeTier = null;
    }
    $claimAvailable = $activeCode !== null || (int) $tier['min'] > $claimedMin;
    return [
        'points' => $points,
        'active_code' => $activeCode['code'] ?? null,
        'code_expires_at' => $activeCode['expires_at'] ?? null,
        'claimed_tier' => $claimedTier,
        'claim_available' => $claimAvailable,
        'tier' => $tier,
        'next_tier' => $next,
        'points_to_next' => $next ? max(0, (int) $next['min'] - $points) : 0,
        'point_rule' => 'هر درخواست با وضعیت نهایی «انجام شد» یک امتیاز محسوب می‌شود.',
        'promotions' => eplakCitizenRewardPromotions(),
    ];
}

function eplakRewardRedeemIpHash(): string
{
    $ip = trim((string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    if ($ip === '') $ip = 'unknown';
    return hash('sha256', 'eplak-reward-redeem|' . $ip);
}

$pdo = eplakGetPdo();
eplakCitizenRewardEnsureSchema($pdo);
$action = (string) ($_GET['action'] ?? '');
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

if ($action === 'status' && $method === 'GET') {
    $session = eplakUserAuthRequire($pdo);
    try {
        eplakJson(['success' => true] + eplakRewardStatusPayload($pdo, $session['phone']));
    } catch (Throwable $e) {
        eplakServerError($e, 'rewards.status');
    }
}

if ($action === 'issue' && $method === 'POST') {
    $input = eplakRequestInput();
    $session = eplakUserAuthRequire($pdo, (string) ($input['phone'] ?? ''));
    $phone = $session['phone'];
    $now = time();
    try {
        $pdo->beginTransaction();
        /* Serialize concurrent issuances for the same authenticated session, so
           only one unredeemed code can survive even on MySQL. */
        if (!eplakIsSqlite($pdo)) {
            $sessionLock = $pdo->prepare('SELECT id FROM user_auth_sessions WHERE id = :id AND revoked_at IS NULL FOR UPDATE');
            $sessionLock->execute([':id' => (int) $session['id']]);
            if (!$sessionLock->fetchColumn()) {
                $pdo->rollBack();
                eplakJsonError('نشست ورود معتبر نیست؛ دوباره وارد اپ شوید.', 401);
            }
        }
        if (!eplakIsSqlite($pdo)) {
            /* Lock the account row too, so parallel sessions/devices for one phone
               cannot issue two codes for the same unclaimed tier. */
            $phoneLock = $pdo->prepare('SELECT phone FROM users WHERE phone = :phone FOR UPDATE');
            $phoneLock->execute([':phone' => $phone]);
            $phoneLock->fetchColumn();
        }

        $claimedTier = eplakCitizenRewardHighestClaimedTier($pdo, $phone);
        $claimedMin = $claimedTier ? (int) $claimedTier['min'] : -1;
        $active = eplakCitizenRewardActiveCode($pdo, $phone, $now);
        if ($active !== null) {
            $activeTier = eplakCitizenRewardTierForPoints((int) $active['points']);
            if ((int) $activeTier['min'] > $claimedMin) {
                $pdo->commit();
                eplakJson([
                    'success' => true,
                    'code' => $active['code'],
                    'expires_at' => $active['expires_at'],
                    'points' => $active['points'],
                    'tier' => $activeTier,
                    'reused' => true,
                    'message' => 'این همان کد فعال این سطح است و تا پایان اعتبار تغییر نمی‌کند.',
                ]);
            }
            $pdo->prepare('UPDATE citizen_reward_codes SET invalidated_at = :now WHERE phone = :phone AND redeemed_at IS NULL AND invalidated_at IS NULL')
                ->execute([':now' => $now, ':phone' => $phone]);
        }

        $status = eplakRewardStatusPayload($pdo, $phone);
        if ((int) $status['tier']['min'] <= $claimedMin) {
            $pdo->commit();
            $claimedName = $claimedTier ? (string) $claimedTier['name'] : 'این سطح';
            eplakJsonError('کارت سطح «' . $claimedName . '» را قبلاً با این شماره دریافت کرده‌اید؛ برای دریافت کارت بعدی باید امتیاز سطح بالاتری را کسب کنید.', 409);
        }

        $rate = $pdo->prepare('SELECT COUNT(*) FROM citizen_reward_codes WHERE phone = :phone AND issued_at >= :since');
        $rate->execute([':phone' => $phone, ':since' => $now - 3600]);
        if ((int) $rate->fetchColumn() >= 5) {
            $pdo->rollBack();
            eplakJsonError('در یک ساعت حداکثر پنج کد تازه می‌توانید دریافت کنید؛ کمی بعد دوباره تلاش کنید.', 429);
        }

        /* Expired or legacy records with no recoverable seed are no longer active. */
        $pdo->prepare('UPDATE citizen_reward_codes SET invalidated_at = :now WHERE phone = :phone AND redeemed_at IS NULL AND invalidated_at IS NULL')
            ->execute([':now' => $now, ':phone' => $phone]);
        $status = eplakRewardStatusPayload($pdo, $phone);
        $tier = $status['tier'];
        $adminHash = eplakAppSetting($pdo, eplakCitizenRewardAdminCodeSettingKey(), '');
        do {
            $seed = bin2hex(random_bytes(32));
            $code = eplakCitizenRewardBuildCode($pdo, $phone, $now, $seed);
        } while (is_string($adminHash) && $adminHash !== '' && password_verify($code, $adminHash));
        $expiresAt = $now + 86400;
        $insert = $pdo->prepare('INSERT INTO citizen_reward_codes (phone, code_hash, code_seed, tier_key, points, issued_at, expires_at) VALUES (:phone, :hash, :seed, :tier, :points, :issued, :expires)');
        $insert->execute([
            ':phone' => $phone,
            ':hash' => hash('sha256', $code),
            ':seed' => $seed,
            ':tier' => $tier['key'],
            ':points' => $status['points'],
            ':issued' => $now,
            ':expires' => $expiresAt,
        ]);
        $pdo->commit();
        eplakJson([
            'success' => true,
            'code' => $code,
            'expires_at' => $expiresAt,
            'points' => $status['points'],
            'tier' => $tier,
            'reused' => false,
            'message' => 'کد یک‌بارمصرف تا ۲۴ ساعت معتبر است.',
        ], 201);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        eplakServerError($e, 'rewards.issue');
    }
}

if (in_array($action, ['verify', 'consume'], true) && $method === 'POST') {
    $input = eplakRequestInput();
    $code = eplakCitizenRewardNormalizeCode((string) ($input['code'] ?? ''));
    if (!preg_match('/^\d{12}$/', $code)) {
        eplakJsonError('کد باید دقیقاً ۱۲ رقم باشد.', 400);
    }

    $now = time();
    $ipHash = eplakRewardRedeemIpHash();
    try {
        $pdo->prepare('DELETE FROM citizen_reward_redeem_attempts WHERE attempted_at < :cutoff')
            ->execute([':cutoff' => $now - 7 * 86400]);
        $pdo->prepare('INSERT INTO citizen_reward_redeem_attempts (ip_hash, attempted_at) VALUES (:ip, :at)')
            ->execute([':ip' => $ipHash, ':at' => $now]);
        $attempts = $pdo->prepare('SELECT COUNT(*) FROM citizen_reward_redeem_attempts WHERE ip_hash = :ip AND attempted_at >= :since');
        $attempts->execute([':ip' => $ipHash, ':since' => $now - 900]);
        if ((int) $attempts->fetchColumn() > 20) {
            eplakJsonError('تعداد تلاش برای واردکردن کد زیاد است؛ ۱۵ دقیقه دیگر دوباره تلاش کنید.', 429);
        }

        /* کدِ مدیر فقط روی سرور با hash اعتبارسنجی می‌شود؛ برخلافِ کدهای شهروندی
           یک‌بارمصرف/سطح‌دار نیست و می‌تواند برای همه‌ی شش کارت بارها به کار رود. */
        if (eplakCitizenRewardIsAdminCode($pdo, $code)) {
            eplakJson([
                'success' => true,
                'admin_access' => true,
                'download_allowed' => true,
                'points' => 0,
                'tier_key' => 'admin-all',
                'tier_name' => 'مدیر — دسترسی به همه‌ی کارت‌ها',
                'allowed_tiers' => array_column(eplakCitizenRewardTiers(), 'key'),
                'consumed' => false,
            ]);
        }

        $pdo->beginTransaction();
        $lock = eplakIsSqlite($pdo) ? '' : ' FOR UPDATE';
        $lookup = $pdo->prepare('SELECT id, phone, tier_key, points, expires_at, redeemed_at, invalidated_at FROM citizen_reward_codes WHERE code_hash = :hash LIMIT 1' . $lock);
        $lookup->execute([':hash' => hash('sha256', $code)]);
        $record = $lookup->fetch(PDO::FETCH_ASSOC);
        if (!$record || (int) $record['expires_at'] < $now || !empty($record['redeemed_at']) || !empty($record['invalidated_at'])) {
            $pdo->rollBack();
            eplakJsonError('کد معتبر نیست، منقضی شده یا قبلاً برای دانلود استفاده شده است.', 400);
        }

        $tier = null;
        foreach (eplakCitizenRewardTiers() as $candidate) {
            if ($candidate['key'] === (string) $record['tier_key']) {
                $tier = $candidate;
                break;
            }
        }
        if ($tier === null) {
            $pdo->rollBack();
            eplakJsonError('سطح ذخیره‌شده‌ی این کد معتبر نیست.', 409);
        }
        $points = (int) $record['points'];
        $highestClaimed = eplakCitizenRewardHighestClaimedTier($pdo, (string) $record['phone']);
        if ($highestClaimed !== null && (int) $tier['min'] <= (int) $highestClaimed['min']) {
            $pdo->rollBack();
            eplakJsonError('این شماره قبلاً کارت سطح «' . $highestClaimed['name'] . '» یا بالاتر را دریافت کرده است؛ کد این سطح دیگر قابل استفاده نیست.', 409);
        }
        if ($action === 'consume') {
            $mark = $pdo->prepare('UPDATE citizen_reward_codes SET redeemed_at = :now WHERE id = :id AND redeemed_at IS NULL AND invalidated_at IS NULL AND expires_at >= :now');
            $mark->execute([':now' => $now, ':id' => (int) $record['id']]);
            if ($mark->rowCount() !== 1) {
                $pdo->rollBack();
                eplakJsonError('این کد قبلاً برای دانلود مصرف شده است.', 409);
            }
        }
        $pdo->commit();
        eplakJson([
            'success' => true,
            'tier_key' => $tier['key'],
            'tier_name' => $tier['name'],
            'points' => $points,
            'reward' => $tier['reward'],
            'download_allowed' => true,
            'consumed' => $action === 'consume',
        ]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        eplakServerError($e, 'rewards.' . $action);
    }
}

if ($method !== 'GET' && $method !== 'POST') {
    header('Allow: GET, POST, OPTIONS');
    eplakJsonError('روش درخواست پشتیبانی نمی‌شود.', 405);
}
eplakJsonError('کنش کارت شهروندی شناخته نشد.', 400);
