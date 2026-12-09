<?php
require_once __DIR__ . '/pos_auth.php';
posRequireLogin();
require_once __DIR__ . '/product_stock_helpers.php';
require_once __DIR__ . '/pos_shift_helpers.php';
if (!posIsOwner()) {
	posRequireActiveShift();
}
$canTransact = !posIsOwner();

function e($value): string
{
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$categories = [];
$products = [];

try {
	recordExpiredProductStock($conn);

	$categoryResult = $conn->query(
		'SELECT `ptc-Id`, `ptc-Category`
		 FROM `m10-product_category`
		 ORDER BY `ptc-Category`'
	);
	while ($category = $categoryResult->fetch_assoc()) {
		$categories[] = $category;
	}

	$productResult = $conn->query(
		'SELECT p.`pti-Id`, p.`pti-Photo`, p.`pti-Name`, p.`pti-Variant`,
		        p.`pti-Price`, p.`ptc-Id`, c.`ptc-Category`, p.`pti-CutFrom`, p.`pti-CutYield`,
		        COALESCE(SUM(s.`pts-Quantity`), 0) AS `stock-quantity`
		 FROM `m10.1-product_information` p
		 LEFT JOIN `m10-product_category` c ON c.`ptc-Id` = p.`ptc-Id`
		 LEFT JOIN `m10.2-product_stock` s
		   ON s.`pti-Id` = p.`pti-Id`
		  AND (s.`pts-Expiry` IS NULL OR s.`pts-Expiry` > CURDATE())
		  AND s.`pts-Quantity` > 0
		 GROUP BY p.`pti-Id`, p.`pti-Photo`, p.`pti-Name`, p.`pti-Variant`,
		          p.`pti-Price`, p.`ptc-Id`, c.`ptc-Category`, p.`pti-CutFrom`, p.`pti-CutYield`
		 ORDER BY p.`pti-Name`, p.`pti-Variant`'
	);
	while ($product = $productResult->fetch_assoc()) {
		$products[] = $product;
	}
	// Slices can also be cut from the whole cakes in stock.
	$slicesFromWhole = posSlicesFromWholeCakes($conn);

	$invoiceDayResult = $conn->query("SELECT DATE_FORMAT(CURDATE(), '%Y%m%d') AS invoice_day");
	$invoiceDay = (string)$invoiceDayResult->fetch_assoc()['invoice_day'];
	$sequenceQuery = $conn->prepare(
		"SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(`tm-InvoiceNo`, '-', -1) AS UNSIGNED)), 0) AS last_sequence
		 FROM `m11.1-transaction_master2`
		 WHERE `tm-InvoiceNo` LIKE CONCAT('OR-', ?, '-%')"
	);
	$sequenceQuery->bind_param('s', $invoiceDay);
	$sequenceQuery->execute();
	$nextInvoiceSequence = (int)$sequenceQuery->get_result()->fetch_assoc()['last_sequence'] + 1;
	$sequenceQuery->close();
} catch (mysqli_sql_exception | RuntimeException $exception) {
	http_response_code(500);
	die('Counter data could not be loaded: ' . e($exception->getMessage()));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Counter · CakeLab POS</title>
	<?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('pos'); ?>
	<style>
		/* Counter: product grid on the left, sticky cart on the right. Sized for touch. */
		.counter-layout {
			display: grid;
			grid-template-columns: minmax(0, 1fr) minmax(340px, 400px);
			gap: 20px;
			align-items: start;
		}
		.counter-panel { min-width: 0; }
		.counter-panel .cl-card-header { margin-bottom: 16px; }

		/* Search + category chips */
		.product-filters { display: grid; gap: 14px; margin-bottom: 18px; }
		.product-search { position: relative; }
		.product-search .cl-icon {
			position: absolute;
			top: 50%;
			left: 14px;
			width: 19px;
			height: 19px;
			transform: translateY(-50%);
			color: var(--cl-faint);
			pointer-events: none;
		}
		.product-search input { width: 100%; min-height: 48px; padding-left: 42px; font-size: 15.5px; border-radius: var(--cl-radius); }
		.category-buttons {
			display: flex;
			flex-wrap: wrap;
			gap: 8px;
		}
		.category-buttons .category-button {
			min-height: 40px;
			padding: 8px 16px;
			border: 1px solid var(--cl-border-strong);
			border-radius: 999px;
			background: var(--cl-surface);
			color: var(--cl-text-2);
			font-size: 14px;
			font-weight: 600;
			box-shadow: none;
		}
		.category-buttons .category-button:hover { border-color: var(--cl-border-hover); background: var(--cl-hover); color: var(--cl-ink); }
		.category-buttons .category-button[aria-pressed="true"] {
			border-color: var(--cl-accent);
			background: var(--cl-accent);
			color: var(--cl-surface);
			box-shadow: 0 4px 12px -6px rgba(var(--cl-accent-rgb), .8);
		}

		/* Product cards */
		.product-grid {
			display: grid;
			grid-template-columns: repeat(auto-fill, minmax(168px, 1fr));
			gap: 14px;
		}
		.product-grid .product-card {
			display: flex;
			flex-direction: column;
			align-items: stretch;
			justify-content: flex-start;
			min-width: 0;
			min-height: 236px;
			overflow: hidden;
			padding: 0;
			border: 1px solid var(--cl-border);
			border-radius: var(--cl-radius-lg);
			background: var(--cl-surface);
			color: inherit;
			font-weight: 400;
			text-align: left;
			white-space: normal;
			box-shadow: var(--cl-shadow-sm);
			transition: border-color .15s ease, box-shadow .15s ease, transform .15s ease;
		}
		.product-grid .product-card:hover:not(:disabled), .product-grid .product-card:focus-visible:not(:disabled) {
			transform: translateY(-2px);
			border-color: rgba(var(--cl-accent-rgb), .5);
			background: var(--cl-surface);
			box-shadow: var(--cl-shadow);
		}
		.product-grid .product-card:active:not(:disabled) { transform: scale(.98); }
		.product-grid .product-card:disabled { opacity: 1; background: var(--cl-surface-2); cursor: not-allowed; }
		.product-card:disabled .product-photo, .product-card:disabled .product-photo-empty { filter: grayscale(1); opacity: .55; }
		.product-card:disabled .product-name, .product-card:disabled .product-price { color: var(--cl-muted); }
		.product-photo, .product-photo-empty {
			display: grid;
			width: 100%;
			height: 124px;
			flex: 0 0 124px;
			place-items: center;
			object-fit: cover;
			background: var(--cl-surface-2);
			border-bottom: 1px solid var(--cl-border);
		}
		.product-photo-empty {
			flex-basis: 84px;
			background: linear-gradient(135deg, var(--cl-accent-soft), var(--cl-surface-2));
			color: var(--cl-accent);
			font-family: var(--cl-font-display);
			font-size: 2.6rem;
			line-height: 1;
		}
		.product-details {
			display: flex;
			flex: 1;
			flex-direction: column;
			gap: 2px;
			width: 100%;
			padding: 12px 14px 14px;
		}
		.product-name { color: var(--cl-ink); font-size: .98rem; font-weight: 700; line-height: 1.3; overflow-wrap: anywhere; }
		.product-variant { color: var(--cl-muted); font-size: .85rem; }
		.product-price { margin-top: 4px; color: var(--cl-accent-dark); font-size: 1.05rem; font-weight: 700; font-variant-numeric: tabular-nums; }
		.product-stock {
			align-self: flex-start;
			margin-top: auto;
			padding: 2px 9px;
			border-radius: 999px;
			background: var(--cl-track);
			color: var(--cl-text-2);
			font-size: .76rem;
			font-weight: 600;
		}
		.product-details .product-price + .product-stock { margin-top: 10px; }
		.product-card[data-product-stock="0"] .product-stock { background: var(--cl-danger-soft); color: var(--cl-danger); }
		.empty-message { grid-column: 1 / -1; }

		/* Cart */
		.cart-panel { position: sticky; top: calc(var(--cl-topbar-height) + 20px); }
		.cart-panel .cl-card-header { padding-bottom: 14px; margin-bottom: 0; border-bottom: 1px solid var(--cl-border); }
		.cart-items {
			display: grid;
			align-content: start;
			gap: 10px;
			/* Leaves room for the header and the totals so Checkout stays on screen. */
			max-height: max(200px, calc(100vh - 560px - var(--cl-topbar-height)));
			margin: 0 -8px;
			padding: 14px 8px;
			overflow: auto;
		}
		.cart-empty {
			display: grid;
			justify-items: center;
			gap: 8px;
			margin: 0;
			padding: 30px 12px;
			color: var(--cl-muted);
			text-align: center;
		}
		.cart-empty .cl-icon { width: 34px; height: 34px; color: var(--cl-faint); }
		.cart-row {
			display: flex;
			flex-direction: column;
			overflow: hidden;
			border: 1px solid var(--cl-border);
			border-radius: var(--cl-radius);
			background: var(--cl-surface);
		}
		.cart-row-content {
			display: grid;
			grid-template-columns: minmax(0, 1fr) auto;
			align-items: center;
			gap: 6px 12px;
			padding: 10px 12px;
		}
		.cart-product-name { grid-column: 1; margin: 0; color: var(--cl-ink); font-weight: 700; line-height: 1.3; overflow-wrap: anywhere; }
		.quantity-control { display: flex; grid-column: 2; grid-row: 1; align-items: center; gap: 4px; }
		.quantity-control button {
			width: 38px;
			min-height: 38px;
			padding: 0;
			border-radius: 10px;
			font-size: 1.15rem;
			font-weight: 700;
		}
		.quantity-input {
			width: 50px;
			min-height: 38px;
			padding: 4px;
			font-weight: 700;
			text-align: center;
			-moz-appearance: textfield;
		}
		.quantity-input::-webkit-outer-spin-button, .quantity-input::-webkit-inner-spin-button { margin: 0; -webkit-appearance: none; }
		.cart-price, .cart-total { margin: 0; font-variant-numeric: tabular-nums; }
		.cart-price { grid-column: 1; grid-row: 2; color: var(--cl-muted); font-size: .86rem; }
		.cart-total { grid-column: 2; grid-row: 2; color: var(--cl-ink); font-weight: 700; text-align: right; }
		.discount-summary { grid-column: 1 / -1; margin: 0; }
		.discount-summary::before { content: ""; display: inline-block; width: 6px; height: 6px; margin-right: 6px; border-radius: 50%; background: currentColor; vertical-align: middle; }
		.discount-summary { color: var(--cl-success); font-size: .8rem; font-weight: 600; }
		.cart-row-actions {
			display: flex;
			order: 2;
			justify-content: flex-end;
			gap: 6px;
			padding: 6px 10px;
			border-top: 1px solid var(--cl-border);
			background: var(--cl-surface-2);
		}
		.cart-row-actions button {
			min-height: 34px;
			padding: 5px 12px;
			border-radius: 8px;
			font-size: 13px;
		}
		.cart-row-actions .void-item { border-color: rgba(var(--cl-shadow-rgb), .12); color: var(--cl-danger); }
		.cart-row-actions .void-item:hover:not(:disabled) { border-color: var(--cl-danger); background: var(--cl-danger-soft); color: var(--cl-danger-dark); }

		/* Billing */
		.billing { padding-top: 14px; border-top: 1px solid var(--cl-border); }
		.discount-button { margin-bottom: 12px; }
		.billing-line {
			display: flex;
			justify-content: space-between;
			gap: 14px;
			margin: 6px 0;
			color: var(--cl-text-2);
		}
		.billing-line span:last-child { white-space: nowrap; font-weight: 600; font-variant-numeric: tabular-nums; }
		.billing-divider { margin: 12px 0; border: 0; border-top: 1px dashed var(--cl-border-strong); }
		.billing-total {
			align-items: baseline;
			margin: 0;
			padding: 12px 14px;
			border-radius: var(--cl-radius);
			background: var(--cl-accent-soft);
			color: var(--cl-ink);
			font-weight: 700;
		}
		.billing-total span:last-child { color: var(--cl-accent-dark); font-size: 1.6rem; font-weight: 800; letter-spacing: -.02em; }
		.cart-actions { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 2fr); gap: 10px; margin-top: 14px; }
		.cart-actions .cl-btn { min-height: 56px; border-radius: var(--cl-radius); }
		#open-checkout { font-size: 17px; }

		/* Status line above the layout */
		.transaction-status a { margin-left: 4px; font-weight: 700; color: inherit; }
		.transaction-status.error { border-color: var(--cl-danger-soft); border-left-color: var(--cl-danger); background: var(--cl-danger-soft); color: var(--cl-danger-dark); }

		/* Checkout dialog */
		#checkout-dialog { width: min(640px, calc(100% - 32px)); }
		.checkout-due {
			display: flex;
			align-items: baseline;
			justify-content: space-between;
			gap: 14px;
			margin: 0 0 18px;
			padding: 14px 16px;
			border-radius: var(--cl-radius);
			background: var(--cl-accent-soft);
			color: var(--cl-ink);
			font-weight: 600;
		}
		.checkout-due strong { color: var(--cl-accent-dark); font-size: 1.7rem; font-weight: 800; letter-spacing: -.02em; font-variant-numeric: tabular-nums; }
		.payment-modes {
			display: grid;
			grid-template-columns: repeat(3, minmax(0, 1fr));
			gap: 4px;
			margin-bottom: 18px;
			padding: 4px;
			border-radius: var(--cl-radius);
			background: var(--cl-track);
		}
		.payment-modes.discount-types { grid-template-columns: repeat(2, minmax(0, 1fr)); margin-bottom: 0; }
		.payment-modes .payment-mode {
			min-height: 46px;
			border: 0;
			border-radius: 9px;
			background: transparent;
			color: var(--cl-text-2);
			box-shadow: none;
		}
		.payment-modes .payment-mode:hover { background: rgba(var(--cl-shadow-rgb), .04); color: var(--cl-ink); }
		.payment-modes .payment-mode[aria-pressed="true"] { background: var(--cl-surface); color: var(--cl-ink); box-shadow: 0 1px 3px rgba(var(--cl-shadow-rgb), .16); }
		.checkout-entry {
			display: grid;
			grid-template-columns: minmax(0, 1fr) 200px;
			gap: 20px;
			align-items: start;
		}
		.checkout-entry .cl-field { margin-bottom: 10px; }
		.tender-input-wrap { position: relative; }
		.tender-input-wrap .tender-input {
			width: 100%;
			min-height: 56px;
			padding-right: 48px;
			font-size: 1.5rem;
			font-weight: 700;
			font-variant-numeric: tabular-nums;
		}
		.tender-input-wrap .tender-clear {
			position: absolute;
			top: 50%;
			right: 8px;
			width: 36px;
			min-height: 36px;
			padding: 0;
			transform: translateY(-50%);
			border: 0;
			border-radius: 50%;
			background: transparent;
			color: var(--cl-muted);
			font-size: 1.3rem;
			box-shadow: none;
		}
		.tender-input-wrap .tender-clear:hover { background: var(--cl-hover); }
		.tender-input-wrap .tender-clear:active:not(:disabled) { transform: translateY(-50%); }
		#change-line { margin: 4px 0 0; padding: 10px 2px 0; border-top: 1px dashed var(--cl-border-strong); font-size: 1.05rem; }
		.change-value { color: var(--cl-success); font-weight: 700; }
		.change-value.insufficient { color: var(--cl-danger); }
		.reference-field { margin-top: 4px; }
		.checkout-keypad {
			display: grid;
			grid-template-columns: repeat(3, minmax(0, 1fr));
			gap: 8px;
			padding-top: 27px;
		}
		.checkout-keypad button {
			min-height: 54px;
			border-radius: var(--cl-radius);
			background: var(--cl-surface-2);
			color: var(--cl-ink);
			font-size: 1.25rem;
			font-weight: 700;
			font-variant-numeric: tabular-nums;
		}
		.checkout-keypad button:hover { background: var(--cl-hover); }
		.checkout-keypad .keypad-backspace { font-size: 1.1rem; }
		#complete-transaction { min-width: 200px; }

		/* Discount dialogs */
		.discount-form { display: grid; gap: 0; }
		.discount-form .cl-alert { margin: 4px 0 0; }
		.sc-credentials { display: grid; gap: 10px; }
		.sc-credentials:empty { display: none; }
		.sc-credential {
			display: grid;
			grid-template-columns: minmax(0, .8fr) minmax(0, 1.2fr);
			align-items: center;
			gap: 8px 10px;
			margin: 0;
			padding: 12px 14px;
			border: 1px solid var(--cl-border);
			border-radius: var(--cl-radius);
			background: var(--cl-surface-2);
		}
		.sc-credential legend { padding: 0 6px; color: var(--cl-text-2); font-size: .85rem; font-weight: 700; }
		.sc-credential label { color: var(--cl-text-2); font-size: .85rem; font-weight: 600; }
		.sc-credential input { width: 100%; }
		.discount-view-details { display: grid; gap: 4px; margin-bottom: 8px; }
		.discount-view-details p { margin: 0; }
		#itemized-discount-view-product { color: var(--cl-ink); font-weight: 700; }
		#itemized-discount-view-credentials ul { margin: 0; padding-left: 20px; }
		#itemized-discount-view-credentials p { margin: 12px 0 4px; font-weight: 600; }

		@media (max-width: 1180px) {
			.counter-layout { grid-template-columns: minmax(0, 1fr); }
			.cart-panel { position: static; }
			.cart-items { max-height: 460px; }
		}
		@media (max-width: 600px) {
			.counter-layout > .cl-card { padding: 16px; }
			.product-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
			.category-buttons { flex-wrap: nowrap; margin: 0 -16px; padding: 0 16px 4px; overflow-x: auto; }
			.category-buttons .category-button { flex: 0 0 auto; }
			.product-grid .product-card { min-height: 220px; }
			.product-photo, .product-photo-empty { height: 104px; flex-basis: 104px; }
			.checkout-entry { grid-template-columns: minmax(0, 1fr); gap: 4px; }
			.checkout-keypad { padding-top: 6px; }
			.payment-modes .payment-mode { padding: 6px; font-size: 13px; }
			.sc-credential { grid-template-columns: minmax(0, 1fr); }
		}
	</style>
</head>
<body>
	<?php include __DIR__ . '/pos_nav.php'; ?>
	<main class="cl-main">
		<header class="cl-page-header">
			<div>
				<p class="cl-eyebrow">Point of Sale</p>
				<h1 class="cl-title">Counter</h1>
				<p class="cl-subtitle">Tap a product to add it to the cart, then check out.</p>
			</div>
		</header>
		<p class="cl-alert cl-alert-success transaction-status" id="transaction-status" role="status" hidden></p>
		<?php if (!$canTransact): ?>
			<p class="cl-alert cl-alert-info">Owner access is view-only at the counter. Retail Cashier shifts are required for checkout.</p>
		<?php endif; ?>
		<div class="counter-layout">
			<section class="cl-card counter-panel" aria-labelledby="products-heading">
				<div class="cl-card-header">
					<h2 class="cl-card-title" id="products-heading">Products</h2>
				</div>
				<div class="product-filters">
					<div class="product-search">
						<?= clIcon('search') ?>
						<input id="product-search" type="search" placeholder="Search products..." aria-label="Search products">
					</div>
					<div class="category-buttons" id="category-buttons" role="group" aria-label="Filter products by category">
						<button class="category-button" type="button" data-category-id="all" aria-pressed="true">All Category</button>
						<?php foreach ($categories as $category): ?>
							<button class="category-button" type="button" data-category-id="<?= e($category['ptc-Id']) ?>" aria-pressed="false"><?= e($category['ptc-Category']) ?></button>
						<?php endforeach; ?>
					</div>
				</div>
				<div class="product-grid" id="product-grid">
					<?php foreach ($products as $product):
						$stockQuantity = (int)$product['stock-quantity'];
						$isSlice = $product['pti-CutFrom'] !== null && (int)$product['pti-CutYield'] > 0;
						$availableQuantity = $stockQuantity + ($isSlice ? ($slicesFromWhole[(int)$product['pti-Id']] ?? 0) : 0);
						$productName = (string)$product['pti-Name'];
						$productVariant = (string)($product['pti-Variant'] ?? '');
						$productLabel = $productVariant !== '' ? $productName . ' - ' . $productVariant : $productName;
						$photo = clPhotoUrl($product['pti-Photo'] ?? null);
					?>
						<button class="product-card"
							type="button"
							data-product-id="<?= e($product['pti-Id']) ?>"
							data-product-name="<?= e($productLabel) ?>"
							data-product-price="<?= e($product['pti-Price']) ?>"
							data-product-stock="<?= e($stockQuantity) ?>"
							<?php if ($isSlice): ?>
								data-cut-from="<?= e($product['pti-CutFrom']) ?>"
								data-cut-yield="<?= e($product['pti-CutYield']) ?>"
							<?php endif; ?>
							data-category-id="<?= e($product['ptc-Id'] ?? '') ?>"
							data-search-text="<?= e($productLabel . ' ' . ($product['ptc-Category'] ?? '')) ?>"
							<?= $availableQuantity < 1 || !$canTransact ? 'disabled' : '' ?>>
							<?php if ($photo !== ''): ?>
								<img class="product-photo" src="<?= e($photo) ?>" alt="" loading="lazy">
							<?php else: ?>
								<span class="product-photo-empty" aria-hidden="true"><?= e(strtoupper(mb_substr($productName, 0, 1, 'UTF-8'))) ?></span>
							<?php endif; ?>
							<span class="product-details">
								<strong class="product-name"><?= e($productName) ?></strong>
								<?php if ($productVariant !== ''): ?>
									<span class="product-variant"><?= e($productVariant) ?></span>
								<?php endif; ?>
								<span class="product-price">₱<?= e(number_format((float)$product['pti-Price'], 2)) ?></span>
								<span class="product-stock"><?= $availableQuantity > 0 ? e($availableQuantity) . ' Stock Left' : 'No Stock' ?></span>
							</span>
						</button>
					<?php endforeach; ?>
					<p class="cl-empty empty-message" id="no-products" <?= $products ? 'hidden' : '' ?>><?= $products ? 'No matching products found.' : 'No products are available.' ?></p>
				</div>
			</section>

			<section class="cl-card counter-panel cart-panel" aria-labelledby="cart-heading">
				<div class="cl-card-header">
					<h2 class="cl-card-title" id="cart-heading">Cart</h2>
				</div>
				<div class="cart-items" id="cart-items" aria-live="polite">
					<p class="cart-empty" id="cart-empty"><?= clIcon('store') ?><span>Your cart is empty.</span></p>
				</div>
				<div class="billing">
					<button class="cl-btn cl-btn-secondary cl-btn-block discount-button" id="open-shared-discount" type="button" disabled>Apply Shared Bill Discount</button>
					<p class="billing-line"><span>Sub-Total:</span><span id="subtotal">₱0.00</span></p>
					<p class="billing-line"><span>SC/PWD Discount:</span><span id="discount-total">- ₱0.00</span></p>
					<hr class="billing-divider">
					<p class="billing-line billing-total"><span>Total Amount Due:</span><span id="amount-due">₱0.00</span></p>
					<div class="cart-actions">
						<button class="cl-btn cl-btn-danger-outline" id="void-cart" type="button" disabled>Void Cart</button>
						<button class="cl-btn cl-btn-primary cl-btn-lg" id="open-checkout" type="button" disabled>Checkout<?= clIcon('arrow-right') ?></button>
					</div>
				</div>
			</section>
		</div>
	</main>

	<dialog class="cl-dialog" id="void-dialog" aria-labelledby="void-dialog-heading">
		<h2 id="void-dialog-heading">Void Cart?</h2>
		<p>Record the cart items as pre-checkout voids and remove them from this cart?</p>
		<p class="cl-alert cl-alert-danger discount-error" id="void-dialog-error" role="alert" hidden></p>
		<div class="cl-dialog-actions">
			<button class="cl-btn cl-btn-secondary" type="button" data-close-dialog="void-dialog">Cancel</button>
			<button class="cl-btn cl-btn-danger" id="confirm-void-cart" type="button">Void Cart</button>
		</div>
	</dialog>
	<?php if (!posIsOwner()): ?>
		<dialog class="cl-dialog" id="manager-approval-dialog" aria-labelledby="manager-approval-heading">
			<form id="manager-approval-form">
				<h2 id="manager-approval-heading">Manager Approval</h2>
				<p class="cl-muted">Enter an active Retail Manager account to approve this pre-checkout void.</p>
				<div class="cl-field">
					<label for="void-manager-username">Retail Manager Username</label>
					<input id="void-manager-username" name="manager_username" autocomplete="username" required>
				</div>
				<div class="cl-field">
					<label for="void-manager-password">Retail Manager Password</label>
					<input id="void-manager-password" name="manager_password" type="password" autocomplete="current-password" required>
				</div>
				<div class="cl-dialog-actions">
					<button class="cl-btn cl-btn-secondary" id="cancel-manager-approval" type="button">Cancel</button>
					<button class="cl-btn cl-btn-primary" type="submit">Approve</button>
				</div>
			</form>
		</dialog>
	<?php endif; ?>

	<dialog class="cl-dialog" id="checkout-dialog" aria-labelledby="checkout-heading">
		<h2 id="checkout-heading">Checkout</h2>
		<p class="checkout-due"><span>Amount Due:</span><strong id="checkout-due">₱0.00</strong></p>
		<div class="payment-modes" role="group" aria-label="Payment mode">
			<button class="payment-mode" type="button" data-payment-mode="Cash" aria-pressed="true">Cash</button>
			<button class="payment-mode secondary" type="button" data-payment-mode="E-Wallet" aria-pressed="false">E-Wallet</button>
			<button class="payment-mode secondary" type="button" data-payment-mode="Bank" aria-pressed="false">Bank Payment</button>
		</div>
		<div class="checkout-entry">
			<div>
				<div class="cl-field">
					<label for="amount-tendered">Amount Tendered</label>
					<div class="tender-input-wrap">
						<input class="tender-input" id="amount-tendered" type="text" inputmode="decimal" autocomplete="off" placeholder="0.00">
						<button class="tender-clear" id="clear-tendered" type="button" aria-label="Clear amount tendered">×</button>
					</div>
				</div>
				<p class="billing-line" id="change-line"><span>Change:</span><span class="change-value" id="change-value">₱0.00</span></p>
				<div class="cl-field reference-field" id="reference-field" hidden>
					<label for="payment-reference">Reference No.:</label>
					<input id="payment-reference" type="text" maxlength="50" autocomplete="off">
				</div>
			</div>
			<div class="checkout-keypad" id="checkout-keypad" aria-label="Amount keypad">
				<?php for ($digit = 1; $digit <= 9; $digit++): ?>
					<button type="button" data-tender-key="<?= $digit ?>" aria-label="<?= $digit ?>"><?= $digit ?></button>
				<?php endfor; ?>
				<button type="button" data-tender-key="." aria-label="Decimal point">.</button>
				<button type="button" data-tender-key="0" aria-label="0">0</button>
				<button class="keypad-backspace" type="button" data-tender-backspace aria-label="Backspace">⌫</button>
			</div>
		</div>
		<div class="cl-dialog-actions">
			<button class="cl-btn cl-btn-secondary cl-btn-lg" type="button" data-close-dialog="checkout-dialog">Close</button>
			<button class="cl-btn cl-btn-primary cl-btn-lg" id="complete-transaction" type="button" disabled>Complete Transaction</button>
		</div>
	</dialog>

	<dialog class="cl-dialog" id="itemized-discount-dialog" aria-labelledby="itemized-discount-heading">
		<form class="discount-form" id="itemized-discount-form">
			<h2 id="itemized-discount-heading">Tag Discount</h2>
			<p class="cl-strong" id="itemized-product-label"></p>
			<div class="cl-field discount-field">
				<label for="itemized-quantity">Quantity to discount</label>
				<input id="itemized-quantity" type="number" min="1" step="1" required>
			</div>
			<div class="cl-field discount-field">
				<label for="itemized-sc-count">Qualified customers assigned</label>
				<input id="itemized-sc-count" type="number" min="1" step="1" required>
			</div>
			<div class="cl-field discount-field">
				<span class="cl-label" id="itemized-type-label">Discount type</span>
				<div class="payment-modes discount-types" role="group" aria-labelledby="itemized-type-label">
					<button class="payment-mode discount-type secondary" type="button" data-discount-type="PWD" aria-pressed="false">PWD</button>
					<button class="payment-mode discount-type" type="button" data-discount-type="SC" aria-pressed="true">SC</button>
				</div>
			</div>
			<div class="sc-credentials" id="itemized-credentials"></div>
			<p class="cl-alert cl-alert-danger discount-error" id="itemized-discount-error" role="alert" hidden></p>
			<div class="cl-dialog-actions">
				<button class="cl-btn cl-btn-secondary" type="button" data-close-dialog="itemized-discount-dialog">Cancel</button>
				<button class="cl-btn cl-btn-danger-outline" id="remove-itemized-tag" type="button" hidden>Remove Tag</button>
				<button class="cl-btn cl-btn-primary" type="submit">Apply Tag</button>
			</div>
		</form>
	</dialog>

	<dialog class="cl-dialog" id="itemized-discount-view-dialog" aria-labelledby="itemized-discount-view-heading">
		<h2 id="itemized-discount-view-heading">Applied Discount</h2>
		<div class="discount-view-details">
			<p id="itemized-discount-view-product"></p>
			<p id="itemized-discount-view-quantity"></p>
			<p id="itemized-discount-view-amount"></p>
		</div>
		<div id="itemized-discount-view-credentials"></div>
		<div class="cl-dialog-actions">
			<button class="cl-btn cl-btn-secondary" type="button" data-close-dialog="itemized-discount-view-dialog">Close</button>
		</div>
	</dialog>

	<dialog class="cl-dialog" id="shared-discount-dialog" aria-labelledby="shared-discount-heading">
		<form class="discount-form" id="shared-discount-form">
			<h2 id="shared-discount-heading">Shared Bill Discount</h2>
			<div class="cl-field discount-field">
				<label for="shared-total-pax">Total Pax</label>
				<input id="shared-total-pax" type="number" min="1" step="1" required>
			</div>
			<div class="cl-field discount-field">
				<label for="shared-sc-count">Qualified customer count</label>
				<input id="shared-sc-count" type="number" min="1" step="1" required>
			</div>
			<div class="cl-field discount-field">
				<span class="cl-label" id="shared-type-label">Discount type</span>
				<div class="payment-modes discount-types" role="group" aria-labelledby="shared-type-label">
					<button class="payment-mode discount-type secondary" type="button" data-discount-type="PWD" aria-pressed="false">PWD</button>
					<button class="payment-mode discount-type" type="button" data-discount-type="SC" aria-pressed="true">SC</button>
				</div>
			</div>
			<div class="sc-credentials" id="shared-credentials"></div>
			<p class="cl-alert cl-alert-danger discount-error" id="shared-discount-error" role="alert" hidden></p>
			<div class="cl-dialog-actions">
				<button class="cl-btn cl-btn-secondary" type="button" data-close-dialog="shared-discount-dialog">Cancel</button>
				<button class="cl-btn cl-btn-danger-outline" id="remove-shared-discount" type="button" hidden>Remove Discount</button>
				<button class="cl-btn cl-btn-primary" type="submit">Apply Shared Bill Discount</button>
			</div>
		</form>
	</dialog>

	<script>
		(function () {
			'use strict';

			const posIsOwner = <?= posIsOwner() ? 'true' : 'false' ?>;
			const posCanTransact = !posIsOwner;
			const posCsrfToken = <?= json_encode(posCsrfToken()) ?>;
			const currency = new Intl.NumberFormat('en-PH', {
				style: 'currency',
				currency: 'PHP',
				minimumFractionDigits: 2,
				maximumFractionDigits: 2
			});
			const productGrid = document.getElementById('product-grid');
			const cartItems = document.getElementById('cart-items');
			const cartEmpty = document.getElementById('cart-empty');
			const noProducts = document.getElementById('no-products');
			const searchInput = document.getElementById('product-search');
			const categoryButtons = document.getElementById('category-buttons');
			const subtotalOutput = document.getElementById('subtotal');
			const amountDueOutput = document.getElementById('amount-due');
			const discountOutput = document.getElementById('discount-total');
			const sharedDiscountButton = document.getElementById('open-shared-discount');
			const itemizedDialog = document.getElementById('itemized-discount-dialog');
			const sharedDialog = document.getElementById('shared-discount-dialog');
			const cart = new Map();
			const managerApprovalDialog = document.getElementById('manager-approval-dialog');
			const managerApprovalForm = document.getElementById('manager-approval-form');
			const managerApprovalCancel = document.getElementById('cancel-manager-approval');
			if (managerApprovalForm) {
				managerApprovalForm.addEventListener('submit', function (event) {
					event.preventDefault();
					finishManagerApproval({
						managerUsername: document.getElementById('void-manager-username').value.trim(),
						managerPassword: document.getElementById('void-manager-password').value
					});
				});
				managerApprovalCancel.addEventListener('click', function () {
					finishManagerApproval(null);
				});
				managerApprovalDialog.addEventListener('cancel', function (event) {
					event.preventDefault();
					finishManagerApproval(null);
				});
			}
			let managerApprovalResolver = null;
			function finishManagerApproval(credentials) {
				if (managerApprovalResolver === null) return;
				const resolve = managerApprovalResolver;
				managerApprovalResolver = null;
				managerApprovalDialog.close();
				resolve(credentials);
			}
			function requestManagerApproval() {
				if (posIsOwner) return Promise.resolve({managerUsername: '', managerPassword: ''});
				managerApprovalForm.reset();
				return new Promise(function (resolve) {
					managerApprovalResolver = resolve;
					managerApprovalDialog.showModal();
				});
			}
			let nextCartLineId = 1;
			const invoiceDay = <?= json_encode($invoiceDay) ?>;
			let nextInvoiceSequence = <?= (int)$nextInvoiceSequence ?>;
			let discountMode = 'None';
			let discountType = 'SC';
			let editingDiscountType = 'SC';
			let sharedDiscount = null;
			let activeLineId = null;
			let transactionInProgress = false;
			let voidActionInProgress = false;
			let amountDueCents = 0;
			let paymentMode = 'Cash';

			function formatMoney(cents) {
				return currency.format(cents / 100);
			}

			function parseMoneyInputToCents(value) {
				if (!/^\d+(?:\.\d{1,2})?$/.test(value)) return null;
				const parts = value.split('.');
				if (parts[0].length > 8) return null;
				const cents = Number(parts[0]) * 100 + Number(((parts[1] || '') + '00').slice(0, 2));
				return Number.isSafeInteger(cents) && cents <= 9999999999 ? cents : null;
			}

			function updateDiscountTypeButtons() {
				document.querySelectorAll('.discount-type').forEach(function (button) {
					const selected = button.dataset.discountType === editingDiscountType;
					button.setAttribute('aria-pressed', selected ? 'true' : 'false');
					button.classList.toggle('secondary', !selected);
				});
			}

			function collectCredentials(container) {
				return Array.from(container.querySelectorAll('.sc-credential')).map(function (row) {
					return {
						DId: row.querySelector('[name="discount-id"]').value.trim(),
						DName: row.querySelector('[name="discount-name"]').value.trim()
					};
				});
			}

			function buildCredentialInputs(container, count, existing) {
				const previous = existing || collectCredentials(container);
				container.replaceChildren();
				for (let index = 0; index < count; index += 1) {
					const fieldset = document.createElement('fieldset');
					fieldset.className = 'sc-credential';
					const legend = document.createElement('legend');
					legend.textContent = 'Discounted customer ' + (index + 1);
					fieldset.appendChild(legend);

					[['ID', 'discount-id', 'text', 100], ['Full Name', 'discount-name', 'text', 150]].forEach(function (field, fieldIndex) {
						const inputId = container.id + '-' + index + '-' + fieldIndex;
						const label = document.createElement('label');
						label.htmlFor = inputId;
						label.textContent = field[0];
						const input = document.createElement('input');
						input.id = inputId;
						input.name = field[1];
						input.type = field[2];
						input.maxLength = field[3];
						input.required = true;
						input.autocomplete = 'off';
						input.value = previous[index] ? (fieldIndex === 0 ? previous[index].DId : previous[index].DName) : '';
						fieldset.append(label, input);
					});
					container.appendChild(fieldset);
				}
			}

			function validateCredentials(entries, allowExistingAcrossItems) {
				const seen = new Set();
				for (const entry of entries) {
					if (entry.DId === '' || entry.DName === '') return 'Enter both the ID and full name.';
					const idKey = entry.DId.toLocaleUpperCase();
					if (seen.has(idKey) && !allowExistingAcrossItems) return 'Enter each ID only once.';
					seen.add(idKey);
				}
				return '';
			}

			function hasItemizedDiscount() {
				return Array.from(cart.values()).some(function (item) {
					return item.discountedQuantity > 0;
				});
			}

			function getProductQuantity(productId, excludedLineId) {
				let quantity = 0;
				cart.forEach(function (item, lineId) {
					if (item.productId === productId && lineId !== excludedLineId) {
						quantity += item.quantity;
					}
				});
				return quantity;
			}

			function productStock(productId) {
				const card = productGrid.querySelector('.product-card[data-product-id="' + productId + '"]');
				return card ? Number.parseInt(card.dataset.productStock, 10) || 0 : 0;
			}

			// How many more of a product can go in the cart. Slices and their whole cake share stock:
			// a slice can come from cut slices or from cutting a whole cake, and a whole cake counts
			// as taken once the slices in the cart need it cut.
			function availableFor(productId, excludedLineId) {
				const card = productGrid.querySelector('.product-card[data-product-id="' + productId + '"]');
				if (!card) return 0;
				const own = productStock(productId) - getProductQuantity(productId, excludedLineId);
				if (card.dataset.cutFrom) {
					const cutYield = Number.parseInt(card.dataset.cutYield, 10);
					const wholeLeft = productStock(card.dataset.cutFrom) - getProductQuantity(card.dataset.cutFrom);
					return Math.max(0, own + Math.max(0, wholeLeft) * cutYield);
				}
				const sliceCard = productGrid.querySelector('.product-card[data-cut-from="' + productId + '"]');
				if (sliceCard) {
					const cutYield = Number.parseInt(sliceCard.dataset.cutYield, 10);
					const slicesShort = getProductQuantity(sliceCard.dataset.productId) - productStock(sliceCard.dataset.productId);
					return Math.max(0, own - Math.max(0, Math.ceil(slicesShort / cutYield)));
				}
				return Math.max(0, own);
			}

			function createCartLineId() {
				const lineId = String(nextCartLineId);
				nextCartLineId += 1;
				return lineId;
			}

			function calculateDiscount(subtotalCents) {
				if (discountMode === 'Itemized') {
					let deduction = 0;
					cart.forEach(function (item) {
						if (item.discountedQuantity === 0) return;
						deduction += item.priceCents * item.discountedQuantity;
					});
					return Math.round(deduction * 0.20);
				}
				if (discountMode === 'Shared Bill' && sharedDiscount) {
					const qualifiedCount = sharedDiscount.qualifiedPeople.length;
					return Math.round(subtotalCents / sharedDiscount.totalPax * qualifiedCount * 0.20);
				}
				return 0;
			}

			function updateProductFilter() {
				const search = searchInput.value.trim().toLocaleLowerCase();
				const selectedCategory = categoryButtons.querySelector('[aria-pressed="true"]').dataset.categoryId;
				let visibleCount = 0;

				productGrid.querySelectorAll('.product-card').forEach(function (card) {
					const matchesSearch = card.dataset.searchText.toLocaleLowerCase().includes(search);
					const matchesCategory = selectedCategory === 'all' || card.dataset.categoryId === selectedCategory;
					card.hidden = !matchesSearch || !matchesCategory;
					if (!card.hidden) visibleCount += 1;
				});
				noProducts.hidden = visibleCount > 0;
				if (visibleCount === 0 && productGrid.querySelector('.product-card')) {
					noProducts.textContent = 'No matching products found.';
				}
			}

			function makeCartRow(lineId, item) {
				const row = document.createElement('article');
				row.className = 'cart-row';
				row.dataset.productId = item.productId;
				row.dataset.lineId = lineId;

				const rowActions = document.createElement('div');
				rowActions.className = 'cart-row-actions';
				const tagButton = document.createElement('button');
				tagButton.type = 'button';
				tagButton.disabled = discountMode === 'Shared Bill';
				tagButton.textContent = 'Tag Discount';
				tagButton.addEventListener('click', function () {
					openItemizedDiscount(lineId);
				});
				const viewButton = document.createElement('button');
				viewButton.type = 'button';
				viewButton.hidden = item.discountedQuantity === 0;
				viewButton.textContent = 'View';
				viewButton.addEventListener('click', function () {
					openItemizedDiscountView(lineId);
				});
				const voidButton = document.createElement('button');
				voidButton.className = 'void-item';
				voidButton.type = 'button';
				voidButton.textContent = 'Void Item';
				voidButton.disabled = voidActionInProgress || transactionInProgress;
				voidButton.addEventListener('click', function () {
					if (voidActionInProgress || transactionInProgress) return;
					voidActionInProgress = true;
					renderCart();
					recordPreCheckoutVoid([item], 'Item removed from cart').then(function (saved) {
						if (saved) {
							cart.delete(lineId);
							if (cart.size === 0 && discountMode === 'Shared Bill') {
								discountMode = 'None';
								sharedDiscount = null;
							}
							if (discountMode === 'Itemized' && !hasItemizedDiscount()) {
								discountMode = 'None';
							}
						}
						voidActionInProgress = false;
						renderCart();
					});
				});
				if (item.discountedQuantity === 0) {
					rowActions.appendChild(tagButton);
				}
				rowActions.append(viewButton, voidButton);

				const content = document.createElement('div');
				content.className = 'cart-row-content';
				const name = document.createElement('p');
				name.className = 'cart-product-name';
				name.textContent = item.name + (item.discountedQuantity > 0 ? ' (Discount)' : '');

				const quantityControl = document.createElement('div');
				quantityControl.className = 'quantity-control';
				const decrease = document.createElement('button');
				decrease.type = 'button';
				decrease.setAttribute('aria-label', 'Decrease quantity');
				decrease.textContent = '-';
				const minimumQuantity = item.discountedQuantity > 0 ? item.assignedDiscounts.length : 1;
				decrease.disabled = item.quantity <= minimumQuantity;
				decrease.addEventListener('click', function () {
					setQuantity(lineId, item.quantity - 1);
				});
				const quantity = document.createElement('input');
				quantity.className = 'quantity-input';
				quantity.type = 'number';
				quantity.min = String(minimumQuantity);
				quantity.max = String(Math.max(item.quantity, availableFor(item.productId, lineId)));
				quantity.step = '1';
				quantity.inputMode = 'numeric';
				quantity.value = String(item.quantity);
				quantity.setAttribute('aria-label', 'Quantity for ' + item.name);
				quantity.addEventListener('change', function () {
					const entered = Number.parseInt(quantity.value, 10);
					setQuantity(lineId, Number.isNaN(entered) ? minimumQuantity : entered);
				});
				const increase = document.createElement('button');
				increase.type = 'button';
				increase.setAttribute('aria-label', 'Increase quantity');
				increase.textContent = '+';
				increase.disabled = item.quantity >= availableFor(item.productId, lineId);
				increase.addEventListener('click', function () {
					setQuantity(lineId, item.quantity + 1);
				});
				quantityControl.append(decrease, quantity, increase);

				const price = document.createElement('p');
				price.className = 'cart-price';
				price.textContent = formatMoney(item.priceCents);
				const total = document.createElement('p');
				total.className = 'cart-total';
				total.textContent = formatMoney(item.priceCents * item.quantity);
				content.append(name, quantityControl, price, total);
				if (item.discountedQuantity > 0) {
					const summary = document.createElement('p');
					summary.className = 'discount-summary';
					summary.textContent = 'Discount applied';
					content.appendChild(summary);
				}

				row.append(rowActions, content);
				return row;
			}

			function renderCart() {
				cartItems.replaceChildren();
				let subtotalCents = 0;
				cart.forEach(function (item, lineId) {
					subtotalCents += item.priceCents * item.quantity;
					cartItems.appendChild(makeCartRow(lineId, item));
				});
				cartEmpty.hidden = cart.size > 0;
				if (cart.size === 0) cartItems.appendChild(cartEmpty);

				const discountCents = calculateDiscount(subtotalCents);
				amountDueCents = subtotalCents - discountCents;
				subtotalOutput.textContent = formatMoney(subtotalCents);
				discountOutput.textContent = '- ' + formatMoney(discountCents);
				amountDueOutput.textContent = formatMoney(amountDueCents);
				document.getElementById('void-cart').disabled = !posCanTransact || cart.size === 0 || voidActionInProgress || transactionInProgress;
				document.getElementById('open-checkout').disabled = !posCanTransact || cart.size === 0 || voidActionInProgress || transactionInProgress;
				sharedDiscountButton.disabled = cart.size === 0 || discountMode === 'Itemized';
				sharedDiscountButton.textContent = discountMode === 'Shared Bill'
					? 'Edit Shared Bill Discount'
					: 'Apply Shared Bill Discount';
				productGrid.querySelectorAll('.product-card').forEach(function (card) {
					const remaining = availableFor(card.dataset.productId);
					card.disabled = !posCanTransact || remaining === 0 || voidActionInProgress || transactionInProgress;
					card.querySelector('.product-stock').textContent = remaining > 0
						? remaining + ' Stock Left'
						: 'No Stock';
				});
			}

			function setQuantity(lineId, quantity) {
				const item = cart.get(lineId);
				if (!item) return;
				const minimum = item.discountedQuantity > 0 ? item.assignedDiscounts.length : 1;
				const maximum = Math.max(item.quantity, availableFor(item.productId, lineId));
				item.quantity = Math.max(minimum, Math.min(maximum, quantity));
				if (item.discountedQuantity > 0) item.discountedQuantity = item.quantity;
				renderCart();
			}

			function openItemizedDiscount(lineId) {
				if (discountMode === 'Shared Bill') return;
				const item = cart.get(lineId);
				if (!item) return;
				activeLineId = lineId;
				document.getElementById('itemized-product-label').textContent = item.name;
				const discountedQuantity = document.getElementById('itemized-quantity');
				discountedQuantity.max = String(item.quantity);
				discountedQuantity.value = String(item.discountedQuantity || 1);
				const scCount = document.getElementById('itemized-sc-count');
				scCount.max = discountedQuantity.value;
				scCount.value = String(item.assignedDiscounts.length || 1);
				buildCredentialInputs(document.getElementById('itemized-credentials'), Number(scCount.value), item.assignedDiscounts);
				editingDiscountType = discountType;
				updateDiscountTypeButtons();
				document.getElementById('remove-itemized-tag').hidden = item.discountedQuantity === 0;
				document.getElementById('itemized-discount-error').hidden = true;
				itemizedDialog.showModal();
			}

			function openItemizedDiscountView(lineId) {
				const item = cart.get(lineId);
				if (!item || item.discountedQuantity === 0) return;

				const discountCents = Math.round(item.priceCents * item.discountedQuantity * 0.20);
				document.getElementById('itemized-discount-view-product').textContent = item.name;
				document.getElementById('itemized-discount-view-quantity').textContent =
					'Discounted quantity: ' + item.discountedQuantity;
				document.getElementById('itemized-discount-view-amount').textContent =
					'Discount applied: ' + formatMoney(discountCents);

				const credentials = document.getElementById('itemized-discount-view-credentials');
				credentials.replaceChildren();
				const heading = document.createElement('p');
				heading.textContent = discountType + ' customer(s):';
				const list = document.createElement('ul');
				item.assignedDiscounts.forEach(function (entry) {
					const listItem = document.createElement('li');
					listItem.textContent = entry.DName + ' (ID: ' + entry.DId + ')';
					list.appendChild(listItem);
				});
				credentials.append(heading, list);
				document.getElementById('itemized-discount-view-dialog').showModal();
			}

			function openSharedDiscount() {
				if (discountMode === 'Itemized' || cart.size === 0) return;
				document.getElementById('shared-total-pax').value = sharedDiscount ? String(sharedDiscount.totalPax) : '';
				document.getElementById('shared-sc-count').value = sharedDiscount
					? String(sharedDiscount.qualifiedPeople.length)
					: '1';
				document.getElementById('shared-sc-count').max = sharedDiscount ? String(sharedDiscount.totalPax) : '';
				editingDiscountType = discountType;
				updateDiscountTypeButtons();
				buildCredentialInputs(
					document.getElementById('shared-credentials'),
					sharedDiscount ? sharedDiscount.qualifiedPeople.length : 1,
					sharedDiscount ? sharedDiscount.qualifiedPeople : []
				);
				document.getElementById('remove-shared-discount').hidden = !sharedDiscount;
				document.getElementById('shared-discount-error').hidden = true;
				sharedDialog.showModal();
			}

			function bindCredentialCount(inputId, containerId, maxInputId) {
				const input = document.getElementById(inputId);
				const container = document.getElementById(containerId);
				input.addEventListener('input', function () {
					const maxInput = maxInputId ? document.getElementById(maxInputId) : null;
					if (maxInput && maxInput.value === '') {
						container.replaceChildren();
						return;
					}
					const max = maxInput ? Number(maxInput.value) : Number.POSITIVE_INFINITY;
					const count = Number.parseInt(input.value, 10);
					if (!Number.isInteger(count) || count < 0) return;
					if (count > max) input.value = String(max);
					buildCredentialInputs(container, Math.min(count, max));
				});
			}

			document.getElementById('shared-total-pax').addEventListener('input', function () {
				const pax = Number.parseInt(this.value, 10);
				const countInput = document.getElementById('shared-sc-count');
				if (!Number.isInteger(pax) || pax < 1) {
					countInput.removeAttribute('max');
					return;
				}
				countInput.max = String(pax);
				if (Number(countInput.value) > pax) {
					countInput.value = String(pax);
				}
				const count = Number.parseInt(countInput.value, 10);
				if (Number.isInteger(count) && count > 0) {
					buildCredentialInputs(document.getElementById('shared-credentials'), count);
				}
			});
			document.getElementById('itemized-quantity').addEventListener('input', function () {
				const quantity = document.getElementById('itemized-quantity');
				const scCount = document.getElementById('itemized-sc-count');
				const max = Number.parseInt(quantity.value, 10);
				if (Number.isInteger(max) && max > 0) {
					scCount.max = String(max);
					if (Number(scCount.value) > max) {
						scCount.value = String(max);
						buildCredentialInputs(document.getElementById('itemized-credentials'), max);
					}
				}
			});
			bindCredentialCount('itemized-sc-count', 'itemized-credentials', 'itemized-quantity');
			bindCredentialCount('shared-sc-count', 'shared-credentials', null);
			document.querySelectorAll('.discount-type').forEach(function (button) {
				button.addEventListener('click', function () {
					editingDiscountType = button.dataset.discountType;
					updateDiscountTypeButtons();
				});
			});

			document.getElementById('itemized-discount-form').addEventListener('submit', function (event) {
				event.preventDefault();
				const item = cart.get(activeLineId);
				if (!item) return;
				const quantity = Number.parseInt(document.getElementById('itemized-quantity').value, 10);
				const entries = collectCredentials(document.getElementById('itemized-credentials'));
				const error = document.getElementById('itemized-discount-error');
				const validationMessage = validateCredentials(entries, false);
				if (!Number.isInteger(quantity) || quantity < 1 || quantity > item.quantity) {
					error.textContent = 'Choose a discounted quantity within the cart quantity.';
				} else if (entries.length < 1 || entries.length > quantity) {
					error.textContent = 'Qualified customer count must be at least one and cannot exceed the discounted quantity.';
				} else if (validationMessage) {
					error.textContent = validationMessage;
				} else {
					discountType = editingDiscountType;
					const untaggedQuantity = item.quantity - quantity;
					if (untaggedQuantity > 0) {
						item.quantity = quantity;
						item.discountedQuantity = quantity;
						item.assignedDiscounts = entries;
						const untaggedLine = {
							name: item.name,
							productId: item.productId,
							priceCents: item.priceCents,
							quantity: untaggedQuantity,
							discountedQuantity: 0,
							assignedDiscounts: []
						};
						cart.set(createCartLineId(), untaggedLine);
					} else {
						item.discountedQuantity = quantity;
						item.assignedDiscounts = entries;
					}
					discountMode = 'Itemized';
					sharedDiscount = null;
					itemizedDialog.close();
					renderCart();
					return;
				}
				error.hidden = false;
			});

			document.getElementById('shared-discount-form').addEventListener('submit', function (event) {
				event.preventDefault();
				const totalPax = Number.parseInt(document.getElementById('shared-total-pax').value, 10);
				const entries = collectCredentials(document.getElementById('shared-credentials'));
				const error = document.getElementById('shared-discount-error');
				const validationMessage = validateCredentials(entries, false);
				if (!Number.isInteger(totalPax) || totalPax < 1 || entries.length < 1 || entries.length > totalPax) {
					error.textContent = 'Total Pax must be at least the qualified customer count.';
				} else if (validationMessage) {
					error.textContent = validationMessage;
				} else {
					discountMode = 'Shared Bill';
					discountType = editingDiscountType;
					sharedDiscount = {totalPax: totalPax, qualifiedPeople: entries};
					cart.forEach(function (item) {
						item.discountedQuantity = 0;
						item.assignedDiscounts = [];
					});
					sharedDialog.close();
					renderCart();
					return;
				}
				error.hidden = false;
			});
			document.getElementById('remove-itemized-tag').addEventListener('click', function () {
				const item = cart.get(activeLineId);
				if (!item) return;
				item.discountedQuantity = 0;
				item.assignedDiscounts = [];
				if (!hasItemizedDiscount()) discountMode = 'None';
				itemizedDialog.close();
				renderCart();
			});
			document.getElementById('remove-shared-discount').addEventListener('click', function () {
				discountMode = 'None';
				sharedDiscount = null;
				sharedDialog.close();
				renderCart();
			});

			productGrid.addEventListener('click', function (event) {
				if (!posCanTransact || voidActionInProgress || transactionInProgress) return;
				const card = event.target.closest('.product-card');
				if (!card || card.disabled) return;

				const productId = card.dataset.productId;
				if (availableFor(productId) < 1) return;
				let existing = null;
				cart.forEach(function (item) {
					if (item.productId === productId && item.discountedQuantity === 0 && !existing) {
						existing = item;
					}
				});
				if (existing) {
					existing.quantity += 1;
				} else {
					const priceCents = Math.round(Number(card.dataset.productPrice) * 100);
					if (!Number.isFinite(priceCents)) return;
					cart.set(createCartLineId(), {
						name: card.dataset.productName,
						productId: productId,
						priceCents: priceCents,
						quantity: 1,
						discountedQuantity: 0,
						assignedDiscounts: []
					});
				}
				renderCart();
			});

			searchInput.addEventListener('input', updateProductFilter);
			categoryButtons.addEventListener('click', function (event) {
				const button = event.target.closest('.category-button');
				if (!button) return;
				categoryButtons.querySelectorAll('.category-button').forEach(function (categoryButton) {
					categoryButton.setAttribute('aria-pressed', categoryButton === button ? 'true' : 'false');
				});
				updateProductFilter();
			});

			document.getElementById('void-cart').addEventListener('click', function () {
				document.getElementById('void-dialog-error').hidden = true;
				document.getElementById('void-dialog-error').textContent = '';
				document.getElementById('void-dialog').showModal();
			});
			document.getElementById('confirm-void-cart').addEventListener('click', async function () {
				if (voidActionInProgress || transactionInProgress || cart.size === 0) return;
				voidActionInProgress = true;
				this.disabled = true;
				document.getElementById('void-dialog-error').hidden = true;
				document.querySelector('[data-close-dialog="void-dialog"]').disabled = true;
				renderCart();
				const saved = await recordPreCheckoutVoid(
					Array.from(cart.values()),
					'Cart cleared before checkout'
				);
				if (saved) {
					cart.clear();
					discountMode = 'None';
					sharedDiscount = null;
					document.getElementById('void-dialog').close();
				} else {
					const status = document.getElementById('transaction-status');
					const errorMessage = status.textContent;
					const dialogError = document.getElementById('void-dialog-error');
					dialogError.textContent = errorMessage || 'The cart void could not be recorded.';
					dialogError.hidden = false;
				}
				voidActionInProgress = false;
				this.disabled = false;
				document.querySelector('[data-close-dialog="void-dialog"]').disabled = false;
				renderCart();
			});

			async function recordPreCheckoutVoid(items, reason) {
				const approval = await requestManagerApproval();
				const status = document.getElementById('transaction-status');
				status.hidden = false;
				status.classList.toggle('error', approval === null);
				if (approval === null) {
					status.textContent = 'Manager approval cancelled.';
					return false;
				}
				status.textContent = 'Recording pre-checkout void...';
				try {
					const response = await fetch('pvoid.php', {
						method: 'POST',
						headers: {'Content-Type': 'application/json'},
						body: JSON.stringify({
							action: 'pre_checkout',
							csrfToken: posCsrfToken,
							managerUsername: approval.managerUsername,
							managerPassword: approval.managerPassword,
							reason: reason,
							cart: items.map(function (item) {
								return {
									productId: Number(item.productId),
									quantity: item.quantity
								};
							})
						})
					});
					const result = await response.json();
					if (!response.ok) throw new Error(result.message || 'The cart void could not be recorded.');
					status.textContent = result.message;
					return true;
				} catch (error) {
					status.classList.add('error');
					status.textContent = error instanceof Error ? error.message : 'The cart void could not be recorded.';
					return false;
				} finally {
					if (approval.managerPassword) {
						document.getElementById('void-manager-password').value = '';
					}
				}
			}
			sharedDiscountButton.addEventListener('click', openSharedDiscount);
			document.getElementById('open-checkout').addEventListener('click', function () {
				document.getElementById('checkout-due').textContent = formatMoney(amountDueCents);
				document.getElementById('payment-reference').value = '';
				setPaymentMode('Cash');
				updateChange();
				document.getElementById('checkout-dialog').showModal();
			});

			function setPaymentMode(mode) {
				paymentMode = mode;
				const tenderInput = document.getElementById('amount-tendered');
				const isCash = paymentMode === 'Cash';
				tenderInput.readOnly = !isCash;
				tenderInput.inputMode = isCash ? 'decimal' : 'none';
				tenderInput.value = isCash
					? ''
					: (Math.floor(amountDueCents / 100) + '.' + String(amountDueCents % 100).padStart(2, '0'));
				document.getElementById('clear-tendered').hidden = !isCash;
				document.getElementById('change-line').hidden = !isCash;
				document.getElementById('reference-field').hidden = isCash;
				document.getElementById('payment-reference').required = !isCash;
				document.getElementById('checkout-keypad').hidden = !isCash;
				document.querySelectorAll('[data-payment-mode]').forEach(function (button) {
					const selected = button.dataset.paymentMode === paymentMode;
					button.setAttribute('aria-pressed', selected ? 'true' : 'false');
					button.classList.toggle('secondary', !selected);
				});
			}
			document.querySelectorAll('[data-payment-mode]').forEach(function (button) {
				button.addEventListener('click', function () {
					setPaymentMode(button.dataset.paymentMode);
					updateChange();
				});
			});

			function updateChange() {
				const tenderInput = document.getElementById('amount-tendered');
				const changeOutput = document.getElementById('change-value');
				const tenderedCents = parseMoneyInputToCents(tenderInput.value);
				const enoughTendered = tenderedCents !== null && tenderedCents >= amountDueCents;
				const reference = document.getElementById('payment-reference').value.trim();
				const referenceValid = paymentMode === 'Cash' || (reference !== '' && reference.length <= 50);
				changeOutput.classList.toggle('insufficient', !enoughTendered);
				changeOutput.textContent = enoughTendered
					? formatMoney(tenderedCents - amountDueCents)
					: 'Insufficient amount';
				document.getElementById('complete-transaction').disabled =
					!enoughTendered || !referenceValid || cart.size === 0
					|| transactionInProgress || voidActionInProgress;
			}
			document.getElementById('amount-tendered').addEventListener('input', updateChange);
			document.getElementById('payment-reference').addEventListener('input', updateChange);
			document.getElementById('clear-tendered').addEventListener('click', function () {
				const tenderInput = document.getElementById('amount-tendered');
				tenderInput.value = '';
				tenderInput.dispatchEvent(new Event('input', {bubbles: true}));
				tenderInput.focus();
			});
			document.getElementById('checkout-keypad').addEventListener('click', function (event) {
				const button = event.target.closest('button');
				if (!button) return;

				const tenderInput = document.getElementById('amount-tendered');
				if (button.hasAttribute('data-tender-backspace')) {
					tenderInput.value = tenderInput.value.slice(0, -1);
				} else {
					const key = button.dataset.tenderKey;
					if (key === '.') {
						if (tenderInput.value.includes('.')) return;
						tenderInput.value += tenderInput.value === '' ? '0.' : '.';
					} else {
						const parts = tenderInput.value.split('.');
						if (parts[0].replace(/\D/g, '').length >= 8
							&& !tenderInput.value.includes('.')) return;
						if (parts.length > 1 && parts[1].length >= 2) return;
						tenderInput.value += key;
					}
				}
				tenderInput.dispatchEvent(new Event('input', {bubbles: true}));
				tenderInput.focus();
			});

			document.getElementById('complete-transaction').addEventListener('click', async function () {
				if (transactionInProgress || cart.size === 0) return;
				const tendered = document.getElementById('amount-tendered').value.trim();
				const tenderedCents = parseMoneyInputToCents(tendered);
				const referenceNo = document.getElementById('payment-reference').value.trim();
				if (tenderedCents === null || tenderedCents < amountDueCents
					|| (paymentMode !== 'Cash' && referenceNo === '')) {
					updateChange();
					return;
				}

				const invoiceNo = 'OR-' + invoiceDay + '-' + String(nextInvoiceSequence).padStart(3, '0');
				const payload = {
					invoiceNo: invoiceNo,
					amountTendered: tendered,
					paymentMode: paymentMode,
					referenceNo: paymentMode === 'Cash' ? null : referenceNo,
					discountMode: discountMode,
					discountType: discountMode === 'None' ? null : discountType,
					cart: Array.from(cart.entries()).map(function (entry) {
						return {
							productId: Number(entry[1].productId),
							quantity: entry[1].quantity,
							discountedQuantity: entry[1].discountedQuantity,
							assignedDiscounts: entry[1].assignedDiscounts
						};
					})
				};
				if (discountMode === 'Shared Bill') {
					payload.shared = sharedDiscount;
				}

				const status = document.getElementById('transaction-status');
				status.hidden = false;
				status.classList.remove('error');
				status.textContent = 'Saving transaction...';
				transactionInProgress = true;
				updateChange();
				try {
					const response = await fetch('complete_counter_transaction.php', {
						method: 'POST',
						headers: {'Content-Type': 'application/json'},
						body: JSON.stringify({...payload, csrfToken: posCsrfToken})
					});
					const result = await response.json();
					if (!response.ok) throw new Error(result.message || 'The transaction could not be completed.');

					Object.entries(result.updatedStocks).forEach(function (entry) {
						const card = productGrid.querySelector('[data-product-id="' + entry[0] + '"]');
						if (!card) return;
						const stock = Number(entry[1]);
						card.dataset.productStock = String(stock);
						card.disabled = stock < 1;
						card.querySelector('.product-stock').textContent = stock > 0 ? stock + ' Stock Left' : 'No Stock';
					});
					cart.clear();
					discountMode = 'None';
					discountType = 'SC';
					editingDiscountType = 'SC';
					updateDiscountTypeButtons();
					sharedDiscount = null;
					nextInvoiceSequence += 1;
					renderCart();
					document.getElementById('checkout-dialog').close();
					status.textContent = 'Transaction completed. Invoice No: ' + result.invoiceNo;
					const receiptUrl = 'receipt.php?invoiceNo=' + encodeURIComponent(result.invoiceNo);
					printReceipt(receiptUrl, status);
					const receiptLink = document.createElement('a');
					receiptLink.href = receiptUrl;
					receiptLink.target = '_blank';
					receiptLink.rel = 'noopener';
					receiptLink.textContent = ' View Receipt';
					status.appendChild(receiptLink);
				} catch (error) {
					status.classList.add('error');
					status.textContent = error instanceof Error ? error.message : 'The transaction could not be completed.';
				} finally {
					transactionInProgress = false;
					updateChange();
				}
			});

			function printReceipt(receiptUrl, status) {
				const frame = document.createElement('iframe');
				frame.title = 'Receipt print frame';
				frame.setAttribute('aria-hidden', 'true');
				frame.tabIndex = -1;
				frame.style.position = 'fixed';
				frame.style.left = '-10000px';
				frame.style.top = '0';
				frame.style.width = '58mm';
				frame.style.height = '200mm';
				frame.style.border = '0';

				let removed = false;
				function removeFrame() {
					if (removed) return;
					removed = true;
					window.clearTimeout(cleanupTimer);
					frame.remove();
				}
				const cleanupTimer = window.setTimeout(removeFrame, 120000);
				frame.addEventListener('load', function () {
					const receiptWindow = frame.contentWindow;
					if (!receiptWindow || !receiptWindow.document.querySelector('.receipt')) {
						removeFrame();
						status.classList.add('error');
						status.textContent = 'Transaction completed, but the receipt could not be prepared for printing.';
						return;
					}
					receiptWindow.addEventListener('afterprint', removeFrame, {once: true});
					try {
						receiptWindow.focus();
						receiptWindow.print();
					} catch (error) {
						removeFrame();
						status.classList.add('error');
						status.textContent = 'Transaction completed, but printing failed: '
							+ (error instanceof Error ? error.message : 'Please check the browser print settings.');
					}
				});
				frame.src = receiptUrl;
				document.body.appendChild(frame);
			}

			document.querySelectorAll('[data-close-dialog]').forEach(function (button) {
				button.addEventListener('click', function () {
					document.getElementById(button.dataset.closeDialog).close();
				});
			});

			renderCart();
			updateProductFilter();
		}());
	</script>
</body>
</html>