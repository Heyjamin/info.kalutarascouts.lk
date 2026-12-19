(function () {
  var CONSENT = 'ks_consent';
  var THEME = 'ks_theme';
  var SIDEBAR = 'ks_sidebar';
  var MAX_AGE = 31536000;
  var CACHE_NAME = 'ks-static-v1';

  function readCookie(name) {
    var parts = ('; ' + document.cookie).split('; ' + name + '=');
    if (parts.length < 2) return '';
    return decodeURIComponent(parts.pop().split(';').shift() || '');
  }

  function writeCookie(name, value, maxAge) {
    var cookie = name + '=' + encodeURIComponent(value)
      + '; Path=/; Max-Age=' + String(maxAge)
      + '; SameSite=Lax';
    if (location.protocol === 'https:') cookie += '; Secure';
    document.cookie = cookie;
  }

  function consent() {
    var value = readCookie(CONSENT);
    return value === 'all' || value === 'essential' ? value : '';
  }

  function writePref(name, value) {
    try { localStorage.setItem(name, value); } catch (e) {}
    if (consent() === 'all') {
      writeCookie(name, value, MAX_AGE);
    }
  }

  function clearPrefCookies() {
    writeCookie(THEME, '', 0);
    writeCookie(SIDEBAR, '', 0);
  }

  function syncPrefsToCookies() {
    if (consent() !== 'all') return;
    try {
      var theme = localStorage.getItem(THEME);
      var sidebar = localStorage.getItem(SIDEBAR);
      if (theme === 'dark' || theme === 'light') writeCookie(THEME, theme, MAX_AGE);
      if (sidebar === 'collapsed' || sidebar === 'expanded') writeCookie(SIDEBAR, sidebar, MAX_AGE);
    } catch (e) {}
  }

  function registerCache() {
    if (!('serviceWorker' in navigator) || consent() !== 'all') return;
    var swUrl = (window.ksPortalBase || '') + '/sw.js';
    navigator.serviceWorker.register(swUrl, { scope: (window.ksPortalBase || '') + '/' }).catch(function () {});
  }

  function clearCache() {
    if ('serviceWorker' in navigator) {
      navigator.serviceWorker.getRegistrations().then(function (regs) {
        regs.forEach(function (reg) { reg.unregister(); });
      }).catch(function () {});
    }
    if (window.caches && caches.keys) {
      caches.keys().then(function (keys) {
        keys.forEach(function (key) {
          if (key.indexOf('ks-static-') === 0) caches.delete(key);
        });
      }).catch(function () {});
    }
  }

  function banner() {
    return document.getElementById('ksCookieBanner');
  }

  function showBanner() {
    var el = banner();
    if (el) el.hidden = false;
  }

  function hideBanner() {
    var el = banner();
    if (el) el.hidden = true;
  }

  function applyChoice(choice) {
    if (choice !== 'all' && choice !== 'essential') return;
    writeCookie(CONSENT, choice, MAX_AGE);
    if (choice === 'all') {
      syncPrefsToCookies();
      registerCache();
    } else {
      clearPrefCookies();
      clearCache();
    }
    if (window.ksSyncAnalytics) window.ksSyncAnalytics();
    hideBanner();
  }

  window.ksWritePref = writePref;
  window.ksCookieConsent = consent;
  window.ksStaticCacheName = CACHE_NAME;

  document.addEventListener('DOMContentLoaded', function () {
    var el = banner();
    if (el) {
      el.querySelectorAll('form').forEach(function (form) {
        form.addEventListener('submit', function (e) {
          var btn = form.querySelector('[name="ks_cookie_choice"]');
          if (!btn) return;
          e.preventDefault();
          applyChoice(btn.value);
        });
      });
    }
    document.querySelectorAll('[data-cookie-settings]').forEach(function (btn) {
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        showBanner();
      });
    });
    if (consent() === 'all') {
      syncPrefsToCookies();
      registerCache();
    } else if (consent() === 'essential') {
      clearCache();
    } else {
      showBanner();
    }
    if (window.ksSyncAnalytics) window.ksSyncAnalytics();
  });
})();
