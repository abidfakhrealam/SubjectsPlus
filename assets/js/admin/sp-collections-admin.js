/* Admin → Guide collections (4.8.5): drag and drop to reorder collections and the guides of a collection.
   The arrow buttons do the same without a mouse; this only submits the new order through the same
   CSRF-protected form (data-sp-sortable-form). */
(function () {
  'use strict';
  Array.prototype.forEach.call(document.querySelectorAll('[data-sp-sortable]'), function (list) {
    var form = document.querySelector('[data-sp-sortable-form="' + list.getAttribute('data-sp-sortable') + '"]');
    if (!form) { return; }
    var dragged = null;
    var items = function () { return Array.prototype.slice.call(list.children); };
    items().forEach(function (li) { li.setAttribute('draggable', 'true'); });
    list.addEventListener('dragstart', function (e) {
      dragged = e.target.closest('li');
      if (!dragged) { return; }
      dragged.classList.add('is-dragging');
      e.dataTransfer.effectAllowed = 'move';
      try { e.dataTransfer.setData('text/plain', dragged.getAttribute('data-id')); } catch (x) { /* IE */ }
    });
    list.addEventListener('dragover', function (e) {
      var over = e.target.closest && e.target.closest('li');
      if (!dragged || !over || over === dragged || over.parentNode !== list) { return; }
      e.preventDefault();
      items().forEach(function (li) { li.classList.remove('is-over'); });
      over.classList.add('is-over');
      var r = over.getBoundingClientRect();
      list.insertBefore(dragged, (e.clientY - r.top) > r.height / 2 ? over.nextSibling : over);
    });
    list.addEventListener('dragend', function () {
      if (!dragged) { return; }
      dragged.classList.remove('is-dragging');
      items().forEach(function (li) { li.classList.remove('is-over'); });
      dragged = null;
      form.querySelector('input[name="ids"]').value = items().map(function (li) { return li.getAttribute('data-id'); }).join(',');
      form.submit();
    });
  });
})();
