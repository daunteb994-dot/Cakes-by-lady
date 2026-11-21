/* Registers the app and shows an "Install app" bar.
   Chrome / Edge (Windows, Mac, Linux, Android): one-tap install button.
   iPhone / iPad: shows "Share -> Add to Home Screen" steps.
   Mac Safari: shows "File -> Add to Dock" steps.
   Opening the site with ?install=1 (the QR codes do this) always shows the bar. */
(function () {
  if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () {
      navigator.serviceWorker.register('/sw.js').catch(function () {});
    });
  }

  var standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
  if (standalone) return;

  var ua = navigator.userAgent;
  var isIOS = /iPad|iPhone|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  var isMacSafari = !isIOS && /Macintosh/.test(ua) && /Safari/.test(ua) && !/Chrome|Chromium|Edg|Firefox|OPR/.test(ua);
  var fromQR = /[?&]install=1\b/.test(location.search);
  var KEY = 'pwa-install-dismissed';

  function dismissedRecently() {
    if (fromQR) return false;
    try { return Date.now() - Number(localStorage.getItem(KEY) || 0) < 14 * 864e5; } catch (e) { return false; }
  }

  var meta = document.querySelector('meta[name="apple-mobile-web-app-title"]');
  var appName = (meta && meta.content) || document.title;
  var deferred = null;
  var bar = null;

  function hide() { if (bar) { bar.remove(); bar = null; } }

  function show(message, buttonLabel) {
    if (dismissedRecently()) return;
    hide();
    bar = document.createElement('div');
    bar.setAttribute('role', 'dialog');
    bar.setAttribute('aria-label', 'Install ' + appName);
    bar.style.cssText = 'position:fixed;left:12px;right:12px;bottom:12px;z-index:2147483647;max-width:520px;margin:0 auto;' +
      'display:flex;align-items:center;gap:12px;padding:12px 14px;border-radius:14px;background:#16181d;color:#fff;' +
      'font:15px/1.4 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;box-shadow:0 8px 30px rgba(0,0,0,.35);border:1px solid rgba(255,255,255,.12)';
    var icon = document.querySelector('link[rel="apple-touch-icon"]');
    if (icon) {
      var img = document.createElement('img');
      img.src = icon.href; img.alt = '';
      img.style.cssText = 'width:40px;height:40px;border-radius:9px;flex:none';
      bar.appendChild(img);
    }
    var text = document.createElement('div');
    text.style.cssText = 'flex:1;min-width:0';
    text.innerHTML = '<strong style="display:block">Get the ' + appName.replace(/</g, '&lt;') + ' app</strong><span style="opacity:.8">' + message + '</span>';
    bar.appendChild(text);
    if (buttonLabel) {
      var btn = document.createElement('button');
      btn.type = 'button'; btn.textContent = buttonLabel;
      btn.style.cssText = 'flex:none;border:0;border-radius:10px;padding:9px 14px;background:#fff;color:#111;font:600 14px system-ui,sans-serif;cursor:pointer';
      btn.onclick = function () {
        if (!deferred) return;
        deferred.prompt();
        deferred.userChoice.finally(function () { deferred = null; hide(); });
      };
      bar.appendChild(btn);
    }
    var close = document.createElement('button');
    close.type = 'button'; close.setAttribute('aria-label', 'Close'); close.textContent = '×';
    close.style.cssText = 'flex:none;border:0;background:none;color:#fff;font-size:24px;line-height:1;cursor:pointer;opacity:.7;padding:0 4px';
    close.onclick = function () { try { localStorage.setItem(KEY, String(Date.now())); } catch (e) {} hide(); };
    bar.appendChild(close);
    (document.body || document.documentElement).appendChild(bar);
  }

  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault();
    deferred = e;
    show('Install it on this device. It opens in its own window.', 'Install');
  });
  window.addEventListener('appinstalled', hide);

  function ready(fn) { document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', fn) : fn(); }
  ready(function () {
    if (isIOS) {
      show('Tap the Share button <b>↑</b>, then <b>Add to Home Screen</b>.');
    } else if (isMacSafari) {
      show('In the menu bar choose <b>File → Add to Dock</b>.');
    } else if (fromQR) {
      // Chrome/Edge fire beforeinstallprompt shortly after load; give it time before showing the fallback.
      setTimeout(function () {
        if (!deferred && !bar) show('Open this page in Chrome, Edge or Safari, then use its "Install" or "Add to Home Screen" option.');
      }, 2500);
    }
  });
})();
