(() => {
  const origins = new Set([location.origin, 'https://aquelloscielos.com.ar']);
  const registered = new WeakSet();
  const sourceOrigin = frame => {
    try {
      if (!frame.getAttribute('src')) return null;
      const origin = new URL(frame.getAttribute('src'), document.baseURI).origin;
      return origins.has(origin) ? origin : null;
    } catch { return null; }
  };
  const requestSize = frame => {
    const origin = sourceOrigin(frame);
    if (origin && frame.contentWindow) frame.contentWindow.postMessage({
      type:'ac-widget-size-request', version:1, id:frame.dataset.acWidget
    }, origin);
  };
  const register = frame => {
    if (!registered.has(frame)) {
      registered.add(frame);
      frame.addEventListener('load', () => requestSize(frame));
    }
    requestSize(frame);
  };
  addEventListener('message', event => {
    const data = event.data;
    if (!origins.has(event.origin) || data?.type !== 'ac-widget-size' || data.version !== 1 || typeof data.id !== 'string') return;
    if (!Number.isFinite(data.height) || data.height < 320 || data.height > 6000) return;
    for (const frame of document.querySelectorAll('iframe[data-ac-widget]')) {
      if (frame.contentWindow !== event.source || frame.dataset.acWidget !== data.id || sourceOrigin(frame) !== event.origin) continue;
      const height = `${Math.ceil(data.height)}px`;
      if (frame.style.height !== height) frame.style.height = height;
    }
  });
  document.querySelectorAll('iframe[data-ac-widget]').forEach(register);
  // Covers lazy previews and frames inserted/reused after the article has loaded.
  new MutationObserver(records => {
    for (const record of records) {
      if (record.type === 'attributes') {
        if (record.target.matches('iframe[data-ac-widget]')) register(record.target);
        continue;
      }
      for (const node of record.addedNodes) {
        if (!(node instanceof Element)) continue;
        if (node.matches('iframe[data-ac-widget]')) register(node);
        node.querySelectorAll('iframe[data-ac-widget]').forEach(register);
      }
    }
  }).observe(document.documentElement, {childList:true, subtree:true, attributes:true, attributeFilter:['src']});
})();
