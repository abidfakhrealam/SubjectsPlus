/* Theme selector: no inline JavaScript, no server writes, no database changes. */
(function () {
  'use strict';
  var allowed = ['sp-modern', 'library-classic', 'clean-light'];
  function ready() {
    var select = document.getElementById('sp-theme-select');
    var sheet = document.getElementById('sp-theme-stylesheet');
    if (!select || !sheet) return; // stylesheet id is emitted by sp_theme_stylesheet
    var base = select.getAttribute('data-sp-theme-base');
    if (!base || !/\/css\/sp-design\/$/.test(base)) return;
    function apply(value) {
      if (allowed.indexOf(value) === -1) return;
      sheet.setAttribute('href', base + value + '.css');
      select.value = value;
    }
    try { var saved = window.localStorage.getItem('sp-sp-theme'); if (saved) apply(saved); } catch (e) { /* storage unavailable */ }
    select.addEventListener('change', function () {
      var chosen = select.value;
      if (allowed.indexOf(chosen) === -1) return;
      apply(chosen);
      try { window.localStorage.setItem('sp-sp-theme', chosen); } catch (e) { /* session-only */ }
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready);
  else ready();
}());
