<?php
/* نشست احراز هویت شهروند — توکن opaque، تصادفی، وابسته به شماره‌ی تأییدشده‌ی OTP.
   فقط SHA-256 توکن در دیتابیس ذخیره می‌شود؛ شماره‌ی ارسالیِ کلاینت به‌تنهایی هویت نیست. */

if (!defined('EPLAK_USER_AUTH_TTL')) {
    define('EPLAK_USER_AUTH_TTL', 30 * 86400);
}

function eplakUserAuthBearer(): string
{
    $header = trim((string) ($_SERVER['HTTP_AUTHORIZATION'] ?? ''));
    if ($header === '' && function_exists('getallheaders')) {
        $headers = getallheaders();
        if (is_array($headers)) {
            foreach ($headers as $key => $value) {
                if (strcasecmp((string) $key, 'Authorization') === 0) {
                    $header = trim((string) $value);
                    break;
                }
            }
        }
    }
    if (!preg_match('/^Bearer\s+([a-f0-9]{64})$/i', $header, $m)) {
        return '';
    }
    return strtolower($m[1]);
}

function eplakUserAuthIssue(PDO $pdo, string $phone, string $userAgent = ''): array
{
    $phone = function_exists('eplakNormalizePhone') ? eplakNormalizePhone($phone) : '';
    if ($phone === '') {
        throw new InvalidArgumentException('شماره‌ی تأییدشده برای ساخت نشست معتبر نیست.');
    }

    $token = bin2hex(random_bytes(32));
    $expires = time() + EPLAK_USER_AUTH_TTL;
    $stmt = $pdo->prepare('INSERT INTO user_auth_sessions (phone, token_hash, expires_at, user_agent) VALUES (:phone, :hash, :expires, :ua)');
    $stmt->execute([
        ':phone' => $phone,
        ':hash' => hash('sha256', $token),
        ':expires' => $expires,
        ':ua' => mb_substr(trim($userAgent), 0, 255, 'UTF-8'),
    ]);

    /* پاک‌سازی محدود و دوره‌ای رکوردهای منقضی/باطل‌شده‌ی قدیمی؛ اجرای موفقیت OTP
       تنها نقطه‌ی صدور توکن است و هیچ داده‌ی دیگری حذف نمی‌شود. */
    try {
        $pdo->prepare('DELETE FROM user_auth_sessions WHERE expires_at < :cutoff AND (revoked_at IS NOT NULL OR expires_at < :old)')
            ->execute([':cutoff' => time() - 86400, ':old' => time() - (90 * 86400)]);
    } catch (Throwable $e) {
    }

    return ['token' => $token, 'expires_at' => $expires];
}

function eplakUserAuthFind(PDO $pdo, ?string $rawToken = null): ?array
{
    $token = $rawToken === null ? eplakUserAuthBearer() : strtolower(trim($rawToken));
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    try {
        $stmt = $pdo->prepare('SELECT id, phone, expires_at FROM user_auth_sessions WHERE token_hash = :hash AND revoked_at IS NULL AND expires_at > :now LIMIT 1');
        $stmt->execute([':hash' => hash('sha256', $token), ':now' => time()]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        /* به‌روزرسانی سبک: حداکثر یک‌بار در هر ۱۵ دقیقه برای هر نشست. */
        try {
            $pdo->prepare('UPDATE user_auth_sessions SET last_seen_at = CURRENT_TIMESTAMP WHERE id = :id AND (last_seen_at IS NULL OR last_seen_at < :cutoff)')
                ->execute([':id' => (int) $row['id'], ':cutoff' => date('Y-m-d H:i:s', time() - 900)]);
        } catch (Throwable $e) {
        }
        return ['id' => (int) $row['id'], 'phone' => (string) $row['phone'], 'expires_at' => (int) $row['expires_at']];
    } catch (Throwable $e) {
        return null;
    }
}

function eplakUserAuthRequire(PDO $pdo, string $requestedPhone = ''): array
{
    $session = eplakUserAuthFind($pdo);
    if ($session === null) {
        eplakJsonError('نشست ورود معتبر نیست یا منقضی شده است؛ دوباره با کد پیامکی وارد شوید.', 401);
    }
    $requestedPhone = trim($requestedPhone);
    if ($requestedPhone !== '') {
        $normalized = function_exists('eplakNormalizePhone') ? eplakNormalizePhone($requestedPhone) : '';
        if ($normalized === '' || !hash_equals($session['phone'], $normalized)) {
            eplakJsonError('شماره‌ی درخواست با شماره‌ی تأییدشده‌ی نشست یکسان نیست.', 403);
        }
    }
    return $session;
}

function eplakUserMediaSecret(PDO $pdo): string
{
    $secret = function_exists('eplakAppSetting') ? (string) eplakAppSetting($pdo, 'user_media_hmac_key', '') : '';
    if (preg_match('/^[a-f0-9]{64}$/', $secret)) return $secret;
    $candidate = bin2hex(random_bytes(32));
    if (function_exists('eplakSetAppSetting')) eplakSetAppSetting($pdo, 'user_media_hmac_key', $candidate);
    $saved = function_exists('eplakAppSetting') ? (string) eplakAppSetting($pdo, 'user_media_hmac_key', '') : '';
    if (!preg_match('/^[a-f0-9]{64}$/', $saved)) {
        throw new RuntimeException('ساخت کلید امضای نشانی پیوست ممکن نشد.');
    }
    return $saved;
}

function eplakUserMediaSignature(PDO $pdo, string $scope, string $resource, string $phone, int $expires, int $sessionId): string
{
    $message = $scope . "\n" . $resource . "\n" . $phone . "\n" . $expires . "\n" . $sessionId;
    return hash_hmac('sha256', $message, eplakUserMediaSecret($pdo));
}

function eplakUserMediaUrl(PDO $pdo, string $endpoint, string $scope, string $resource, string $phone, array $query = []): string
{
    $session = eplakUserAuthFind($pdo);
    if ($session === null || !hash_equals($session['phone'], $phone)) {
        throw new RuntimeException('ساخت پیوند پیوست برای نشستِ معتبر ممکن نشد.');
    }
    $expires = time() + 3600;
    $query['phone'] = $phone;
    $query['expires'] = (string) $expires;
    $query['sid'] = (string) $session['id'];
    $query['sig'] = eplakUserMediaSignature($pdo, $scope, $resource, $phone, $expires, $session['id']);
    return $endpoint . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
}

function eplakUserMediaSignatureValid(PDO $pdo, string $scope, string $resource, string $phone, $expires, $sessionId, string $signature): bool
{
    $expires = (int) $expires;
    $sessionId = (int) $sessionId;
    if ($expires < time() || $expires > time() + 7200 || $sessionId <= 0 || $phone === '' || !preg_match('/^[a-f0-9]{64}$/i', $signature)) {
        return false;
    }
    try {
        $stmt = $pdo->prepare('SELECT phone FROM user_auth_sessions WHERE id = :id AND revoked_at IS NULL AND expires_at > :now LIMIT 1');
        $stmt->execute([':id' => $sessionId, ':now' => time()]);
        $sessionPhone = (string) ($stmt->fetchColumn() ?: '');
        return $sessionPhone !== '' && hash_equals($sessionPhone, $phone)
            && hash_equals(eplakUserMediaSignature($pdo, $scope, $resource, $phone, $expires, $sessionId), strtolower($signature));
    } catch (Throwable $e) {
        return false;
    }
}

function eplakUserAuthRevoke(PDO $pdo, ?string $rawToken = null): bool
{
    $token = $rawToken === null ? eplakUserAuthBearer() : strtolower(trim($rawToken));
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return false;
    }
    try {
        $stmt = $pdo->prepare('UPDATE user_auth_sessions SET revoked_at = CURRENT_TIMESTAMP WHERE token_hash = :hash AND revoked_at IS NULL');
        $stmt->execute([':hash' => hash('sha256', $token)]);
        return $stmt->rowCount() > 0;
    } catch (Throwable $e) {
        return false;
    }
}
