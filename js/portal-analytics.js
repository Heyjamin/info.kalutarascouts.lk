(function () {
  function readCookie(name) {
    var parts = ('; ' + document.cookie).split('; ' + name + '=');
    if (parts.length < 2) return '';
    return decodeURIComponent(parts.pop().split(';').shift() || '');
  }

  function consent() {
    var value = readCookie('ks_consent');
    return value === 'all' || value === 'essential' ? value : '';
  }

  function ensureGtag() {
    window.dataLayer = window.dataLayer || [];
    if (typeof window.gtag !== 'function') {
      window.gtag = function () { window.dataLayer.push(arguments); };
    }
  }

  function setConsent(granted) {
    ensureGtag();
    window.gtag('consent', 'update', {
      ad_storage: 'denied',
      ad_user_data: 'denied',
      ad_personalization: 'denied',
      analytics_storage: granted ? 'granted' : 'denied'
    });
  }

  function clearAnalyticsCookies() {
    var host = location.hostname;
    var parts = host.split('.');
    var domains = ['', host, '.' + host];
    if (parts.length > 2) {
      domains.push('.' + parts.slice(-2).join('.'));
    }
    document.cookie.split(';').forEach(function (pair) {
      var name = pair.split('=')[0].trim();
      if (!/^(_ga|_gid|_gat)/.test(name)) return;
      domains.forEach(function (domain) {
        var cookie = name + '=; Max-Age=0; Path=/; SameSite=Lax';
        if (domain) cookie += '; Domain=' + domain;
        if (location.protocol === 'https:') cookie += '; Secure';
        document.cookie = cookie;
      });
    });
  }

  window.ksSyncAnalytics = function () {
    if (consent() === 'all') {
      setConsent(true);
    } else {
      setConsent(false);
      clearAnalyticsCookies();
    }
  };

  window.ksSyncAnalytics();
})();
