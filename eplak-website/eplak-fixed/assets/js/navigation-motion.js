/* Adapted from the supplied glass liquid menu: preserve the app routes and five colours. */
(function () {
  'use strict';
  const BAR_HEIGHT = 62;
  const BALL_RADIUS = 21;
  // All duplicated screen bars share one continuous phase for the moving edge.
  const GLINT_PERIOD = 9000;
  const clock = () => window.performance && typeof window.performance.now === 'function' ? window.performance.now() : Date.now();
  const glintEpoch = clock();
  const colours = [
    ['#6c4dff','rgba(108,77,255,.45)','rgba(108,77,255,.18)'],
    ['#0a8fd6','rgba(10,143,214,.45)','rgba(10,143,214,.18)'],
    ['#e8590c','rgba(232,89,12,.45)','rgba(232,89,12,.18)'],
    ['#e0336f','rgba(224,51,111,.45)','rgba(224,51,111,.18)'],
    ['#0b9b78','rgba(11,155,120,.45)','rgba(11,155,120,.18)']
  ];
  let current = null;
  let pendingStart = null;
  let resizeObserver = null;
  let frame = 0;
  let x = 0, v = 0, from = 0, to = 0;
  const reducedMotion = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;
  const isStill = () => !!(reducedMotion && reducedMotion.matches);

  function centre(bar, button) {
    const bounds = bar.getBoundingClientRect();
    const item = button.getBoundingClientRect();
    return item.left - bounds.left + item.width / 2;
  }
  function setup(bar) {
    if (bar.classList.contains('liquid-ready')) return;
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('class', 'liquid-shape');
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('preserveAspectRatio', 'none');
    const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
    svg.appendChild(path);
    const glint = document.createElementNS('http://www.w3.org/2000/svg', 'path');
    glint.setAttribute('class', 'liquid-glint');
    glint.setAttribute('pathLength', '100');
    svg.appendChild(glint);
    const ball = document.createElement('span');
    ball.className = 'liquid-ball';
    ball.setAttribute('aria-hidden', 'true');
    bar.insertBefore(svg, bar.firstChild);
    bar.appendChild(ball);
    bar.classList.add('liquid-ready');
  }
  function draw() {
    if (!current) return;
    const width = current.clientWidth;
    if (!width) return;
    const progress = Math.min(1, Math.abs(to - x) / Math.max(1, Math.abs(to - from)));
    const lift = Math.sin(progress * Math.PI);
    const k = 1 - lift * .5, R = 27, f = 9;
    const distance = Math.sqrt((R+f)**2 - (f-6)**2);
    const tx = distance * R / (R+f), ty = (6 + (f-6)*R/(R+f))*k;
    const squash = Math.min(Math.abs(v) / 90, .3);
    // Keep the curved edge inside the bar at the outer tabs.
    const radius = Math.max(0, Math.min(16, x-distance, width-x-distance));
    const a = Math.max(radius, x-distance), z = Math.min(width-radius, x+distance);
    const path = current.querySelector('.liquid-shape path');
    const ball = current.querySelector('.liquid-ball');
    const shape = current.querySelector('.liquid-shape');
    shape.setAttribute('viewBox', '0 0 ' + width + ' ' + BAR_HEIGHT);
    const outline = `M0 ${radius}Q0 0 ${radius} 0H${a}A${f} ${f*k} 0 0 1 ${x-tx} ${ty}A${R} ${R*k} 0 0 0 ${x+tx} ${ty}A${f} ${f*k} 0 0 1 ${z} 0H${width-radius}Q${width} 0 ${width} ${radius}V${BAR_HEIGHT-radius}Q${width} ${BAR_HEIGHT} ${width-radius} ${BAR_HEIGHT}H${radius}Q0 ${BAR_HEIGHT} 0 ${BAR_HEIGHT-radius}Z`;
    path.setAttribute('d', outline);
    shape.querySelector('.liquid-glint').setAttribute('d', outline);
    const icon = ball.querySelector('svg');
    if (icon) icon.style.transform = isStill() ? '' : `rotate(${(1-progress)*360}deg)`;
    ball.style.transform = `translate(${x-BALL_RADIUS}px,${-lift*26}px) scale(${1+squash},${1-squash})`;
  }
  function burst(bar, position) {
    if (isStill() || !bar || typeof Element.prototype.animate !== 'function') return;
    const colour = bar.style.getPropertyValue('--liquid-accent') || '#6c4dff';
    function particle(css, frames, duration) {
      const el = document.createElement('i');
      el.className = 'liquid-particle';
      el.setAttribute('aria-hidden', 'true');
      el.style.cssText = `position:absolute;z-index:5;pointer-events:none;border-radius:50%;left:${position}px;top:6px;${css}`;
      bar.appendChild(el);
      try {
        const animation = el.animate(frames, {duration:duration, easing:'cubic-bezier(.2,.7,.3,1)'});
        animation.onfinish = animation.oncancel = function () { el.remove(); };
      } catch (e) { el.remove(); }
    }
    particle(`width:42px;height:42px;margin:-21px;border:2px solid ${colour}`,
      [{transform:'scale(1)',opacity:.9},{transform:'scale(2)',opacity:0}], 600);
    for (let i=0; i<9; i++) {
      const angle=Math.PI*(1+i/8), distance=34+(i%3)*9;
      particle(`width:5px;height:5px;margin:-2.5px;background:${colour}`,
        [{transform:'none',opacity:1},{transform:`translate(${Math.cos(angle)*distance}px,${Math.sin(angle)*distance}px) scale(.2)`,opacity:0}], 650);
    }
  }
  function tick() {
    // Spring constants from the supplied menu. A small in-bounds rebound at
    // the target avoids clipping the wave at the outermost tabs.
    const remaining = to - x;
    v = (v + remaining * .09) * .74;
    let next = x + v;
    if ((remaining > 0 && next > to) || (remaining < 0 && next < to)) {
      next = to - (next - to) * .18;
      v = -v * .18;
    }
    if (Math.abs(to - next) < .3 && Math.abs(v) < .3) {
      x=to; v=0; draw(); frame=0; burst(current, x); return;
    }
    x=next; draw(); frame=window.requestAnimationFrame(tick);
  }
  function showBar(bar, startFraction) {
    if (!bar) { window.cancelAnimationFrame(frame); frame=0; current=null; return; }
    setup(bar);
    const selected = bar.querySelector('.nav-item.active');
    const selectedIcon = selected && selected.querySelector('svg');
    if (!selected || !selectedIcon || !bar.clientWidth) return;
    window.cancelAnimationFrame(frame); frame=0;
    if (current !== bar) {
      const elapsed = Math.max(0, clock() - glintEpoch) % GLINT_PERIOD;
      bar.querySelector('.liquid-glint').style.animationDelay = `-${elapsed}ms`;
    }
    current=bar;
    const index=Array.prototype.indexOf.call(bar.querySelectorAll('.nav-item'), selected);
    const colour=colours[index] || colours[0];
    bar.style.setProperty('--liquid-accent', colour[0]);
    bar.style.setProperty('--liquid-glow', colour[1]);
    bar.style.setProperty('--liquid-glow-soft', colour[2]);
    const ball = bar.querySelector('.liquid-ball');
    ball.textContent = ''; ball.appendChild(selectedIcon.cloneNode(true));
    to=centre(bar, selected); from=typeof startFraction === 'number' ? startFraction*bar.clientWidth : to;
    x=isStill() ? to : from; v=0; draw();
    if (!isStill() && Math.abs(to-x)>.3) frame=window.requestAnimationFrame(tick);
    if (resizeObserver) { resizeObserver.disconnect(); resizeObserver.observe(bar); }
  }
  function resetVisibleBar() {
    if (frame || !current || !current.closest('.screen.active')) return;
    window.cancelAnimationFrame(frame); frame=0;
    const selected=current.querySelector('.nav-item.active');
    if (!selected || !current.clientWidth) return;
    x=from=to=centre(current,selected); v=0; draw();
  }
  document.addEventListener('click', function (event) {
    const button=event.target.closest && event.target.closest('.nav-bar .nav-item');
    if (!button || button.classList.contains('active')) return;
    const bar=button.closest('.nav-bar');
    const selected=bar && bar.querySelector('.nav-item.active');
    pendingStart=selected && bar.clientWidth ? (current === bar && frame ? x : centre(bar,selected))/bar.clientWidth : null;
  }, true);
  window.addEventListener('eplak-screen-shown', function (event) {
    const screen=event.detail && document.getElementById(event.detail.id);
    showBar(screen && screen.querySelector('.nav-bar'), pendingStart);
    pendingStart=null;
  });
  window.addEventListener('resize', function () { window.cancelAnimationFrame(frame); frame=0; resetVisibleBar(); });
  function init() {
    document.querySelectorAll('.nav-bar').forEach(setup);
    if (typeof window.ResizeObserver === 'function') resizeObserver=new ResizeObserver(resetVisibleBar);
    const screen=document.querySelector('.screen.active');
    showBar(screen && screen.querySelector('.nav-bar'), null);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, {once:true});
  else init();
})();
