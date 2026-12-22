/* RM Cookie Consent admin: color pickers and repeaters. */
(function ($) {
	'use strict';
	$(function () {
		if ($.fn.wpColorPicker) {
			$('.rm-cc-color:not([disabled])').wpColorPicker();
		}
		var counter = Date.now();
		$(document).on('click', '[data-rm-add]', function () {
			var name = $(this).attr('data-rm-add');
			var tpl = document.querySelector('template[data-rm-template="' + name + '"]');
			var target = document.querySelector('[data-rm-repeater="' + name + '"]');
			if (!tpl || !target) {
				return;
			}
			counter += 1;
			var html = tpl.innerHTML.replace(/__i__/g, String(counter));
			var holder = target.tagName === 'TABLE' ? target.querySelector('tbody') : target;
			var wrap = document.createElement(target.tagName === 'TABLE' ? 'tbody' : 'div');
			wrap.innerHTML = html;
			var node = wrap.firstElementChild;
			holder.appendChild(node);
			var first = node.querySelector('input[type="text"], textarea');
			if (first) {
				first.focus();
			}
		});
		$(document).on('click', '[data-rm-remove]', function () {
			$(this).closest('tr, fieldset').remove();
		});
	});
})(jQuery);
