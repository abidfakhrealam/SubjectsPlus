/* Guide collections (4.8.5): "Filter these collections" box on subjects/collection.php.
   The page works without it; it only hides the collections that do not contain every typed word. */
(function () {
  'use strict';
  var box = document.querySelector('[data-sp-coll-filter]');
  if (!box) { return; }
  var input = box.querySelector('input');
  var status = box.querySelector('.sp-coll__shown');
  var items = Array.prototype.slice.call(document.querySelectorAll('[data-sp-coll-item]'));
  if (!input || !items.length) { return; }
  box.hidden = false;
  var text = items.map(function (li) { return (li.textContent || '').toLowerCase(); });
  var timer = null;
  function apply() {
    var words = input.value.toLowerCase().split(/\s+/).filter(Boolean);
    var shown = 0;
    items.forEach(function (li, i) {
      var ok = words.every(function (w) { return text[i].indexOf(w) !== -1; });
      li.hidden = !ok;
      if (ok) { shown++; }
    });
    if (status) {
      status.textContent = words.length ? (shown === 1 ? '1 collection' : shown + ' collections') : '';
    }
  }
  input.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(apply, 120); });
})();
