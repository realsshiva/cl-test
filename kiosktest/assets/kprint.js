// kprint.js - prints a kiosk receipt from a hidden frame, so the cashier stays on the page.
//   <button data-print-receipt="/cl-test/kiosktest/posk/kreceipt.php?transactionId=12&copy=1"
//           data-print-status="status-element-id">Reprint copy</button>
//   <div data-auto-print-receipt="...kreceipt.php?transactionId=12" data-print-status="..."></div>
//     prints as soon as the page has loaded (the receipt right after payment).
(function () {
	'use strict';

	function say(status, text, isError) {
		if (!status) return;
		status.hidden = false;
		status.textContent = text;
		status.classList.toggle('cl-alert-danger', !!isError);
	}

	function printReceipt(url, status, button) {
		const frame = document.createElement('iframe');
		frame.title = 'Receipt print frame';
		frame.setAttribute('aria-hidden', 'true');
		frame.tabIndex = -1;
		frame.style.cssText = 'position:fixed;left:-10000px;top:0;width:58mm;height:200mm;border:0;';

		let removed = false;
		function removeFrame() {
			if (removed) return;
			removed = true;
			window.clearTimeout(cleanupTimer);
			frame.remove();
			if (button) button.disabled = false;
		}
		const cleanupTimer = window.setTimeout(removeFrame, 120000);
		if (button) button.disabled = true;
		say(status, 'Preparing the receipt...');
		frame.addEventListener('load', function () {
			const receiptWindow = frame.contentWindow;
			if (!receiptWindow || !receiptWindow.document.querySelector('.receipt')) {
				removeFrame();
				say(status, 'The receipt could not be prepared for printing. Open it from Records and print it there.', true);
				return;
			}
			receiptWindow.addEventListener('afterprint', function () {
				removeFrame();
				say(status, 'Receipt sent to the printer.');
			}, {once: true});
			try {
				receiptWindow.focus();
				receiptWindow.print();
			} catch (error) {
				removeFrame();
				say(status, 'Printing failed: ' + (error instanceof Error ? error.message : 'check the browser print settings.'), true);
			}
		});
		frame.src = url;
		document.body.appendChild(frame);
	}

	window.kioskPrintReceipt = printReceipt;

	document.addEventListener('click', function (event) {
		const button = event.target.closest('[data-print-receipt]');
		if (!button) return;
		event.preventDefault();
		printReceipt(button.dataset.printReceipt, document.getElementById(button.dataset.printStatus || ''), button);
	});

	window.addEventListener('load', function () {
		document.querySelectorAll('[data-auto-print-receipt]').forEach(function (element) {
			printReceipt(element.dataset.autoPrintReceipt, document.getElementById(element.dataset.printStatus || ''), null);
		});
	});
})();
