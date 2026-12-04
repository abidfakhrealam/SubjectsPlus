/**
 * Course reading lists (4.8.8): when a list on the page has titles whose availability is out of date
 * (data-stale="1"), ask subjects/reading-list.php?list=N&format=json, which checks a few titles in the catalogue,
 * and update the badges. At most 4 rounds per list, 4 seconds apart. No jQuery.
 */
(function () {
  'use strict';
  var KNOWN = ['available', 'out', 'library', 'online', 'none', 'unknown'];

  function update(root, items) {
    var changed = 0;
    Object.keys(items || {}).forEach(function (id) {
      var badge = root.querySelector('.sp-avail[data-item="' + String(parseInt(id, 10)) + '"]');
      var it = items[id];
      if (!badge || !it || typeof it.text !== 'string') return;
      var status = KNOWN.indexOf(it.status) >= 0 ? it.status : 'unknown';
      if (badge.textContent !== it.text) changed++;
      badge.textContent = it.text;
      KNOWN.forEach(function (k) { badge.classList.remove('sp-avail--' + k); });
      badge.classList.add('sp-avail--' + status);
    });
    return changed;
  }

  function run(root, round) {
    var url = root.getAttribute('data-refresh');
    if (!url || !window.fetch || round > 4) return;
    fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (j) {
        if (!j) return;
        var n = update(root, j.items);
        var live = root.querySelector('.sp-reading-list__live');
        if (live && n) live.textContent = root.getAttribute('data-updated-text') || 'Availability updated.';
        if (j.more) setTimeout(function () { run(root, round + 1); }, 4000);
        else root.removeAttribute('data-stale');
      })
      .catch(function () {});
  }

  function init() {
    var lists = document.querySelectorAll('[data-sp-reading-list][data-stale="1"]');
    for (var i = 0; i < lists.length; i++) run(lists[i], 1);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
