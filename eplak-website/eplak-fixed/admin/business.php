<?php
require_once __DIR__.'/auth.php';
require_once __DIR__.'/includes/functions.php';
require_once dirname(__DIR__).'/shared/business_directory.php';
eplakRequirePermission('settings');
$h = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$ready=eplakBusinessEnsureTables($pdo);
if (!$ready) { http_response_code(503); exit('جدول کسب‌وکار آماده نیست.'); }
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && isset($_GET['receipt'])) {
    $q=$pdo->prepare('SELECT mime,data FROM business_receipts WHERE subscription_id=:id LIMIT 1'); $q->execute([':id'=>(int)$_GET['receipt']]); $image=$q->fetch(PDO::FETCH_ASSOC);
    if (!$image) { http_response_code(404); exit; }
    header('Content-Type: '.$image['mime']); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store'); echo $image['data']; exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && isset($_GET['photo'])) {
    $q=$pdo->prepare('SELECT mime,data FROM business_images WHERE listing_id=:id LIMIT 1'); $q->execute([':id'=>(int)$_GET['photo']]); $image=$q->fetch(PDO::FETCH_ASSOC);
    if (!$image) { http_response_code(404); exit; }
    header('Content-Type: '.$image['mime']); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store'); echo $image['data']; exit;
}
$error='';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    eplakRequireCsrf(); $action=(string)($_POST['action'] ?? '');
    try {
        if ($action==='settings') {
            $amount=filter_var($_POST['amount'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>1000000000]]);
            $days=filter_var($_POST['days'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>3650]]);
            $instructions=trim((string)($_POST['instructions'] ?? ''));
            if ($amount===false || $days===false || $instructions==='' || mb_strlen($instructions,'UTF-8')>1000) throw new RuntimeException('مبلغ، مدت و اطلاعات واریز معتبر وارد کنید.');
            $premium=[];
            foreach (['vip','cip'] as $tier) {
                if (!array_key_exists($tier.'_amount', $_POST) && !array_key_exists($tier.'_days', $_POST)) continue;
                $a=(string)($_POST[$tier.'_amount'] ?? ''); $d=(string)($_POST[$tier.'_days'] ?? '');
                if (($a==='' || $a==='0') && ($d==='' || $d==='0')) { $premium[$tier]=[0,0]; continue; }
                $a=filter_var($a,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1000000000]]);
                $d=filter_var($d,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>3650]]);
                if ($a===false || $d===false) throw new RuntimeException('مبلغ و مدت هر طرح ویژه را کامل وارد کنید یا هر دو را خالی بگذارید.');
                $premium[$tier]=[$a,$d];
            }
            $pdo->beginTransaction(); eplakSetAppSetting($pdo,'business_amount_toman',(string)$amount); eplakSetAppSetting($pdo,'business_duration_days',(string)$days); eplakSetAppSetting($pdo,'business_payment_instructions',$instructions); if (eplakAppSetting($pdo,'business_amount_toman','') !== (string)$amount || eplakAppSetting($pdo,'business_duration_days','') !== (string)$days || eplakAppSetting($pdo,'business_payment_instructions','') !== $instructions) throw new RuntimeException('تنظیم اشتراک ذخیره نشد.'); foreach ($premium as $tier=>$values) { foreach (['amount_toman'=>$values[0], 'duration_days'=>$values[1]] as $key=>$value) { $name='business_'.$tier.'_'.$key; eplakSetAppSetting($pdo,$name,(string)$value); if (eplakAppSetting($pdo,$name,'') !== (string)$value) throw new RuntimeException('تنظیم طرح ذخیره نشد.'); } } $pdo->commit();
        } elseif ($action==='hide') {
            $id=(int)($_POST['id'] ?? 0); $note=trim((string)($_POST['note'] ?? ''));
            if ($note==='' || mb_strlen($note,'UTF-8')>500) throw new RuntimeException('دلیل پنهان‌سازی را وارد کنید.');
            $q=$pdo->prepare("UPDATE business_listings SET review_status='hidden',review_note=:note,updated_at=:now WHERE id=:id AND review_status='approved'");
            $q->execute([':note'=>$note,':now'=>time(),':id'=>$id]); if ($q->rowCount()!==1) throw new RuntimeException('آگهی منتشرشده پیدا نشد.');
        } elseif ($action==='approve' || $action==='reject') {
            $id=(int)($_POST['id'] ?? 0); $note=trim((string)($_POST['note'] ?? '')); if (mb_strlen($note,'UTF-8')>500) throw new RuntimeException('توضیح بیش از حد طولانی است.');
            if ($action==='reject' && $note==='') throw new RuntimeException('دلیل رد را وارد کنید.');
            $pdo->beginTransaction(); $now=time();
            $q=$pdo->prepare("SELECT id,duration_days FROM business_subscriptions WHERE listing_id=:id AND payment_status='pending' ORDER BY id DESC LIMIT 1"); $q->execute([':id'=>$id]); $subscription=$q->fetch(PDO::FETCH_ASSOC);
            if (!$subscription) throw new RuntimeException('این درخواست قبلاً بررسی شده یا وجود ندارد.');
            $status=$action==='approve'?'approved':'rejected';
            $q=$pdo->prepare("UPDATE business_subscriptions SET payment_status=:status,approved_by=:admin,approved_at=:approved,expires_at=:expires,updated_at=:updated WHERE id=:id AND payment_status='pending'");
            $q->execute([':status'=>$status,':admin'=>(int)$_SESSION['admin_id'],':approved'=>$action==='approve'?$now:null,':expires'=>$action==='approve'?$now+((int)$subscription['duration_days']*86400):null,':updated'=>$now,':id'=>$subscription['id']]);
            if ($q->rowCount()!==1) throw new RuntimeException('این درخواست قبلاً بررسی شده است.');
            $q=$pdo->prepare("UPDATE business_listings SET review_status=:status,review_note=:note,updated_at=:now WHERE id=:id AND review_status='pending'"); $q->execute([':status'=>$status,':note'=>$note,':now'=>$now,':id'=>$id]);
            if ($q->rowCount()!==1) throw new RuntimeException('وضعیت آگهی تغییر کرده است.');
            $pdo->commit();
        } else throw new RuntimeException('عملیات نامعتبر است.');
        header('Location: business.php?done=1'); exit;
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); $error=$e instanceof RuntimeException ? $e->getMessage() : 'عملیات انجام نشد.'; }
}
$items=$pdo->query("SELECT b.*,s.id AS subscription_id,s.amount_toman,s.duration_days,s.receipt_reference,s.payment_status,s.expires_at,COALESCE(t.tier,'normal') AS tier FROM business_listings b JOIN business_subscriptions s ON s.listing_id=b.id LEFT JOIN business_subscription_tiers t ON t.subscription_id=s.id ORDER BY CASE WHEN b.review_status='pending' AND s.payment_status='pending' THEN 0 ELSE 1 END, b.id DESC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
$groups = ['pending'=>[], 'approved'=>[], 'rejected'=>[], 'hidden'=>[], 'other'=>[]];
foreach ($items as $item) {
    $key = (string) $item['review_status'];
    $groups[array_key_exists($key, $groups) ? $key : 'other'][] = $item;
}
$pendingCount = count($groups['pending']);
$statusLabels = ['pending'=>'در انتظار بررسی', 'approved'=>'تأیید شده', 'rejected'=>'رد شده', 'hidden'=>'پنهان شده', 'awaiting_receipt'=>'در انتظار رسید'];
$sectionLabels = ['showcase'=>'ویترین اصناف', 'market'=>'بازارچه ورامین', 'ads'=>'آگهی‌های ویژه'];
?>
<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>مدیریت کسب‌وکارها</title><link rel="manifest" href="manifest.json"><link rel="stylesheet" href="assets/style.css?v=11"><link rel="stylesheet" href="assets/fontawesome/css/all.min.css"><script src="assets/theme.js?v=7"></script><script defer src="assets/admin-pwa.js"></script><style>
.business-page { --biz-surface:#fff; --biz-text:#172a3c; --biz-muted:#475569; --biz-field:#f8fafc; --biz-border:#cbd5e1; --biz-link:#087c71; --biz-button:#087f70; --biz-button-text:#fff; --biz-shadow:0 8px 24px rgba(15,23,42,.08); }
html[data-theme="dark"] .business-page { --biz-surface:#172638; --biz-text:#eef5fb; --biz-muted:#c1d0df; --biz-field:#0d1b2a; --biz-border:#486077; --biz-link:#6ee7d1; --biz-button:#31c7ad; --biz-button-text:#082820; --biz-shadow:0 8px 26px rgba(0,0,0,.25); }
@media (prefers-color-scheme: dark) { html:not([data-theme]) .business-page { --biz-surface:#172638; --biz-text:#eef5fb; --biz-muted:#c1d0df; --biz-field:#0d1b2a; --biz-border:#486077; --biz-link:#6ee7d1; --biz-button:#31c7ad; --biz-button-text:#082820; --biz-shadow:0 8px 26px rgba(0,0,0,.25); } }
.business-page .topbar h1 { color:var(--biz-text); }
.business-box { padding:20px; margin:18px; background:var(--biz-surface); color:var(--biz-text); border:1px solid var(--biz-border); border-radius:14px; box-shadow:var(--biz-shadow); }
.business-box h2,.business-box label { color:var(--biz-text); }
.business-box p { line-height:1.8; color:var(--biz-muted); }
.business-box input:not([type="hidden"]),.business-box textarea { display:block; width:100%; padding:10px 12px; margin:5px 0 12px; box-sizing:border-box; border:1px solid var(--biz-border); border-radius:9px; background:var(--biz-field); color:var(--biz-text); font:inherit; }
.business-box input:focus-visible,.business-box textarea:focus-visible,.business-box button:focus-visible,.business-box a:focus-visible { outline:2px solid var(--biz-link); outline-offset:2px; }
.business-box img { max-width:100%; width:auto; max-height:260px; border-radius:12px; }
.business-box a { color:var(--biz-link); font-weight:700; }
.business-box button { padding:10px 16px; border:0; border-radius:9px; background:var(--biz-button); color:var(--biz-button-text); font:inherit; font-weight:700; cursor:pointer; }
.business-box button:hover { filter:brightness(.93); }
.business-status { margin:12px 18px; padding:0; overflow:hidden; }
.business-status summary, .business-settings summary { cursor:pointer; list-style:none; display:flex; align-items:center; gap:10px; padding:15px 18px; font-weight:800; }
.business-status summary::-webkit-details-marker, .business-settings summary::-webkit-details-marker { display:none; }
.business-status summary:focus-visible, .business-settings summary:focus-visible { outline:2px solid var(--biz-link); outline-offset:-3px; }
.business-status summary::after, .business-settings summary::after { content:'⌄'; margin-right:auto; font-size:20px; color:var(--biz-link); }
.business-status[open] summary::after, .business-settings[open] summary::after { transform:rotate(180deg); }
.business-status .business-box { margin:10px 14px 14px; box-shadow:none; background:var(--biz-field); }
.business-status .business-box input:not([type="hidden"]), .business-status .business-box textarea { background:var(--biz-surface); }
.business-status-empty { padding:0 18px 14px; margin:0; }
.business-count { min-width:30px; padding:2px 9px; text-align:center; border-radius:99px; background:var(--biz-field); color:var(--biz-link); font-size:13px; }
.business-settings { padding:0; }
.business-settings-body { padding:0 18px 18px; }
.business-settings-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,180px),1fr)); gap:0 12px; }
.business-settings textarea { min-height:72px; resize:vertical; }
@media(max-width:600px) { .business-box { margin:12px; } .business-status { margin:10px 12px; } .business-status .business-box { margin:8px; } }
.business-box button[value="reject"],.business-box button[value="hide"] { background:transparent; color:var(--biz-text); border:1px solid var(--biz-border); }
</style></head><body class="business-page"><div class="layout"><aside class="sidebar"><nav><?=eplakAdminSidebar('business')?></nav></aside><main class="main"><header class="topbar"><h1>کسب‌وکارهای ورامین</h1></header>
<?php if($error):?><div class="business-box" role="alert"><?=$h($error)?></div><?php elseif(isset($_GET['done'])):?><div class="business-box">تغییرات ذخیره شد.</div><?php endif;?>
<section id="business-requests" aria-labelledby="business-requests-title" data-testid="business-requests">
<div class="business-box"><h2 id="business-requests-title">درخواست‌های ثبت کسب‌وکار و آگهی</h2><p>درخواست‌های ثبت‌شده شهروندان پس از ارسال رسید اینجا نمایش داده می‌شوند. پس از بررسی اطلاعات و واریز، از دکمه «تأیید پرداخت و انتشار» استفاده کنید.</p><p>در انتظار بررسی: <strong data-testid="business-pending-count"><?=$pendingCount?></strong> · نمایش حداکثر ۲۰۰ درخواست، با اولویت درخواست‌های در انتظار بررسی</p><?php if (!$items):?><p data-testid="business-empty">هنوز درخواستی ثبت نشده است. برای فعال شدن ثبت، ابتدا تنظیمات اشتراک و اطلاعات واریز را در پایین صفحه تکمیل کنید.</p><?php endif;?></div>
<?php $groupLabels = ['pending'=>'در انتظار بررسی', 'approved'=>'تأیید شده', 'rejected'=>'رد شده', 'hidden'=>'پنهان شده', 'other'=>'سایر وضعیت‌ها']; ?>
<?php foreach ($groupLabels as $groupKey=>$groupLabel): ?>
<?php if (($groupKey === 'hidden' || $groupKey === 'other') && !$groups[$groupKey]) continue; ?>
<details class="business-box business-status" data-testid="business-group-<?=$h($groupKey)?>" <?=$groupKey === 'pending' ? 'open' : ''?>>
<summary><span><?=$h($groupLabel)?></span><span class="business-count"><?=count($groups[$groupKey])?></span></summary>
<?php if (!$groups[$groupKey]): ?><p class="business-status-empty">درخواستی در این بخش وجود ندارد.</p><?php endif; ?>
<?php foreach ($groups[$groupKey] as $item): ?><article class="business-box" data-testid="business-request"><h2><?=$h($item['title'])?></h2><p>بخش: <?=$h($sectionLabels[$item['section']] ?? $item['section'])?> | طرح: <?=$h($item['tier'])?> | شناسه: <?=$h($item['id'])?> | مالک: <?=$h($item['owner_phone'])?> | وضعیت: <?=$h($statusLabels[$item['review_status']] ?? $item['review_status'])?> / پرداخت: <?=$h($statusLabels[$item['payment_status']] ?? $item['payment_status'])?></p><p>عنوان شغلی: <?=$h($item['category'])?> — <?=$h($item['address'])?><br>تماس: <?=$h($item['contact_phone'])?><br>مختصات: <?=$h($item['latitude'])?>, <?=$h($item['longitude'])?><br>شرح: <?=$h($item['description'])?></p><p>مبلغ سفارش: <?=$h($item['amount_toman'])?> تومان برای <?=$h($item['duration_days'])?> روز؛ شماره پیگیری واریز: <?=$h($item['receipt_reference'])?></p><img src="business.php?photo=<?=(int)$item['id']?>" alt="تصویر فروشگاه"><p><a href="business.php?receipt=<?=(int)$item['subscription_id']?>" target="_blank" rel="noopener">مشاهده تصویر رسید (محرمانه)</a></p><p>تأیید مدیر به معنی بررسی واریز در حساب مقصد و بررسی محتوای آگهی است؛ شماره پیگیری به‌تنهایی اثبات پرداخت نیست.</p><?php if($item['payment_status']==='pending' && $item['review_status']==='pending'):?><form method="post"><?=eplakCsrfField()?><input type="hidden" name="id" value="<?=(int)$item['id']?>"><label>توضیح مدیر (برای رد الزامی است)<input name="note" maxlength="500"></label><button name="action" value="approve">تأیید پرداخت و انتشار</button> <button name="action" value="reject">رد درخواست</button></form><?php elseif($item['review_status']==='approved'):?><form method="post"><?=eplakCsrfField()?><input type="hidden" name="id" value="<?=(int)$item['id']?>"><label>دلیل پنهان‌سازی<input name="note" maxlength="500" required></label><button name="action" value="hide">پنهان کردن آگهی</button></form><?php endif;?></article>
<?php endforeach; ?>
</details>
<?php endforeach; ?>
</section>
<details class="business-box business-settings" data-testid="business-settings"><summary>تنظیم اشتراک</summary><div class="business-settings-body"><p>تا تعیین مبلغ، مدت و مشخصات واریز، ثبت آگهی فعال نمی‌شود. تأیید پرداخت دستی است.</p><form method="post"><?=eplakCsrfField()?><input type="hidden" name="action" value="settings"><div class="business-settings-grid"><label>مبلغ (تومان)<input name="amount" type="number" min="1" required value="<?=$h(eplakAppSetting($pdo,'business_amount_toman',''))?>"></label><label>مدت (روز)<input name="days" type="number" min="1" max="3650" required value="<?=$h(eplakAppSetting($pdo,'business_duration_days',''))?>"></label><?php foreach (['vip'=>'VIP','cip'=>'CIP'] as $tier=>$label):?><label>مبلغ <?=$h($label)?> (تومان)<input name="<?=$h($tier)?>_amount" type="number" min="0" value="<?=$h(eplakAppSetting($pdo,'business_'.$tier.'_amount_toman',''))?>"></label><label>مدت <?=$h($label)?> (روز)<input name="<?=$h($tier)?>_days" type="number" min="0" max="3650" value="<?=$h(eplakAppSetting($pdo,'business_'.$tier.'_duration_days',''))?>"></label><?php endforeach;?></div><p>برای غیرفعال کردن طرح VIP یا CIP، مبلغ و مدت همان طرح را خالی بگذارید.</p><label>اطلاعات واریز<textarea name="instructions" maxlength="1000" required><?=$h(eplakAppSetting($pdo,'business_payment_instructions',''))?></textarea></label><button>ذخیره تنظیمات</button></form></div></details>
</main></div></body></html>
