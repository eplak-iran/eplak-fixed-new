/* Install only within the admin scope; never cache private administration data. */
if ('serviceWorker' in navigator && window.isSecureContext) {
  navigator.serviceWorker.register('sw.js', { scope: './' }).catch(function () {});
}
