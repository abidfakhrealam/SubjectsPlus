/*!
 * Guide builder: where the guide bar sits, and whether the guide is saved (control/guides/guide.php).
 *
 * - The guide bar (guide title, "Save changes", view / history links) is fixed to the top of the
 *   window. It had no "top", so browsers drew it below the whole guide, out of sight: the save button
 *   could not be found. It now sits under the staff toolbar and menu, and at the top of the window
 *   once those have scrolled away.
 * - The save button is always shown: "Save changes" when something is not saved yet, "All changes
 *   saved" (disabled) otherwise. The guide scripts still call fadeIn / fadeOut on it; those calls now
 *   set this state instead of hiding the button.
 * - A failed save is reported and the changes stay marked as unsaved (the old code hid the button as if
 *   the save had worked).
 * - Leaving the page with unsaved changes asks first; Ctrl+S / Cmd+S saves.
 */
(function (root) {
  'use strict';
  var $ = root.jQuery;
  var doc = root.document;
  var bar = doc.getElementById('guide-parent-wrap');
  var btn = doc.getElementById('save_guide');
  if (!$ || !bar || !btn) return;

  // ---------- position of the guide bar ----------
  function place() {
    var y = 0;
    var el = bar.previousElementSibling;
    for (; el; el = el.previousElementSibling) {
      if (/^(SCRIPT|STYLE|LINK|META)$/.test(el.tagName)) continue;
      var cs = root.getComputedStyle(el);
      // only block-level page chrome above the bar (toolbar, staff menu, notices); the skip-link target
      // is an empty inline span that browsers place far down the page
      if (cs.display === 'none' || cs.display.indexOf('inline') === 0 || cs.position === 'fixed' || cs.position === 'absolute') continue;
      var r = el.getBoundingClientRect();
      if (r.height > 0) y = Math.max(y, r.bottom);
    }
    bar.style.top = Math.max(0, Math.round(y)) + 'px';
    // the tab that opens the guide tools sits just below the bar (it covered the staff-menu button)
    var trig = doc.querySelector('#main-options .trigger-main-options');
    if (trig) trig.style.top = Math.round(bar.getBoundingClientRect().bottom + 12) + 'px';
    // the guide starts below the bar
    var wrap = doc.querySelector('.guidewrapper');
    if (wrap) wrap.style.marginTop = Math.max(87, bar.offsetHeight + 31) + 'px';
  }
  var queued = false;
  function later() {
    if (queued) return;
    queued = true;
    (root.requestAnimationFrame || root.setTimeout)(function () { queued = false; place(); });
  }
  root.addEventListener('scroll', later, { passive: true });
  root.addEventListener('resize', later);
  $(doc).on('sp:guide-layout', function () { root.setTimeout(place, 220); later(); });
  $(place);
  root.addEventListener('load', place);

  // ---------- save state ----------
  var dirty = false;
  var announce = function (msg) {
    var s = doc.getElementById('sp-save-status');
    if (!s) {
      s = doc.createElement('span');
      s.id = 'sp-save-status';
      s.className = 'sp-save-status';
      s.setAttribute('role', 'status');
      btn.parentNode.insertBefore(s, btn.nextSibling);
    }
    s.textContent = msg;
    s.title = msg; // the bar may cut a long message short
  };
  function render() {
    btn.style.display = 'inline-block';
    btn.style.opacity = '';
    btn.disabled = !dirty;
    btn.textContent = dirty ? 'Save changes' : 'All changes saved';
    btn.setAttribute('data-sp-dirty', dirty ? '1' : '0');
    btn.classList.toggle('sp-save-clean', !dirty);
  }
  function setDirty(v) {
    if (v === dirty) return;
    dirty = v;
    render();
    announce(v ? 'Unsaved changes' : '');
  }
  root.spGuideDirty = function () { return dirty; };
  // the guide scripts show / hide the button to say "there are changes" / "all saved"
  function wrap(method, value) {
    var orig = $.fn[method];
    $.fn[method] = function () {
      var mine = this.filter('#save_guide');
      if (!mine.length) return orig.apply(this, arguments);
      setDirty(value);
      if (!value) announce('All changes saved');
      var rest = this.not('#save_guide');
      if (rest.length) orig.apply(rest, arguments);
      return this;
    };
  }
  wrap('fadeIn', true);
  wrap('show', true);
  wrap('fadeOut', false);
  wrap('hide', false);
  render();

  // a save that fails must not look saved
  $(doc).ajaxError(function (e, xhr, settings) {
    if (!settings || !/helpers\/(save_guide|guide_data)\.php/.test(settings.url || '')) return;
    if (/flag=(drop)\b/.test(String(settings.data || ''))) return; // loading a new box, not saving
    dirty = false; // force the change below to render and announce
    setDirty(true);
    announce('Saving failed (' + (xhr.status || 'no connection') + '). Your changes are not saved yet: try “Save changes” again.');
  });

  root.addEventListener('beforeunload', function (e) {
    if (!dirty) return undefined;
    e.preventDefault();
    e.returnValue = '';
    return '';
  });

  doc.addEventListener('keydown', function (e) {
    if ((e.ctrlKey || e.metaKey) && !e.altKey && (e.key === 's' || e.key === 'S')) {
      e.preventDefault();
      if (dirty) btn.click();
      else announce('All changes saved');
    }
  });
})(window);
