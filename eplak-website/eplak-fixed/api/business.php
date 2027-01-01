<?php
/* Moderated business listings: published data only; submission requires login. */
require_once __DIR__ . '/_common.php';
require_once __DIR__ . '/../shared/business_directory.php';
eplakApiHeaders();
if (!eplakBusinessEnsureTables($pdo)) eplakJsonError('سرویس کسب‌وکار در دسترس نیست.', 503);
$action = (string) ($_GET['action'] ?? 'list');
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
try {
    if ($method === 'GET' && $action === 'settings') {
        $amount = (int) eplakAppSetting($pdo, 'business_amount_toman', '0');
        $days = (int) eplakAppSetting($pdo, 'business_duration_days', '0');
        $instructions = (string) eplakAppSetting($pdo, 'business_payment_instructions', '');
        eplakJson(['success'=>true,'enabled'=>$amount > 0 && $days > 0 && $instructions !== '', 'amount_toman'=>$amount, 'duration_days'=>$days, 'instructions'=>$instructions]);
    }
    if ($method === 'GET' && $action === 'plans') {
        $plans=eplakBusinessPlans($pdo); unset($plans['normal']);
        eplakJson(['success'=>true,'plans'=>$plans]);
    }
    if ($method === 'GET' && $action === 'categories') {
        eplakJson(['success'=>true,'categories'=>eplakBusinessCategories()]);
    }
    if ($method === 'GET' && $action === 'list') {
        $now = time(); $page = max(1, min(100000, (int)($_GET['page'] ?? 1))); $offset = ($page - 1) * 30;
        $term=trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : '');
        if (mb_strlen($term,'UTF-8')>100) eplakJsonError('عبارت جستجو بیش از حد طولانی است.',400);
        $section=(string)($_GET['section'] ?? '');
        if ($section !== '' && !in_array($section,['showcase','ads','market'],true)) eplakJsonError('دسته نامعتبر است.',400);
        $where=""; $params=[':now'=>$now, ':expiry'=>$now, ':rank_now'=>$now, ':rank_expiry'=>$now];
        if ($section !== '') { $where .= ' AND b.section=:section'; $params[':section']=$section; }
        if ($term !== '') { $where .= ' AND (b.title LIKE :q1 OR b.category LIKE :q2 OR b.address LIKE :q3)'; $needle='%'.$term.'%'; $params += [':q1'=>$needle,':q2'=>$needle,':q3'=>$needle]; }
        $query = $pdo->prepare("SELECT b.id,b.title,b.category,b.description,b.address,b.contact_phone,b.latitude,b.longitude,b.section,
        COALESCE((SELECT t.tier FROM business_subscriptions a LEFT JOIN business_subscription_tiers t ON t.subscription_id=a.id WHERE a.listing_id=b.id AND a.owner_phone=b.owner_phone AND a.payment_status='approved' AND a.approved_at <= :rank_now AND a.expires_at > :rank_expiry ORDER BY CASE t.tier WHEN 'cip' THEN 0 WHEN 'vip' THEN 1 ELSE 2 END, a.id DESC LIMIT 1),'normal') AS tier FROM business_listings b WHERE b.review_status='approved' AND EXISTS (SELECT 1 FROM business_subscriptions s WHERE s.listing_id=b.id AND s.owner_phone=b.owner_phone AND s.payment_status='approved' AND s.approved_at <= :now AND s.expires_at > :expiry) $where ORDER BY CASE tier WHEN 'cip' THEN 0 WHEN 'vip' THEN 1 ELSE 2 END, b.id DESC LIMIT 31 OFFSET $offset");
        $query->execute($params); $rows=$query->fetchAll(PDO::FETCH_ASSOC); $hasMore=count($rows)>30;
        if ($hasMore) array_pop($rows);
        eplakJson(['success'=>true,'listings'=>$rows,'page'=>$page,'has_more'=>$hasMore]);
    }
    if ($method === 'GET' && $action === 'image') {
        $id = (int) ($_GET['id'] ?? 0); $now = time();
        $q = $pdo->prepare("SELECT i.mime,i.data FROM business_images i JOIN business_listings b ON b.id=i.listing_id WHERE b.id=:id AND b.review_status='approved' AND EXISTS (SELECT 1 FROM business_subscriptions s WHERE s.listing_id=b.id AND s.owner_phone=b.owner_phone AND s.payment_status='approved' AND s.approved_at <= :now AND s.expires_at > :expiry) LIMIT 1");
        $q->execute([':id'=>$id,':now'=>$now,':expiry'=>$now]); $image=$q->fetch(PDO::FETCH_ASSOC);
        if (!$image) eplakJsonError('تصویر پیدا نشد.',404);
        header('Content-Type: '.$image['mime']); header('X-Content-Type-Options: nosniff'); echo $image['data']; exit;
    }
    if ($method === 'GET' && $action === 'mine') {
        $user = eplakUserAuthRequire($pdo);
        $q=$pdo->prepare('SELECT b.id,b.title,b.review_status,b.review_note,s.payment_status,s.expires_at FROM business_listings b JOIN business_subscriptions s ON s.listing_id=b.id WHERE b.owner_phone=:phone ORDER BY b.id DESC LIMIT 100');
        $q->execute([':phone'=>$user['phone']]); eplakJson(['success'=>true,'listings'=>$q->fetchAll(PDO::FETCH_ASSOC)]);
    }
    if ($method === 'POST' && $action === 'quote') {
        $user=eplakUserAuthRequire($pdo); $input=eplakReadJsonBody();
        $tier=(string)($input['tier'] ?? 'normal'); $section=(string)($input['section'] ?? 'showcase');
        if (!in_array($tier,['normal','vip','cip'],true) || !in_array($section,['showcase','ads','market'],true) || ($tier!=='normal' && $section!=='ads') || ($tier==='normal' && $section==='ads')) eplakJsonError('طرح یا بخش نامعتبر است.',400);
        $existingQuote=$pdo->prepare("SELECT q.quote_id,q.amount_toman,q.duration_days,q.payment_instructions FROM business_quotes q LEFT JOIN business_quote_tiers t ON t.quote_id=q.quote_id WHERE q.owner_phone=:phone AND q.consumed=0 AND COALESCE(t.tier,'normal')=:tier AND (t.section=:section OR t.section IS NULL) ORDER BY q.created_at DESC LIMIT 1");
        $existingQuote->execute([':phone'=>$user['phone'],':tier'=>$tier,':section'=>$section]); $old=$existingQuote->fetch(PDO::FETCH_ASSOC);
        if ($old) eplakJson(['success'=>true,'quote_id'=>$old['quote_id'],'tier'=>$tier,'section'=>$section,'amount_toman'=>(int)$old['amount_toman'],'duration_days'=>(int)$old['duration_days'],'instructions'=>$old['payment_instructions'],'categories'=>eplakBusinessCategories()]);
        $plans=eplakBusinessPlans($pdo); $plan=$plans[$tier];
        $amount=$plan['amount_toman'];$days=$plan['duration_days'];$instructions=(string)eplakAppSetting($pdo,'business_payment_instructions','');
        if (!$plan['enabled']) eplakJsonError('این طرح هنوز توسط مدیر تنظیم نشده است.',503);
        $count=$pdo->prepare('SELECT COUNT(*) FROM business_quotes WHERE owner_phone=:phone AND created_at>:cutoff');$count->execute([':phone'=>$user['phone'],':cutoff'=>time()-3600]);
        if ((int)$count->fetchColumn()>=15) eplakJsonError('تعداد درخواست‌ها زیاد است؛ بعداً تلاش کنید.',429);
        $id=bin2hex(random_bytes(24)); $pdo->beginTransaction();
        $q=$pdo->prepare('INSERT INTO business_quotes (quote_id,owner_phone,amount_toman,duration_days,payment_instructions,created_at,consumed) VALUES (:id,:phone,:amount,:days,:instructions,:created,0)');
        $q->execute([':id'=>$id,':phone'=>$user['phone'],':amount'=>$amount,':days'=>$days,':instructions'=>$instructions,':created'=>time()]);
        $q=$pdo->prepare('INSERT INTO business_quote_tiers (quote_id,tier,section) VALUES (:id,:tier,:section)');$q->execute([':id'=>$id,':tier'=>$tier,':section'=>$section]);$pdo->commit();
        eplakJson(['success'=>true,'quote_id'=>$id,'tier'=>$tier,'section'=>$section,'amount_toman'=>$amount,'duration_days'=>$days,'instructions'=>$instructions,'categories'=>eplakBusinessCategories()]);
    }
    if ($method === 'POST' && $action === 'submit') {
        $user=eplakUserAuthRequire($pdo);
        if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 6000000) eplakJsonError('حجم درخواست بیش از حد مجاز است.',413);
        $input=eplakReadJsonBody();
        $requestId=$input['request_id'] ?? '';
        if (!is_string($requestId) || !preg_match('/^[a-f0-9]{32}$/D', $requestId)) eplakJsonError('شناسه درخواست معتبر نیست.',400);
        $prior=$pdo->prepare('SELECT listing_id FROM business_request_keys WHERE request_key=:key AND owner_phone=:phone');
        $prior->execute([':key'=>$requestId,':phone'=>$user['phone']]);
        if ($existing=$prior->fetchColumn()) eplakJson(['success'=>true,'id'=>(int)$existing,'message'=>'درخواست قبلاً ثبت شده و در انتظار بررسی است.']);
        $recent=$pdo->prepare('SELECT COUNT(*) FROM business_listings WHERE owner_phone=:phone AND created_at>:cutoff');
        $recent->execute([':phone'=>$user['phone'],':cutoff'=>time()-3600]);
        if ((int)$recent->fetchColumn() >= 5) eplakJsonError('تعداد درخواست‌ها بیش از حد مجاز است؛ بعداً دوباره تلاش کنید.',429);
        $quoteId=$input['quote_id'] ?? '';
        if (!is_string($quoteId) || !preg_match('/^[a-f0-9]{48}$/D',$quoteId)) eplakJsonError('اطلاعات اشتراک معتبر نیست.',400);
        $q=$pdo->prepare("SELECT q.amount_toman,q.duration_days,q.payment_instructions,COALESCE(t.tier,'normal') AS tier,t.section AS quote_section FROM business_quotes q LEFT JOIN business_quote_tiers t ON t.quote_id=q.quote_id WHERE q.quote_id=:id AND q.owner_phone=:phone AND q.consumed=0");
        $q->execute([':id'=>$quoteId,':phone'=>$user['phone']]); $quote=$q->fetch(PDO::FETCH_ASSOC);
        if (!$quote) eplakJsonError('درخواست اشتراک معتبر نیست یا قبلاً استفاده شده است.',409);
        $amount=(int)$quote['amount_toman']; $days=(int)$quote['duration_days']; $instructions=(string)$quote['payment_instructions'];
        $v=eplakBusinessValidateListing($input); if (($quote['quote_section'] ?? null) !== null && ($input['section'] ?? '') !== $quote['quote_section']) eplakJsonError('بخش آگهی با طرح انتخاب‌شده همخوانی ندارد.',400); if (!$v['ok']) eplakJsonError('مشخصات فروشگاه یا موقعیت نامعتبر است.',400);
        $receipt=trim(is_string($input['receipt_reference'] ?? null)?$input['receipt_reference']:'');
        if ($receipt==='' || mb_strlen($receipt,'UTF-8')>150) eplakJsonError('شماره پیگیری پرداخت الزامی است.',400);
        $photo=eplakBusinessDecodePhoto($input['photo'] ?? null); if (!$photo) eplakJsonError('یک عکس معتبر JPEG، PNG یا WebP تا ۲ مگابایت انتخاب کنید.',400);
        $receiptImage=eplakBusinessDecodePhoto($input['receipt_photo'] ?? null); if (!$receiptImage) eplakJsonError('تصویر رسید معتبر تا ۲ مگابایت انتخاب کنید.',400);
        $data=$v['values']; $now=time(); $pdo->beginTransaction();
        $q=$pdo->prepare('UPDATE business_quotes SET consumed=1 WHERE quote_id=:id AND owner_phone=:phone AND consumed=0'); $q->execute([':id'=>$quoteId,':phone'=>$user['phone']]); if ($q->rowCount()!==1) throw new RuntimeException('quote already used');
        $q=$pdo->prepare("INSERT INTO business_listings (owner_phone,title,category,description,address,contact_phone,latitude,longitude,section,review_status,review_note,created_at,updated_at) VALUES (:phone,:title,:category,:description,:address,:contact_phone,:latitude,:longitude,:section,'pending','',:created,:updated)");
        $q->execute([':phone'=>$user['phone'],':title'=>$data['title'],':category'=>$data['category'],':description'=>$data['description'],':address'=>$data['address'],':contact_phone'=>$data['contact_phone'],':latitude'=>$data['latitude'],':longitude'=>$data['longitude'],':section'=>$data['section'],':created'=>$now,':updated'=>$now]);
        $id=(int)$pdo->lastInsertId();
        $q=$pdo->prepare('INSERT INTO business_request_keys (request_key,owner_phone,listing_id,created_at) VALUES (:key,:phone,:id,:created)');
        $q->execute([':key'=>$requestId,':phone'=>$user['phone'],':id'=>$id,':created'=>$now]);
        $q=$pdo->prepare('INSERT INTO business_images (listing_id,mime,data) VALUES (:id,:mime,:data)'); $q->bindValue(':id',$id,PDO::PARAM_INT);$q->bindValue(':mime',$photo['mime']);$q->bindValue(':data',$photo['data'],PDO::PARAM_LOB);$q->execute();
        $q=$pdo->prepare("INSERT INTO business_subscriptions (listing_id,owner_phone,amount_toman,duration_days,payment_instructions,receipt_reference,payment_status,created_at,updated_at) VALUES (:id,:phone,:amount,:days,:instructions,:receipt,'pending',:created,:updated)");
        $q->execute([':id'=>$id,':phone'=>$user['phone'],':amount'=>$amount,':days'=>$days,':instructions'=>$instructions,':receipt'=>$receipt,':created'=>$now,':updated'=>$now]);
        $subscriptionId=(int)$pdo->lastInsertId();
        $q=$pdo->prepare('INSERT INTO business_subscription_tiers (subscription_id,tier) VALUES (:id,:tier)');$q->execute([':id'=>$subscriptionId,':tier'=>$quote['tier']]);
        $q=$pdo->prepare('INSERT INTO business_receipts (subscription_id,mime,data) VALUES (:id,:mime,:data)'); $q->bindValue(':id',$subscriptionId,PDO::PARAM_INT); $q->bindValue(':mime',$receiptImage['mime']); $q->bindValue(':data',$receiptImage['data'],PDO::PARAM_LOB); $q->execute();
        $pdo->commit(); eplakJson(['success'=>true,'id'=>$id,'message'=>'درخواست و شماره پیگیری ثبت شد؛ در انتظار بررسی مدیر است.']);
    }
    eplakJsonError('درخواست نامعتبر است.',405);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('business api: '.$e->getMessage()); eplakJsonError('خطا در سرویس کسب‌وکار؛ دوباره تلاش کنید.',500);
}
