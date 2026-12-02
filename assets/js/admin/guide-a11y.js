/*!
 * Keyboard and screen-reader access for the guide builder (control/guides/guide.php).
 *
 * - Box and section controls (edit, delete, move, delete section) were mouse-only icons: they
 *   become buttons that can be reached with Tab and used with Enter or Space, and get a name.
 * - The tab bar's "add tab", "collapse boxes" and per-tab settings icons sat inside the tab list,
 *   which is invalid for screen readers. They are replaced by real buttons next to the tab list.
 *   The buttons trigger the original controls, so the guide scripts are unchanged.
 * - jQuery UI puts role="tab" on each <li> and leaves a focusable link inside it (nested controls).
 *   The tab role, state and keyboard handling move to the link; the <li> becomes presentation.
 *   The links keep their href, which the guide scripts use to find tabs.
 * - Decorative scroll handles are taken out of the tab order.
 * - Each box gets a "Move" button: a dialog moves it up or down, or to any column of any section on
 *   any tab, without drag-and-drop. The guide is saved the same way as after a drag.
 * - The box drawer (new boxes) and its flyout trigger work with Enter / Space, not only with the mouse.
 * - Sections: the move handle opens a dialog to move the section up or down on its tab.
 * - Tabs: the tab-order list in the Tabs flyout gets "Move up" / "Move down" buttons per tab; the
 *   "create a new guide from tabs" lists get "Add to the new guide" / "Remove" buttons.
 * - Box settings (close, remove), the per-box collapse arrow and the staff-menu toggle work with the keyboard.
 * - Moving the focus into a section selects it (layouts apply to the selected section), as a click does.
 * - The guide tools flyout: its trigger says whether it is open, and its content cannot be reached with
 *   Tab while it is closed (it sits off-screen).
 * - New, unsaved boxes get unique ids for their settings. They were all "notitle-", "delete-", ...:
 *   the labels of a second new box switched the first box's settings, and on saving, the settings of a
 *   new box were looked up as "notitle-<box id>" and lost.
 * Runs again whenever boxes, sections or tabs are added.
 */
(function (root) {
  'use strict';
  var $ = root.jQuery;
  var doc = root.document;
  if (!$ || !doc.getElementById('tabs')) return;

  function nameOf(el) {
    var t = el.getAttribute('aria-label') || el.getAttribute('title');
    if (t) return t;
    var inner = el.querySelector('[title]');
    return inner ? inner.getAttribute('title') : '';
  }

  function makeButton(el) {
    if (el.getAttribute('data-sp-a11y') === '1') return;
    el.setAttribute('data-sp-a11y', '1');
    el.setAttribute('role', 'button');
    el.setAttribute('tabindex', '0');
    var name = nameOf(el);
    if (name) el.setAttribute('aria-label', name);
    Array.prototype.forEach.call(el.querySelectorAll('i'), function (i) { i.setAttribute('aria-hidden', 'true'); });
    if (el.tagName === 'I') el.removeAttribute('aria-hidden');
  }

  function tool(id, label, icon) {
    var b = doc.createElement('button');
    b.type = 'button';
    b.id = id;
    b.className = 'sp-tab-tool';
    b.setAttribute('aria-label', label);
    b.title = label;
    b.innerHTML = '<i class="fa ' + icon + '" aria-hidden="true"></i>';
    return b;
  }

  function tabTools() {
    var tabs = doc.getElementById('tabs');
    var nav = tabs.querySelector(':scope > ul[role="tablist"]');
    if (!nav || tabs.classList.contains('sp-tab-tools-ready')) return;
    tabs.classList.add('sp-tab-tools-ready');
    if (doc.getElementById('add_tab')) {
      var add = tool('sp-add-tab', 'Add a tab', 'fa-plus');
      add.addEventListener('click', function () { $('#add_tab').trigger('click'); });
      tabs.insertBefore(add, nav);
    }
    var after = nav.nextSibling;
    if (doc.getElementById('expand_tab')) {
      var exp = tool('sp-expand-boxes', 'Collapse all boxes', 'fa-chevron-up');
      exp.setAttribute('aria-expanded', 'true');
      exp.addEventListener('click', function () {
        $('#expand_tab').trigger('click');
        var open = $('#expand_tab i').hasClass('fa-chevron-up');
        exp.setAttribute('aria-expanded', String(open));
        exp.setAttribute('aria-label', open ? 'Collapse all boxes' : 'Expand all boxes');
        exp.title = exp.getAttribute('aria-label');
        exp.firstChild.className = 'fa ' + (open ? 'fa-chevron-up' : 'fa-chevron-down');
      });
      tabs.insertBefore(exp, after);
    }
    if (tabs.querySelector('.alter_tab')) {
      var set = tool('sp-tab-settings', 'Settings of the selected tab (rename, hide, link, delete)', 'fa-cog');
      set.addEventListener('click', function () { $('#tabs .ui-tabs-nav li.ui-tabs-active .alter_tab').first().trigger('click'); });
      tabs.insertBefore(set, after);
    }
  }

  var syncing = false;
  /** Tab semantics on the links, not on the list items. Re-run after jQuery UI changes the tabs. */
  function tabRoles() {
    var nav = doc.querySelector('#tabs > ul.ui-tabs-nav');
    if (!nav) return;
    // jQuery UI finds a tab's panel through the list item's aria-controls, which moves to the link
    var inst = $('#tabs').tabs && $('#tabs').tabs('instance');
    if (inst && !inst.spA11y) {
      inst.spA11y = true;
      var own = inst._getPanelForTab;
      inst._getPanelForTab = function (tab) {
        var id = $(tab).attr('aria-controls') || $(tab).children('a').attr('aria-controls');
        return id ? this.element.find(this._sanitizeSelector('#' + id)) : own.call(this, tab);
      };
    }
    syncing = true;
    Array.prototype.forEach.call(nav.children, function (li) {
      var a = li.querySelector(':scope > a.ui-tabs-anchor');
      if (!a) return;
      var active = li.classList.contains('ui-tabs-active');
      var controls = li.getAttribute('aria-controls') || a.getAttribute('aria-controls') || (a.getAttribute('href') || '').replace(/^#/, '');
      ['role', 'tabindex', 'aria-selected', 'aria-expanded', 'aria-controls', 'aria-labelledby'].forEach(function (n) { li.removeAttribute(n); });
      li.setAttribute('role', 'presentation');
      a.setAttribute('role', 'tab');
      a.setAttribute('aria-selected', String(active));
      a.setAttribute('aria-controls', controls);
      a.setAttribute('tabindex', active ? '0' : '-1');
    });
    syncing = false;
  }

  // ---------- unique ids for the settings of new (unsaved) boxes ----------
  function newBoxIds(scope) {
    Array.prototype.forEach.call(scope.querySelectorAll('.pluslet[name^="new-pluslet"]'), function (box) {
      var bid = box.id;
      if (!bid || box.getAttribute('data-sp-ids') === bid) return;
      box.setAttribute('data-sp-ids', bid);
      var n = 0;
      Array.prototype.forEach.call(box.querySelectorAll('[id$="-"]'), function (el) {
        var old = el.id;
        // "delete-<number>" means a saved box to the delete handler: keep these non-numeric
        el.id = old === 'delete-' ? 'delete-new' + bid + (n++ ? '-' + n : '') : old + bid;
        Array.prototype.forEach.call(box.querySelectorAll('label[for="' + old + '"]'), function (l) { l.setAttribute('for', el.id); });
      });
    });
  }

  // ---------- guide tools flyout: state and no hidden tab stops ----------
  function flyoutState() {
    var panel = doc.getElementById('main-options');
    var trig = panel && panel.querySelector('.trigger-main-options');
    if (!panel || !trig) return;
    var open = panel.getBoundingClientRect().left > -20;
    trig.setAttribute('aria-expanded', String(open));
    Array.prototype.forEach.call(panel.children, function (c) {
      if (c === trig) return;
      if (open) c.removeAttribute('inert'); else c.setAttribute('inert', '');
    });
  }
  doc.addEventListener('click', function (e) {
    if (e.target.closest && e.target.closest('.trigger-main-options, #main-options-close')) {
      // the panel slides; check where it ended up
      [50, 450, 900].forEach(function (t) { root.setTimeout(flyoutState, t); });
    }
  });

  // ---------- new guide from tabs: buttons instead of drag-and-drop ----------
  function newGuideButtons() {
    var src = doc.getElementById('categories-source'), dst = doc.getElementById('categories-chosen');
    if (!src || !dst) return;
    [src, dst].forEach(function (list) {
      Array.prototype.forEach.call(list.children, function (li) {
        if (li.tagName !== 'LI' || !/_\d+$/.test(li.id || '')) return;
        var inNew = list === dst, b = li.querySelector('.sp-newguide-tab');
        var name = li.getAttribute('title') || txt(li).replace(/(Add to|Remove from) the new guide.*$/, '').trim();
        if (!b) {
          b = doc.createElement('button');
          b.type = 'button';
          b.className = 'sp-newguide-tab sp-box-tool';
          li.appendChild(b);
        }
        if (b.getAttribute('data-in') === String(inNew)) return;
        b.setAttribute('data-in', String(inNew));
        b.setAttribute('aria-label', (inNew ? 'Remove from the new guide: ' : 'Add to the new guide: ') + name);
        b.title = inNew ? 'Remove from the new guide' : 'Add to the new guide';
        b.innerHTML = '<i class="fa ' + (inNew ? 'fa-minus' : 'fa-plus') + '" aria-hidden="true"></i>';
      });
    });
  }
  $(doc).on('click', '.sp-newguide-tab', function (e) {
    e.preventDefault();
    e.stopPropagation();
    var li = this.closest('li'), toNew = this.getAttribute('data-in') !== 'true';
    var target = doc.getElementById(toNew ? 'categories-chosen' : 'categories-source');
    target.appendChild(li);
    newGuideButtons();
    var name = li.getAttribute('title') || txt(li);
    status((toNew ? 'Added “' + name + '” to the new guide' : 'Removed “' + name + '” from the new guide') + ': ' +
      doc.getElementById('categories-chosen').querySelectorAll(':scope > li').length + ' tab(s) chosen.');
    li.querySelector('.sp-newguide-tab').focus();
  });
  $(doc).on('mousedown', '.sp-newguide-tab', function (e) { e.stopPropagation(); });

  // ---------- focus selects the section (layouts apply to the selected section) ----------
  doc.addEventListener('focusin', function (e) {
    var sec = e.target.closest && e.target.closest('.sp_section');
    if (!sec || sec.classList.contains('section_selected_area')) return;
    var ctl = sec.querySelector(':scope > .sp_section_controls');
    if (ctl) $(ctl).trigger('click'); // the guide scripts' own selection (highlight, layouts, delete control)
  });
  // the per-box collapse arrow: keep its name and state in step
  doc.addEventListener('click', function (e) {
    var i = e.target.closest && e.target.closest('.expand_collapse > i[data-sp-a11y]');
    if (!i) return;
    root.setTimeout(function () {
      var open = i.classList.contains('fa-angle-up');
      i.setAttribute('aria-expanded', String(open));
      i.setAttribute('aria-label', (open ? 'Collapse box: ' : 'Expand box: ') + boxTitle(i.closest('.pluslet') || i));
    }, 0);
  });

  // ---------- moving boxes without drag-and-drop ----------
  function txt(el) { return el ? (el.textContent || '').replace(/\s+/g, ' ').trim() : ''; }
  function boxTitle(box) {
    var t = txt(box.querySelector('.titlebar_text'));
    return t || txt(box.querySelector('input[id^=pluslet-update-title], input[id^=pluslet-new-title]')) || 'Untitled box';
  }
  function status(msg) {
    var s = doc.getElementById('sp-move-status');
    if (!s) {
      s = doc.createElement('div');
      s.id = 'sp-move-status';
      s.className = 'sp-visually-hidden';
      s.setAttribute('role', 'status');
      doc.body.appendChild(s);
    }
    s.textContent = '';
    root.setTimeout(function () { s.textContent = msg; }, 60);
  }
  function tabName(panel) {
    var a = panel && doc.querySelector('#tabs > ul a[href="#' + panel.id + '"]');
    return txt(a) || 'Tab';
  }
  /** Columns a box can go to: every column with a width in the layout, of every section, of every tab. */
  function targets() {
    var out = [];
    Array.prototype.forEach.call(doc.querySelectorAll('#tabs > div[id^="tabs-"]'), function (panel) {
      var secs = panel.querySelectorAll('.sp_section');
      Array.prototype.forEach.call(secs, function (sec, si) {
        var widths = String(sec.getAttribute('data-layout') || '4-4-4').split('-').map(Number);
        var cols = [];
        [0, 1, 2].forEach(function (i) {
          var c = sec.querySelector('.portal-column-' + i);
          if (c && widths[i] > 0) cols.push(c);
        });
        var names = cols.length === 3 ? ['left column', 'middle column', 'right column']
          : cols.length === 2 ? ['left column', 'right column'] : ['column'];
        cols.forEach(function (c, ci) {
          out.push({ col: c, tab: tabName(panel), panel: panel,
            label: (secs.length > 1 ? 'section ' + (si + 1) + ', ' : '') + names[ci] });
        });
      });
    });
    return out;
  }
  function boxesIn(col) { return Array.prototype.filter.call(col.children, function (c) { return c.classList.contains('pluslet'); }); }
  function where(box) {
    var t = targets(), col = box.parentNode;
    for (var i = 0; i < t.length; i++) if (t[i].col === col) return t[i];
    return null;
  }
  function saved() {
    if (typeof root.saveSetup === 'function') {
      root.saveSetup().saveGuide();
      $('#save_guide').fadeOut();
    } else {
      $('#save_guide').fadeIn();
    }
  }
  function placeAfterMove(box, t) {
    var active = doc.querySelector('#tabs > ul > li.ui-tabs-active > a[href^="#tabs-"]');
    if (t && t.panel && (!active || active.getAttribute('href') !== '#' + t.panel.id)) {
      var a = doc.querySelector('#tabs > ul a[href="#' + t.panel.id + '"]');
      if (a) a.click();
    }
    var btn = box.querySelector('.sp-move-box');
    if (btn) { btn.focus(); btn.scrollIntoView({ block: 'nearest' }); }
  }
  function moveBy(box, step) {
    var list = boxesIn(box.parentNode), i = list.indexOf(box), other = list[i + step];
    if (!other) return false;
    if (step < 0) other.parentNode.insertBefore(box, other); else other.parentNode.insertBefore(box, other.nextSibling);
    saved();
    var n = boxesIn(box.parentNode).indexOf(box) + 1, tt = where(box);
    status('Moved “' + boxTitle(box) + '” ' + (step < 0 ? 'up' : 'down') + ': now ' + n + ' of ' + list.length + (tt ? ' in ' + tt.tab + ', ' + tt.label : '') + '.');
    placeAfterMove(box, null);
    return true;
  }
  function moveTo(box, t, atTop) {
    var col = t.col, first = boxesIn(col)[0];
    if (atTop && first) col.insertBefore(box, first);
    else {
      var last = boxesIn(col).pop();
      col.insertBefore(box, last ? last.nextSibling : col.firstChild);
    }
    saved();
    status('Moved “' + boxTitle(box) + '” to ' + t.tab + ', ' + t.label + (atTop ? ' (top)' : ' (bottom)') + '.');
    placeAfterMove(box, t);
  }

  var dlg = null;
  function dialog() {
    if (dlg) return dlg;
    dlg = doc.createElement('dialog');
    dlg.id = 'sp-move-dialog';
    dlg.className = 'sp-move-dialog';
    dlg.setAttribute('aria-labelledby', 'sp-move-title');
    dlg.innerHTML =
      '<h2 id="sp-move-title"></h2>' +
      '<p id="sp-move-where" class="sp-meta"></p>' +
      '<div class="sp-move-row"><button type="button" class="sp-btn sp-btn--secondary" data-move="up">Move up</button> ' +
      '<button type="button" class="sp-btn sp-btn--secondary" data-move="down">Move down</button></div>' +
      '<div class="sp-move-row"><label for="sp-move-target">Move to</label> <select id="sp-move-target"></select></div>' +
      '<fieldset class="sp-move-row"><legend>Position</legend>' +
      '<label><input type="radio" name="sp-move-pos" value="top"> Top</label> ' +
      '<label><input type="radio" name="sp-move-pos" value="bottom" checked> Bottom</label></fieldset>' +
      '<div class="sp-move-row"><button type="button" class="sp-btn" data-move="to">Move</button> ' +
      '<button type="button" class="sp-btn sp-btn--secondary" data-move="cancel">Cancel</button></div>';
    doc.body.appendChild(dlg);
    dlg.addEventListener('click', function (e) {
      var b = e.target.closest && e.target.closest('button[data-move]');
      if (!b) return;
      var box = dlg.spBox, what = b.getAttribute('data-move');
      if (what === 'cancel' || !box) { close(true); return; }
      if (what === 'up' || what === 'down') { close(false); moveBy(box, what === 'up' ? -1 : 1); return; }
      var t = dlg.spTargets[Number(dlg.querySelector('#sp-move-target').value)];
      var top = dlg.querySelector('input[name="sp-move-pos"]:checked').value === 'top';
      close(false);
      if (t) moveTo(box, t, top);
    });
    dlg.addEventListener('cancel', function (e) { e.preventDefault(); close(true); });
    return dlg;
  }
  function close(refocus) {
    var box = dlg.spBox;
    if (dlg.open) dlg.close();
    dlg.spBox = null;
    if (refocus && box) { var b = box.querySelector('.sp-move-box'); if (b) b.focus(); }
  }
  function openMove(box) {
    var d = dialog(), here = where(box), list = boxesIn(box.parentNode), i = list.indexOf(box);
    var t = targets();
    d.spBox = box;
    d.spTargets = t;
    d.querySelector('#sp-move-title').textContent = 'Move “' + boxTitle(box) + '”';
    d.querySelector('#sp-move-where').textContent = 'Now: ' + (here ? here.tab + ', ' + here.label + ', ' : '') + (i + 1) + ' of ' + list.length + '.';
    d.querySelector('[data-move="up"]').disabled = i <= 0;
    d.querySelector('[data-move="down"]').disabled = i >= list.length - 1;
    var sel = d.querySelector('#sp-move-target'), html = '', group = null;
    t.forEach(function (x, k) {
      if (x.tab !== group) { if (group !== null) html += '</optgroup>'; group = x.tab; html += '<optgroup label="' + $('<i>').text(x.tab).html() + '">'; }
      html += '<option value="' + k + '"' + (here && x.col === here.col ? ' selected' : '') + '>' + $('<i>').text(x.tab + ' – ' + x.label + (here && x.col === here.col ? ' (current)' : '')).html() + '</option>';
    });
    sel.innerHTML = html + (group !== null ? '</optgroup>' : '');
    if (typeof d.showModal === 'function') d.showModal(); else d.setAttribute('open', '');
    (d.querySelector('[data-move="up"]:not([disabled])') || d.querySelector('[data-move="down"]:not([disabled])') || sel).focus();
  }
  function moveButtons(scope) {
    Array.prototype.forEach.call(scope.querySelectorAll('.pluslet[id^="pluslet-"] > .titlebar > .titlebar_options'), function (opts) {
      if (opts.querySelector('.sp-move-box')) return;
      var box = opts.closest('.pluslet');
      if (!box.closest('.portal-column') || box.classList.contains('unsortable')) return;
      var b = doc.createElement('button');
      b.type = 'button';
      b.className = 'sp-move-box sp-box-tool';
      b.setAttribute('aria-haspopup', 'dialog');
      b.innerHTML = '<i class="fa fa-arrows" aria-hidden="true"></i>';
      b.setAttribute('aria-label', 'Move box: ' + boxTitle(box));
      b.title = 'Move box';
      opts.insertBefore(b, opts.firstChild);
    });
  }
  $(doc).on('click', '.sp-move-box', function (e) {
    e.preventDefault();
    e.stopPropagation();
    openMove(this.closest('.pluslet'));
  });
  // keep the jQuery UI drag handle from starting a drag on the button
  $(doc).on('mousedown', '.sp-move-box', function (e) { e.stopPropagation(); });

  // ---------- sections: up / down without drag-and-drop ----------
  function sectionsOf(sec) { return Array.prototype.filter.call(sec.parentNode.children, function (c) { return c.classList.contains('sp_section'); }); }
  var sdlg = null;
  function sectionDialog() {
    if (sdlg) return sdlg;
    sdlg = doc.createElement('dialog');
    sdlg.id = 'sp-section-dialog';
    sdlg.className = 'sp-move-dialog';
    sdlg.setAttribute('aria-labelledby', 'sp-section-title');
    sdlg.innerHTML = '<h2 id="sp-section-title"></h2><p id="sp-section-where" class="sp-meta"></p>' +
      '<div class="sp-move-row"><button type="button" class="sp-btn sp-btn--secondary" data-sec="up">Move up</button> ' +
      '<button type="button" class="sp-btn sp-btn--secondary" data-sec="down">Move down</button> ' +
      '<button type="button" class="sp-btn sp-btn--secondary" data-sec="cancel">Cancel</button></div>';
    doc.body.appendChild(sdlg);
    function done(refocus) {
      var sec = sdlg.spSection;
      if (sdlg.open) sdlg.close();
      sdlg.spSection = null;
      if (refocus && sec) { var h = sec.querySelector('.section_sort'); if (h) h.focus(); }
    }
    sdlg.addEventListener('cancel', function (e) { e.preventDefault(); done(true); });
    sdlg.addEventListener('click', function (e) {
      var b = e.target.closest && e.target.closest('button[data-sec]');
      if (!b) return;
      var sec = sdlg.spSection, what = b.getAttribute('data-sec');
      if (what === 'cancel' || !sec) { done(true); return; }
      var list = sectionsOf(sec), i = list.indexOf(sec), other = list[i + (what === 'up' ? -1 : 1)];
      done(false);
      if (!other) return;
      if (what === 'up') other.parentNode.insertBefore(sec, other); else other.parentNode.insertBefore(sec, other.nextSibling);
      saved();
      status('Moved the section ' + what + ': now section ' + (sectionsOf(sec).indexOf(sec) + 1) + ' of ' + list.length + ' on ' + tabName(sec.closest('[id^="tabs-"]')) + '.');
      var h = sec.querySelector('.section_sort');
      if (h) { h.focus(); h.scrollIntoView({ block: 'nearest' }); }
    });
    return sdlg;
  }
  function openSection(sec) {
    var d = sectionDialog(), list = sectionsOf(sec), i = list.indexOf(sec);
    d.spSection = sec;
    d.querySelector('#sp-section-title').textContent = 'Move section ' + (i + 1);
    d.querySelector('#sp-section-where').textContent = 'Section ' + (i + 1) + ' of ' + list.length + ' on ' + tabName(sec.closest('[id^="tabs-"]')) + '.';
    d.querySelector('[data-sec="up"]').disabled = i <= 0;
    d.querySelector('[data-sec="down"]').disabled = i >= list.length - 1;
    if (typeof d.showModal === 'function') d.showModal(); else d.setAttribute('open', '');
    (d.querySelector('[data-sec="up"]:not([disabled])') || d.querySelector('[data-sec="down"]:not([disabled])') || d.querySelector('[data-sec="cancel"]')).focus();
  }
  // a plain click (or Enter / Space) on the section move handle; a drag does not end in a click
  $(doc).on('click', '.section_sort', function (e) {
    var sec = this.closest('.sp_section');
    if (!sec) return;
    e.preventDefault();
    openSection(sec);
  });

  // ---------- tab order (Tabs flyout) ----------
  function tabOrderButtons() {
    var list = doc.getElementById('flayout-tab-list');
    if (!list) return;
    var items = Array.prototype.filter.call(list.children, function (li) { return /^item_\d+$/.test(li.id); });
    items.forEach(function (li) {
      if (li.querySelector('.sp-tab-order')) return;
      var name = li.getAttribute('title') || txt(li);
      Array.prototype.forEach.call(li.querySelectorAll('i'), function (i) { i.setAttribute('aria-hidden', 'true'); });
      [['up', 'Move up', 'fa-arrow-up'], ['down', 'Move down', 'fa-arrow-down']].forEach(function (d) {
        var b = doc.createElement('button');
        b.type = 'button';
        b.className = 'sp-tab-order sp-box-tool';
        b.setAttribute('data-dir', d[0]);
        b.setAttribute('aria-label', d[1] + ': ' + name);
        b.title = d[1];
        b.innerHTML = '<i class="fa ' + d[2] + '" aria-hidden="true"></i>';
        li.appendChild(b);
      });
    });
    items.forEach(function (li, k) {
      li.querySelector('.sp-tab-order[data-dir="up"]').disabled = k === 0;
      li.querySelector('.sp-tab-order[data-dir="down"]').disabled = k === items.length - 1;
    });
  }
  $(doc).on('click', '.sp-tab-order', function (e) {
    e.preventDefault();
    e.stopPropagation();
    var li = this.closest('li'), dir = this.getAttribute('data-dir');
    var other = dir === 'up' ? li.previousElementSibling : li.nextElementSibling;
    while (other && !/^item_\d+$/.test(other.id)) other = dir === 'up' ? other.previousElementSibling : other.nextElementSibling;
    if (!other) return;
    if (dir === 'up') li.parentNode.insertBefore(li, other); else li.parentNode.insertBefore(li, other.nextSibling);
    tabOrderButtons();
    var items = Array.prototype.filter.call(li.parentNode.children, function (x) { return /^item_\d+$/.test(x.id); });
    status('Moved tab “' + (li.getAttribute('title') || txt(li)) + '” ' + dir + ': now ' + (items.indexOf(li) + 1) + ' of ' + items.length + '. Choose Save Tab Order to keep it.');
    var same = li.querySelector('.sp-tab-order[data-dir="' + dir + '"]');
    (same && !same.disabled ? same : li.querySelector('.sp-tab-order:not([disabled])')).focus();
  });
  // keep the sortable list from starting a drag on these buttons
  $(doc).on('mousedown', '.sp-tab-order', function (e) { e.stopPropagation(); });

  // ---------- new boxes from the drawer, with the keyboard ----------
  function drawer() {
    Array.prototype.forEach.call(doc.querySelectorAll('#box_options .box-item'), function (li) {
      if (li.getAttribute('data-sp-add') === '1') return;
      li.setAttribute('data-sp-add', '1');
      li.setAttribute('role', 'button');
      li.setAttribute('tabindex', '0');
      li.setAttribute('aria-label', 'Add box: ' + txt(li.querySelector('.icon-text') || li));
      Array.prototype.forEach.call(li.querySelectorAll('i'), function (i) { i.setAttribute('aria-hidden', 'true'); });
    });
    // a list may only hold list items: the drawer becomes a named group of buttons
    var ul = doc.getElementById('box_options');
    if (ul && ul.getAttribute('role') !== 'group') { ul.setAttribute('role', 'group'); ul.setAttribute('aria-label', 'Boxes you can add'); }
    var trig = doc.querySelector('.trigger-main-options');
    if (trig && trig.getAttribute('data-sp-a11y') !== '1') {
      trig.setAttribute('data-sp-a11y', '1');
      trig.setAttribute('role', 'button');
      trig.setAttribute('tabindex', '0');
      trig.setAttribute('aria-label', 'Guide tools (add boxes, layout, find boxes)');
      Array.prototype.forEach.call(trig.querySelectorAll('i'), function (i) { i.setAttribute('aria-hidden', 'true'); });
    }
  }
  doc.addEventListener('keydown', function (e) {
    var li = e.target;
    if (!li || li.getAttribute('data-sp-add') !== '1') return;
    if (e.key !== 'Enter' && e.key !== ' ' && e.key !== 'Spacebar') return;
    e.preventDefault();
    var known = {};
    Array.prototype.forEach.call(doc.querySelectorAll('.pluslet'), function (x) { known[x.id] = true; });
    var kind = txt(li.querySelector('.icon-text') || li);
    $(li).trigger('dblclick');
    var tries = 0;
    (function wait() {
      // the new box arrives in a temporary wrapper (id="new-…") that is then replaced: wait for that
      var added = Array.prototype.filter.call(doc.querySelectorAll('.portal-column .pluslet'), function (x) {
        return !known[x.id] && !(x.parentNode && x.parentNode.closest && x.parentNode.closest('[id^="new-"]'));
      })[0];
      if (added) {
        root.setTimeout(function () {
          status('Added a new “' + kind + '” box at the top of the first section. Fill it in and save it.');
          var f = Array.prototype.filter.call(added.querySelectorAll('input:not([type=hidden]):not([type=checkbox]):not([type=radio]), .ql-editor, textarea, select, button'),
            function (el) { return el.offsetParent !== null; })[0];
          if (f) f.focus();
        }, 300);
        return;
      }
      if (++tries < 80) root.setTimeout(wait, 100);
    })();
  });

  function enhance() {
    var scope = doc.querySelector('.guidewrapper') || doc.body;
    moveButtons(scope);
    drawer();
    tabOrderButtons();
    Array.prototype.forEach.call(scope.querySelectorAll('.section_sort'), function (h) {
      h.setAttribute('aria-haspopup', 'dialog');
      if (!h.getAttribute('data-sp-named')) { h.setAttribute('data-sp-named', '1'); h.setAttribute('aria-label', 'Move section'); }
    });
    Array.prototype.forEach.call(scope.querySelectorAll('.titlebar_options a[id], .section_sort, .section_remove, .box_settings a.close-settings, .box_settings a[id^="delete-"], .expand_collapse > i'), makeButton);
    Array.prototype.forEach.call(scope.querySelectorAll('.expand_collapse > i[data-sp-a11y]'), function (i) {
      var open = i.classList.contains('fa-angle-up');
      i.setAttribute('aria-expanded', String(open));
      i.setAttribute('aria-label', (open ? 'Collapse box: ' : 'Expand box: ') + boxTitle(i.closest('.pluslet') || i));
    });
    newBoxIds(scope);
    Array.prototype.forEach.call(scope.querySelectorAll('.pluslet input.edit-input:not([aria-label])'), function (inp) {
      if (!(inp.labels && inp.labels.length)) inp.setAttribute('aria-label', 'Box title');
    });
    flyoutState();
    newGuideButtons();
    // the per-tab cog stays for mouse users; keyboard and screen-reader users use the tab bar button
    Array.prototype.forEach.call(doc.querySelectorAll('#tabs .alter_tab'), function (s) { s.setAttribute('aria-hidden', 'true'); });
    Array.prototype.forEach.call(doc.querySelectorAll('.enscroll-track a.handle, a.handle[href=""]'), function (h) {
      h.setAttribute('tabindex', '-1');
      h.setAttribute('aria-hidden', 'true');
    });
    tabTools();
    tabRoles();
  }

  // arrow keys between tabs (the role moved to the links, so jQuery UI's own key handling no longer applies)
  doc.addEventListener('keydown', function (e) {
    var a = e.target;
    if (!a || a.getAttribute('role') !== 'tab' || !a.closest('#tabs > ul.ui-tabs-nav')) return;
    var all = Array.prototype.slice.call(a.closest('ul').querySelectorAll(':scope > li > a[role="tab"]'));
    var i = all.indexOf(a), next = null;
    if (e.key === 'ArrowRight' || e.key === 'ArrowDown') next = all[(i + 1) % all.length];
    else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') next = all[(i - 1 + all.length) % all.length];
    else if (e.key === 'Home') next = all[0];
    else if (e.key === 'End') next = all[all.length - 1];
    else if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); e.stopPropagation(); a.click(); return; }
    if (!next) return;
    e.preventDefault();
    e.stopPropagation(); // jQuery UI's own handler on the list items would act on the same key
    next.click();
    next.focus();
  }, true);

  // Enter / Space on the converted controls
  doc.addEventListener('keydown', function (e) {
    var t = e.target;
    if (!t || t.getAttribute('data-sp-a11y') !== '1') return;
    if (e.key === 'Enter' || e.key === ' ' || e.key === 'Spacebar') {
      e.preventDefault();
      $(t).trigger('click');
    }
  });

  var pending = false;
  function later() {
    if (pending) return;
    pending = true;
    root.setTimeout(function () { pending = false; enhance(); }, 50);
  }
  $(enhance);
  root.addEventListener('load', enhance);
  $(doc).on('tabsactivate tabscreate', '#tabs', tabRoles);
  if (typeof root.MutationObserver === 'function') {
    new root.MutationObserver(function (changes) {
      for (var i = 0; i < changes.length; i++) {
        var c = changes[i];
        if (c.addedNodes.length && !(c.target.closest && c.target.closest('.ql-editor'))) { later(); return; }
      }
    }).observe(doc.body, { childList: true, subtree: true });
    // jQuery UI writes role/tabindex/aria-selected back onto the list items when tabs change
    new root.MutationObserver(function () { if (!syncing) later(); })
      .observe(doc.getElementById('tabs'), { attributes: true, subtree: true, attributeFilter: ['role', 'tabindex', 'aria-selected'] });
  }
})(window);
