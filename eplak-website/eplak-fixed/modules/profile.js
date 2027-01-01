/* modules/profile.js — پروفایل کاربر، تنظیمات و علاقه‌مندی‌ها */

  /* =========================================================
     Favorites (علاقه‌مندی‌ها)
  ========================================================= */
  /* آیکون خدمت از پک آیکون حرفه‌ای (یک‌دست با کل اپ) */
  function serviceIcon(icon, size) {
    if (window.EplakIcons && typeof window.EplakIcons.get === 'function') {
      return window.EplakIcons.get(icon || 'services', { size: size || 20 });
    }
    return icon || '';
  }

  function getServiceCatalog() {
    const isEn = (window.i18n && typeof window.i18n.getLanguage === 'function')
      ? window.i18n.getLanguage() === 'en'
      : (window.i18n && window.i18n.currentLang === 'en');
    return (isEn && window.allServices_EN) ? window.allServices_EN : (window.allServices || (typeof allServices !== 'undefined' ? allServices : []));
  }

  function renderFavorites() {
    const grid = document.getElementById('favoritesGridWrap');
    const empty = document.getElementById('favoritesEmptyState');
    if (!grid || !empty) return;

    const isEn = (window.i18n && typeof window.i18n.getLanguage === 'function')
      ? window.i18n.getLanguage() === 'en'
      : (window.i18n && window.i18n.currentLang === 'en');

    const sourceServices = getServiceCatalog();
    const favs = sourceServices.filter(s => Array.isArray(favoriteIds) && favoriteIds.includes(s.id));

    if (favs.length === 0) {
      grid.style.display = 'none';
      empty.style.display = 'block';
    } else {
      grid.style.display = 'grid';
      empty.style.display = 'none';

      let cardsHtml = favs.map(s => {
        let clickAttr = '';
        if (s.serviceId && typeof openServiceDetail === 'function') {
          clickAttr = `openServiceDetail('${s.serviceId}')`;
        } else if (s.action === 'openMayorMeetingModal' && typeof openMayorMeetingModal === 'function') {
          clickAttr = `openMayorMeetingModal()`;
        } else if (s.screen) {
          clickAttr = `showScreen('${s.screen}')`;
        } else {
          clickAttr = `showScreen('screen-services')`;
        }

        return `
          <div class="service-card fav-card-item" style="position:relative; cursor:pointer;" onclick="${clickAttr}">
            <button type="button" class="fav-heart-btn" onclick="event.stopPropagation(); toggleFavorite('${s.id}')" aria-label="${isEn ? 'Remove from favorites' : 'حذف از علاقه‌مندی‌ها'}" title="${isEn ? 'Remove' : 'حذف'}">
              <svg viewBox="0 0 24 24" fill="currentColor" stroke="none" style="width:15px;height:15px;">
                <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
              </svg>
            </button>
            <div style="display:flex; flex-direction:column; align-items:center; gap:8px; width:100%;">
              <div class="service-icon" style="background:${s.bg || 'rgba(0,201,167,0.15)'};">${serviceIcon(s.icon, 22)}</div>
              <div style="text-align:center; padding:0 4px;">
                <h3 style="font-size:13px; font-weight:800; margin-bottom:4px; line-height:1.3;">${escapeHtml(s.title)}</h3>
                <p style="font-size:11px; color:var(--text-muted); line-height:1.4;">${escapeHtml(s.sub)}</p>
              </div>
            </div>
          </div>
        `;
      }).join('');

      // کارت تعاملی افزودن خدمت جدید در انتهای گرید
      cardsHtml += `
        <div class="service-card add-fav-trigger-card" onclick="openAddFavoritesModal()" style="display:flex; flex-direction:column; align-items:center; justify-content:center; gap:8px; border:2px dashed rgba(0,201,167,0.38); background:rgba(0,201,167,0.04); cursor:pointer; min-height:100px;">
          <div style="width:38px; height:38px; border-radius:50%; background:rgba(0,201,167,0.15); display:grid; place-items:center; color:var(--teal);">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" style="width:18px;height:18px;"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
          </div>
          <span style="font-size:12.5px; font-weight:800; color:var(--teal);">${isEn ? '+ Add Service' : '+ افزودن خدمت'}</span>
        </div>
      `;

      grid.innerHTML = cardsHtml;
    }
  }

  function toggleFavorite(id) {
    if (!Array.isArray(favoriteIds)) favoriteIds = [];
    const idx = favoriteIds.indexOf(id);
    let added = false;
    if (idx !== -1) {
      favoriteIds.splice(idx, 1);
      added = false;
    } else {
      favoriteIds.push(id);
      added = true;
    }

    if (typeof saveFavorites === 'function') saveFavorites();
    renderFavorites();

    if (window.soundManager && typeof window.soundManager.playTick === 'function') {
      window.soundManager.playTick();
    }

    const isEn = (window.i18n && typeof window.i18n.getLanguage === 'function')
      ? window.i18n.getLanguage() === 'en'
      : (window.i18n && window.i18n.currentLang === 'en');

    showToast(added
      ? (isEn ? 'Added to favorites' : 'به علاقه‌مندی‌ها افزوده شد')
      : (isEn ? 'Removed from favorites' : 'از علاقه‌مندی‌ها حذف شد')
    );

    updateModalItemState(id, added);
    return added;
  }

  function openAddFavoritesModal() {
    const modal = document.getElementById('addFavoritesModal');
    if (!modal) return;
    modal.classList.add('active');
    const isEn = (window.i18n && typeof window.i18n.getLanguage === 'function')
      ? window.i18n.getLanguage() === 'en'
      : (window.i18n && window.i18n.currentLang === 'en');
    const confirmText = document.getElementById('favModalConfirmText');
    if (confirmText) {
      confirmText.textContent = isEn ? 'Confirm & Close' : 'تأیید و بستن';
    }
    const input = document.getElementById('favSearchInput');
    if (input) {
      input.value = '';
      setTimeout(function() { input.focus(); }, 250);
    }
    renderAddFavoritesList('');
  }

  function closeAddFavoritesModal(e) {
    if (e && e.target && e.target.closest && e.target.closest('.modal-sheet') && !e.target.closest('.modal-sheet-close') && !e.target.closest('.btn-teal') && !e.target.closest('.btn-primary')) {
      return;
    }
    const modal = document.getElementById('addFavoritesModal');
    if (!modal) return;
    modal.classList.remove('active');
    renderFavorites();
  }

  function renderAddFavoritesList(filterText) {
    const listWrap = document.getElementById('addFavoritesList');
    if (!listWrap) return;
    const isEn = (window.i18n && typeof window.i18n.getLanguage === 'function')
      ? window.i18n.getLanguage() === 'en'
      : (window.i18n && window.i18n.currentLang === 'en');

    const sourceServices = getServiceCatalog();
    const q = (filterText || '').trim().toLowerCase();

    const filtered = sourceServices.filter(s => {
      if (!q) return true;
      return (s.title && s.title.toLowerCase().includes(q)) ||
             (s.sub && s.sub.toLowerCase().includes(q)) ||
             (s.group && s.group.toLowerCase().includes(q));
    });

    if (filtered.length === 0) {
      listWrap.innerHTML = `
        <div style="text-align:center; padding:32px 14px; color:var(--text-muted); font-size:13px; background:rgba(255,255,255,0.03); border-radius:14px;">
          ${isEn ? 'No services found matching your search' : 'هیچ خدمتی با این عبارت پیدا نشد'}
        </div>
      `;
      return;
    }

    listWrap.innerHTML = filtered.map(s => {
      const isFav = Array.isArray(favoriteIds) && favoriteIds.includes(s.id);
      return `
        <div class="fav-picker-item ${isFav ? 'is-fav' : ''}" data-service-id="${s.id}" onclick="toggleFavorite('${s.id}')">
          <div style="display:flex; align-items:center; gap:12px; min-width:0;">
            <div class="fav-picker-icon" style="background:${s.bg || 'rgba(0,201,167,0.15)'};">${serviceIcon(s.icon, 20)}</div>
            <div style="min-width:0;">
              <div class="fav-picker-title">${escapeHtml(s.title)}</div>
              <div class="fav-picker-sub">${escapeHtml(s.sub)}</div>
            </div>
          </div>
          <button type="button" class="fav-picker-toggle-btn ${isFav ? 'active' : ''}">
            ${isFav
              ? `<span style="display:inline-flex; align-items:center; gap:4px; font-weight:800; font-size:11.5px; color:#f43f5e;"><svg viewBox="0 0 24 24" fill="currentColor" stroke="none" style="width:13px;height:13px;"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>${isEn ? 'Saved' : 'نشان‌شده'}</span>`
              : `<span style="display:inline-flex; align-items:center; gap:4px; font-weight:800; font-size:11.5px; color:var(--teal);"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="width:13px;height:13px;"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>${isEn ? 'Add' : 'افزودن'}</span>`
            }
          </button>
        </div>
      `;
    }).join('');
  }

  function updateModalItemState(id, isFav) {
    const listWrap = document.getElementById('addFavoritesList');
    if (!listWrap) return;
    const item = listWrap.querySelector(`[data-service-id="${id}"]`);
    if (!item) return;

    const isEn = (window.i18n && typeof window.i18n.getLanguage === 'function')
      ? window.i18n.getLanguage() === 'en'
      : (window.i18n && window.i18n.currentLang === 'en');

    item.classList.toggle('is-fav', isFav);
    const btn = item.querySelector('.fav-picker-toggle-btn');
    if (btn) {
      btn.classList.toggle('active', isFav);
      btn.innerHTML = isFav
        ? `<span style="display:inline-flex; align-items:center; gap:4px; font-weight:800; font-size:11.5px; color:#f43f5e;"><svg viewBox="0 0 24 24" fill="currentColor" stroke="none" style="width:13px;height:13px;"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>${isEn ? 'Saved' : 'نشان‌شده'}</span>`
        : `<span style="display:inline-flex; align-items:center; gap:4px; font-weight:800; font-size:11.5px; color:var(--teal);"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="width:13px;height:13px;"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>${isEn ? 'Add' : 'افزودن'}</span>`;
    }
  }

  function filterAddFavoritesList(val) {
    renderAddFavoritesList(val);
  }

  window.renderFavorites = renderFavorites;
  window.toggleFavorite = toggleFavorite;
  window.openAddFavoritesModal = openAddFavoritesModal;
  window.closeAddFavoritesModal = closeAddFavoritesModal;
  window.filterAddFavoritesList = filterAddFavoritesList;
  window.renderAddFavoritesList = renderAddFavoritesList;


/* =========================================================
   Profile Settings
========================================================= */
  function toggleProfileDarkMode(el) {
    el.classList.toggle('on');
    if (window.soundManager && typeof window.soundManager.playTick === 'function') {
      window.soundManager.playTick();
    }
    applyTheme(!el.classList.contains('on'));
  }

  function toggleProfileSound(el) {
    if (!window.soundManager) return;
    const newState = window.soundManager.toggleSound();
    el.classList.toggle('on', newState);
    const isEn = (window.i18n && typeof window.i18n.getLanguage === 'function')
      ? window.i18n.getLanguage() === 'en'
      : (window.i18n && window.i18n.currentLang === 'en');
    showToast(newState
      ? (isEn ? 'Sound effects enabled' : 'افکت‌های صوتی فعال شد')
      : (isEn ? 'Sound effects disabled' : 'افکت‌های صوتی غیرفعال شد'));
  }

  function syncProfileSoundToggle() {
    const el = document.getElementById('profileSoundToggle');
    if (el && window.soundManager) {
      el.classList.toggle('on', window.soundManager.isEnabled());
    }
  }

  document.addEventListener('DOMContentLoaded', syncProfileSoundToggle);
  window.toggleProfileSound = toggleProfileSound;
  window.syncProfileSoundToggle = syncProfileSoundToggle;

  function toggleLanguage(el) {
    if (window.i18n && typeof window.i18n.toggleLanguage === 'function') {
      window.i18n.toggleLanguage();
      return;
    }
    const display = document.getElementById('langValueDisplay');
    const isFa = display ? display.textContent.trim() === 'فارسی' : true;
    if (display) display.textContent = isFa ? 'English' : 'فارسی';
    showToast(isFa ? 'Language changed to English' : 'زبان به فارسی تغییر یافت');
  }

/* =========================================================
   Citizen cards and rewards — server-authoritative points/code
========================================================= */
  const rewardApiUrl = action => {
    const base = typeof window.eplakApiBase === 'function' ? window.eplakApiBase() : 'api';
    return String(base || 'api').replace(/\/+$/, '') + '/rewards.php?action=' + encodeURIComponent(action);
  };

  function rewardIsEnglish() {
    return (window.i18n && typeof window.i18n.getLanguage === 'function')
      ? window.i18n.getLanguage() === 'en'
      : !!(window.i18n && window.i18n.currentLang === 'en');
  }

  function rewardNum(value) {
    const number = Math.max(0, Number(value) || 0);
    return typeof window.toPersianDigits === 'function' ? window.toPersianDigits(String(number)) : String(number);
  }

  function rewardSetText(id, value) {
    const node = document.getElementById(id);
    if (node) node.textContent = value;
  }

  function rewardMessage(message, isError) {
    const node = document.getElementById('citizenRewardsSummary');
    if (!node) return;
    node.textContent = String(message || '');
    node.classList.toggle('is-error', !!isError);
  }

  async function loadCitizenRewards() {
    const card = document.getElementById('citizenRewardsCard');
    if (!card) return;
    const isEn = rewardIsEnglish();
    const button = document.getElementById('citizenRewardsIssue');
    const token = typeof window.eplakAuthToken === 'function' ? window.eplakAuthToken() : '';
    if (!token || typeof window.eplakAuthFetch !== 'function') {
      rewardSetText('citizenRewardsLevel', isEn ? 'Login required' : 'نیاز به ورود');
      rewardMessage(isEn ? 'Sign in to see your earned points and card.' : 'برای دیدن امتیاز و کارت، ابتدا وارد اپ شوید.', false);
      if (button) button.disabled = true;
      return;
    }
    if (button) button.disabled = true;
    rewardMessage(isEn ? 'Checking completed requests…' : 'در حال بررسی درخواست‌های انجام‌شده…', false);
    try {
      const response = await window.eplakAuthFetch(rewardApiUrl('status'), { method: 'GET', cache: 'no-store' });
      const data = await response.json().catch(() => null);
      if (!response.ok || !data || data.success !== true) {
        throw new Error((data && data.error) || (isEn ? 'Could not load reward status.' : 'دریافت وضعیت جوایز ممکن نشد.'));
      }
      const tier = data.tier || {};
      const promotionsNode = document.getElementById('citizenRewardsPromotions');
      if (promotionsNode) {
        promotionsNode.replaceChildren();
        (Array.isArray(data.promotions) ? data.promotions : []).forEach(function (promo) {
          if (!promo || !promo.title || !promo.description) return;
          const item = document.createElement('div');
          item.style.cssText = 'padding:10px 12px;border-radius:12px;background:rgba(0,201,167,.08);border:1px solid rgba(0,201,167,.2);';
          const title = document.createElement('strong');
          title.textContent = String(promo.title);
          title.style.cssText = 'display:block;font-size:13px;';
          const detail = document.createElement('span');
          detail.textContent = String(promo.description);
          detail.style.cssText = 'display:block;margin-top:3px;font-size:12px;color:var(--text-muted);';
          item.append(title, detail);
          if (promo.discount) {
            const badge = document.createElement('span');
            badge.textContent = String(promo.discount);
            badge.style.cssText = 'display:inline-block;margin-top:6px;padding:2px 8px;border-radius:20px;background:rgba(0,201,167,.15);font-size:11px;font-weight:800;color:var(--teal);';
            item.appendChild(badge);
          }
          promotionsNode.appendChild(item);
        });
      }
      const points = Number(data.points) || 0;
      const activeCode = String(data.active_code || '').trim();
      const claimAvailable = data.claim_available !== false;
      const claimedTierName = data.claimed_tier && data.claimed_tier.name ? String(data.claimed_tier.name) : '';
      const codeNode = document.getElementById('citizenRewardsCode');
      const codeBox = document.getElementById('citizenRewardsCodeBox');
      if (codeNode && activeCode) codeNode.textContent = activeCode;
      if (codeBox) codeBox.hidden = !activeCode;
      rewardSetText('citizenRewardsLevel', String(tier.name || (isEn ? 'Current level' : 'سطح فعلی')));
      rewardSetText('citizenRewardsPoints', isEn ? `${points} points` : `${rewardNum(points)} امتیاز`);
      const next = data.next_tier || null;
      rewardSetText('citizenRewardsNext', next
        ? (isEn ? `${Number(data.points_to_next) || 0} to ${next.name}` : `${rewardNum(data.points_to_next)} امتیاز تا ${next.name}`)
        : (isEn ? 'Top level' : 'بالاترین سطح'));
      rewardSetText('citizenRewardsRule', isEn
        ? 'One point is counted for each request with final status “Completed”.'
        : (data.point_rule || 'هر درخواست با وضعیت نهایی «انجام شد» یک امتیاز محسوب می‌شود.'));
      const progress = document.getElementById('citizenRewardsProgress');
      if (progress) progress.hidden = false;
      const fill = document.getElementById('citizenRewardsProgressFill');
      if (fill) {
        const min = Number(tier.min) || 0;
        const nextMin = next ? Number(next.min) : Math.max(Number(tier.max) || 55, points);
        const span = Math.max(1, nextMin - min);
        fill.style.width = (next ? Math.max(0, Math.min(100, ((points - min) / span) * 100)) : 100) + '%';
      }
      rewardMessage(!claimAvailable
        ? (isEn
          ? (next ? `You already received the ${claimedTierName || 'current'} card. Earn points to unlock ${next.name}.` : 'You already received the highest-level card available for this phone.')
          : (next ? `این شماره کارت «${claimedTierName || 'این سطح'}» را قبلاً دریافت کرده است؛ برای بازکردن کارت «${next.name}» امتیاز بیشتری کسب کنید.` : 'این شماره کارت بالاترین سطح را دریافت کرده است.'))
        : (isEn
          ? `Your current reward: ${tier.reward || 'Citizen card'}. Each phone can claim each tier once; higher tiers unlock with more points.`
          : `پاداش این سطح: ${tier.reward || 'کارت شهروندی'}؛ هر شماره هر سطح را فقط یک‌بار می‌گیرد و کارت سطح بالاتر با امتیاز بیشتر باز می‌شود.`), false);
      if (button) {
        button.disabled = !claimAvailable;
        button.textContent = claimAvailable
          ? (isEn ? 'Generate one-time card code' : 'دریافت کد کارت')
          : (isEn ? 'Earn points for next tier' : 'برای سطح بعدی امتیاز کسب کنید');
      }
    } catch (error) {
      rewardMessage(error && error.message ? error.message : (isEn ? 'Reward status is unavailable.' : 'وضعیت جوایز در دسترس نیست.'), true);
      if (button) button.disabled = false;
    }
  }

  async function issueCitizenRewardCode() {
    const button = document.getElementById('citizenRewardsIssue');
    const codeBox = document.getElementById('citizenRewardsCodeBox');
    const codeNode = document.getElementById('citizenRewardsCode');
    const isEn = rewardIsEnglish();
    if (!button || button.disabled || typeof window.eplakAuthFetch !== 'function') return;
    if (codeBox) codeBox.hidden = true;
    button.disabled = true;
    button.textContent = isEn ? 'Generating…' : 'در حال صدور کد…';
    try {
      const response = await window.eplakAuthFetch(rewardApiUrl('issue'), {
        method: 'POST',
        headers: { 'Content-Type': 'text/plain;charset=UTF-8' },
        body: '{}',
        cache: 'no-store'
      });
      const data = await response.json().catch(() => null);
      if (!response.ok || !data || data.success !== true || !/^\d{12}$/.test(String(data.code || ''))) {
        throw new Error((data && data.error) || (isEn ? 'Could not issue a card code.' : 'صدور کد کارت انجام نشد.'));
      }
      if (codeNode) codeNode.textContent = data.code;
      if (codeBox) codeBox.hidden = false;
      rewardMessage(isEn
        ? (data.reused
          ? `Your existing code is unchanged and remains valid until it expires (${data.tier && data.tier.name ? data.tier.name : 'current level'}).`
          : `A new code was issued for ${data.tier && data.tier.name ? data.tier.name : 'your current level'}; it stays fixed for 24 hours.`)
        : (data.reused
          ? `همان کد قبلی است و تا پایان ۲۴ ساعتِ اعتبارش ثابت می‌ماند (سطح «${(data.tier && data.tier.name) || 'فعلی'}»).`
          : `کد تازه برای سطح «${(data.tier && data.tier.name) || 'فعلی'}» صادر شد؛ تا ۲۴ ساعت ثابت می‌ماند.`), false);
      if (typeof window.showToast === 'function') window.showToast(isEn ? 'Card code generated' : 'کد کارت صادر شد');
    } catch (error) {
      rewardMessage(error && error.message ? error.message : (isEn ? 'Could not issue a card code.' : 'صدور کد کارت انجام نشد.'), true);
    } finally {
      button.disabled = false;
      button.textContent = isEn ? 'Generate one-time card code' : 'دریافت کد کارت';
    }
  }

  async function copyCitizenRewardCode() {
    const codeNode = document.getElementById('citizenRewardsCode');
    const code = codeNode ? codeNode.textContent.trim() : '';
    if (!code) return;
    const isEn = rewardIsEnglish();
    try {
      if (navigator.clipboard && navigator.clipboard.writeText) {
        await navigator.clipboard.writeText(code);
      } else {
        const input = document.createElement('textarea');
        input.value = code;
        input.style.position = 'fixed';
        input.style.opacity = '0';
        document.body.appendChild(input);
        input.select();
        document.execCommand('copy');
        input.remove();
      }
      if (typeof window.showToast === 'function') window.showToast(isEn ? 'Code copied' : 'کد کپی شد');
    } catch (error) {
      if (typeof window.showToast === 'function') window.showToast(isEn ? 'Copy failed; select the code manually.' : 'کپی نشد؛ کد را دستی انتخاب کنید.');
    }
  }

  window.loadCitizenRewards = loadCitizenRewards;
  window.issueCitizenRewardCode = issueCitizenRewardCode;
  window.copyCitizenRewardCode = copyCitizenRewardCode;
  window.addEventListener('eplak-screen-shown', event => {
    if (event && event.detail && event.detail.id === 'screen-profile') loadCitizenRewards();
  });
