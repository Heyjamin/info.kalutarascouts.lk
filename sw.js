/* Cache static portal files after the visitor accepts cookies. */
var CACHE = 'ks-static-v1';

function isPrivatePhoto(path) {
  return path.indexOf('/pages/WdbPhoto.php') !== -1
    || path.indexOf('/pages/AdminPhoto.php') !== -1;
}

function isStaticAsset(path) {
  if (isPrivatePhoto(path)) return false;
  if (path.indexOf('/css/serve_background.php') !== -1 || path.indexOf('/img/serve_background.php') !== -1) {
    return true;
  }
  return /\.(css|js|png|jpe?g|webp|gif|ico|svg|woff2?)$/i.test(path);
}

self.addEventListener('install', function (event) {
  event.waitUntil(self.skipWaiting());
});

self.addEventListener('activate', function (event) {
  event.waitUntil(
    caches.keys().then(function (keys) {
      return Promise.all(keys.map(function (key) {
        if (key !== CACHE && key.indexOf('ks-static-') === 0) {
          return caches.delete(key);
        }
        return null;
      }));
    }).then(function () {
      return self.clients.claim();
    })
  );
});

self.addEventListener('fetch', function (event) {
  var request = event.request;
  if (request.method !== 'GET') return;

  var url;
  try {
    url = new URL(request.url);
  } catch (e) {
    return;
  }
  if (url.origin !== self.location.origin) return;
  if (!isStaticAsset(url.pathname)) return;

  event.respondWith(
    caches.open(CACHE).then(function (cache) {
      return cache.match(request).then(function (cached) {
        var versioned = url.searchParams.has('v');
        var networked = fetch(request).then(function (response) {
          if (response && response.ok) {
            cache.put(request, response.clone());
          }
          return response;
        }).catch(function () {
          return cached;
        });
        if (cached && versioned) {
          return cached;
        }
        if (cached) {
          event.waitUntil(networked);
          return cached;
        }
        return networked;
      });
    })
  );
});
