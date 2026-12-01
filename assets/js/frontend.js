(function () {
	'use strict';

	function reindexAttendees(root, targetCount) {
		var list = root.querySelector('[data-attendee-list]');
		if (!list) return;
		var existing = Array.prototype.slice.call(list.querySelectorAll('[data-attendee]'));
		while (existing.length < targetCount) {
			var clone = existing[0].cloneNode(true);
			clone.querySelectorAll('input').forEach(function (input) {
				if (input.type === 'checkbox') {
					input.checked = false;
				} else {
					input.value = '';
				}
			});
			list.appendChild(clone);
			existing.push(clone);
		}
		while (existing.length > targetCount) {
			existing.pop().remove();
		}
		existing.forEach(function (fieldset, index) {
			fieldset.setAttribute('data-attendee', String(index));
			var legend = fieldset.querySelector('legend');
			if (legend) legend.textContent = 'Účastník ' + (index + 1);
			fieldset.querySelectorAll('[data-field]').forEach(function (input) {
				input.name = 'fresh_event_attendees[' + index + '][' + input.getAttribute('data-field') + ']';
			});
		});
	}

    function updateEventForm(form) {
        var kind = form.querySelector('[name="event_kind"]');
        var participation = form.querySelector('[name="event_participation"]');
        if (!kind || !participation) return;
        var free = kind.value === 'free';
        var publicEvent = free && participation.value === 'public';
        form.querySelectorAll('.fe-free-only').forEach(function (node) { node.hidden = !free; });
        form.querySelectorAll('.fe-paid-only').forEach(function (node) { node.hidden = free; });
        form.querySelectorAll('.fe-registered-only').forEach(function (node) { node.hidden = publicEvent; });
        var price = form.querySelector('[name="event_price"]');
        if (price) price.required = !free;
        var repeat = form.querySelector('[name="event_recurrence"]');
        var until = form.querySelector('[name="event_repeat_until"]');
        if (until && repeat) until.required = repeat.value === 'weekly';
        var save = form.querySelector('[name="fresh_event_submit_event"][value="draft"]');
        var review = form.querySelector('[name="fresh_event_submit_event"][value="review"]');
        if (save) save.textContent = free ? 'Zveřejnit bezplatnou akci' : 'Uložit placený koncept';
        if (review) review.hidden = free;
    }

	document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('form.fresh-event-form [name="event_kind"]').forEach(function (kind) {
            var form = kind.closest('form');
            form.addEventListener('change', function () { updateEventForm(form); });
            updateEventForm(form);
        });
		document.querySelectorAll('[data-fresh-event-attendees]').forEach(function (root) {
			var form = root.closest('form.cart');
			if (!form) return;
			var quantity = form.querySelector('input.qty');
			if (!quantity) return;
			var update = function () {
				var count = Math.max(1, parseInt(quantity.value || '1', 10));
				reindexAttendees(root, count);
			};
			quantity.addEventListener('change', update);
			quantity.addEventListener('input', update);
			update();
		});
	});
}());
