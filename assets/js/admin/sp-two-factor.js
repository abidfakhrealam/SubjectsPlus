/* Draws the set-up QR code on control/two-factor.php (qrcode-generator, assets/js/vendor). */
(function () {
	'use strict';
	document.querySelectorAll('.sp-totp-qr[data-otpauth]').forEach(function (box) {
		if (typeof window.qrcode !== 'function') { return; }
		var qr = window.qrcode(0, 'M');
		qr.addData(box.getAttribute('data-otpauth'));
		qr.make();
		var img = document.createElement('img');
		img.src = qr.createDataURL(6, 4);
		img.alt = '';
		img.width = img.height = qr.getModuleCount() * 6 + 48;
		box.appendChild(img);
	});
}());
