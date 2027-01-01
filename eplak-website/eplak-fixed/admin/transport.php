<?php
require_once __DIR__.'/auth.php';
require_once __DIR__.'/includes/functions.php';
require_once __DIR__.'/../shared/transport.php';
eplakRequirePermission('settings');
$h=static function($v) { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
$error='';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    eplakRequireCsrf();
    $values=[];
    foreach (['fleet','train'] as $name) {
        $raw=trim(is_string($_POST[$name] ?? null) ? $_POST[$name] : '');
        $values[$name]=eplakTransportUrl($raw);
        if ($raw !== '' && $values[$name] === '') $error='نشانی‌ها باید معتبر و با https باشند.';
    }
    if ($error === '') {
        try {
            $pdo->beginTransaction();
            foreach ($values as $name=>$value) {
                eplakSetAppSetting($pdo,'transport_'.$name.'_url',$value);
                if (eplakAppSetting($pdo,'transport_'.$name.'_url',null) !== $value) throw new RuntimeException('ذخیره انجام نشد.');
            }
            $pdo->commit(); header('Location: transport.php?done=1'); exit;
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); $error='ذخیره انجام نشد؛ دوباره تلاش کنید.'; }
    }
}
$sources=eplakTransportSources($pdo);
?><!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>حمل‌ونقل و ترافیک</title><link rel="stylesheet" href="assets/style.css?v=11"><link rel="stylesheet" href="assets/fontawesome/css/all.min.css"><script src="assets/theme.js?v=7"></script><style>
.transport-admin{margin:18px;padding:22px;border-radius:18px;background:#fff;color:#16302e;border:1px solid #d8e5e2}.transport-admin p{line-height:1.9;color:#475d5c}.transport-admin label{display:block;margin-top:18px;font-weight:700}.transport-admin input{display:block;width:100%;padding:12px;margin:8px 0;border-radius:10px;border:1px solid #aabfb9;background:#f7faf9;color:#172e2c;direction:ltr}.transport-admin button{border:0;border-radius:10px;background:#087f70;color:white;padding:10px 18px;font:inherit;cursor:pointer}html[data-theme=dark] .transport-admin{background:#172638;color:#eef5fb;border-color:#486077}html[data-theme=dark] .transport-admin p{color:#c1d0df}html[data-theme=dark] .transport-admin input{background:#0d1b2a;color:#eef5fb;border-color:#486077}@media(prefers-color-scheme:dark){html:not([data-theme]) .transport-admin{background:#172638;color:#eef5fb;border-color:#486077}html:not([data-theme]) .transport-admin p{color:#c1d0df}html:not([data-theme]) .transport-admin input{background:#0d1b2a;color:#eef5fb;border-color:#486077}}
</style></head><body><div class="layout"><aside class="sidebar"><nav><?=eplakAdminSidebar('transport')?></nav></aside><main class="main"><header class="topbar"><div class="topbar-left"><h1>حمل‌ونقل و ترافیک</h1></div></header><section class="transport-admin"><h2>منابع آنلاین اطلاعات سفر</h2><p>نشانی منبع عمومی را وارد کنید. اپ فقط آن را در مرورگر باز می‌کند؛ اطلاعات زنده، اعتبار منبع یا خرید بلیت را تأیید نمی‌کند. نشانی قطار پیش‌فرض یک رسانه مستقل است، نه سامانه رسمی.</p><?php if($error):?><p role="alert"><?=$h($error)?></p><?php elseif(isset($_GET['done'])):?><p role="status">ذخیره شد.</p><?php endif;?><form method="post"><?=eplakCsrfField()?><label>منبع خطوط و اطلاعات ناوگان<input type="url" name="fleet" placeholder="https://…" maxlength="1800" value="<?=$h($sources['fleet'])?>"></label><label>منبع برنامه قطار<input type="url" name="train" placeholder="https://…" maxlength="1800" value="<?=$h($sources['train'])?>"></label><p>خالی گذاشتن هر نشانی، دکمه منبع آن را غیرفعال می‌کند. بلیت و مجوز صرفاً اطلاع‌رسانی هستند.</p><button type="submit">ذخیره منابع</button></form></section></main></div></body></html>
