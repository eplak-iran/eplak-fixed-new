/* Isolated business directory; public data is provided by the server only. */
(function () {
  'use strict';
  const titles = { biz_showcase:'ویترین اصناف ورامین', biz_ads:'آگهی‌های ویژه', biz_license:'جستجوی مشاغل', biz_market:'بازارچه ورامین' };
  const sections = { biz_showcase:'showcase', biz_ads:'ads', biz_market:'market' };
  const escape = value => String(value == null ? '' : value).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const api = () => window.eplakApiBase() + '/business.php';
  let current = 'biz_showcase', listings = [], submitting = false, page = 1, requestSeq = 0, searchTimer = null;
  const box = () => document.getElementById('businessDirectory');
  let locationMap = null;
  function clearLocationMap() { if (locationMap) { locationMap.destroy(); locationMap = null; } }
  window.addEventListener('eplak-screen-shown', event => { if (event.detail && event.detail.id !== 'screen-business-directory') clearLocationMap(); });
  async function request(action, opts) {
    const response = await window.eplakAuthFetch(api() + '?action=' + action, opts || {});
    const result = await response.json();
    if (!response.ok || !result.success) throw new Error(result.error || 'خطا در ارتباط با سرور');
    return result;
  }
  const themes = {
    biz_showcase:{image:'showcase',label:'ویترین شهر',text:'فروشگاه‌های شهر را تماشا کنید و با محصولات و خدماتشان آشنا شوید.',action:'ثبت فروشگاه',title:'ویترین فروشگاه‌ها'},
    biz_ads:{image:'ads',label:'دیده شوید',text:'آگهی‌های ویژه ورامین؛ پیشنهادها و خدمات نزدیک شما.',action:'ثبت آگهی',title:'تازه‌های آگهی'},
    biz_license:{image:'search',label:'کاوش در شهر',text:'نام، نشانی یا عنوان شغلی را جست‌وجو کنید و کسب‌وکار مورد نظر را بیابید.',action:'ثبت کسب‌وکار',title:'جست‌وجوی مشاغل'},
    biz_market:{image:'market',label:'خرید از همسایه',text:'محصولات و فروشنده‌های بازارچه محلی را کشف کنید.',action:'ثبت در بازارچه',title:'بازارچه شهر'}
  };
  function heading() {
    const t=themes[current];
    return '<section class="biz-hero biz-hero-'+t.image+'">' +
      '<div class="biz-hero-art"><img class="biz-hero-image" src="assets/img/business/'+t.image+'.jpg?v=2" alt=""><span class="biz-hero-art-overlay" aria-hidden="true"></span><span class="biz-eyebrow"><span aria-hidden="true">✦</span> '+t.label+'</span></div>' +
      '<div class="biz-hero-content"><span class="biz-hero-kicker">کسب‌وکارهای ورامین <span aria-hidden="true">✧</span></span><h2>'+escape(titles[current])+'</h2><p>'+t.text+'</p>' +
      '<div class="biz-hero-actions"><button type="button" class="biz-btn biz-btn-primary" id="businessNew">＋ '+t.action+'</button><button type="button" class="biz-btn biz-btn-soft" id="businessMine">آگهی‌های من <svg class="biz-action-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="3" width="16" height="18" rx="3"/><path d="M8 8h8M8 12h8M8 16h5"/></svg></button></div></div></section>';
  }
  function wireTop() {
    document.getElementById('businessNew').onclick = () => current==='biz_ads' ? choosePlan() : showForm('normal');
    document.getElementById('businessMine').onclick = showMine;
  }
  function renderList() {
    const term = (document.getElementById('businessSearch')?.value || '').trim().toLowerCase();
    const selected = sections[current];
    const rows = listings.filter(x => (!selected || x.section === selected) && (!term || [x.title,x.category,x.address].some(v=>String(v||'').toLowerCase().includes(term))));
    document.getElementById('businessResults').innerHTML = rows.length ? rows.map(x => {
      const id = Number(x.id), lat=Number(x.latitude), lng=Number(x.longitude);
      const map = Number.isFinite(lat) && Number.isFinite(lng) ? 'https://www.openstreetmap.org/?mlat='+lat+'&mlon='+lng+'#map=17/'+lat+'/'+lng : '';
      const tel = String(x.contact_phone||'').replace(/[^+0-9]/g,'');
      const tier=['cip','vip'].includes(x.tier) && x.section==='ads' ? x.tier : 'normal';
      return '<article class="biz-card biz-tier-'+tier+'"><img class="biz-card-img" alt="تصویر '+escape(x.title)+'" loading="lazy" src="'+escape(api()+'?action=image&id='+id)+'"><div class="biz-card-body"><div class="biz-card-meta"><span class="biz-badge">'+escape(x.category)+'</span>'+(tier!=='normal'?'<span class="biz-tier-label">'+tier.toUpperCase()+'</span>':'')+'<span class="biz-muted">ورامین</span></div><h3>'+escape(x.title)+'</h3><p>⌖ &nbsp;'+escape(x.address)+'</p><p style="white-space:pre-line">'+escape(x.description)+'</p><div class="biz-card-links">'+(tel?'<a class="biz-link" dir="ltr" href="tel:'+escape(tel)+'">☎ &nbsp;'+escape(x.contact_phone)+'</a>':'')+(map?'<a class="biz-link" target="_blank" rel="noopener noreferrer" href="'+escape(map)+'">⌖ &nbsp;نمایش روی نقشه</a>':'')+'</div></div></article>';

    }).join('') : '<div class="biz-empty">هنوز موردی پیدا نشد.<br>عبارت دیگری را جستجو کنید.</div>';
  }
  async function loadPage() {
    const results=document.getElementById('businessResults'), search=document.getElementById('businessSearch'); if(!results||!search)return;
    const seq=++requestSeq, term=search.value.trim(); results.textContent='در حال دریافت…';
    try { const data=await request('list&page='+page+'&section='+encodeURIComponent(sections[current]||'')+'&q='+encodeURIComponent(term)); if(seq!==requestSeq||!document.getElementById('businessResults'))return; listings=data.listings||[]; renderList(); const nav=document.getElementById('businessPaging'); if(nav){nav.innerHTML='<button id="businessPrevious" '+(page<=1?'disabled':'')+'>قبلی</button> <span>صفحه '+page+'</span> <button id="businessNext" '+(!data.has_more?'disabled':'')+'>بعدی</button>';document.getElementById('businessPrevious').onclick=()=>{page--;loadPage();};document.getElementById('businessNext').onclick=()=>{page++;loadPage();};} }
    catch(e){if(seq===requestSeq&&document.getElementById('businessResults'))document.getElementById('businessResults').textContent='دریافت آگهی‌ها انجام نشد؛ اتصال اینترنت را بررسی کنید.';}
  }
  async function open(id) {
    clearLocationMap();
    current = titles[id] ? id : 'biz_showcase';
    document.getElementById('businessPageTitle').textContent=titles[current];
    window.showScreen('screen-business-directory');
    page=1; requestSeq++;
    box().className='biz-section biz-section-'+themes[current].image;
    box().innerHTML = heading()+'<div class="biz-toolbar"><div class="biz-toolbar-title"><h3>'+themes[current].title+'</h3><span class="biz-muted">برای شهرِ ما</span></div><label class="biz-search"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m16 16 4 4"/></svg><input id="businessSearch" maxlength="100" aria-label="جستجوی مشاغل" placeholder="نام فروشگاه، عنوان شغلی یا نشانی"></label></div><div id="businessResults" class="biz-list">در حال دریافت…</div><nav id="businessPaging" class="biz-paging" aria-label="صفحه‌بندی"></nav>';
    wireTop(); document.getElementById('businessSearch').addEventListener('input',()=>{clearTimeout(searchTimer);requestSeq++;page=1;searchTimer=setTimeout(loadPage,250);});
    await loadPage();
  }
  async function showMine() {
    clearLocationMap();
    box().innerHTML='<section class="biz-panel"><div class="biz-panel-heading"><span class="biz-panel-icon">📋</span><div><h2>آگهی‌های من</h2><p class="biz-muted">وضعیت درخواست‌های ثبت‌شده</p></div></div><div class="biz-status" id="businessMineResult">در حال دریافت…</div><button class="biz-btn biz-back" id="businessBack">بازگشت</button></section>';
    document.getElementById('businessBack').onclick=()=>open(current);
    try {
      const data=await request('mine'); const el=document.getElementById('businessMineResult'); if(!el)return;
      const statuses={pending:'در انتظار بررسی',approved:'تأیید شده',rejected:'رد شده',awaiting_receipt:'در انتظار رسید',hidden:'پنهان شده'};
      el.innerHTML=(data.listings||[]).map(x=>'<span style="display:block;margin:10px 0">'+escape(x.title)+' — '+escape(statuses[x.review_status]||x.review_status)+' / '+escape(statuses[x.payment_status]||x.payment_status)+(x.review_note?' — '+escape(x.review_note):'')+(x.expires_at?' — پایان اشتراک: '+escape(new Date(Number(x.expires_at)*1000).toLocaleDateString('fa-IR')):'')+'</span>').join('') || 'هنوز آگهی ثبت نکرده‌اید.';
    } catch(e) { const el=document.getElementById('businessMineResult'); if(el)el.textContent=e.message; }
  }
  async function choosePlan() {
    clearLocationMap();
    box().innerHTML='<section class="biz-panel"><h2>انتخاب مدل آگهی</h2><p class="biz-muted">مدل نمایش آگهی خود را انتخاب کنید.</p><div id="businessPlans" class="biz-plans">در حال دریافت طرح‌ها…</div><button type="button" class="biz-btn biz-back" id="businessBack">بازگشت</button></section>';
    document.getElementById('businessBack').onclick=()=>open(current);
    try {
      const data=await request('plans');const el=document.getElementById('businessPlans');if(!el)return;
      const descriptions={vip:'نمایش برجسته و اولویت بالاتر',cip:'بزرگ‌ترین کادر و بالاترین اولویت نمایش'};
      el.innerHTML=['cip','vip'].map(t=>{const p=data.plans[t];return '<button type="button" class="biz-plan biz-plan-'+t+'" data-tier="'+t+'" '+(!p.enabled?'disabled':'')+'><strong>'+escape(p.name)+'</strong><span>'+descriptions[t]+'</span><small>'+(p.enabled?Number(p.amount_toman).toLocaleString('fa-IR')+' تومان · '+Number(p.duration_days).toLocaleString('fa-IR')+' روز':'هنوز تنظیم نشده')+'</small></button>';}).join('');
      el.querySelectorAll('[data-tier]').forEach(button=>button.onclick=()=>showForm(button.dataset.tier));
    } catch(e) { const el=document.getElementById('businessPlans'); if(el)el.textContent='دریافت طرح‌ها انجام نشد.'; }
  }
  async function showForm(tier) {
    clearLocationMap();
    box().innerHTML='<section class="biz-panel"><div class="biz-panel-heading"><span class="biz-panel-icon">🏪</span><div><h2>ثبت فروشگاه</h2><p class="biz-muted">کسب‌وکارتان را به شهر معرفی کنید</p></div></div><div id="businessConfig" class="biz-status">در حال دریافت اطلاعات…</div><div id="businessFormWrap"></div><button type="button" class="biz-btn biz-back" id="businessBack">بازگشت به کسب‌وکارها</button></section>';
    document.getElementById('businessBack').onclick=()=>open(current);
    if (!window.eplakAuthToken || !window.eplakAuthToken()) { document.getElementById('businessConfig').textContent='برای ثبت آگهی ابتدا با شماره همراه وارد حساب شوید.'; return; }
    try {
      const settings=await request('quote',{method:'POST',headers:{'Content-Type':'text/plain;charset=UTF-8'},body:JSON.stringify({tier:tier||'normal',section:sections[current]||'showcase'})}); const config=document.getElementById('businessConfig'); const wrap=document.getElementById('businessFormWrap'); if(!config||!wrap)return;
      const categories = settings.categories && typeof settings.categories === 'object' ? settings.categories : {};
      const options = Object.entries(categories).map(([group, items]) => Array.isArray(items) ? '<optgroup label="'+escape(group)+'">'+items.map(item=>'<option value="'+escape(item)+'">'+escape(item)+'</option>').join('')+'</optgroup>' : '').join('');
      if (!options) { config.textContent='فهرست عنوان‌های شغلی در دسترس نیست؛ بعداً دوباره تلاش کنید.'; return; }
      config.innerHTML='<div class="biz-price"><span>'+Number(settings.duration_days).toLocaleString('fa-IR')+' روز</span><span>'+Number(settings.amount_toman).toLocaleString('fa-IR')+' تومان</span><span>بررسی مدیر</span></div>';
      wrap.innerHTML='<form id="businessForm" class="biz-form"><div class="biz-step"><span>۱</span> اطلاعات فروشگاه</div><input type="hidden" name="section"><label class="biz-field">نام فروشگاه<input name="title" maxlength="180" placeholder="نام کسب‌وکار شما" required></label><label class="biz-field">عنوان شغلی<select name="category" required><option value="">عنوان شغلی را انتخاب کنید</option>'+options+'</select></label><label class="biz-field">معرفی کوتاه<textarea name="description" maxlength="2000" placeholder="محصولات یا خدمات خود را معرفی کنید" required></textarea></label><label class="biz-field">شماره تماس<input name="contact_phone" inputmode="tel" maxlength="30" placeholder="شماره پاسخ‌گویی" required></label><div class="biz-step"><span>۲</span> نشانی و تصویر</div><label class="biz-field">نشانی فروشگاه<input name="address" maxlength="500" placeholder="خیابان، کوچه، پلاک" required></label><p class="biz-muted">موقعیت فروشگاه را با مکان‌یاب یا روی نقشه مشخص کنید.</p><div class="biz-location-actions"><button class="biz-btn biz-location-btn" type="button" id="businessGps">⌖ موقعیت فعلی</button><button class="biz-btn biz-location-btn" type="button" id="businessMapToggle">▧ انتخاب از نقشه</button></div><div id="businessMapArea" hidden><p class="biz-muted">نقشه را جابه‌جا کنید تا نشانگر روی فروشگاه قرار بگیرد.</p><div id="businessMap" class="biz-map" aria-label="نقشه انتخاب موقعیت فروشگاه"></div><button class="biz-btn biz-location-btn" type="button" id="businessMapConfirm">تأیید موقعیت روی نقشه</button></div><p id="businessLocationStatus" class="biz-muted" role="status">هنوز موقعیتی انتخاب نشده است.</p><input name="latitude" type="hidden"><input name="longitude" type="hidden"><label class="biz-field biz-file">عکس فروشگاه <span class="biz-muted">JPG، PNG یا WebP · حداکثر ۲ مگابایت</span><input name="photo" type="file" accept="image/jpeg,image/png,image/webp" required></label><div class="biz-step"><span>۳</span> اطلاعات پرداخت</div><div class="biz-payment" id="businessPaymentInfo"></div><label class="biz-field biz-file">تصویر رسید <span class="biz-muted">حداکثر ۲ مگابایت</span><input name="receipt_photo" type="file" accept="image/jpeg,image/png,image/webp" required></label><label class="biz-field">شماره پیگیری واریز<input name="receipt_reference" maxlength="150" placeholder="شماره پیگیری رسید" required></label><button class="biz-btn biz-submit" type="submit">ارسال درخواست برای بررسی <svg class="biz-action-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21 3-8 18-2.5-7.5L3 11 21 3Z"/><path d="m21 3-10.5 10.5"/></svg></button><p class="biz-status" id="businessSubmitMessage" role="status"></p></form>';
      const paymentInfo=document.getElementById('businessPaymentInfo'); paymentInfo.textContent=settings.instructions || ''; paymentInfo.hidden=!settings.instructions;
      const form=document.getElementById('businessForm'); form.elements.section.value=sections[current]||'showcase';
      if (!window.crypto || !window.crypto.getRandomValues) { document.getElementById('businessSubmitMessage').textContent='مرورگر از ثبت امن پشتیبانی نمی‌کند.'; form.querySelector('[type=submit]').disabled=true; return; }
      let requestId=Array.from(window.crypto.getRandomValues(new Uint8Array(16)), b=>b.toString(16).padStart(2,'0')).join('');
      const locationStatus=document.getElementById('businessLocationStatus');
      const saveLocation=(lat,lng)=>{form.elements.latitude.value=String(lat);form.elements.longitude.value=String(lng);locationStatus.textContent='موقعیت فروشگاه انتخاب شد.';};
      const clearLocation=()=>{form.elements.latitude.value='';form.elements.longitude.value='';locationStatus.textContent='برای ثبت موقعیت جدید، دوباره آن را تأیید کنید.';};
      document.getElementById('businessMapToggle').onclick=()=>{
        const area=document.getElementById('businessMapArea');area.hidden=!area.hidden;
        if (area.hidden || locationMap) { if (!area.hidden && locationMap) locationMap.refresh(); return; }
        if (!window.EplakMap || typeof window.EplakMap.create!=='function') { locationStatus.textContent='نقشه در دسترس نیست؛ از موقعیت فعلی استفاده کنید.';return; }
        const lat=Number(form.elements.latitude.value), lng=Number(form.elements.longitude.value);
        const hasLocation=form.elements.latitude.value!=='' && form.elements.longitude.value!=='';
        locationMap=window.EplakMap.create(document.getElementById('businessMap'),{lat:hasLocation?lat:35.3242,lng:hasLocation?lng:51.6455,zoom:16,draggable:true,onChange:pos=>{
          if (form.elements.latitude.value!=='' && (Math.abs(Number(form.elements.latitude.value)-pos.lat)>0.000001 || Math.abs(Number(form.elements.longitude.value)-pos.lng)>0.000001)) clearLocation();
        }});
      };
      document.getElementById('businessMapConfirm').onclick=()=>{
        if (!locationMap || !locationMap.tileStatus().loaded) { locationStatus.textContent='نقشه هنوز بارگذاری نشده است؛ دوباره تلاش کنید یا از موقعیت فعلی استفاده کنید.'; return; }
        const pos=locationMap.getPosition(); if (!Number.isFinite(pos.lat)||!Number.isFinite(pos.lng)) return;
        saveLocation(pos.lat,pos.lng);document.getElementById('businessMapArea').hidden=true;
      };
      document.getElementById('businessGps').onclick=()=>{
        if (!navigator.geolocation) { locationStatus.textContent='موقعیت‌یابی در دسترس نیست؛ از نقشه استفاده کنید.';return; }
        locationStatus.textContent='در حال دریافت موقعیت…';
        navigator.geolocation.getCurrentPosition(p=>{if (!form.isConnected)return;const lat=p.coords.latitude,lng=p.coords.longitude;if(locationMap)locationMap.setPosition(lat,lng);saveLocation(lat,lng);},()=>{if(form.isConnected)locationStatus.textContent='دریافت موقعیت انجام نشد؛ از نقشه استفاده کنید.';},{enableHighAccuracy:true,timeout:15000});
      };
      form.onsubmit=async ev=>{ev.preventDefault();if(submitting)return;const message=document.getElementById('businessSubmitMessage');if(form.elements.latitude.value===''||form.elements.longitude.value===''){message.textContent='لطفاً موقعیت فروشگاه را انتخاب کنید.';return;}const file=form.elements.photo.files[0],receipt=form.elements.receipt_photo.files[0];if(!file||!receipt||file.size>2*1024*1024||receipt.size>2*1024*1024){message.textContent='عکس فروشگاه و رسید باید هر کدام حداکثر ۲ مگابایت باشند.';return;}submitting=true;form.querySelector('[type=submit]').disabled=true;try {const photo=await new Promise((resolve,reject)=>{const r=new FileReader();r.onload=()=>resolve(r.result);r.onerror=reject;r.readAsDataURL(file);});const receiptPhoto=await new Promise((resolve,reject)=>{const r=new FileReader();r.onload=()=>resolve(r.result);r.onerror=reject;r.readAsDataURL(receipt);});const data=Object.fromEntries(new FormData(form).entries());data.photo=photo;data.receipt_photo=receiptPhoto;data.request_id=requestId;data.quote_id=settings.quote_id;const result=await request('submit',{method:'POST',headers:{'Content-Type':'text/plain;charset=UTF-8'},body:JSON.stringify(data)});message.textContent=result.message;form.reset();clearLocationMap();locationStatus.textContent='هنوز موقعیتی انتخاب نشده است.';form.dataset.complete='true';}catch(e){message.textContent=e.message||'ارسال انجام نشد.';}finally{submitting=false;form.querySelector('[type=submit]').disabled=form.dataset.complete==='true';}};
    } catch(e){const el=document.getElementById('businessConfig');if(el)el.textContent=e.message||'دریافت شرایط اشتراک انجام نشد.';}
  }
  window.openBusinessDirectory=open;
})();
