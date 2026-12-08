<?php
require_once __DIR__ . '/pos_auth.php';
posRequireLogin();

function e($value): string
{
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$printedAt = date('m/d/Y h:i A');
$transactionDate = date('M j, Y g:i A');
$reportDate = date('m/d/Y');
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>Receipt Samples · CakeLab POS</title>
	<?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('pos'); ?>
	<style>
		* { box-sizing: border-box; }
		body { margin: 0; padding: 24px; color: #24313a; background: #f2f4f6; font: 15px Arial, sans-serif; }
		.page { max-width: 760px; margin: 0 auto; }
		h1 { margin: 0 0 8px; }
		.intro { margin: 0 0 18px; color: #58666e; }
		.sample-buttons { display: flex; flex-wrap: wrap; gap: 10px; }
		button { min-height: 42px; padding: 10px 16px; border: 0; border-radius: 6px; color: #fff; background: #2c3e50; font: inherit; cursor: pointer; }
		button:hover { background: #1d2b37; }
		.preview { margin-top: 20px; }
		.preview-heading { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 12px; }
		.preview-heading h2 { margin: 0; font-size: 18px; }
		.preview-heading button { min-height: 36px; padding: 8px 12px; }
		.receipt { width: 58mm; margin: 0 auto; padding: 4mm 2mm; color: #111; background: #fff; font: 10px/1.28 Arial, sans-serif; }
		.receipt h2 { margin: 0 0 3px; font-size: 13px; }
		.receipt p { margin: 2px 0; }
		.center { text-align: center; }
		.rule { border: 0; border-top: 1px dashed #333; margin: 6px 0; }
		.section-title { margin: 7px 0 4px !important; font-weight: 700; }
		.row { display: grid; grid-template-columns: minmax(0, 1fr) max-content; gap: 4px; margin: 2px 0; }
		.row span:first-child { overflow-wrap: anywhere; }
		.row span:last-child { white-space: nowrap; text-align: right; }
		.total { font-weight: 700; }
		.item { margin: 5px 0; }
		.item-name { margin-bottom: 2px; font-weight: 700; overflow-wrap: anywhere; }
		.item-detail { display: grid; grid-template-columns: minmax(0, 1fr) max-content; gap: 3px; }
		.item-detail span:last-child { white-space: nowrap; text-align: right; }
		.indent { padding-left: 7px; }
		.empty-state { margin: 18px 0 0; padding: 16px; border: 1px dashed #bac3c9; border-radius: 7px; color: #58666e; background: #fff; }
		[hidden] { display: none !important; }
		@page { size: 58mm 200mm; margin: 0; }
		@media print {
			html, body { width: 58mm; margin: 0; padding: 0; background: #fff; }
			.page > h1, .intro, .sample-buttons, .preview-heading, .empty-state { display: none !important; }
			.page, .preview { width: 58mm; margin: 0; padding: 0; }
			.receipt { width: 58mm; margin: 0; padding: 1mm 5mm 1mm 0; zoom: .85; }
		}
	</style>
</head>
<body>
	<main class="page">
		<h1>Receipt Samples</h1>
		<p class="intro">Choose a sample to preview and print. These examples are static and do not create or change transactions, stock, shifts, or reports.</p>
		<div class="sample-buttons" aria-label="Sample receipts">
			<button type="button" data-sample-button="transaction">Transaction Receipt</button>
			<button type="button" data-sample-button="zreport">Z-Report</button>
			<button type="button" data-sample-button="xreport">X-Report</button>
		</div>

		<p class="empty-state" id="sample-empty-state" role="status">Select a sample above to open its 58mm receipt preview and print dialog.</p>
		<section class="preview" id="transaction-preview" aria-label="Sample transaction receipt" hidden>
			<div class="preview-heading">
				<h2>Transaction Receipt Preview</h2>
				<button type="button" data-print-again>Print Again</button>
			</div>
			<article class="receipt">
				<header class="center">
					<h2>The Dessert Shop by Grace</h2>
					<p>Hidden Garden - Vigan City</p>
					<p>Bulala Centro, Vigan City, Ilocos Sur, 2700</p>
					<p>0917-158-0960</p>
				</header>
				<section>
					<p><strong>Invoice:</strong> OR-20261208-001</p>
					<p><strong>Date:</strong> <?= e($transactionDate) ?></p>
					<p><strong>Payment:</strong> Cash</p>
				</section>
				<hr class="rule">
				<section aria-label="Sample purchased items">
					<div class="item">
						<div class="item-name">Classic Brownie</div>
						<div class="item-detail"><span>2 × ₱75.00</span><span>₱150.00</span></div>
					</div>
					<div class="item">
						<div class="item-name">Cheesecake Slice <span>(SC discount)</span></div>
						<div class="item-detail"><span>1 × ₱130.00</span><span>₱130.00</span></div>
					</div>
				</section>
				<hr class="rule">
				<section aria-label="Sample payment totals">
					<div class="row"><span>Gross Sales</span><span>₱280.00</span></div>
					<div class="row"><span>Less: SC/PWD Discount (20%)</span><span>-₱14.00</span></div>
					<div class="row total"><span>Total Due (Non-VAT)</span><span>₱266.00</span></div>
					<div class="row"><span>Amount tendered</span><span>₱300.00</span></div>
					<div class="row"><span>Change</span><span>₱34.00</span></div>
					<p>SC/PWD Name: Sample Customer</p>
					<p>ID No.: SAMPLE-001</p>
				</section>
				<footer class="center">
					<hr class="rule">
					<p>Thank you, please come again!</p>
					<p>THIS DOCUMENT IS NOT VALID FOR CLAIM OF INPUT TAX</p>
				</footer>
			</article>
		</section>

		<section class="preview" id="zreport-preview" aria-label="Sample Z-report" hidden>
			<div class="preview-heading">
				<h2>Z-Report Preview</h2>
				<button type="button" data-print-again>Print Again</button>
			</div>
			<article class="receipt">
				<header class="center">
					<h2>The Dessert Shop by Grace</h2>
					<p>Hidden Garden Vigan</p>
					<p>Bulala Centro, Vigan City, Ilocos Sur</p>
				</header>
				<hr class="rule">
				<p class="center total">Z-READING (END-OF-DAY REPORT)</p>
				<hr class="rule">
				<p><strong>Branch:</strong> Retail Stall - Hidden Garden Vigan</p>
				<p><strong>Business Date:</strong> <?= e($reportDate) ?></p>
				<p><strong>Z-Counter:</strong> 42</p>
				<p><strong>Generated At:</strong> <?= e($printedAt) ?></p>
				<hr class="rule">
				<p class="section-title">SHIFT BREAKDOWN (2 SHIFTS)</p>
				<p><strong>Shift #1 - Sample Cashier A</strong></p>
				<div class="row"><span>Net Sales (Non-VAT):</span><span>₱2,180.00</span></div>
				<div class="row"><span>Cash Variance:</span><span>-₱10.00</span></div>
				<p><strong>Shift #2 - Sample Cashier B</strong></p>
				<div class="row"><span>Net Sales (Non-VAT):</span><span>₱1,350.00</span></div>
				<div class="row"><span>Cash Variance:</span><span>₱20.00</span></div>
				<hr class="rule">
				<p class="section-title">DAILY SALES SUMMARY</p>
				<div class="row"><span>Total Transactions:</span><span>24</span></div>
				<div class="row"><span>Gross Sales:</span><span>₱4,000.00</span></div>
				<div class="row"><span>SC/PWD Discounts:</span><span>-₱200.00</span></div>
				<div class="row"><span>Voids (2):</span><span>-₱270.00</span></div>
				<div class="row indent"><span>- Restocked (1):</span><span>1 unit</span></div>
				<div class="row indent"><span>- Wasted (1):</span><span>1 unit</span></div>
				<div class="row total"><span>NET SALES (NON-VAT):</span><span>₱3,530.00</span></div>
				<hr class="rule">
				<p class="section-title">PAYMENT &amp; DRAWER SUMMARY</p>
				<div class="row"><span>Total Cash Sales:</span><span>₱2,600.00</span></div>
				<div class="row"><span>Total E-Wallet/Bank:</span><span>₱930.00</span></div>
				<div class="row"><span>Total Opening Cash:</span><span>₱1,000.00</span></div>
				<div class="row"><span>Total Expected Cash:</span><span>₱3,450.00</span></div>
				<div class="row"><span>Total Actual Counted:</span><span>₱3,460.00</span></div>
				<div class="row"><span>Net Daily Variance:</span><span>₱10.00</span></div>
				<hr class="rule">
				<p class="section-title">ACCUMULATED GRAND TOTAL</p>
				<div class="row"><span>Prev. Grand Total:</span><span>₱125,000.00</span></div>
				<div class="row"><span>+ Today Net Sales:</span><span>+₱3,530.00</span></div>
				<div class="row total"><span>NEW GRAND TOTAL:</span><span>₱128,530.00</span></div>
				<hr class="rule">
				<p class="center total">*** END OF BUSINESS DAY ***</p>
			</article>
		</section>

		<section class="preview" id="xreport-preview" aria-label="Sample X-report" hidden>
			<div class="preview-heading">
				<h2>X-Report Preview</h2>
				<button type="button" data-print-again>Print Again</button>
			</div>
			<article class="receipt">
				<header class="center">
					<h2>The Dessert Shop by Grace</h2>
					<p>Hidden Garden Vigan</p>
					<p>Bulala Centro, Vigan City, Ilocos Sur</p>
				</header>
				<hr class="rule">
				<p class="center total">X-READING (SHIFT REPORT)</p>
				<hr class="rule">
				<p><strong>Branch:</strong> Retail Stall - Hidden Garden Vigan</p>
				<p><strong>Shift #:</strong> Shift #1 (ID: 1001)</p>
				<p><strong>Cashier:</strong> Sample Cashier A</p>
				<p><strong>Status:</strong> CLOSED</p>
				<p><strong>Opened:</strong> Dec 08, 2026 08:00 AM</p>
				<p><strong>Closed:</strong> Dec 08, 2026 03:00 PM</p>
				<hr class="rule">
				<p class="section-title">SHIFT SALES SUMMARY</p>
				<div class="row"><span>Transactions:</span><span>12</span></div>
				<div class="row"><span>Gross Sales:</span><span>₱2,400.00</span></div>
				<div class="row"><span>SC/PWD Discounts:</span><span>-₱120.00</span></div>
				<div class="row"><span>Voids (1):</span><span>-₱100.00</span></div>
				<div class="row total"><span>NET SALES (NON-VAT):</span><span>₱2,180.00</span></div>
				<hr class="rule">
				<p class="section-title">PAYMENT BREAKDOWN</p>
				<div class="row"><span>Cash Sales:</span><span>₱1,800.00</span></div>
				<div class="row"><span>E-Wallet / Bank:</span><span>₱380.00</span></div>
				<hr class="rule">
				<p class="section-title">CASH DRAWER RECONCILIATION</p>
				<div class="row"><span>Opening Cash:</span><span>₱500.00</span></div>
				<div class="row"><span>+ Cash Sales:</span><span>₱1,800.00</span></div>
				<div class="row"><span>- Cash Voids:</span><span>-₱100.00</span></div>
				<div class="row total"><span>Expected Cash:</span><span>₱2,200.00</span></div>
				<div class="row"><span>Actual Counted:</span><span>₱2,190.00</span></div>
				<div class="row"><span>Variance (Short):</span><span>-₱10.00</span></div>
				<hr class="rule">
				<p>Printed: <?= e($printedAt) ?></p>
				<p>By: Sample Cashier A</p>
				<p class="center">* Shift Report Only *</p>
			</article>
		</section>
	</main>
	<script>
		(function () {
			const emptyState = document.getElementById('sample-empty-state');
			const previews = {
				transaction: document.getElementById('transaction-preview'),
				zreport: document.getElementById('zreport-preview'),
				xreport: document.getElementById('xreport-preview')
			};

			document.querySelectorAll('[data-sample-button]').forEach((button) => {
				button.addEventListener('click', () => {
					Object.keys(previews).forEach((key) => {
						previews[key].hidden = key !== button.dataset.sampleButton;
					});
					emptyState.hidden = true;
					window.print();
				});
			});

			document.querySelectorAll('[data-print-again]').forEach((button) => {
				button.addEventListener('click', () => window.print());
			});
		}());
	</script>
</body>
</html>