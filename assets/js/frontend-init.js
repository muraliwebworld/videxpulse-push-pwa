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
        tokenEndpoint: cfg.tokenUrl,
        serviceWorkerUrl: cfg.swUrl || '/videxpulse-push-sw.js',
        userId: cfg.userId || undefined,
        defaultTopics: Array.isArray(cfg.defaultTopics) ? cfg.defaultTopics : []
      });
    })
    .catch(function (err) {
      if (window.console && console.warn) {
        console.warn('[Videxpulse Push & PWA]', err);
      }
    });
})();
