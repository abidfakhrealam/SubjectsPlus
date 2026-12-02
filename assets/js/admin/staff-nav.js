/*!
 * Staff header menus (lib/SubjectsPlus/Control/BuildNav.php).
 * Mouse: a section's menu opens on hover. Keyboard / touch / screen readers: the small button next to
 * each section opens and closes its menu (aria-expanded); Escape closes it and returns to the button;
 * clicking elsewhere or moving the focus out closes it. Narrow screens: the Menu button shows the list.
 */
(function (root) {
  'use strict';
  var doc = root.document;
  var nav = doc.querySelector('.sp-staff-nav');
  if (!nav) return;

  function items() { return Array.prototype.slice.call(nav.querySelectorAll('.has-mega')); }
  function setOpen(item, open) {
    var btn = item.querySelector(':scope > .sp-staff-nav__open');
    item.classList.toggle('is-open', open);
    if (btn) btn.setAttribute('aria-expanded', String(open));
  }
  function closeAll(except) {
    items().forEach(function (it) { if (it !== except) setOpen(it, false); });
  }

  nav.addEventListener('click', function (e) {
    var btn = e.target.closest('.sp-staff-nav__open');
    if (btn && nav.contains(btn)) {
      var item = btn.closest('.has-mega');
      var open = !item.classList.contains('is-open');
      closeAll(item);
      setOpen(item, open);
      return;
    }
    var toggle = e.target.closest('.sp-staff-nav__menu-toggle');
    if (toggle) {
      var shown = toggle.getAttribute('aria-expanded') !== 'true';
      toggle.setAttribute('aria-expanded', String(shown));
      nav.classList.toggle('is-menu-open', shown);
    }
  });

  doc.addEventListener('click', function (e) {
    if (!nav.contains(e.target)) closeAll(null);
  });

  nav.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    var item = e.target.closest('.has-mega.is-open');
    if (!item) return;
    setOpen(item, false);
    var btn = item.querySelector(':scope > .sp-staff-nav__open');
    if (btn) btn.focus();
  });

  nav.addEventListener('focusout', function (e) {
    var item = e.target.closest('.has-mega.is-open');
    if (item && (!e.relatedTarget || !item.contains(e.relatedTarget))) setOpen(item, false);
  });
})(window);
