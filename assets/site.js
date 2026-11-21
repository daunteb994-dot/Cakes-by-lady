/* Carys's Kitchen
   Responsive header, turnstile menu, stable scrolling and scroll animations.
   Compatible with the existing PHP website.

   IMPORTANT: the 1100px breakpoint below must match the
   @media (max-width: 1100px) rules in extra.css.
*/
(function () {
  'use strict';

  if (window.__ckInit) return;
  window.__ckInit = true;

  var BREAKPOINT = 1100;

  var cover = null;
  var resizeFrame = 0;
  var scrollFrame = 0;

  var mobileQuery = window.matchMedia('(max-width: ' + BREAKPOINT + 'px)');
  var reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

  function ready(callback) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', callback, { once: true });
    } else {
      callback();
    }
  }

  function clamp(value, min, max) {
    return Math.max(min, Math.min(max, value));
  }

  function clearCoverStyles() {
    var top = document.querySelector('.top');
    var main = document.querySelector('main');

    document.documentElement.classList.remove('cover-mode');

    if (top) {
      top.classList.remove('cover', 'shrunk');
      top.style.removeProperty('height');
      top.style.removeProperty('--logo');
      top.style.removeProperty('--navfs');
      top.style.removeProperty('--cue');
    }

    if (main) {
      main.style.removeProperty('padding-top');
    }
  }

  /* ------------------------------------------------------------
     Mobile / tablet "turnstile" menu:  <  Page  >
     Sits in the middle of the header. Arrows rotate through the
     pages, tapping the page name opens it. Built here, so no PHP
     changes are needed.
  ------------------------------------------------------------ */
  function initTurnstile() {
    var top = document.querySelector('.top');
    var nav = top ? top.querySelector('nav') : null;

    if (!top || !nav || top.querySelector('.turnstile')) return;

    var links = Array.prototype.slice.call(nav.querySelectorAll('a'));
    if (links.length < 2) return;

    var items = links.map(function (a) {
      return { text: a.textContent.trim(), href: a.getAttribute('href') };
    });

    var index = 0;
    links.forEach(function (a, i) {
      if (a.hasAttribute('aria-current')) index = i;
    });

    var box = document.createElement('div');
    box.className = 'turnstile';
    box.setAttribute('role', 'group');
    box.setAttribute('aria-label', 'Site pages');

    var chevronLeft =
      '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg>';
    var chevronRight =
      '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg>';

    box.innerHTML =
      '<button type="button" class="ts-btn ts-prev" aria-label="Previous page">' +
      chevronLeft + '</button>' +
      '<a class="ts-label"></a>' +
      '<button type="button" class="ts-btn ts-next" aria-label="Next page">' +
      chevronRight + '</button>';

    top.insertBefore(box, nav);

    var label = box.querySelector('.ts-label');

    function show(direction) {
      var item = items[index];

      label.textContent = item.text;
      label.setAttribute('href', item.href);

      if (index === currentIndex()) {
        label.setAttribute('aria-current', 'page');
      } else {
        label.removeAttribute('aria-current');
      }

      label.classList.remove('ts-from-r', 'ts-from-l');

      if (direction) {
        void label.offsetWidth;
        label.classList.add(direction > 0 ? 'ts-from-r' : 'ts-from-l');
      }
    }

    function currentIndex() {
      for (var i = 0; i < links.length; i++) {
        if (links[i].hasAttribute('aria-current')) return i;
      }
      return -1;
    }

    function move(step) {
      index = (index + step + items.length) % items.length;
      show(step);
    }

    box.querySelector('.ts-prev').addEventListener('click', function () {
      move(-1);
    });

    box.querySelector('.ts-next').addEventListener('click', function () {
      move(1);
    });

    /* Swipe left / right on the label */
    var startX = null;

    box.addEventListener('touchstart', function (event) {
      startX = event.touches[0].clientX;
    }, { passive: true });

    box.addEventListener('touchend', function (event) {
      if (startX === null) return;

      var diff = event.changedTouches[0].clientX - startX;
      startX = null;

      if (Math.abs(diff) > 35) {
        move(diff < 0 ? 1 : -1);
      }
    }, { passive: true });

    /* Arrow keys when the turnstile has focus */
    box.addEventListener('keydown', function (event) {
      if (event.key === 'ArrowLeft') move(-1);
      if (event.key === 'ArrowRight') move(1);
    });

    show(0);
  }

  /* ------------------------------------------------------------
     Homepage cover header (HOME PAGE ONLY, all screen sizes)
     Big pink screen -> shrinks to a compact bar as you scroll.
     Every other page keeps the normal static header.
  ------------------------------------------------------------ */
  function isHomePage() {
    if (document.body.classList.contains('home')) return true;

    var last = window.location.pathname
      .replace(/\/+$/, '')
      .split('/')
      .pop()
      .toLowerCase();

    return last === '' || last === 'home' || /^(index|home)\.(php|html?)$/.test(last);
  }

  function initCover() {
    var top = document.querySelector('.top');
    var main = document.querySelector('main');
    var hero = document.querySelector('.hero');

    if (!top || !main || !hero || !isHomePage()) {
      clearCoverStyles();
      return null;
    }

    var root = document.documentElement;
    var viewportHeight = 0;
    var minHeight = 96;

    function measure() {
      viewportHeight = window.innerHeight;
      minHeight = mobileQuery.matches ? 72 : 96;

      root.classList.add('cover-mode');
      main.style.paddingTop = viewportHeight + 'px';

      update();
    }

    function update() {
      var mobile = mobileQuery.matches;
      var scroll = Math.max(0, window.scrollY || 0);
      var height = Math.max(minHeight, viewportHeight - scroll);

      /* Mobile snaps to the compact bar quickly; desktop shrinks smoothly */
      var midpoint = mobile
        ? minHeight + 60
        : Math.max(minHeight + 40, Math.min(220, viewportHeight * 0.6));

      var isCover = height > midpoint;
      var scale = mobile ? 1 : clamp((window.innerWidth - 1100) / 400, 0.8, 1);
      var compactLogo = minHeight - 14;
      var logoSize;
      var navSize;

      if (isCover) {
        var progress = clamp(
          (height - midpoint) / Math.max(1, viewportHeight - midpoint),
          0,
          1
        );

        logoSize = clamp(height * 0.4, 110, mobile ? 200 : 300);
        navSize = mobile ? 1.3 + 0.3 * progress : 1.45 + 0.75 * progress;
      } else {
        var cp = clamp(
          (height - minHeight) / Math.max(1, midpoint - minHeight),
          0,
          1
        );

        logoSize = compactLogo + 44 * cp;
        navSize = 1.25 + 0.2 * cp;
      }

      top.style.height = ((mobile && !isCover) ? minHeight : height) + 'px';
      top.style.setProperty('--logo', logoSize + 'px');
      top.style.setProperty('--navfs', (navSize * scale) + 'rem');
      top.style.setProperty('--cue', clamp(1 - scroll / 120, 0, 1));

      top.classList.toggle('cover', isCover);
      top.classList.toggle('shrunk', height <= minHeight);
    }

    return {
      measure: measure,
      update: update
    };
  }

  /* Scroll handler: only update once per animation frame */
  function onScroll() {
    if (scrollFrame) return;

    scrollFrame = window.requestAnimationFrame(function () {
      scrollFrame = 0;

      if (cover) {
        cover.update();
      }
    });
  }

  /* Resize and orientation handler */
  function onResize() {
    if (resizeFrame) {
      window.cancelAnimationFrame(resizeFrame);
    }

    resizeFrame = window.requestAnimationFrame(function () {
      resizeFrame = 0;

      if (!cover) {
        cover = initCover();
      }

      if (cover) {
        cover.measure();
      }

      onScroll();
    });
  }

  function onBreakpointChange() {
    cover = null;
    onResize();
  }

  /* Keep the original extra.css animation loading behaviour */
  function loadAnimationStyles(callback) {
    var existing = document.querySelector('link[href*="extra.css"]');

    if (existing) {
      if (existing.sheet) {
        callback();
      } else {
        existing.addEventListener('load', callback, { once: true });
        existing.addEventListener('error', callback, { once: true });
      }

      return;
    }

    var link = document.createElement('link');
    link.rel = 'stylesheet';

    /* Assumes assets/extra.css is the correct relative URL. */
    link.href = 'assets/extra.css?v=8';

    link.onload = callback;
    link.onerror = callback;

    document.head.appendChild(link);
  }

  /* Scroll animations */
  function startAnimations() {
    if (!('IntersectionObserver' in window)) {
      document.documentElement.classList.remove('js');
      return;
    }

    document.documentElement.classList.add('js');

    /* "Reduce motion" devices still get a gentle fade, just no sliding */
    document.documentElement.classList.toggle('rm', reducedMotion.matches);

    var elements = document.querySelectorAll(
      '.hero > div, ' +
      '.philosophy > div:last-child, ' +
      '.gallery-sec > h2, ' +
      '.gallery-sec > .lede, ' +
      '.hero-img, ' +
      '.stack img, ' +
      '.masonry img, ' +
      '.tile img, ' +
      'main img, ' +
      '.rv, ' +
      '.rv-l'
    );

    var observer = new IntersectionObserver(
      function (entries) {
        entries.forEach(function (entry) {
          var element = entry.target;

          if (entry.isIntersecting) {
            if (element.classList.contains('out')) {
              element.classList.add('reset');
              element.classList.remove('out');

              void element.offsetWidth;

              element.classList.remove('reset');
            }

            element.classList.add('in');
          } else if (element.classList.contains('in')) {
            element.classList.remove('in');
            element.classList.add('out');
          }
        });
      },
      {
        threshold: 0.12,
        rootMargin: '0px 0px -6% 0px'
      }
    );

    var imageCount = 0;

    Array.prototype.forEach.call(elements, function (element, index) {
      var isImage =
        element.tagName === 'IMG' || element.classList.contains('hero-img');

      if (isImage) {
        /* Pictures alternate: from the left, then from the right, and so on */
        element.classList.add(imageCount % 2 === 0 ? 'from-l' : 'from-r');
        element.style.setProperty('--d', ((imageCount % 3) * 120) + 'ms');
        imageCount += 1;
      } else if (
        element.classList.contains('rv') ||
        element.classList.contains('rv-l')
      ) {
        var siblings = element.parentNode ? element.parentNode.children : [];
        var siblingIndex = Array.prototype.indexOf.call(siblings, element);

        element.style.setProperty('--d', ((siblingIndex % 3) * 110) + 'ms');
      }

      observer.observe(element);
    });
  }

  /* Initialise */
  window.addEventListener('scroll', onScroll, { passive: true });
  window.addEventListener('resize', onResize, { passive: true });
  window.addEventListener('orientationchange', onResize, { passive: true });
  window.addEventListener('load', onResize, { once: true });

  if (mobileQuery.addEventListener) {
    mobileQuery.addEventListener('change', onBreakpointChange);
  } else {
    mobileQuery.addListener(onBreakpointChange);
  }

  ready(function () {
    initTurnstile();

    cover = initCover();

    if (cover) {
      cover.measure();
    }

    onScroll();

    loadAnimationStyles(startAnimations);
  });
})();