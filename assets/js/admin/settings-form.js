/* Admin settings forms: keep colour pickers and their text fields in step; focus the first error. */
(function () {
  document.querySelectorAll('[data-sp-color-for]').forEach(function (picker) {
    var text = document.getElementById(picker.getAttribute('data-sp-color-for'));
    if (!text) { return; }
    picker.addEventListener('input', function () { text.value = picker.value; });
    text.addEventListener('input', function () { if (/^#[0-9a-f]{6}$/i.test(text.value)) { picker.value = text.value; } });
  });
  var bad = document.querySelector('[aria-invalid="true"]');
  if (bad) { bad.focus(); }
  document.querySelectorAll('form[data-sp-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (e) { if (!window.confirm(f.getAttribute('data-sp-confirm'))) { e.preventDefault(); } });
  });
})();
