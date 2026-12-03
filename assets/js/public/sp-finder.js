/* Databases with filters (subjects/themes/base/pages/includes/databases-finder.php). The page works
   without this file; with it a filter applies as soon as it is chosen, long lists start short, and on
   small screens the filters start folded away. */
(function () {
	'use strict';
	var root = document.querySelector('[data-sp-finder]');
	if (!root) { return; }

	var form = root.querySelector('.sp-finder__form');
	if (form) {
		form.addEventListener('change', function (e) {
			if (e.target.matches('input[type=checkbox], select')) { form.submit(); }
		});
	}
	var sort = root.querySelector('.sp-finder__sort');
	if (sort) {
		var go = sort.querySelector('.sp-finder__sort-go');
		if (go) { go.hidden = true; }
		sort.addEventListener('change', function () { sort.submit(); });
	}

	root.querySelectorAll('.sp-finder__group').forEach(function (group) {
		var more = group.querySelectorAll('.sp-finder__more');
		var btn = group.querySelector('.sp-finder__show-more');
		if (!more.length || !btn) { return; }
		more.forEach(function (li) { li.hidden = true; });
		btn.hidden = false;
		btn.setAttribute('aria-expanded', 'false');
		btn.addEventListener('click', function () {
			more.forEach(function (li) { li.hidden = false; });
			btn.setAttribute('aria-expanded', 'true');
			btn.hidden = true;
			var first = more[0].querySelector('input');
			if (first) { first.focus(); }
		});
	});

	var details = root.querySelector('.sp-finder__filters');
	if (details && window.matchMedia && window.matchMedia('(max-width: 799px)').matches) {
		details.open = false;
	}
}());
