/*!
 * SubjectsPlus rich-text editor (Quill 2).
 *
 * Turns every <textarea class="sp-editor"> written by SubjectsPlus\Core\Editor::render() into the
 * visual editor, also when guide boxes are added later by AJAX. The textarea stays the field that
 * is submitted and read, so forms and the guide's save code need no editor-specific code.
 *
 * Content rules (keep in step with lib/SubjectsPlus/Core/Editor.php):
 *  - HTML the visual editor cannot keep exactly opens in HTML mode (see unsupported()).
 *  - Stored HTML is not rewritten until somebody edits it.
 *  - Output is plain semantic HTML: <ul>/<ol> lists, text-align styles, no editor classes.
 */
(function (root) {
  'use strict';
  if (root.SPEditor) return;
  var doc = root.document;
  var Quill = root.Quill;

  /* ------------------------------------------------------------ content rules */

  var ELEMENTS = {
    p: ['style', 'class'], div: ['style', 'class'], br: [],
    h1: ['style', 'class'], h2: ['style', 'class'], h3: ['style', 'class'],
    h4: ['style', 'class'], h5: ['style', 'class'], h6: ['style', 'class'],
    blockquote: ['style', 'class'], pre: ['data-language'],
    ul: [], ol: [], li: ['style', 'class', 'data-list'],
    strong: [], b: [], em: [], i: [], u: [], s: [], strike: [], sub: [], sup: [], code: [],
    a: ['href', 'target', 'rel'], img: ['src', 'alt', 'width', 'height', 'style'],
    span: ['class', 'contenteditable', 'style']
  };

  function urlOk(url, image) {
    var u = (url === null || url === undefined ? '' : String(url)).trim();
    // eslint-disable-next-line no-control-regex -- control characters are exactly what is refused
    if (u === '' || /[\x00-\x1f\x7f]/.test(u)) return false;
    var m = /^([a-z][a-z0-9+.-]*):/i.exec(u);
    if (m) {
      var scheme = m[1].toLowerCase();
      return image ? (scheme === 'http' || scheme === 'https')
        : ['http', 'https', 'mailto', 'tel'].indexOf(scheme) > -1;
    }
    return true;
  }
  function classOk(tag, value) {
    return value.split(/\s+/).filter(Boolean).every(function (c) {
      if (tag === 'span') return /^subsplus_[a-z_]+$/.test(c) || c === 'ql-ui';
      if (tag === 'div' && /^ql-code-block(-container)?$/.test(c)) return true;
      return /^ql-(align-(left|center|right|justify)|indent-[1-8])$/.test(c);
    });
  }
  function styleOk(tag, value) {
    return value.split(';').map(function (d) { return d.trim(); }).filter(Boolean).every(function (decl) {
      var i = decl.indexOf(':');
      if (i < 0) return false;
      var prop = decl.slice(0, i).trim().toLowerCase();
      var val = decl.slice(i + 1).trim().toLowerCase();
      if (tag === 'img') return (prop === 'width' || prop === 'height') && /^\d{1,4}px$/.test(val);
      if (tag === 'span') return prop === 'background' && /^#[0-9a-f]{3,6}$/.test(val);
      return prop === 'text-align' && ['left', 'center', 'right', 'justify'].indexOf(val) > -1;
    });
  }
  function attributeOk(tag, name, value) {
    switch (name) {
      case 'href': return urlOk(value, false);
      case 'src': return urlOk(value, true);
      case 'target': return value === '_blank';
      case 'rel': return /^(noopener|noreferrer|nofollow)( (noopener|noreferrer|nofollow))*$/i.test(value);
      case 'alt': return true;
      case 'width': case 'height': return /^\d{1,4}(px)?$/.test(value);
      case 'data-list': return value === 'bullet' || value === 'ordered';
      case 'data-language': return /^[a-z0-9-]{1,30}$/.test(value);
      case 'contenteditable': return tag === 'span';
      case 'class': return classOk(tag, value);
      case 'style': return styleOk(tag, value);
    }
    return false;
  }
  function parse(html) {
    // An inert document: nothing in it runs or loads.
    return new root.DOMParser().parseFromString('<!DOCTYPE html><html><body>' + html + '</body></html>', 'text/html').body;
  }
  /** What the visual editor could not keep (empty array = safe). Mirrors Editor::unsupported(). */
  function unsupported(html) {
    html = html === null || html === undefined ? '' : String(html);
    if (html.trim() === '') return [];
    if (html.length > 1048576) return ['content larger than 1 MB'];
    if (html.indexOf('<') < 0) return [];
    var why = {};
    if (/<!--|<!\[CDATA\[|<\?/.test(html)) why.comment = 'HTML comments';
    (function walk(node) {
      Array.prototype.forEach.call(node.childNodes, function (child) {
        if (child.nodeType === 8) { why.comment = 'HTML comments'; return; }
        if (child.nodeType !== 1) return;
        var tag = child.tagName.toLowerCase();
        if (!Object.prototype.hasOwnProperty.call(ELEMENTS, tag)) { why['tag:' + tag] = '<' + tag + '> elements'; return; }
        Array.prototype.forEach.call(child.attributes, function (a) {
          var name = a.name.toLowerCase();
          if (ELEMENTS[tag].indexOf(name) < 0 || !attributeOk(tag, name, a.value.trim())) {
            why['attr:' + tag + '.' + name] = name + '="…" on <' + tag + '>';
          }
        });
        if (tag === 'a' && !child.hasAttribute('href')) why.anchor = 'named anchors (<a> without a link)';
        if (tag === 'img' && !child.hasAttribute('src')) why.img = 'images without an address';
        walk(child);
      });
    })(parse(html));
    return Object.keys(why).map(function (k) { return why[k]; });
  }

  /* ------------------------------------------------------------ Quill formats */

  var registered = false;
  function registerFormats() {
    if (registered || !Quill) return;
    registered = true;
    var Link = Quill.import('formats/link');
    var Image = Quill.import('formats/image');
    var Parchment = Quill.import('parchment');
    // Links keep relative addresses and do not all open in a new tab.
    class SPLink extends Link {
      static create(value) {
        var node = super.create(value);
        node.removeAttribute('target');
        node.removeAttribute('rel');
        return node;
      }
      static sanitize(url) { return urlOk(url, false) ? url : 'about:blank'; }
    }
    // Images keep relative addresses; alt="" (decorative) is kept, not dropped.
    class SPImage extends Image {
      static sanitize(url) { return urlOk(url, true) ? url : '//:0'; }
      format(name, value) {
        if (name === 'alt' && value === '') { this.domNode.setAttribute('alt', ''); return; }
        super.format(name, value);
      }
    }
    var target = new Parchment.Attributor('linktarget', 'target', { scope: Parchment.Scope.INLINE, whitelist: ['_blank'] });
    Quill.register(SPLink, true);
    Quill.register(SPImage, true);
    Quill.register(target, true);
  }

  /** Small fixes before HTML goes into Quill (sizes written as styles by older editors). */
  function prepareImport(html) {
    var body = parse(html);
    Array.prototype.forEach.call(body.querySelectorAll('img[style]'), function (img) {
      img.getAttribute('style').split(';').forEach(function (decl) {
        var m = /^\s*(width|height)\s*:\s*(\d{1,4})px\s*$/i.exec(decl);
        if (m && !img.hasAttribute(m[1].toLowerCase())) img.setAttribute(m[1].toLowerCase(), m[2]);
      });
      img.removeAttribute('style');
    });
    Array.prototype.forEach.call(body.querySelectorAll('span.ql-ui'), function (n) { n.remove(); });
    // "<br />\n" from older editors: the line break after <br> is source formatting, not text
    Array.prototype.forEach.call(body.querySelectorAll('br'), function (br) {
      var t = br.nextSibling;
      if (t && t.nodeType === 3) t.nodeValue = t.nodeValue.replace(/^[ \t\r\n]+/, '');
    });
    return body.innerHTML;
  }

  /** The editor's content as clean HTML ('' when empty). */
  function serialize(quill) {
    if (quill.getLength() <= 1 && !quill.root.querySelector('img')) return '';
    var out = quill.root.cloneNode(true);
    Array.prototype.forEach.call(out.querySelectorAll('.ql-ui'), function (n) { n.remove(); });
    Array.prototype.forEach.call(out.querySelectorAll('div.ql-code-block-container'), function (c) {
      var pre = doc.createElement('pre');
      pre.textContent = Array.prototype.map.call(c.querySelectorAll('.ql-code-block'), function (l) { return l.textContent; }).join('\n');
      c.replaceWith(pre);
    });
    Array.prototype.forEach.call(out.querySelectorAll('ol'), function (ol) {
      if (ol.querySelector(':scope > li[data-list]')) rebuildList(ol);
    });
    Array.prototype.forEach.call(out.querySelectorAll('*'), function (el) {
      var cls = el.getAttribute('class');
      if (cls !== null) {
        var align = /(?:^|\s)ql-align-(left|center|right|justify)(?:\s|$)/.exec(cls);
        el.removeAttribute('class');
        if (align) el.style.textAlign = align[1];
      }
      ['contenteditable', 'spellcheck', 'data-row', 'data-list'].forEach(function (a) { el.removeAttribute(a); });
      var tag = el.tagName;
      if (tag === 'IMG' && el.getAttribute('src') === '//:0') { el.remove(); return; }
      if (tag === 'A') {
        if (el.getAttribute('target') === '_blank') el.setAttribute('rel', 'noopener noreferrer');
        else { el.removeAttribute('target'); el.removeAttribute('rel'); }
      }
      if (tag === 'SPAN' && !el.attributes.length) el.replaceWith.apply(el, Array.prototype.slice.call(el.childNodes));
    });
    keepSpacing(out);
    return out.innerHTML;
  }

  /**
   * The editor shows text with white-space: pre-wrap, published pages do not. Keep what the
   * author sees: runs of spaces stay visible (&nbsp;) and lines holding only spaces stay as
   * empty lines.
   */
  function keepSpacing(out) {
    var walker = doc.createTreeWalker(out, 4 /* NodeFilter.SHOW_TEXT */);
    var texts = [];
    while (walker.nextNode()) texts.push(walker.currentNode);
    texts.forEach(function (t) {
      if (t.parentNode.closest && t.parentNode.closest('pre, code')) return;
      t.nodeValue = t.nodeValue.replace(/ {2,}/g, function (m) { return '\u00a0'.repeat(m.length - 1) + ' '; });
    });
    Array.prototype.forEach.call(out.querySelectorAll('p, h1, h2, h3, h4, h5, h6, li, blockquote'), function (b) {
      if (!b.querySelector('img') && b.textContent.replace(/[\s\u00a0]/g, '') === '' && !b.querySelector('ul, ol')) b.innerHTML = '<br>';
    });
  }

  /** Quill 2 writes every list as a flat <ol> with data-list/ql-indent-N; publish nested ul/ol. */
  function rebuildList(ol) {
    var frag = doc.createDocumentFragment();
    var stack = [];
    Array.prototype.slice.call(ol.children).forEach(function (li) {
      var type = li.getAttribute('data-list') === 'ordered' ? 'ol' : 'ul';
      var m = /ql-indent-(\d)/.exec(li.className || '');
      var depth = m ? parseInt(m[1], 10) : 0;
      while (stack.length > depth + 1) stack.pop();
      while (stack.length < depth + 1) {
        var holder = stack.length ? stack[stack.length - 1].last : null;
        var list = doc.createElement(type);
        (holder || (stack.length ? stack[stack.length - 1].list : frag)).appendChild(list);
        stack.push({ list: list, type: type, last: null });
      }
      var top = stack[stack.length - 1];
      if (top.type !== type) {
        var parentLi = stack.length > 1 ? stack[stack.length - 2].last : null;
        var other = doc.createElement(type);
        (parentLi || frag).appendChild(other);
        top = stack[stack.length - 1] = { list: other, type: type, last: null };
      }
      var item = doc.createElement('li');
      while (li.firstChild) item.appendChild(li.firstChild);
      var align = /ql-align-(left|center|right|justify)/.exec(li.className || '');
      if (align) item.style.textAlign = align[1];
      top.list.appendChild(item);
      top.last = item;
    });
    ol.replaceWith(frag);
  }

  /* ------------------------------------------------------------ toolbars and labels */

  var TOOLBARS = {
    full: [[{ header: [2, 3, 4, false] }], ['bold', 'italic', 'underline', 'strike'],
      [{ list: 'ordered' }, { list: 'bullet' }], [{ align: [] }], ['blockquote', 'link', 'image', 'spfile'], ['clean']],
    basic: [['bold', 'italic', 'underline'], [{ list: 'ordered' }, { list: 'bullet' }], ['link', 'spfile'], ['clean']],
    text: [['bold', 'italic'], [{ list: 'ordered' }, { list: 'bullet' }], ['link'], ['clean']],
    image: [['image']]
  };
  var LABELS = {
    bold: 'Bold', italic: 'Italic', underline: 'Underline', strike: 'Strikethrough', blockquote: 'Quotation',
    link: 'Link', image: 'Image', spfile: 'Link to an uploaded file', clean: 'Remove formatting',
    'list:ordered': 'Numbered list', 'list:bullet': 'Bulleted list', header: 'Text style', align: 'Alignment'
  };
  var PICKER_ITEMS = {
    header: { '2': 'Heading 2', '3': 'Heading 3', '4': 'Heading 4', '': 'Normal text' },
    align: { '': 'Align left', center: 'Centre', right: 'Align right', justify: 'Justify' }
  };
  function labelToolbar(toolbar) {
    Array.prototype.forEach.call(toolbar.querySelectorAll('button'), function (b) {
      b.classList.add('sp-editor-btn'); // keep the admin theme's button styles off the toolbar icons
      var fmt = (/(?:^|\s)ql-([a-z]+)/.exec(b.className) || [])[1];
      var key = b.value ? fmt + ':' + b.value : fmt;
      var label = LABELS[key] || LABELS[fmt];
      if (label) { b.setAttribute('aria-label', label); b.setAttribute('title', label); }
      if (fmt === 'spfile') b.innerHTML = '<svg viewBox="0 0 18 18" aria-hidden="true" focusable="false"><path class="ql-stroke" d="M10 2H5a1 1 0 0 0-1 1v12a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1V6z"/><polyline class="ql-stroke" points="10 2 10 6 14 6"/></svg>';
    });
    Array.prototype.forEach.call(toolbar.querySelectorAll('.ql-picker'), function (p) {
      var fmt = (/(?:^|\s)ql-([a-z]+)/.exec(p.className.replace('ql-picker', '')) || [])[1];
      var lab = p.querySelector('.ql-picker-label');
      if (lab && LABELS[fmt]) { lab.setAttribute('aria-label', LABELS[fmt]); lab.setAttribute('title', LABELS[fmt]); }
      Array.prototype.forEach.call(p.querySelectorAll('.ql-picker-item'), function (item) {
        var names = PICKER_ITEMS[fmt] || {};
        var v = item.getAttribute('data-value') || '';
        if (names[v]) item.setAttribute('aria-label', names[v]);
      });
    });
  }

  /* ------------------------------------------------------------ dialogs */

  var uid = 0;
  function el(tag, attrs, text) {
    var n = doc.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) { n.setAttribute(k, attrs[k]); });
    if (text !== null && text !== undefined) n.textContent = text;
    return n;
  }
  function field(form, type, label, attrs) {
    var id = 'sp-ed-f' + (++uid);
    var wrap = el('div', { class: 'sp-editor-dialog-field' + (type === 'checkbox' ? ' sp-editor-dialog-check' : '') });
    var input = el('input', Object.assign({ type: type, id: id }, attrs || {}));
    var lab = el('label', { for: id }, label);
    if (type === 'checkbox') { wrap.appendChild(input); wrap.appendChild(lab); } else { wrap.appendChild(lab); wrap.appendChild(input); }
    form.appendChild(wrap);
    return input;
  }
  /** A modal <dialog>; build(form) adds fields and returns read(), which returns values or an error string. */
  function dialog(title, build, extraButtons) {
    return new Promise(function (resolve) {
      var dlg = el('dialog', { class: 'sp-editor-dialog', 'aria-labelledby': 'sp-ed-h' + (++uid) });
      var h = el('h2', { id: 'sp-ed-h' + uid }, title);
      var form = el('form', { method: 'dialog', novalidate: 'novalidate' });
      var err = el('p', { class: 'sp-editor-dialog-error', role: 'alert' });
      dlg.appendChild(h); dlg.appendChild(form);
      var read = build(form);
      form.appendChild(err);
      var bar = el('div', { class: 'sp-editor-dialog-buttons' });
      var ok = el('button', { type: 'submit', class: 'pure-button pure-button-primary' }, 'Insert');
      var cancel = el('button', { type: 'button', class: 'pure-button' }, 'Cancel');
      bar.appendChild(ok);
      (extraButtons || []).forEach(function (b) {
        var x = el('button', { type: 'button', class: 'pure-button' }, b.label);
        x.addEventListener('click', function () { done(b.value); });
        bar.appendChild(x);
      });
      bar.appendChild(cancel);
      form.appendChild(bar);
      var finished = false;
      function done(v) { if (finished) return; finished = true; if (dlg.open) dlg.close(); dlg.remove(); resolve(v); }
      cancel.addEventListener('click', function () { done(null); });
      dlg.addEventListener('cancel', function (e) { e.preventDefault(); done(null); });
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        Promise.resolve(read()).then(function (v) {
          if (typeof v === 'string') { err.textContent = v; return; }
          done(v);
        });
      });
      doc.body.appendChild(dlg);
      if (typeof dlg.showModal === 'function') dlg.showModal(); else dlg.setAttribute('open', 'open');
      var first = form.querySelector('input:not([type=hidden])');
      if (first) first.focus();
    });
  }

  function upload(ta, file, kind) {
    var data = new root.FormData();
    data.append('file', file);
    data.append('kind', kind);
    data.append('sp_csrf', ta.getAttribute('data-sp-csrf') || '');
    return root.fetch(ta.getAttribute('data-sp-upload'), {
      method: 'POST', body: data, credentials: 'same-origin',
      headers: { 'X-CSRF-Token': ta.getAttribute('data-sp-csrf') || '', 'X-Requested-With': 'XMLHttpRequest' }
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) {
        if (!r.ok || !j.url) throw new Error(j.error || ('Upload failed (HTTP ' + r.status + ').'));
        return j;
      });
    });
  }

  /* ------------------------------------------------------------ the editor */

  var editors = new Map(); // id -> api
  var counter = 0;

  function announce(api, text, isError) {
    api.msg.className = 'sp-editor-msg' + (isError ? ' sp-editor-msg-error' : '');
    api.msg.textContent = text || '';
  }

  /** The link around the cursor or selection start, or null. */
  function linkAt(quill, range) {
    var blot = quill.getLeaf(range.length ? range.index + 1 : range.index)[0];
    while (blot && blot.statics && blot.statics.blotName !== 'link') blot = blot.parent;
    if (!blot || !blot.statics || blot.statics.blotName !== 'link') return null;
    return { index: quill.getIndex(blot), length: blot.length(), href: blot.domNode.getAttribute('href'), blank: blot.domNode.getAttribute('target') === '_blank' };
  }

  function linkHandler(api) {
    var quill = api.quill;
    var range = quill.getSelection(true) || { index: quill.getLength() - 1, length: 0 };
    var existing = linkAt(quill, range);
    var extra = existing ? [{ label: 'Remove link', value: 'remove' }] : [];
    var inputs = {};
    dialog(existing ? 'Edit link' : 'Insert link', function (form) {
      inputs.url = field(form, 'text', 'Address (https://…, mailto:… or a page of this site)', { autocomplete: 'url', required: 'required' });
      if (existing) inputs.url.value = existing.href || '';
      if (!existing && !range.length) inputs.text = field(form, 'text', 'Link text');
      inputs.blank = field(form, 'checkbox', 'Open in a new tab');
      if (existing && existing.blank) inputs.blank.checked = true;
      return function () {
        var url = inputs.url.value.trim();
        if (!url) return 'Enter the address the link should go to.';
        if (!urlOk(url, false)) return 'This kind of address is not allowed. Use https://, mailto:, tel: or a page of this site.';
        return { url: url, text: inputs.text ? inputs.text.value.trim() : '', blank: inputs.blank.checked };
      };
    }, extra).then(function (v) {
      quill.focus();
      if (!v) { quill.setSelection(range, 'silent'); return; }
      var target = existing || range;
      if (v === 'remove') { quill.formatText(target.index, target.length, { link: false, linktarget: false }, 'user'); return; }
      var formats = { link: v.url, linktarget: v.blank ? '_blank' : false };
      if (target.length) {
        quill.formatText(target.index, target.length, formats, 'user');
      } else {
        var text = v.text || v.url;
        quill.insertText(target.index, text, formats, 'user');
        quill.setSelection(target.index + text.length, 0, 'silent');
      }
    });
  }

  function imageHandler(api, droppedFiles) {
    var quill = api.quill, ta = api.textarea;
    var range = quill.getSelection(true) || { index: quill.getLength() - 1, length: 0 };
    var current = null;
    if (range.length === 1) {
      var op = quill.getContents(range.index, 1).ops[0];
      if (op && op.insert && op.insert.image) current = { src: op.insert.image, alt: (op.attributes || {}).alt };
    }
    var inputs = {};
    dialog(current ? 'Image description' : 'Insert image', function (form) {
      if (!current) {
        inputs.file = field(form, 'file', 'Upload an image (JPEG, PNG, GIF or WebP, up to 5 MB)', { accept: 'image/jpeg,image/png,image/gif,image/webp' });
        if (droppedFiles && root.DataTransfer) {
          try { var dt = new root.DataTransfer(); dt.items.add(droppedFiles[0]); inputs.file.files = dt.files; } catch (ignore) { /* older browser: pick again */ }
        }
        inputs.url = field(form, 'text', 'or the address of an image', { autocomplete: 'url' });
      }
      inputs.alt = field(form, 'text', 'Text alternative (what the image shows)');
      if (current && current.alt) inputs.alt.value = current.alt;
      inputs.decorative = field(form, 'checkbox', 'Decorative image (screen readers skip it)');
      if (current && current.alt === '') inputs.decorative.checked = true;
      return function () {
        var alt = inputs.alt.value.trim();
        if (!alt && !inputs.decorative.checked) return 'Describe the image, or mark it as decorative.';
        if (current) return { alt: inputs.decorative.checked ? '' : alt };
        var file = inputs.file.files && inputs.file.files[0];
        var url = inputs.url.value.trim();
        if (!file && !url) return 'Choose an image to upload or enter its address.';
        if (!file && !urlOk(url, true)) return 'Use an https:// address or an image on this site.';
        if (!file) return { url: url, alt: inputs.decorative.checked ? '' : alt };
        announce(api, 'Uploading ' + file.name + '…');
        return upload(ta, file, 'image').then(function (j) {
          announce(api, 'Image uploaded.');
          return { url: j.url, alt: inputs.decorative.checked ? '' : alt };
        }, function (e) { announce(api, ''); return e.message; });
      };
    }).then(function (v) {
      quill.focus();
      if (!v) { quill.setSelection(range, 'silent'); return; }
      if (current) { quill.formatText(range.index, 1, 'alt', v.alt, 'user'); return; }
      if (range.length) quill.deleteText(range.index, range.length, 'user');
      quill.insertEmbed(range.index, 'image', v.url, 'user');
      quill.formatText(range.index, 1, 'alt', v.alt, 'user');
      quill.setSelection(range.index + 1, 0, 'silent');
    });
  }

  function fileHandler(api) {
    var quill = api.quill, ta = api.textarea;
    var range = quill.getSelection(true) || { index: quill.getLength() - 1, length: 0 };
    var inputs = {};
    dialog('Link to a file', function (form) {
      inputs.file = field(form, 'file', 'File to upload');
      if (!range.length) inputs.text = field(form, 'text', 'Link text (default: the file name)');
      inputs.blank = field(form, 'checkbox', 'Open in a new tab');
      return function () {
        var file = inputs.file.files && inputs.file.files[0];
        if (!file) return 'Choose a file to upload.';
        announce(api, 'Uploading ' + file.name + '…');
        return upload(ta, file, 'file').then(function (j) {
          announce(api, 'File uploaded.');
          return { url: j.url, text: (inputs.text && inputs.text.value.trim()) || j.name || file.name, blank: inputs.blank.checked };
        }, function (e) { announce(api, ''); return e.message; });
      };
    }).then(function (v) {
      quill.focus();
      if (!v) { quill.setSelection(range, 'silent'); return; }
      var formats = { link: v.url, linktarget: v.blank ? '_blank' : false };
      if (range.length) { quill.formatText(range.index, range.length, formats, 'user'); return; }
      quill.insertText(range.index, v.text, formats, 'user');
      quill.setSelection(range.index + v.text.length, 0, 'silent');
    });
  }

  function createQuill(api) {
    registerFormats();
    var ta = api.textarea;
    var host = el('div', { class: 'sp-editor-host' });
    api.ui.insertBefore(host, api.hint);
    var toolbar = TOOLBARS[api.profile] || TOOLBARS.basic;
    var quill = new Quill(host, {
      theme: 'snow',
      placeholder: ta.getAttribute('data-sp-placeholder') || '',
      modules: {
        toolbar: {
          container: toolbar,
          handlers: {
            link: function () { linkHandler(api); },
            image: function () { imageHandler(api); },
            spfile: function () { fileHandler(api); }
          }
        },
        uploader: { handler: function (range, files) { quill.setSelection(range, 'silent'); imageHandler(api, files); } },
        keyboard: {
          bindings: {
            // Tab leaves the editor (no keyboard trap) except inside lists, where it indents.
            tab: { key: 'Tab', handler: function () { return true; } },
            'remove tab': { key: 'Tab', shiftKey: true, collapsed: true, prefix: /\t$/, handler: function () { return true; } },
            'indent code-block': { key: 'Tab', format: ['code-block'], handler: function () { return true; } },
            'outdent code-block': { key: 'Tab', shiftKey: true, format: ['code-block'], handler: function () { return true; } },
            indent: { key: 'Tab', format: ['list'], handler: function (range, context) {
              if (context.collapsed && context.offset !== 0) return true;
              this.quill.format('indent', '+1', 'user'); return false;
            } },
            outdent: { key: 'Tab', shiftKey: true, format: ['list'], handler: function (range, context) {
              if (context.collapsed && context.offset !== 0) return true;
              this.quill.format('indent', '-1', 'user'); return false;
            } }
          }
        }
      }
    });
    var editable = quill.root;
    editable.setAttribute('role', 'textbox');
    editable.setAttribute('aria-multiline', 'true');
    editable.setAttribute('aria-label', ta.getAttribute('aria-label') || 'Rich text editor');
    editable.setAttribute('aria-describedby', api.hint.id);
    editable.style.minHeight = (parseInt(ta.getAttribute('data-sp-height'), 10) || 260) + 'px';
    var tb = quill.getModule('toolbar');
    if (tb && tb.container) {
      tb.container.setAttribute('role', 'toolbar');
      tb.container.setAttribute('aria-label', 'Formatting for ' + (ta.getAttribute('aria-label') || 'this field'));
      labelToolbar(tb.container);
    }
    quill.on('text-change', function (delta, old, source) {
      if (source !== 'user' || api.mode !== 'visual') return;
      api.dirty = true;
      writeTextarea(api, serialize(quill));
    });
    api.quill = quill;
    api.container = host;
    return quill;
  }

  function writeTextarea(api, html) {
    api.textarea.value = html;
    api.textarea.dispatchEvent(new root.Event('input', { bubbles: true }));
    api.textarea.dispatchEvent(new root.Event('change', { bubbles: true }));
  }

  function loadIntoQuill(api, html) {
    var quill = api.quill || createQuill(api);
    quill.setContents(quill.clipboard.convert({ html: prepareImport(html), text: '' }), 'silent');
    quill.history.clear();
    api.loadedFrom = html;
  }

  function showMode(api, mode) {
    api.mode = mode;
    var visual = mode === 'visual';
    api.textarea.hidden = visual;
    api.textarea.classList.toggle('sp-editor-source', !visual);
    var tbEl = api.quill && api.quill.getModule('toolbar') && api.quill.getModule('toolbar').container;
    if (tbEl) tbEl.hidden = !visual;
    if (api.container) api.container.hidden = !visual;
    api.hint.hidden = !visual;
    if (api.modeButtons) {
      api.modeButtons.visual.setAttribute('aria-pressed', String(visual));
      api.modeButtons.html.setAttribute('aria-pressed', String(!visual));
    }
    api.wrap.setAttribute('data-sp-mode', mode);
  }

  function toVisual(api, force) {
    if (api.mode === 'visual') return;
    var html = api.textarea.value;
    var why = unsupported(html);
    if (why.length && !force) {
      api.msg.className = 'sp-editor-msg sp-editor-msg-warn';
      api.msg.textContent = '';
      api.msg.appendChild(el('strong', {}, 'The visual editor cannot keep: ' + why.join(', ') + '. '));
      api.msg.appendChild(doc.createTextNode('Switching removes them when you next save. '));
      var yes = el('button', { type: 'button', class: 'pure-button' }, 'Switch and remove them');
      var no = el('button', { type: 'button', class: 'pure-button' }, 'Stay in HTML mode');
      yes.addEventListener('click', function () { announce(api, ''); toVisual(api, true); });
      no.addEventListener('click', function () { announce(api, ''); api.textarea.focus(); });
      api.msg.appendChild(yes); api.msg.appendChild(doc.createTextNode(' ')); api.msg.appendChild(no);
      yes.focus();
      return;
    }
    var changed = html !== api.loadedFrom;
    if (!api.quill || changed) loadIntoQuill(api, html);
    showMode(api, 'visual');
    if (force && why.length) {
      // The person chose to convert: the cleaned content is now the field value.
      api.dirty = true;
      writeTextarea(api, serialize(api.quill));
    }
    announce(api, '');
    api.quill.focus();
  }

  function toHtml(api) {
    if (api.mode === 'html') return;
    showMode(api, 'html');
    api.textarea.focus();
  }

  function mount(ta) {
    if (!ta || ta.tagName !== 'TEXTAREA' || ta.getAttribute('data-sp-mounted') === '1') return null;
    if (!ta.id) ta.id = 'sp-editor-' + (++counter);
    if (editors.has(ta.id)) {
      var stale = editors.get(ta.id);
      if (stale.textarea.isConnected) return stale;
      stale.destroy();
    }
    ta.setAttribute('data-sp-mounted', '1');
    var api = {
      textarea: ta, profile: ta.getAttribute('data-sp-editor') || 'basic', quill: null, container: null,
      mode: ta.getAttribute('data-sp-mode') === 'html' ? 'html' : 'visual', dirty: false, loadedFrom: null
    };
    var canHtml = ta.getAttribute('data-sp-html') === '1';
    var wrap = el('div', { class: 'sp-editor-ui' });
    api.wrap = wrap;
    api.msg = el('div', { class: 'sp-editor-msg', role: 'status', 'aria-live': 'polite' });
    api.hint = el('p', { class: 'sp-editor-hint', id: ta.id + '-hint' }, 'Tab indents list items; elsewhere it moves to the next field.');
    ta.parentNode.insertBefore(wrap, ta);
    if (canHtml || api.mode === 'html') {
      var bar = el('div', { class: 'sp-editor-modebar', role: 'group', 'aria-label': 'Editing mode for ' + (ta.getAttribute('aria-label') || 'this field') });
      var bv = el('button', { type: 'button', class: 'sp-editor-btn', 'aria-pressed': 'true' }, 'Visual');
      var bh = el('button', { type: 'button', class: 'sp-editor-btn', 'aria-pressed': 'false' }, 'HTML');
      bv.addEventListener('click', function () { toVisual(api, false); });
      bh.addEventListener('click', function () { toHtml(api); });
      if (!canHtml) { bv.disabled = true; bh.disabled = true; }
      bar.appendChild(bv); bar.appendChild(bh);
      wrap.appendChild(bar);
      api.modeButtons = { visual: bv, html: bh };
    }
    wrap.appendChild(ta); // the textarea is the HTML-mode editor
    wrap.appendChild(api.hint);
    wrap.appendChild(api.msg);
    api.ui = wrap;

    if (!Quill) {
      // Quill unavailable (integrity failure, blocked script): the field stays an HTML textarea.
      showMode(api, 'html');
      editors.set(ta.id, api);
      api.destroy = function () { editors.delete(ta.id); };
      return api;
    }
    if (api.mode === 'visual') {
      try {
        loadIntoQuill(api, ta.value);
      } catch (e) {
        api.mode = 'html';
        if (root.console) root.console.warn('SubjectsPlus editor: content kept in HTML mode', e);
      }
    } else if (ta.readOnly) {
      announce(api, '');
    } else {
      var why = unsupported(ta.value);
      announce(api, 'Opened in HTML mode so nothing is lost' + (why.length ? ' (the visual editor cannot keep ' + why.join(', ') + ').' : '.'));
    }
    showMode(api, api.mode);

    api.getHTML = function () { return ta.value; };
    api.setHTML = function (html) {
      html = html === null || html === undefined ? '' : String(html);
      writeTextarea(api, html);
      if (api.mode === 'visual') {
        if (unsupported(html).length) { showMode(api, 'html'); return; }
        loadIntoQuill(api, html);
      }
    };
    api.clear = function () { api.setHTML(''); api.dirty = false; };
    api.isDirty = function () { return api.dirty; };
    api.destroy = function () {
      if (!editors.has(ta.id) || editors.get(ta.id) !== api) return;
      editors.delete(ta.id);
      ta.removeAttribute('data-sp-mounted');
      ta.hidden = false;
      ta.classList.remove('sp-editor-source');
      if (wrap.parentNode) { wrap.parentNode.insertBefore(ta, wrap); wrap.remove(); }
    };
    editors.set(ta.id, api);
    return api;
  }

  function mountAll(scope) {
    var n = 0;
    Array.prototype.forEach.call((scope && scope.querySelectorAll ? scope : doc).querySelectorAll('textarea.sp-editor'), function (ta) {
      if (mount(ta)) n++;
    });
    return n;
  }
  function pruneDetached() {
    var n = 0;
    Array.from(editors.values()).forEach(function (api) { if (!api.textarea.isConnected) { api.destroy(); n++; } });
    return n;
  }
  function destroyWithin(container) {
    var n = 0;
    Array.from(editors.values()).forEach(function (api) { if (container && container.contains(api.textarea)) { api.destroy(); n++; } });
    return n;
  }
  function get(name) {
    if (editors.has(name)) {
      var known = editors.get(name);
      if (known.textarea.isConnected) return known;
      known.destroy();
    }
    var ta = doc.getElementById(name);
    return ta && ta.classList && ta.classList.contains('sp-editor') ? mount(ta) : null;
  }
  function getHTML(name) {
    var api = get(name);
    if (api) return api.getHTML();
    var ta = doc.getElementById(name) || doc.querySelector('textarea[name="' + String(name).replace(/["\\]/g, '') + '"]');
    if (ta && ta.tagName === 'TEXTAREA') return ta.value;
    throw new Error('Editor not found: ' + name);
  }

  var api = {
    mount: mount, mountAll: mountAll, get: get, getHTML: getHTML,
    setHTML: function (name, html) { var a = get(name); if (!a) throw new Error('Editor not found: ' + name); a.setHTML(html); },
    clear: function (name) { var a = get(name); if (a) a.clear(); else { var ta = doc.getElementById(name); if (ta) ta.value = ''; } },
    destroyWithin: destroyWithin, pruneDetached: pruneDetached,
    activeNames: function () { return Array.from(editors.keys()); },
    unsupported: unsupported, isVisualSafe: function (html) { return unsupported(html).length === 0; },
    serialize: serialize, prepareImport: prepareImport, urlOk: urlOk
  };
  root.SPEditor = Object.freeze(api);
  // Name used by the guide scripts since 4.7.
  root.SPEditorReader = Object.freeze({ getHTML: getHTML, clear: api.clear, setSanitizedHTML: api.setHTML });

  function start() {
    mountAll(doc);
    if (typeof root.MutationObserver !== 'function' || !doc.body) return;
    new root.MutationObserver(function (changes) {
      var added = false;
      changes.forEach(function (c) {
        // typing inside an editor is not a page change
        if ((c.addedNodes.length || c.removedNodes.length) && !(c.target.closest && c.target.closest('.ql-editor, .sp-editor-dialog'))) added = true;
      });
      if (!added) return;
      pruneDetached();
      mountAll(doc);
    }).observe(doc.body, { childList: true, subtree: true });
  }
  if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', start); else start();
})(window);
