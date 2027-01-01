<?php
/* shared/app_heartbeat.php — «ضربان اپ‌ها»: آخرین باری که هر اپ فهرست اعلان‌ها را گرفت

   چرا؟
   وقتی کاربر می‌گوید «اعلان داخل APK نمی‌آید ولی در PWA می‌آید»، مدیر پنل هیچ
   راهی برای دیدن کنسول گوشی ندارد. این ماژول با هر درخواستِ GET فهرست اعلان‌ها
   (api/notifications.php) یک خلاصه‌ی کوچک در app_settings می‌نویسد:
     کلید:  app_poll:<platform>:<user:<شماره>:<دستگاه> | guest:<دستگاه>>
     مقدار: {"at":زمان سرور,"count":تعداد در پاسخ,"unread":…,"rows":ردیف‌های دیتابیس,
             "hidden":حذف‌شده‌های کاربر,"degraded":[…],"v":نسخه‌ی اسکریپت اپ,
             "prev":نتیجه‌ی درخواست قبلی از نگاه اپ,"ua":مرورگر/WebView,"ip":IP آخرین درخواست}
   پنل → تنظیمات → «ضربان اپ‌ها» همین ردیف‌ها را نشان می‌دهد؛ پس بدون دسترسی به
   گوشی معلوم می‌شود:
     • اپ اصلاً به سرور می‌رسد یا نه (ردیفی هست؟ چند ثانیه پیش؟)
     • با کدام شماره وارد شده (شماره‌ی ردیف)
     • سرور برایش چند اعلان برمی‌گرداند (count) — صفر یعنی مشکل سمت دیتابیس/شماره
     • اپ پاسخ قبلی را توانسته بخواند یا نه (prev: ok:N / http:S / json / net:…)
   نوشتن حداکثر هر ۱۰ ثانیه برای هر کلید انجام می‌شود (اپ هر ۳٫۵ ثانیه می‌پرسد).
   ============================================================================ */

if (!defined('EPLAK_HEARTBEAT_PREFIX')) define('EPLAK_HEARTBEAT_PREFIX', 'app_poll:');
if (!defined('EPLAK_HEARTBEAT_MIN_GAP')) define('EPLAK_HEARTBEAT_MIN_GAP', 10);
if (!defined('EPLAK_HEARTBEAT_KEEP_DAYS')) define('EPLAK_HEARTBEAT_KEEP_DAYS', 30);

/** نام سکو از فهرست شناخته‌شده؛ legacy برای نسخه‌های قدیمیِ بدون app است. */
function eplakHeartbeatPlatform(string $raw): string
{
    $p = strtolower(trim($raw));
    return in_array($p, ['android', 'ios', 'web', 'legacy'], true) ? $p : '';
}

/** کلید ردیف در app_settings (حداکثر ۱۰۰ نویسه = اندازه‌ی ستون setting_key) */
function eplakHeartbeatKey(string $platform, string $phone, string $device): string
{
    $device = substr($device, 0, 40);
    if ($phone !== '' && $device !== '') {
        /* یک شماره ممکن است روی چند دستگاه/مرورگر باشد؛ کلید باید برای هر دستگاه جدا باشد. */
        $who = 'user:' . $phone . ':' . $device;
    } elseif ($phone !== '') {
        $who = $phone;
    } else {
        $who = 'guest:' . ($device !== '' ? $device : 'unknown');
    }
    return substr(EPLAK_HEARTBEAT_PREFIX . $platform . ':' . $who, 0, 100);
}

/** IP درخواست از هدرهای پراکسی رایج یا اتصال مستقیم؛ فقط IP معتبر پذیرفته می‌شود. */
function eplakHeartbeatClientIp(): string
{
    foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'] as $key) {
        $value = trim((string) ($_SERVER[$key] ?? ''));
        if ($value === '') continue;
        if (strpos($value, ',') !== false) $value = trim(explode(',', $value)[0]);
        if (filter_var($value, FILTER_VALIDATE_IP) !== false) return $value;
    }
    return '';
}

/**
 * ثبت ضربان؛ هرگز استثنا نمی‌دهد و هرگز پاسخ اصلی را کند/خراب نمی‌کند.
 * $info: platform, phone, device, count, unread, rows, hidden, degraded, v, prev
 */
function eplakHeartbeatRecord(PDO $pdo, array $info): bool
{
    try {
        $platform = eplakHeartbeatPlatform((string) ($info['platform'] ?? ''));
        if ($platform === '') return false;
        $phone  = preg_replace('/[^0-9+]/', '', (string) ($info['phone'] ?? '')) ?? '';
        $device = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($info['device'] ?? '')) ?? '';
        $ip = eplakHeartbeatClientIp();
        if ($device === '') {
            /* اگر localStorage در مرورگر در دسترس نبود، دست‌کم ترکیب IP و UA را
               برای تفکیک تقریبی دستگاه ثبت کن تا PWA بی‌ردپا نماند. */
            $uaForKey = trim((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
            if ($ip === '' && $uaForKey === '') return false;
            $device = 'auto_' . substr(hash('sha256', $ip . '|' . $uaForKey), 0, 32);
        }
        /* کاربران مهمانِ PWA هم ثبت می‌شوند؛ در نتیجه کلاینت وبِ ویندوز/دسکتاپ
           نیز مانند APK و IPA با شناسه‌ی دستگاه خودش در پنل دیده می‌شود. */
        $key = eplakHeartbeatKey($platform, $phone, $device);
        $now = time();

        /* نوشتن حداکثر هر ۱۰ ثانیه برای هر کلید؛ ولی تغییر IP را همان لحظه ثبت کن. */
        $existing = eplakAppSetting($pdo, $key, null);
        if ($existing !== null) {
            $old = json_decode($existing, true);
            if (is_array($old) && (int) ($old['at'] ?? 0) > $now - EPLAK_HEARTBEAT_MIN_GAP
                && (string) ($old['ip'] ?? '') === $ip) {
                return false;
            }
        }

        $prev = preg_replace('/[^A-Za-z0-9:_.\- ]/', '', (string) ($info['prev'] ?? '')) ?? '';
        $ver  = preg_replace('/[^A-Za-z0-9._-]/', '', (string) ($info['v'] ?? '')) ?? '';
        $ua   = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        $ua   = preg_replace('/[^\x20-\x7E]/', '', $ua) ?? '';

        $payload = [
            'at'       => $now,
            'platform' => $platform,
            'phone'    => $phone,
            'device'   => $device !== '' ? substr($device, 0, 40) : '',
            'count'    => (int) ($info['count'] ?? 0),
            'unread'   => (int) ($info['unread'] ?? 0),
            'rows'     => (int) ($info['rows'] ?? 0),
            'hidden'   => (int) ($info['hidden'] ?? 0),
            'degraded' => array_values(array_map('strval', (array) ($info['degraded'] ?? []))),
            'v'        => substr($ver, 0, 20),
            'prev'     => substr($prev, 0, 60),
            'ua'       => substr($ua, 0, 160),
            'ip'       => $ip,
        ];
        eplakSetAppSetting($pdo, $key, (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        /* هرازگاهی ردیف‌های کهنه (اپ‌هایی که ۳۰ روز است سر نزده‌اند) پاک می‌شوند */
        if (random_int(1, 50) === 1) eplakHeartbeatPrune($pdo, 30);
        return true;
    } catch (\Throwable $e) {
        return false;
    }
}

/** حذف ضربان‌های قدیمی‌تر از n روز (بی‌صدا) */
function eplakHeartbeatPrune(PDO $pdo, int $days = EPLAK_HEARTBEAT_KEEP_DAYS): void
{
    $days = max(1, $days);
    try {
        $sql = (function_exists('eplakIsSqlite') && eplakIsSqlite($pdo))
            ? "DELETE FROM app_settings WHERE setting_key LIKE :p AND updated_at < datetime('now', '-{$days} days')"
            : "DELETE FROM app_settings WHERE setting_key LIKE :p AND updated_at < (NOW() - INTERVAL {$days} DAY)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':p' => EPLAK_HEARTBEAT_PREFIX . '%']);
    } catch (\Throwable $e) {
        /* اختیاری */
    }
}

/** همه‌ی دستگاه‌های دیده‌شده در بازه‌ی نگه‌داری؛ تازه‌ترین اول (محدودیت اختیاری برای ابزارها) */
function eplakHeartbeatList(PDO $pdo, int $limit = 0): array
{
    $limit = $limit > 0 ? max(1, min(2000, $limit)) : 0;
    try {
        $sql = 'SELECT setting_key, setting_value, updated_at FROM app_settings WHERE setting_key LIKE :p ORDER BY updated_at DESC';
        if ($limit > 0) $sql .= ' LIMIT ' . $limit;
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':p' => EPLAK_HEARTBEAT_PREFIX . '%']);
        $rows = $stmt->fetchAll() ?: [];
    } catch (\Throwable $e) {
        return [];
    }
    $now = time();
    $out = [];
    foreach ($rows as $row) {
        $data = json_decode((string) ($row['setting_value'] ?? ''), true);
        if (!is_array($data)) continue;
        $at  = (int) ($data['at'] ?? 0);
        if ($at <= 0 || $at < $now - (EPLAK_HEARTBEAT_KEEP_DAYS * 86400)) continue;
        $age = max(0, $now - $at);
        $out[] = [
            'key'      => (string) ($row['setting_key'] ?? ''),
            'platform' => (string) ($data['platform'] ?? ''),
            'phone'    => (string) ($data['phone'] ?? ''),
            'device'   => (string) ($data['device'] ?? ''),
            'at'       => $at,
            'age'      => $age,
            'age_text' => eplakHeartbeatAgeText($age),
            'count'    => (int) ($data['count'] ?? 0),
            'unread'   => (int) ($data['unread'] ?? 0),
            'rows'     => (int) ($data['rows'] ?? 0),
            'hidden'   => (int) ($data['hidden'] ?? 0),
            'degraded' => (array) ($data['degraded'] ?? []),
            'v'        => (string) ($data['v'] ?? ''),
            'prev'     => (string) ($data['prev'] ?? ''),
            'ua'       => (string) ($data['ua'] ?? ''),
            'ip'       => (string) ($data['ip'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
        ];
    }
    usort($out, static fn(array $a, array $b) => $b['at'] <=> $a['at']);
    return $out;
}

/** «۱۲ ثانیه پیش» / «۳ دقیقه پیش» / «۲ ساعت پیش» / «۳ روز پیش» */
function eplakHeartbeatAgeText(int $age): string
{
    if ($age < 0) return 'نامشخص';
    if ($age < 60) return $age . ' ثانیه پیش';
    if ($age < 3600) return (int) floor($age / 60) . ' دقیقه پیش';
    if ($age < 86400) return (int) floor($age / 3600) . ' ساعت پیش';
    return (int) floor($age / 86400) . ' روز پیش';
}

/** شمارِ شناسه‌های فعالِ اپ/وب در پنجره‌ی کوتاه؛ شماره فقط برای ادغام در حافظه استفاده می‌شود. */
function eplakHeartbeatOnlineSummary(PDO $pdo, int $window = 300): array
{
    $window = max(1, min(3600, $window));
    $all = [];
    $byPlatform = ['android' => [], 'ios' => [], 'web' => [], 'legacy' => []];
    $windows = [];
    foreach (eplakHeartbeatList($pdo) as $row) {
        if ((int) ($row['age'] ?? PHP_INT_MAX) > $window) continue;
        $platform = eplakHeartbeatPlatform((string) ($row['platform'] ?? ''));
        if ($platform === '') continue;
        $phone = preg_replace('/[^0-9+]/', '', (string) ($row['phone'] ?? '')) ?? '';
        $device = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($row['device'] ?? '')) ?? '';
        /* کاربرانِ واردشده روی چند دستگاه در شمارِ کل یک‌بارند؛ مهمان‌ها با شناسه‌ی
           دستگاه شمرده می‌شوند. در تفکیکِ سکو همان کاربر می‌تواند چند سکو داشته باشد. */
        $identity = $phone !== '' ? 'phone:' . $phone : 'device:' . $platform . ':' . ($device !== '' ? $device : (string) ($row['key'] ?? 'unknown'));
        $all[$identity] = true;
        $byPlatform[$platform][$identity] = true;
        if ($platform === 'web' && stripos((string) ($row['ua'] ?? ''), 'Windows') !== false) {
            $windows[$identity] = true;
        }
    }
    return [
        'total' => count($all),
        'android' => count($byPlatform['android']),
        'ios' => count($byPlatform['ios']),
        'web' => count($byPlatform['web']),
        'legacy' => count($byPlatform['legacy']),
        'windows_web' => count($windows),
        'window_seconds' => $window,
    ];
}

/** برچسب فارسی سکو برای جدول پنل */
function eplakHeartbeatPlatformLabel(string $platform): string
{
    switch ($platform) {
        case 'android': return 'اپ اندروید (APK)';
        case 'ios':     return 'اپ آیفون (IPA)';
        case 'web':     return 'وب / PWA';
        case 'legacy':  return 'اپ قدیمی / سکوی نامشخص';
        default:        return $platform;
    }
}

/** توضیح کوتاه نتیجه‌ی قبلی از نگاه اپ (prev) برای مدیر */
function eplakHeartbeatPrevText(string $prev): string
{
    $prev = trim($prev);
    if ($prev === '') return '—';
    if (strpos($prev, 'ok:') === 0) return 'پاسخ قبلی سالم خوانده شد (' . substr($prev, 3) . ' اعلان)';
    if (strpos($prev, 'http:') === 0) return 'پاسخ قبلی با خطای HTTP ' . substr($prev, 5) . ' برگشت';
    if ($prev === 'json') return 'پاسخ قبلی JSON نبود (صفحه‌ی HTML/فایروال؟)';
    if (strpos($prev, 'net') === 0) return 'درخواست قبلی به سرور نرسید (' . $prev . ')';
    if ($prev === 'first') return 'اولین درخواست پس از باز شدن اپ';
    return $prev;
}
