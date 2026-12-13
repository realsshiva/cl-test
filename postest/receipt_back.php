<?php
// Back button shown under a receipt on screen (receipt_body.php, xreceipt.php, zreceipt.php).
// It is never printed: each page hides .print-actions in its print styles.
// A receipt opened in its own tab closes that tab, which returns to the page behind it;
// otherwise the button goes to $url. Needs assets/staff.php (clIcon) to be loaded first.
function receiptBackButton(string $url, string $label): string
{
	return '<a class="cl-btn cl-btn-secondary" href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" data-receipt-back>'
		. clIcon('arrow-left') . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</a>';
}

function receiptBackScript(): string
{
	return <<<'HTML'
<script>
	document.querySelectorAll('[data-receipt-back]').forEach(function (link) {
		link.addEventListener('click', function (event) {
			// Only a receipt that was opened in its own tab has nothing behind it in this tab.
			if (window.history.length > 1 || window.top !== window.self) return;
			event.preventDefault();
			window.close();
			// Browsers that refuse to close the tab go to the page instead.
			window.setTimeout(function () { window.location.href = link.href; }, 250);
		});
	});
</script>
HTML;
}
