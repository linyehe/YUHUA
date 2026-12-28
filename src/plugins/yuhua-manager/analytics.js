(() => {
  const measurementId = 'G-NGSHMF40R1';
  const preference = 'yh-analytics-preference';
  const query = new URLSearchParams(location.search);
  const page = new URL(location.pathname, location.origin);
  const language = query.get('yh_lang');
  if (language === 'ar' || language === 'zh') page.searchParams.set('yh_lang', language);
  let enabled = false;
  let pendingLead = Boolean(document.querySelector('meta[name="yh-inquiry-result"]'));

  function track(name, parameters = {}) {
    if (!enabled) return;
    window.gtag('event', name, { ...parameters, page_location: page.href });
  }

  function trackLead(method) {
    track('generate_lead', { method });
  }

  function enable() {
    if (enabled) return;
    enabled = true;
    window.dataLayer = window.dataLayer || [];
    window.gtag = window.gtag || function () { window.dataLayer.push(arguments); };
    window.gtag('js', new Date());
    const referrer = document.referrer ? new URL(document.referrer).origin : '';
    window.gtag('config', measurementId, {
      send_page_view: false,
      allow_google_signals: false,
      allow_ad_personalization_signals: false,
      page_location: page.href,
      page_referrer: referrer
    });
    const script = document.createElement('script');
    script.async = true;
    script.src = 'https://www.googletagmanager.com/gtag/js?id=' + measurementId;
    document.head.append(script);
    track('page_view');
    if (pendingLead) {
      trackLead('contact_form');
      pendingLead = false;
    }
  }

  document.addEventListener('yh:inquiry-created', () => {
    trackLead('whatsapp_form');
    track('whatsapp_click', { method: 'whatsapp_form' });
  });

  document.addEventListener('click', event => {
    const link = event.target.closest?.('a[href]');
    if (!link) return;
    const { hostname } = new URL(link.href, page);
    if (['wa.me', 'api.whatsapp.com', 'web.whatsapp.com', 'www.whatsapp.com'].includes(hostname)) {
      track('whatsapp_click', { method: 'link' });
    }
  });

  let choice;
  try { choice = localStorage.getItem(preference); } catch {}
  if (choice === 'allowed') {
    enable();
    return;
  }
  if (choice === 'declined') return;

  const notice = document.createElement('aside');
  notice.setAttribute('aria-label', 'Website analytics preferences');
  notice.style.cssText = 'position:fixed;bottom:16px;left:16px;z-index:9999;max-width:min(340px,calc(100vw - 32px));padding:14px;background:#fff;color:#112e49;border:1px solid #d4dfe9;border-radius:8px;box-shadow:0 4px 20px #0002;font:14px/1.45 system-ui';
  const description = document.createElement('p');
  description.style.margin = '0 0 8px';
  description.textContent = 'Allow analytics to help us understand website visits and inquiries?';
  notice.append(description);
  for (const [label, value] of [['Allow analytics', 'allowed'], ['Decline', 'declined']]) {
    const button = document.createElement('button');
    button.type = 'button';
    button.style.cssText = 'margin:2px 6px 2px 0;padding:5px 9px;border:1px solid #264663;border-radius:4px;background:white;color:#112e49;cursor:pointer';
    button.textContent = label;
    button.addEventListener('click', () => {
      try { localStorage.setItem(preference, value); } catch {}
      notice.remove();
      if (value === 'allowed') enable();
    });
    notice.append(button);
  }
  document.body.append(notice);
})();
