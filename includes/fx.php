<?php
/** Shared front-end helpers: scroll effects, +/- quantity stepper and form styles. Each page that uses them includes this file. */
function fx_head(): void { ?>
<style>
.cr-on .cr{opacity:0;transform:translateY(22px);transition:opacity .8s ease,transform .8s ease}
.cr-on .cr-l{opacity:0;transform:translateX(-90px);transition:opacity .8s ease,transform .8s ease}
.cr-on .cr-in{opacity:1!important;transform:none!important;transition-delay:var(--d,0ms)!important}
.cr-on .cr-out{opacity:0!important}
.cr-on .cr-l.cr-out{transform:translateX(90px)!important}
.cr-on .cr-reset{transition:none!important}
</style>
<script>if ('IntersectionObserver' in window && !(window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches)) document.documentElement.classList.add('cr-on');</script>
<?php }
function fx_foot(): void { ?>
<script>
(function () {
  try {
    if (!document.documentElement.classList.contains('cr-on')) return;
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        var t = en.target;
        if (en.isIntersecting) {
          if (t.classList.contains('cr-out')) { t.classList.add('cr-reset'); t.classList.remove('cr-out'); void t.offsetWidth; t.classList.remove('cr-reset'); }
          t.classList.add('cr-in');
        } else if (t.classList.contains('cr-in')) { t.classList.remove('cr-in'); t.classList.add('cr-out'); }
      });
    }, { threshold: 0.12, rootMargin: '0px 0px -6% 0px' });
    Array.prototype.forEach.call(document.querySelectorAll('.cr, .cr-l'), function (el) {
      el.style.setProperty('--d', ((Array.prototype.indexOf.call(el.parentNode.children, el) % 3) * 110) + 'ms');
      io.observe(el);
    });
  } catch (err) { document.documentElement.classList.remove('cr-on'); }
})();
</script>
<?php }
/** A [-] 1 [+] quantity box. $unit (pence) lets the page show a live total in an element with data-total. */
function stepper(int $unit, int $max, string $name = 'qty', int $val = 1): string {
  $max = max(1, $max); $val = max(1, min($val, $max));
  return '<div class="stp" data-unit="'.$unit.'" data-max="'.$max.'"><button type="button" data-d="-1" aria-label="One fewer">&minus;</button>'
    .'<input type="number" name="'.htmlspecialchars($name, ENT_QUOTES).'" value="'.$val.'" min="1" max="'.$max.'" inputmode="numeric" aria-label="Quantity">'
    .'<button type="button" data-d="1" aria-label="One more">+</button></div>';
}
function stepper_css(): void { ?>
<style>
.stp{display:inline-flex;align-items:center;border:2px solid var(--ink);border-radius:999px;background:#fff;overflow:hidden}
.stp button{width:2.5rem;height:2.5rem;border:0;background:var(--ice);font-size:1.3rem;line-height:1;cursor:pointer;color:var(--ink);padding:0}
.stp button:hover{background:var(--aqua)}
.stp input{width:2.8rem;text-align:center;border:0;font:inherit;font-weight:600;padding:0;background:transparent;-moz-appearance:textfield;color:var(--ink)}
.stp input::-webkit-outer-spin-button,.stp input::-webkit-inner-spin-button{-webkit-appearance:none;margin:0}
</style>
<?php }
function stepper_js(): void { ?>
<script>
(function () {
  Array.prototype.forEach.call(document.querySelectorAll('.stp'), function (s) {
    var inp = s.querySelector('input'), unit = parseInt(s.getAttribute('data-unit'), 10) || 0, max = parseInt(s.getAttribute('data-max'), 10) || 10;
    var form = s.closest('form'), tot = form ? form.querySelector('[data-total]') : null;
    function set(v) { v = Math.max(1, Math.min(max, v || 1)); inp.value = v; if (tot && unit) tot.textContent = (unit * v / 100).toFixed(2); }
    Array.prototype.forEach.call(s.querySelectorAll('button'), function (b) {
      b.addEventListener('click', function () { set((parseInt(inp.value, 10) || 1) + parseInt(b.getAttribute('data-d'), 10)); });
    });
    inp.addEventListener('change', function () { set(parseInt(inp.value, 10)); });
  });
})();
</script>
<?php }
function form_css(): void { ?>
<style>
.fm label{display:block;font-weight:600;font-size:.95rem;margin:0}
.fm .opt{font-weight:400;opacity:.7}
.fm input:not([type=checkbox]),.fm select,.fm textarea{display:block;width:100%;box-sizing:border-box;margin-top:.3rem;padding:.7rem .95rem;border:2px solid #e6cfe0;border-radius:14px;font:inherit;font-weight:400;background:#fff;color:var(--ink)}
.fm textarea{resize:vertical;min-height:7rem}
.fm input:focus,.fm select:focus,.fm textarea:focus{outline:none;border-color:var(--ink);box-shadow:0 0 0 3px var(--ice)}
.fm-grid{display:grid;grid-template-columns:1fr 1fr;gap:1rem}.fm-full{grid-column:1/-1}
.fm .btn{width:100%;box-sizing:border-box;cursor:pointer;margin-top:1.2rem;padding:.85rem 1rem}
.hp{position:absolute;left:-9999px}
.flash{background:var(--ice);border:2px solid var(--ink);border-radius:12px;padding:.7rem 1rem}.flash.err{background:#ffd9d9}
@media(max-width:640px){.fm-grid{grid-template-columns:1fr}}
</style>
<?php }
