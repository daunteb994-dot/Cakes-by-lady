(function () {
  var head = document.querySelector('.lx-head');
  var burger = document.querySelector('.lx-burger');
  if (!head || !burger) return;

  function setOpen(open) {
    head.classList.toggle('lx-open', open);
    burger.setAttribute('aria-expanded', open ? 'true' : 'false');
    document.documentElement.style.overflow = open ? 'hidden' : '';
  }
  burger.addEventListener('click', function () { setOpen(!head.classList.contains('lx-open')); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setOpen(false); });
  head.querySelectorAll('.lx-nav a').forEach(function (a) { a.addEventListener('click', function () { setOpen(false); }); });
  window.matchMedia('(min-width:981px)').addEventListener('change', function (m) { if (m.matches) setOpen(false); });

  function onScroll() { head.classList.toggle('scrolled', window.scrollY > 8); }
  window.addEventListener('scroll', onScroll, { passive: true });
  onScroll();
})();
