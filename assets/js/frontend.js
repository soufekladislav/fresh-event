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

	document.addEventListener('DOMContentLoaded', function () {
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
