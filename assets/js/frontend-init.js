(function () {
  var cfg = window.vxpPwaConfig;
  if (!cfg || !cfg.sdkModuleUrl || !cfg.baseUrl || !cfg.appId) {
    return;
  }

  import(cfg.sdkModuleUrl)
    .then(function (mod) {
      if (!mod || typeof mod.mountVidexpulsePrompt !== 'function') {
        return;
      }

      return mod.mountVidexpulsePrompt({
        baseUrl: cfg.baseUrl,
        appId: cfg.appId,
        serviceWorkerUrl: cfg.swUrl || '/videxpulse-push-sw.js',
        userId: cfg.userId || undefined,
        publishTokenProvider: async function () {
          var res = await fetch(cfg.tokenUrl, {
            method: 'GET',
            credentials: 'same-origin'
          });
          if (!res.ok) {
            throw new Error('Unable to fetch Videxpulse publish token.');
          }
          var data = await res.json();
          if (!data || !data.token) {
            throw new Error('Invalid Videxpulse token response.');
          }
          return data.token;
        }
      });
    })
    .catch(function (err) {
      if (window.console && console.warn) {
        console.warn('[Videxpulse Push & PWA]', err);
      }
    });
})();
