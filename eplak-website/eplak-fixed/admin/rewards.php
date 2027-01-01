<?php
/* مدیریت جوایز شهروندی، تخفیف‌ها و کد دسترسی همه‌ی کارت‌ها */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/../shared/citizen_rewards.php';
eplakRequirePermission('rewards');
header('Cache-Control: no-store, private');

$message = '';
if (!empty($_SESSION['eplak_rewards_flash'])) {
    $message = (string) $_SESSION['eplak_rewards_flash'];
    unset($_SESSION['eplak_rewards_flash']);
}
$issuedCode = (string) ($_SESSION['eplak_new_admin_reward_code'] ?? '');
unset($_SESSION['eplak_new_admin_reward_code']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    eplakRequireCsrf();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'save_rewards') {
        $tiers = [];
        foreach (eplakCitizenRewardDefaultTiers() as $tier) {
            $key = $tier['key'];
            $name = trim(strip_tags((string) ($_POST['tier_name'][$key] ?? '')));
            $reward = trim(strip_tags((string) ($_POST['tier_reward'][$key] ?? '')));
            if ($name === '' || $reward === '') { $message = 'نام سطح و شرح جایزه برای همه‌ی سطح‌ها الزامی است.'; break; }
            $tiers[$key] = ['name' => mb_substr($name, 0, 100, 'UTF-8'), 'reward' => mb_substr($reward, 0, 160, 'UTF-8')];
        }
        if ($message === '') {
            $promotions = [];
            $titles = (array) ($_POST['promo_title'] ?? []);
            $descs = (array) ($_POST['promo_description'] ?? []);
            $discounts = (array) ($_POST['promo_discount'] ?? []);
            for ($i = 0; $i < min(20, count($titles)); $i++) {
                $title = trim(strip_tags((string) $titles[$i]));
                $desc = trim(strip_tags((string) ($descs[$i] ?? '')));
                $discount = trim(strip_tags((string) ($discounts[$i] ?? '')));
                if ($title === '' && $desc === '' && $discount === '') continue;
                if ($title === '' || $desc === '') { $message = 'برای هر پیشنهاد، عنوان و توضیح لازم است.'; break; }
                $promotions[] = ['title' => mb_substr($title, 0, 100, 'UTF-8'), 'description' => mb_substr($desc, 0, 240, 'UTF-8'), 'discount' => mb_substr($discount, 0, 60, 'UTF-8')];
            }
            if ($message === '') {
                eplakSetAppSetting($pdo, 'citizen_reward_tiers', json_encode($tiers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                eplakSetAppSetting($pdo, 'citizen_reward_promotions', json_encode($promotions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                $_SESSION['eplak_rewards_flash'] = 'تغییرات جایزه‌ها ذخیره شد و در اپ نمایش داده می‌شود.';
                header('Location: rewards.php', true, 303); exit;
            }
        }
    } elseif ($action === 'generate_admin_code') {
        try {
            $_SESSION['eplak_new_admin_reward_code'] = eplakCitizenRewardGenerateAdminCode($pdo);
            $_SESSION['eplak_rewards_flash'] = 'کد دسترسی همه‌ی کارت‌ها ساخته شد. فقط همین بار نمایش داده می‌شود؛ کد قبلی باطل شد.';
        } catch (Throwable $e) {
            error_log('[citizen.admin_code] ' . $e->getMessage());
            $_SESSION['eplak_rewards_flash'] = 'ساخت کد امن انجام نشد؛ ساختار دیتابیس را بررسی کنید.';
        }
        header('Location: rewards.php#admin-code', true, 303); exit;
    }
}
$tiers = eplakCitizenRewardTiers();
$promotions = eplakCitizenRewardPromotions();
?>
<!doctype html><html lang="fa" dir="rtl"><head>
<link rel="manifest" href="manifest.json">
<link rel="icon" type="image/png" sizes="192x192" href="assets/img/admin-icon-192.png">
<link rel="apple-touch-icon" href="assets/img/admin-icon-180.png">
<meta name="theme-color" content="#08172d">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="پنل ای‌پلاک">
<script defer src="assets/admin-pwa.js"></script>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>جوایز و کد دریافت</title><link rel="stylesheet" href="assets/style.css?v=11"><script src="assets/theme.js?v=7"></script><link rel="stylesheet" href="assets/fontawesome/css/all.min.css"><style>.rw-card{background:var(--surface,#fff);border:1px solid rgba(148,163,184,.25);border-radius:16px;padding:20px;margin:18px 0;box-shadow:0 4px 18px rgba(0,0,0,.05)}.rw-card h2{font-size:17px;margin:0 0 8px}.rw-card p{line-height:1.9}.rw-card input{width:100%;box-sizing:border-box;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font:inherit}.rw-row{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin:14px 0}.rw-label{font-size:12px;color:#64748b;margin-bottom:5px}.rw-save{padding:11px 20px;border:0;border-radius:9px;background:#0f9d78;color:white;font:inherit;font-weight:700;cursor:pointer}.rw-flash{padding:12px;border-radius:10px;background:#dff7ef;margin:12px 0}@media(max-width:700px){.rw-row{grid-template-columns:1fr}}</style></head><body><div class="layout"><aside class="sidebar"><div class="brand"><img class="logo-light" src="assets/img/logo.png" alt="ای‌پلاک"><img class="logo-dark" src="assets/img/logo-light.png" alt="ای‌پلاک"></div><nav><?= eplakAdminSidebar('rewards') ?></nav></aside><main class="main"><header class="topbar"><div class="topbar-left"><h1>🎁 جوایز و کد دریافت</h1></div></header><div style="padding:18px;max-width:1100px">
  <?php if ($message !== ''): ?><div class="rw-flash"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
  <section class="rw-card" id="admin-code"><h2>کد مدیر برای همه‌ی کارت‌ها</h2>
    <p>این کد امکان بررسی/دریافت همه‌ی شش سطح کارت را می‌دهد. کد خام فقط یک‌بار نمایش داده می‌شود؛ نگهداری امن آن بر عهده‌ی مدیر است. ساخت کد جدید، قبلی را باطل می‌کند.</p>
    <?php if ($issuedCode !== ''): ?><div class="alert alert-warning"><strong>کد تازه (همین حالا یادداشت کنید):</strong><code style="font-size:20px;direction:ltr;display:inline-block;margin:8px"><?= htmlspecialchars($issuedCode, ENT_QUOTES, 'UTF-8') ?></code></div><?php endif; ?>
    <form method="post" onsubmit="return confirm('کد تازه ساخته شود؟ کد فعال قبلی فوراً باطل می‌شود.');"><?= eplakCsrfField() ?><input type="hidden" name="action" value="generate_admin_code"><button class="rw-save" type="submit"><i class="fas fa-key"></i> ساخت / چرخاندن کد همه‌ی کارت‌ها</button></form>
  </section>
  <form method="post"><?= eplakCsrfField() ?><input type="hidden" name="action" value="save_rewards">
    <section class="rw-card"><h2>نام سطح‌ها و جایزه‌ی هر کارت</h2><p>آستانه‌ی امتیاز و شناسایی سطح‌ها برای امنیت ثابت است؛ متن‌های نمایشی قابل تغییرند.</p>
      <?php foreach ($tiers as $tier): ?><div class="rw-row"><div><div class="rw-label"><?= htmlspecialchars($tier['name'], ENT_QUOTES, 'UTF-8') ?> · امتیاز <?= (int)$tier['min'] ?> تا <?= (int)$tier['max'] ?></div><input name="tier_name[<?= htmlspecialchars($tier['key'], ENT_QUOTES, 'UTF-8') ?>]" maxlength="100" required value="<?= htmlspecialchars($tier['name'], ENT_QUOTES, 'UTF-8') ?>" placeholder="نام کارت"></div><div><div class="rw-label">جایزه / تخفیف</div><input name="tier_reward[<?= htmlspecialchars($tier['key'], ENT_QUOTES, 'UTF-8') ?>]" maxlength="160" required value="<?= htmlspecialchars($tier['reward'], ENT_QUOTES, 'UTF-8') ?>" placeholder="جایزه / درصد تخفیف"></div></div><?php endforeach; ?>
    </section>
    <section class="rw-card"><h2>پیشنهادها و تخفیف‌های قابل نمایش در اپ</h2><div id="rewardPromoRows">
      <?php for ($i = 0; $i < max(4, count($promotions)); $i++): $promo = $promotions[$i] ?? ['title'=>'','description'=>'','discount'=>'']; ?><div class="rw-card rw-promo-row" style="margin:12px 0;padding:14px"><div class="rw-row"><div><div class="rw-label">عنوان</div><input name="promo_title[]" maxlength="100" value="<?= htmlspecialchars($promo['title'], ENT_QUOTES, 'UTF-8') ?>"></div><div><div class="rw-label">میزان تخفیف / برچسب</div><input name="promo_discount[]" maxlength="60" value="<?= htmlspecialchars($promo['discount'], ENT_QUOTES, 'UTF-8') ?>"></div><div style="grid-column:1/-1"><div class="rw-label">توضیح</div><input name="promo_description[]" maxlength="240" value="<?= htmlspecialchars($promo['description'], ENT_QUOTES, 'UTF-8') ?>"></div></div></div><?php endfor; ?>
      </div><button type="button" class="rw-save" style="background:#64748b" onclick="addRewardPromoRow()">+ افزودن پیشنهاد</button>
      <small style="display:block;margin-top:8px">ردیف‌های خالی ذخیره نمی‌شوند. برای حذف پیشنهاد، فیلدهای آن را خالی بگذارید.</small>
    </section>
    <button class="rw-save" type="submit"><i class="fas fa-save"></i> ذخیره و نمایش در اپ</button>
  </form>
</div></main></div><script>function addRewardPromoRow(){var root=document.getElementById('rewardPromoRows');if(!root||root.querySelectorAll('.rw-promo-row').length>=20)return;var row=document.createElement('div');row.className='rw-card rw-promo-row';row.style.cssText='margin:12px 0;padding:14px';row.innerHTML='<div class="rw-row"><div><div class="rw-label">عنوان</div><input name="promo_title[]" maxlength="100"></div><div><div class="rw-label">میزان تخفیف / برچسب</div><input name="promo_discount[]" maxlength="60"></div><div style="grid-column:1/-1"><div class="rw-label">توضیح</div><input name="promo_description[]" maxlength="240"></div></div>';root.appendChild(row)}</script></body></html>
