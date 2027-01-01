<?php
/* سایتِ معرفی ← واحدها، معاونت‌ها و سازمان‌های وابسته
   از getDepartmentTree() سامانه می‌خواند و فقط «سطحِ اول» را برمی‌گرداند؛
   زیرمجموعه‌های هر واحد به فهرستِ items تبدیل می‌شوند (همان چیزی که کارتِ
   هر واحد در سایت نشان می‌دهد). نگاشت: name → title · children → items.

   چهار فیلدِ «طراحی» — شرحِ کوتاه (summary)، آیکون (icon)، رنگ (color) و
   برچسب (badge) — در دیتابیسِ سامانه ستون ندارند؛ برایِ همین از فهرستِ
   طراحیِ خودِ قالب، بر اساسِ «عنوانِ» واحد گرفته می‌شوند. اگر عنوانِ واحدی را
   در پنل عوض کنید یا واحدِ تازه‌ای بسازید، آن چهار فیلد به‌ترتیب از پالتِ
   جایگزینِ پایین به آن می‌رسند تا کارتِ واحد خالی نماند. */
require_once __DIR__ . '/_eplak_site_api.php';

$pdo = eplak_site_boot();
if ($pdo === null || !function_exists('getDepartmentTree')) {
    eplak_site_json([], 503);
    exit;
}

$tree = getDepartmentTree($pdo);
if (!is_array($tree)) {
    $tree = [];
}

/* فهرستِ طراحیِ قالب، کلید‌خورده با عنوانِ واحد */
$design = [
    'حوزه شهردار' => [
        'summary' => 'مرکز راهبری، نظارت عالی و ارتباطات رسمی مدیریت شهری',
        'icon'    => 'building',
        'color'   => '#0eaa96',
        'badge'   => 'مدیریت عالی',
        'items'   => ['دفتر شهردار', 'روابط عمومی و امور بین‌الملل', 'بازرسی و ارزیابی عملکرد', 'حراست', 'امور حقوقی', 'شورای مشاوران'],
    ],
    'معاونت اداری و مالی' => [
        'summary' => 'مدیریت سرمایه انسانی، منابع مالی و زیرساخت‌های پشتیبان شهرداری',
        'icon'    => 'document',
        'color'   => '#5676df',
        'badge'   => '',
        'items'   => ['منابع انسانی', 'امور اداری', 'امور مالی و حسابداری', 'بودجه و برنامه‌ریزی', 'تدارکات و پشتیبانی', 'فناوری اطلاعات (IT)'],
    ],
    'معاونت فنی و عمرانی' => [
        'summary' => 'طراحی، اجرا و نگهداری پروژه‌ها و زیرساخت‌های عمرانی شهر',
        'icon'    => 'construction',
        'color'   => '#d28a2f',
        'badge'   => '',
        'items'   => ['طراحی و اجرای پروژه‌های عمرانی', 'ساخت و نگهداری معابر', 'پل‌ها و تونل‌ها', 'ساختمان‌های عمومی', 'تأسیسات شهری'],
    ],
    'معاونت شهرسازی و معماری' => [
        'summary' => 'هدایت توسعه کالبدی شهر و نظارت بر ساخت‌وساز و معماری شهری',
        'icon'    => 'building',
        'color'   => '#8b63d9',
        'badge'   => '',
        'items'   => ['صدور پروانه ساختمانی', 'پایان کار ساختمان', 'کنترل و نظارت ساختمانی', 'طرح‌های توسعه شهری', 'کمیسیون‌های شهرسازی'],
    ],
    'معاونت خدمات شهری' => [
        'summary' => 'ارتقای کیفیت محیط شهری، پاکیزگی، فضای سبز و خدمات روزمره شهروندان',
        'icon'    => 'tree',
        'color'   => '#1d9d67',
        'badge'   => 'خدمات روزانه',
        'items'   => ['نظافت شهری', 'مدیریت پسماند', 'فضای سبز', 'زیباسازی شهر', 'آرامستان‌ها', 'کنترل حیوانات شهری'],
    ],
    'معاونت حمل‌ونقل و ترافیک' => [
        'summary' => 'مدیریت جابه‌جایی ایمن، روان و پایدار در شبکه معابر شهری',
        'icon'    => 'car',
        'color'   => '#267fa3',
        'badge'   => '',
        'items'   => ['مدیریت ترافیک', 'پارکینگ‌ها', 'حمل‌ونقل عمومی', 'پایانه‌ها', 'ایمنی و علائم راهنمایی'],
    ],
    'معاونت فرهنگی و اجتماعی' => [
        'summary' => 'توسعه سرمایه اجتماعی، فعالیت‌های فرهنگی و مشارکت شهروندان',
        'icon'    => 'message',
        'color'   => '#d25f7c',
        'badge'   => '',
        'items'   => ['فرهنگسراها', 'کتابخانه‌ها', 'امور جوانان', 'امور بانوان', 'مشارکت‌های مردمی', 'ورزش همگانی'],
    ],
    'معاونت برنامه‌ریزی و توسعه' => [
        'summary' => 'برنامه‌ریزی آینده شهر با تکیه بر داده، پژوهش و فناوری‌های هوشمند',
        'icon'    => 'location',
        'color'   => '#2b8d89',
        'badge'   => 'شهر هوشمند',
        'items'   => ['آمار و اطلاعات', 'پژوهش و نوآوری', 'مدیریت پروژه', 'هوشمندسازی شهر'],
    ],
    'سازمان‌ها و شرکت‌های وابسته' => [
        'summary' => 'مجموعه نهادهای تخصصی برای ارائه خدمات اجرایی و توسعه‌ای شهر',
        'icon'    => 'leaf',
        'color'   => '#b0732b',
        'badge'   => 'نهادهای تخصصی',
        'items'   => ['سازمان مدیریت پسماند', 'سازمان آتش‌نشانی و خدمات ایمنی', 'سازمان پارک‌ها و فضای سبز', 'سازمان زیباسازی', 'سازمان حمل‌ونقل بار و مسافر', 'سازمان میادین و بازارها', 'سازمان آرامستان‌ها', 'سازمان فناوری اطلاعات و ارتباطات', 'سازمان فرهنگی، اجتماعی و ورزشی', 'سازمان سرمایه‌گذاری و مشارکت‌های مردمی', 'شرکت بهره‌برداری مترو (در شهرهای دارای مترو)', 'شرکت واحد اتوبوسرانی', 'شرکت نوسازی و بهسازی شهری'],
    ],
];

/* پالتِ جایگزین برای واحدهایی که عنوانشان در فهرستِ بالا نیست (چرخشی) */
$fallback = [
    ['summary' => 'خدمات و وظایف این حوزه در سامانه‌ی ای‌پلاک تعریف شده است.',
     'icon' => 'building', 'color' => '#0eaa96', 'badge' => '', 'items' => []],
    ['summary' => 'زیرمجموعه‌ها و وظایفِ این واحد از خودِ سامانه خوانده می‌شود.',
     'icon' => 'document', 'color' => '#5676df', 'badge' => '', 'items' => []],
    ['summary' => 'این واحد در ساختار سازمانی شهرداری ثبت شده است.',
     'icon' => 'construction', 'color' => '#d28a2f', 'badge' => '', 'items' => []],
    ['summary' => 'شرحِ این واحد را می‌توانید در پنلِ سامانه ویرایش کنید.',
     'icon' => 'tree', 'color' => '#1d9d67', 'badge' => '', 'items' => []],
];

$out = [];
$seq = 0;
foreach ($tree as $node) {
    if (!is_array($node)) {
        continue;
    }
    $title = trim((string) (isset($node['name']) ? $node['name'] : ''));
    if ($title === '') {
        continue;
    }
    $seq++;

    $items = [];
    $children = isset($node['children']) && is_array($node['children']) ? $node['children'] : [];
    foreach ($children as $child) {
        if (!is_array($child)) {
            continue;
        }
        $childName = trim((string) (isset($child['name']) ? $child['name'] : ''));
        if ($childName !== '') {
            $items[] = $childName;
        }
    }

    if (isset($design[$title])) {
        $d = $design[$title];
    } else {
        $d = $fallback[($seq - 1) % count($fallback)];
    }
    /* اگر واحدی در دیتابیس زیرمجموعه‌ای نداشت، فهرستِ طراحیِ قالب جای آن را
       می‌گیرد تا کارتِ واحد در سایت خالی نماند. */
    if (!$items && !empty($d['items'])) {
        $items = $d['items'];
    }

    $out[] = [
        'id'         => (int) (isset($node['id']) ? $node['id'] : $seq),
        'title'      => $title,
        'summary'    => (string) $d['summary'],
        'icon'       => (string) $d['icon'],
        'color'      => (string) $d['color'],
        'items'      => $items,
        'badge'      => (string) $d['badge'],
        'active'     => (int) (isset($node['is_active']) ? $node['is_active'] : 1) === 1,
        'sort_order' => (int) (isset($node['sort_order']) ? $node['sort_order'] : $seq),
        'created_at' => eplak_site_iso(isset($node['created_at']) ? $node['created_at'] : ''),
    ];
}

/* EPLAK_PUBLIC_DEPARTMENT_ORDER_V4 */
$eplakMoveDepartment = static function (&$list, $wantedTitle, $wantedPosition) {
    foreach ($list as $currentPosition => $department) {
        if ((string) ($department['title'] ?? '') !== $wantedTitle) continue;
        $entry = array_splice($list, $currentPosition, 1);
        array_splice($list, $wantedPosition, 0, $entry);
        return true;
    }
    return false;
};
$eplakMoveDepartment($out, 'معاونت فنی و عمرانی', 1);
$eplakMoveDepartment($out, 'معاونت اداری و مالی', 2);
$eplakMoveDepartment($out, 'سازمان‌ها و شرکت‌های وابسته', 8);
foreach ($out as $index => &$department) {
    $department['sort_order'] = $index;
}
unset($department);
eplak_site_json($out);
