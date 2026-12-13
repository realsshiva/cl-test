<?php
require_once __DIR__ . '/../invtest/auth.php';
invtestRequireStaff();
require_once __DIR__ . '/../invtest/db.php';
require_once __DIR__ . '/kiosk_sales.php';

function e($value): string
{
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function dashboardMoney($amount): string
{
	return '₱' . number_format((float)$amount, 2);
}

// Short money for chart axes: ₱950, ₱1.2K, ₱3.4M.
function dashboardCompactMoney(float $amount): string
{
	if ($amount >= 1000000) {
		return '₱' . rtrim(rtrim(number_format($amount / 1000000, 1), '0'), '.') . 'M';
	}
	if ($amount >= 1000) {
		return '₱' . rtrim(rtrim(number_format($amount / 1000, 1), '0'), '.') . 'K';
	}
	return '₱' . number_format($amount, 0);
}

function dashboardUrl(array $parameters): string
{
	return 'dashboard.php?' . http_build_query($parameters);
}

// Completed orders and net revenue across every channel that records sales:
// PoS-Retail (m11.1-transaction_master) and PoS-Kiosk (paid kiosk orders, see kiosk_sales.php).
function dashboardSalesMetrics(mysqli $conn, string $startDateTime, string $endDateTime): array
{
	$query = $conn->prepare(
		'SELECT COUNT(*) AS `orders`,
		        COALESCE(SUM(`amount`), 0) AS `netRevenue`
		 FROM (
		     SELECT `tm-AmountDue` AS `amount`
		     FROM `m11.1-transaction_master2`
		     WHERE `tm-TransactionDate` >= ? AND `tm-TransactionDate` < ? AND `tm-Status` = ?
		     UNION ALL
		     SELECT `ktm-AmountDue`
		     FROM ' . KIOSK_SALES_SQL . ' AS `kiosk`
		     WHERE `ktm-TransactionDate` >= ? AND `ktm-TransactionDate` < ?
		 ) AS `sales`'
	);
	$completedStatus = 'Completed';
	$query->bind_param(
		'sssss',
		$startDateTime, $endDateTime, $completedStatus,
		$startDateTime, $endDateTime
	);
	$query->execute();
	$metrics = $query->get_result()->fetch_assoc();
	$query->close();
	if (!$metrics) {
		throw new RuntimeException('The database did not return dashboard sales totals.');
	}
	return [
		'orders' => (int)$metrics['orders'],
		'netRevenue' => (float)$metrics['netRevenue'],
	];
}

$loadError = '';
$today = new DateTimeImmutable('today');
$currentDateTime = new DateTimeImmutable();

try {
	$databaseClock = $conn->query('SELECT CURDATE() AS `today`, NOW() AS `currentDateTime`')->fetch_assoc();
	if (!$databaseClock || !isset($databaseClock['today'], $databaseClock['currentDateTime'])) {
		throw new RuntimeException('The database did not return its current date and time.');
	}
	$today = new DateTimeImmutable((string)$databaseClock['today']);
	$currentDateTime = new DateTimeImmutable((string)$databaseClock['currentDateTime']);
} catch (mysqli_sql_exception | RuntimeException $exception) {
	error_log('Dashboard date lookup error: ' . $exception->getMessage());
	http_response_code(500);
	$loadError = 'Dashboard data could not be loaded. Please try again.';
}

$kpiPeriodInput = $_GET['kpi'] ?? 'today';
$kpiPeriod = is_string($kpiPeriodInput) && in_array($kpiPeriodInput, ['today', 'week'], true)
	? $kpiPeriodInput
	: 'today';
$shareMonthInput = $_GET['shareMonth'] ?? $today->format('n');
$shareMonth = is_string($shareMonthInput) && ctype_digit($shareMonthInput)
	? (int)$shareMonthInput
	: (int)$today->format('n');
if ($shareMonth < 1 || $shareMonth > 12) {
	$shareMonth = (int)$today->format('n');
}
$currentYear = (int)$today->format('Y');
$firstYear = 2026;
$shareYearInput = $_GET['shareYear'] ?? (string)$currentYear;
$shareYear = is_string($shareYearInput) && ctype_digit($shareYearInput)
	? (int)$shareYearInput
	: $currentYear;
if ($shareYear < $firstYear || $shareYear > $currentYear) {
	$shareYear = $currentYear;
}
$shareStart = new DateTimeImmutable(sprintf('%04d-%02d-01', $shareYear, $shareMonth));
$shareEnd = $shareStart->modify('+1 month');
$shareStartDateTime = $shareStart->format('Y-m-d 00:00:00');
$shareEndDateTime = $shareEnd->format('Y-m-d 00:00:00');

$trendInput = $_GET['trend'] ?? 'week';
$trendMode = is_string($trendInput) && in_array($trendInput, ['week', 'month'], true)
	? $trendInput
	: 'week';
$trendAnchorInput = $_GET['trendAnchor'] ?? $today->format('Y-m');
$trendAnchor = null;
if (is_string($trendAnchorInput) && preg_match('/^\d{4}-\d{2}$/', $trendAnchorInput)) {
	$parsedTrendAnchor = DateTimeImmutable::createFromFormat('!Y-m', $trendAnchorInput);
	$trendAnchorErrors = DateTimeImmutable::getLastErrors();
	if ($parsedTrendAnchor
		&& ($trendAnchorErrors === false
			|| ($trendAnchorErrors['warning_count'] === 0 && $trendAnchorErrors['error_count'] === 0))
		&& $parsedTrendAnchor->format('Y-m') === $trendAnchorInput) {
		$trendAnchor = $parsedTrendAnchor;
	}
}
if (!$trendAnchor) {
	$trendAnchor = $today->modify('first day of this month');
}
$minimumTrendAnchor = new DateTimeImmutable($firstYear . '-01-01');
$currentMonth = $today->modify('first day of this month');
if ($trendAnchor < $minimumTrendAnchor) {
	$trendAnchor = $minimumTrendAnchor;
} elseif ($trendAnchor > $currentMonth) {
	$trendAnchor = $currentMonth;
}

$tomorrow = $today->modify('+1 day');
$weekStart = $today->modify('-' . (int)$today->format('w') . ' days');
$weekStartDateTime = $weekStart->format('Y-m-d 00:00:00');
$weekToDateEndDateTime = $tomorrow->format('Y-m-d 00:00:00');
$todayStartDateTime = $today->format('Y-m-d 00:00:00');
$todayEndDateTime = $tomorrow->format('Y-m-d 00:00:00');
$averageDays = max(1, (int)$weekStart->diff($today)->days + 1);
$kpiStartDateTime = $kpiPeriod === 'week' ? $weekStartDateTime : $todayStartDateTime;
$kpiEndDateTime = $kpiPeriod === 'week' ? $weekToDateEndDateTime : $todayEndDateTime;

if ($trendMode === 'week') {
	$trendStart = $weekStart;
	$trendEnd = $weekStart->modify('+1 week');
	$trendLabel = $weekStart->format('M j') . ' - ' . $trendEnd->modify('-1 day')->format('M j, Y');
} else {
	$trendEnd = $trendAnchor->modify('+1 month');
	$trendStart = $trendAnchor->modify('-6 months');
	if ($trendStart < $minimumTrendAnchor) {
		$trendStart = $minimumTrendAnchor;
	}
	$trendLabel = $trendStart->format('M Y') . ' - ' . $trendAnchor->format('M Y');
}

$trendStartDateTime = $trendStart->format('Y-m-d 00:00:00');
$trendEndDateTime = $trendEnd->format('Y-m-d 00:00:00');
$trendBuckets = [];
$trendChannels = [
	'PoS-Retail' => ['color' => 'var(--cl-series-1)'],
	'PoS-Kiosk' => ['color' => 'var(--cl-series-2)'],
];
$shareTotals = ['PoS-Retail' => 0.0, 'PoS-Kiosk' => 0.0];
$kioskTrendBuckets = [];
$topItems = [];
$topKioskItems = [];
$kioskQueue = 0;
$recentTransactions = [];
$todayMetrics = ['orders' => 0, 'netRevenue' => 0.0];
$weekMetrics = ['orders' => 0, 'netRevenue' => 0.0];
$kpiMetrics = ['orders' => 0, 'netRevenue' => 0.0];

if ($loadError === '') {
	try {
		$todayMetrics = dashboardSalesMetrics($conn, $todayStartDateTime, $todayEndDateTime);
		$weekMetrics = dashboardSalesMetrics($conn, $weekStartDateTime, $weekToDateEndDateTime);
		$kpiMetrics = $kpiPeriod === 'week' ? $weekMetrics : $todayMetrics;

		$shareQuery = $conn->prepare(
			'SELECT COALESCE(SUM(`tm-AmountDue`), 0) AS `netRevenue`
			 FROM `m11.1-transaction_master2`
			 WHERE `tm-TransactionDate` >= ?
			   AND `tm-TransactionDate` < ?
			   AND `tm-Status` = ?'
		);
		$completedStatus = 'Completed';
		$shareQuery->bind_param('sss', $shareStartDateTime, $shareEndDateTime, $completedStatus);
		$shareQuery->execute();
		$shareResult = $shareQuery->get_result()->fetch_assoc();
		$shareQuery->close();
		if (!$shareResult || !isset($shareResult['netRevenue'])) {
			throw new RuntimeException('The database did not return revenue share totals.');
		}
		$shareTotals['PoS-Retail'] = (float)$shareResult['netRevenue'];

		$kioskShareQuery = $conn->prepare(
			'SELECT COALESCE(SUM(`ktm-AmountDue`), 0) AS `netRevenue`
			 FROM ' . KIOSK_SALES_SQL . ' AS `kiosk`
			 WHERE `ktm-TransactionDate` >= ?
			   AND `ktm-TransactionDate` < ?'
		);
		$kioskShareQuery->bind_param('ss', $shareStartDateTime, $shareEndDateTime);
		$kioskShareQuery->execute();
		$kioskShareResult = $kioskShareQuery->get_result()->fetch_assoc();
		$kioskShareQuery->close();
		if (!$kioskShareResult || !isset($kioskShareResult['netRevenue'])) {
			throw new RuntimeException('The database did not return kiosk revenue share totals.');
		}
		$shareTotals['PoS-Kiosk'] = (float)$kioskShareResult['netRevenue'];

		$kioskTrendFormat = $trendMode === 'week' ? '%Y-%m-%d' : '%Y-%m-01';
		$kioskTrendQuery = $conn->prepare(
			'SELECT DATE_FORMAT(`ktm-TransactionDate`, ?) AS `bucket`,
			        COALESCE(SUM(`ktm-AmountDue`), 0) AS `netRevenue`
			 FROM ' . KIOSK_SALES_SQL . ' AS `kiosk`
			 WHERE `ktm-TransactionDate` >= ?
			   AND `ktm-TransactionDate` < ?
			 GROUP BY `bucket`'
		);
		$kioskTrendQuery->bind_param('sss', $kioskTrendFormat, $trendStartDateTime, $trendEndDateTime);
		$kioskTrendQuery->execute();
		$kioskTrendResult = $kioskTrendQuery->get_result();
		while ($row = $kioskTrendResult->fetch_assoc()) {
			$kioskTrendBuckets[(string)$row['bucket']] = (float)$row['netRevenue'];
		}
		$kioskTrendQuery->close();

		$bucketExpression = $trendMode === 'week'
			? 'DATE_FORMAT(`tm-TransactionDate`, \'%Y-%m-%d\')'
			: 'DATE_FORMAT(`tm-TransactionDate`, \'%Y-%m-01\')';
		$trendQuery = $conn->prepare(
			'SELECT ' . $bucketExpression . ' AS `bucket`,
			        COALESCE(SUM(`tm-AmountDue`), 0) AS `netRevenue`
			 FROM `m11.1-transaction_master2`
			 WHERE `tm-TransactionDate` >= ?
			   AND `tm-TransactionDate` < ?
			   AND `tm-Status` = ?
			 GROUP BY `bucket`
			 ORDER BY `bucket`'
		);
		$trendQuery->bind_param('sss', $trendStartDateTime, $trendEndDateTime, $completedStatus);
		$trendQuery->execute();
		$trendResult = $trendQuery->get_result();
		while ($row = $trendResult->fetch_assoc()) {
			$trendBuckets[(string)$row['bucket']] = (float)$row['netRevenue'];
		}
		$trendQuery->close();

		if ($trendMode === 'week') {
			for ($offset = 0; $offset < 7; $offset++) {
				$bucketDate = $trendStart->modify('+' . $offset . ' days');
				$bucketKey = $bucketDate->format('Y-m-d');
				$trendData[] = [
					'label' => $bucketDate->format('D'),
					'fullLabel' => $bucketDate->format('l, M j'),
					'values' => [
						'PoS-Retail' => $trendBuckets[$bucketKey] ?? 0.0,
						'PoS-Kiosk' => $kioskTrendBuckets[$bucketKey] ?? 0.0,
					],
				];
			}
		} else {
			for ($bucketDate = $trendStart; $bucketDate < $trendEnd; $bucketDate = $bucketDate->modify('+1 month')) {
				$bucketKey = $bucketDate->format('Y-m-01');
				$trendData[] = [
					'label' => $bucketDate->format('M'),
					'fullLabel' => $bucketDate->format('F Y'),
					'values' => [
						'PoS-Retail' => $trendBuckets[$bucketKey] ?? 0.0,
						'PoS-Kiosk' => $kioskTrendBuckets[$bucketKey] ?? 0.0,
					],
				];
			}
		}

		$topItemsQuery = $conn->prepare(
			'SELECT oi.`oi-ProductName`, SUM(oi.`oi-Quantity`) AS `quantitySold`
			 FROM `m11.2-order_items2` oi
			 JOIN `m11.1-transaction_master2` tm
			   ON tm.`tm-TransactionId` = oi.`tm-TransactionId`
			 WHERE tm.`tm-TransactionDate` >= ?
			   AND tm.`tm-TransactionDate` < ?
			   AND tm.`tm-Status` = ?
			 GROUP BY oi.`oi-ProductName`
			 ORDER BY `quantitySold` DESC, oi.`oi-ProductName` ASC
			 LIMIT 5'
		);
		$topItemsQuery->bind_param('sss', $shareStartDateTime, $shareEndDateTime, $completedStatus);
		$topItemsQuery->execute();
		$topItemsResult = $topItemsQuery->get_result();
		while ($item = $topItemsResult->fetch_assoc()) {
			$topItems[] = [
				'name' => (string)$item['oi-ProductName'],
				'quantity' => (int)$item['quantitySold'],
			];
		}
		$topItemsQuery->close();

		$topKioskItemsQuery = $conn->prepare(
			'SELECT i.`productName` AS `kci-ProductName`, SUM(i.`quantity`) AS `quantitySold`
			 FROM ' . KIOSK_SALE_ITEMS_SQL . ' AS i
			 JOIN ' . KIOSK_SALES_SQL . ' AS t
			   ON t.`kcm-OrderId` = i.`kcm-OrderId`
			 WHERE t.`ktm-TransactionDate` >= ?
			   AND t.`ktm-TransactionDate` < ?
			 GROUP BY i.`productName`
			 HAVING SUM(i.`quantity`) > 0
			 ORDER BY `quantitySold` DESC, i.`productName` ASC
			 LIMIT 5'
		);
		$topKioskItemsQuery->bind_param('ss', $shareStartDateTime, $shareEndDateTime);
		$topKioskItemsQuery->execute();
		$topKioskItemsResult = $topKioskItemsQuery->get_result();
		while ($item = $topKioskItemsResult->fetch_assoc()) {
			$topKioskItems[] = [
				'name' => (string)$item['kci-ProductName'],
				'quantity' => (int)$item['quantitySold'],
			];
		}
		$topKioskItemsQuery->close();

		// Kiosk orders placed at the kiosk and still waiting for payment at the counter.
		$kioskQueueResult = $conn->query(
			"SELECT COUNT(*) AS `pending`
			 FROM `m14-kioskcart_master`
			 WHERE `kcm-OrderStatus` = 'Payment Pending'"
		);
		$kioskQueue = (int)$kioskQueueResult->fetch_assoc()['pending'];
		$kioskQueueResult->free();

		// Latest five across PoS-Retail and PoS-Kiosk.
		$recentQuery = $conn->query(
			"SELECT `channel`, `tm-InvoiceNo`, `tm-TransactionDate`, `tm-AmountDue`, `tm-Status`, `tm-PaymentMode`
			 FROM (
			     SELECT 'PoS-Retail' AS `channel`, `tm-TransactionId` AS `id`, `tm-InvoiceNo`, `tm-TransactionDate`,
			            `tm-AmountDue`, `tm-Status`, `tm-PaymentMode`
			     FROM `m11.1-transaction_master2`
			     UNION ALL
			     SELECT 'PoS-Kiosk', `ktm-TransactionId`, `ktm-InvoiceNo`, `ktm-TransactionDate`,
			            `ktm-AmountDue`, `ktm-Status`, `ktm-PaymentMode`
			     FROM `m14.3-kiosktransaction_master`
			 ) AS `feed`
			 ORDER BY `tm-TransactionDate` DESC, `id` DESC
			 LIMIT 5"
		);
		while ($transaction = $recentQuery->fetch_assoc()) {
			$recentTransactions[] = $transaction;
		}
		$recentQuery->free();
	} catch (mysqli_sql_exception | RuntimeException $exception) {
		error_log('Dashboard data query error: ' . $exception->getMessage());
		http_response_code(500);
		$loadError = 'Dashboard data could not be loaded. Please try again.';
	}
}

$trendData = $trendData ?? [];
$trendMax = 0.0;
foreach ($trendData as $bucket) {
	foreach ($bucket['values'] as $value) {
		$trendMax = max($trendMax, $value);
	}
}
$averageOrders = $weekMetrics['orders'] / $averageDays;
$shareRevenueTotal = array_sum($shareTotals);
$sharePercentages = [];
foreach ($shareTotals as $channel => $amount) {
	$sharePercentages[$channel] = $shareRevenueTotal > 0 ? ($amount / $shareRevenueTotal) * 100 : 0.0;
}
// Pie slices for the revenue share, drawn clockwise from 12 o'clock in a 200 x 200 viewBox.
$pieCenter = 100;
$pieRadius = 96;
$piePoint = static fn(float $turn, float $radius): array => [
	$pieCenter + $radius * sin(2 * M_PI * $turn),
	$pieCenter - $radius * cos(2 * M_PI * $turn),
];
$pieSlices = [];
$pieTurn = 0.0;
foreach ($shareTotals as $channel => $amount) {
	if ($shareRevenueTotal <= 0 || $amount <= 0) {
		continue;
	}
	$fraction = $amount / $shareRevenueTotal;
	$wholePie = $fraction > 0.9999;
	[$startX, $startY] = $piePoint($pieTurn, $pieRadius);
	[$endX, $endY] = $piePoint($pieTurn + $fraction, $pieRadius);
	[$labelX, $labelY] = $wholePie ? [$pieCenter, $pieCenter] : $piePoint($pieTurn + $fraction / 2, $pieRadius * 0.58);
	$pieSlices[] = [
		'channel' => $channel,
		'amount' => $amount,
		'percent' => $sharePercentages[$channel],
		'whole' => $wholePie,
		// An arc cannot close on its own start point, so a 100% slice is drawn as a circle instead.
		'path' => sprintf(
			'M%1$d %1$d L%2$.2F %3$.2F A%4$d %4$d 0 %5$d 1 %6$.2F %7$.2F Z',
			$pieCenter, $startX, $startY, $pieRadius, $fraction > 0.5 ? 1 : 0, $endX, $endY
		),
		'labelX' => $labelX,
		'labelY' => $labelY,
	];
	$pieTurn += $fraction;
}
// Round the chart's top to a tidy value so the gridlines read well.
$trendScale = 0.0;
if ($trendMax > 0) {
	$magnitude = 10 ** floor(log10($trendMax));
	foreach ([1, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10] as $step) {
		if ($step * $magnitude >= $trendMax) {
			$trendScale = $step * $magnitude;
			break;
		}
	}
}

$baseParams = [
	'kpi' => $kpiPeriod,
	'trend' => $trendMode,
	'trendAnchor' => $trendAnchor->format('Y-m'),
	'shareMonth' => $shareMonth,
	'shareYear' => $shareYear,
];
$previousTrendUrl = dashboardUrl(array_merge($baseParams, [
	'trend' => 'month',
	'trendAnchor' => $trendAnchor->modify('-1 month')->format('Y-m'),
]));
$nextTrendUrl = dashboardUrl(array_merge($baseParams, [
	'trend' => 'month',
	'trendAnchor' => $trendAnchor->modify('+1 month')->format('Y-m'),
]));
$previousTrendDisabled = $trendAnchor <= $minimumTrendAnchor;
$nextTrendDisabled = $trendAnchor >= $currentMonth;
$sharePeriodLabel = $shareStart->format('F Y');
$shareYearLabel = (string)$shareYear;
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Dashboard · CakeLab Sales</title>
	<?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('sales'); ?>
	<style>
		.overview-bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 12px; }
		.overview-bar h2 { margin: 0; }
		.dashboard-grid { display: grid; grid-template-columns: minmax(0, 1.2fr) minmax(320px, .8fr); gap: 20px; margin-top: 20px; }
		.cl-card-header .cl-row { gap: 8px; }

		/* Sales trend: grouped columns on a recessive grid, one hover tooltip per column */
		.trend-chart { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: 0 10px; margin-top: 6px; }
		.trend-axis { display: flex; flex-direction: column; justify-content: space-between; height: 190px; color: var(--cl-muted); font-size: .72rem; text-align: right; font-variant-numeric: tabular-nums; transform: translateY(-.45em); }
		.trend-plot { position: relative; overflow-x: auto; }
		.trend-grid { position: absolute; inset: 0 0 auto; height: 190px; display: flex; flex-direction: column; justify-content: space-between; pointer-events: none; }
		.trend-grid span { border-top: 1px solid var(--cl-grid); }
		.trend-grid span:last-child { border-top-color: var(--cl-border-strong); }
		.trend-columns { position: relative; display: grid; grid-auto-flow: column; grid-auto-columns: minmax(46px, 1fr); min-width: 420px; }
		.trend-column { position: relative; display: flex; flex-direction: column; align-items: center; gap: 8px; border-radius: 8px; outline: none; }
		.trend-bars { display: flex; align-items: flex-end; justify-content: center; gap: 2px; width: 100%; height: 190px; }
		.trend-bar { width: min(16px, 30%); border-radius: 4px 4px 0 0; }
		.trend-bar[data-zero] { height: 0 !important; }
		.trend-label { color: var(--cl-muted); font-size: .75rem; white-space: nowrap; }
		.trend-column:hover .trend-bars, .trend-column:focus-visible .trend-bars { background: rgba(var(--cl-shadow-rgb), .04); border-radius: 6px 6px 0 0; }
		.trend-tip { position: absolute; bottom: calc(100% - 20px); left: 50%; z-index: 5; display: none; min-width: 150px; padding: 8px 10px; border-radius: 10px; background: var(--cl-ink); color: #fff; font-size: .78rem; line-height: 1.45; transform: translateX(-50%); box-shadow: var(--cl-shadow); pointer-events: none; }
		.trend-tip strong { display: block; margin-bottom: 2px; }
		.trend-tip span { display: flex; align-items: center; justify-content: space-between; gap: 12px; white-space: nowrap; }
		.trend-column:hover .trend-tip, .trend-column:focus-visible .trend-tip { display: block; }
		.legend { display: flex; flex-wrap: wrap; gap: 14px; margin-top: 14px; color: var(--cl-text-2); font-size: .82rem; }
		.legend-item { display: inline-flex; align-items: center; gap: 6px; }
		.legend-swatch { flex: 0 0 auto; width: 10px; height: 10px; border-radius: 3px; }

		/* Revenue share: a pie + the figures beside each name */
		.share-chart { display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 18px 28px; margin-top: 6px; }
		.share-pie { flex: 0 0 auto; width: 176px; height: 176px; }
		.share-slice { stroke: var(--cl-surface); stroke-width: 2; stroke-linejoin: round; transition: opacity .15s ease; }
		.share-pie:hover .share-slice:not(:hover) { opacity: .5; }
		.share-pie-label { fill: #fff; font-size: 15px; font-weight: 700; text-anchor: middle; dominant-baseline: central; pointer-events: none; }
		.share-pie-empty { fill: var(--cl-track); }
		.share-list { flex: 1 1 230px; display: grid; gap: 10px; margin: 0; padding: 0; list-style: none; }
		.share-list li { display: grid; grid-template-columns: minmax(0, 1fr) auto auto; align-items: center; gap: 14px; }
		.share-list .cl-money { color: var(--cl-ink); font-weight: 600; }
		.share-percent { min-width: 52px; color: var(--cl-muted); text-align: right; }
		.share-filters { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 8px; margin-top: 20px; padding-top: 16px; border-top: 1px solid var(--cl-border); }
		.share-filters label { display: grid; gap: 4px; color: var(--cl-text-2); font-size: .8rem; font-weight: 600; }

		/* Top items: a meter list (name, bar, figure) */
		.meter-list { display: grid; gap: 12px; margin: 0; padding: 0; list-style: none; }
		.meter-list li { display: grid; grid-template-columns: 22px minmax(0, 1fr) auto; align-items: center; gap: 4px 12px; }
		.meter-rank { color: var(--cl-faint); font-size: .8rem; font-weight: 700; }
		.meter-name { overflow: hidden; color: var(--cl-ink); font-weight: 500; text-overflow: ellipsis; white-space: nowrap; }
		.meter-figure { color: var(--cl-text-2); font-size: .85rem; font-variant-numeric: tabular-nums; text-align: right; }
		.meter-track { grid-column: 2 / -1; height: 8px; border-radius: 999px; background: var(--cl-track); overflow: hidden; }
		.meter-fill { height: 100%; border-radius: 999px; background: var(--cl-accent); }

		/* Recent feed */
		.recent-list { margin: 0; padding: 0; list-style: none; }
		.recent-item { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 4px 12px; padding: 12px 0; border-bottom: 1px solid var(--cl-border); }
		.recent-item:first-child { padding-top: 0; }
		.recent-item:last-child { padding-bottom: 0; border-bottom: 0; }
		.recent-invoice { overflow: hidden; color: var(--cl-ink); font-weight: 700; text-overflow: ellipsis; white-space: nowrap; }
		.recent-amount { color: var(--cl-ink); font-weight: 700; }
		.recent-meta { display: flex; flex-wrap: wrap; align-items: center; grid-column: 1 / -1; gap: 6px 10px; color: var(--cl-muted); font-size: .8rem; }
		.channel-dot { display: inline-flex; align-items: center; gap: 6px; color: var(--cl-text-2); font-weight: 600; }

		@media (max-width: 1100px) { .dashboard-grid { grid-template-columns: minmax(0, 1fr); } }
	</style>
</head>
<body>
	<?php include __DIR__ . '/snav.php'; ?>
	<main class="cl-main">
		<header class="cl-page-header">
			<div>
				<p class="cl-eyebrow">Sales dashboard</p>
				<h1 class="cl-title">Hello, <?= e($_SESSION['invtest_user_name'] ?? 'there') ?></h1>
				<p class="cl-subtitle">Completed sales across PoS-Retail and PoS-Kiosk.</p>
			</div>
		</header>
		<?php if ($loadError !== ''): ?>
			<p class="cl-alert cl-alert-danger" role="alert"><?= e($loadError) ?></p>
		<?php endif; ?>

		<div class="overview-bar">
			<h2>Overview</h2>
			<nav class="cl-tabs" aria-label="Overview time range">
				<a href="<?= e(dashboardUrl(array_merge($baseParams, ['kpi' => 'today']))) ?>" <?= $kpiPeriod === 'today' ? 'aria-current="page"' : '' ?>>Today</a>
				<a href="<?= e(dashboardUrl(array_merge($baseParams, ['kpi' => 'week']))) ?>" <?= $kpiPeriod === 'week' ? 'aria-current="page"' : '' ?>>This week</a>
			</nav>
		</div>
		<section class="cl-grid cl-grid-4" aria-label="Sales overview">
			<article class="cl-kpi">
				<h3 class="cl-kpi-label">Net revenue</h3>
				<p class="cl-kpi-value"><?= $loadError === '' ? e(dashboardMoney($kpiMetrics['netRevenue'])) : '—' ?></p>
				<p class="cl-kpi-note"><?= $kpiPeriod === 'week' ? 'Completed orders this week to date' : 'Completed orders today' ?></p>
				<span class="cl-kpi-icon"><?= clIcon('chart') ?></span>
			</article>
			<article class="cl-kpi">
				<h3 class="cl-kpi-label">Completed orders</h3>
				<p class="cl-kpi-value"><?= $loadError === '' ? e($kpiMetrics['orders']) : '—' ?></p>
				<p class="cl-kpi-note"><?= $kpiPeriod === 'week' ? 'This week to date' : 'Today' ?></p>
				<span class="cl-kpi-icon"><?= clIcon('receipt') ?></span>
			</article>
			<article class="cl-kpi">
				<h3 class="cl-kpi-label">Average orders</h3>
				<p class="cl-kpi-value"><?= $loadError === '' ? e(number_format($averageOrders, 1)) : '—' ?></p>
				<p class="cl-kpi-note">Per elapsed day this week</p>
				<span class="cl-kpi-icon"><?= clIcon('history') ?></span>
			</article>
			<article class="cl-kpi<?= $kioskQueue > 0 ? ' cl-kpi-warning' : '' ?>">
				<h3 class="cl-kpi-label">Kiosk queue</h3>
				<p class="cl-kpi-value"><?= $loadError === '' ? e($kioskQueue) : '—' ?></p>
				<p class="cl-kpi-note">Kiosk orders waiting for payment</p>
				<span class="cl-kpi-icon"><?= clIcon('store') ?></span>
			</article>
		</section>

		<div class="dashboard-grid">
			<section class="cl-card" aria-labelledby="sales-trend-heading">
				<div class="cl-card-header">
					<div>
						<h2 class="cl-card-title" id="sales-trend-heading">Sales trend</h2>
						<p class="cl-card-subtitle"><?= e($trendLabel) ?> · Net revenue by channel</p>
					</div>
					<div class="cl-row">
						<?php if ($trendMode === 'month'): ?>
							<nav class="cl-row" aria-label="Move sales trend window">
								<?php if ($previousTrendDisabled): ?>
									<span class="cl-btn cl-btn-sm cl-btn-icon" aria-disabled="true">←</span>
								<?php else: ?>
									<a class="cl-btn cl-btn-sm cl-btn-icon" href="<?= e($previousTrendUrl) ?>" aria-label="Previous month">←</a>
								<?php endif; ?>
								<?php if ($nextTrendDisabled): ?>
									<span class="cl-btn cl-btn-sm cl-btn-icon" aria-disabled="true">→</span>
								<?php else: ?>
									<a class="cl-btn cl-btn-sm cl-btn-icon" href="<?= e($nextTrendUrl) ?>" aria-label="Next month">→</a>
								<?php endif; ?>
							</nav>
						<?php endif; ?>
						<nav class="cl-tabs" aria-label="Sales trend period">
							<a href="<?= e(dashboardUrl(array_merge($baseParams, ['trend' => 'week']))) ?>" <?= $trendMode === 'week' ? 'aria-current="page"' : '' ?>>Week</a>
							<a href="<?= e(dashboardUrl(array_merge($baseParams, ['trend' => 'month']))) ?>" <?= $trendMode === 'month' ? 'aria-current="page"' : '' ?>>7 months</a>
						</nav>
					</div>
				</div>
				<?php if ($loadError === ''): ?>
					<div class="trend-chart">
						<div class="trend-axis" aria-hidden="true">
							<span><?= e(dashboardCompactMoney($trendScale)) ?></span>
							<span><?= e(dashboardCompactMoney($trendScale / 2)) ?></span>
							<span>₱0</span>
						</div>
						<div class="trend-plot">
							<div class="trend-grid" aria-hidden="true"><span></span><span></span><span></span></div>
							<div class="trend-columns" role="list" aria-label="Net revenue by channel">
								<?php foreach ($trendData as $bucket): ?>
									<?php
										$tipParts = [];
										foreach ($trendChannels as $channel => $channelStyle) {
											$tipParts[] = $channel . ' ' . dashboardMoney($bucket['values'][$channel]);
										}
									?>
									<div class="trend-column" role="listitem" tabindex="0" aria-label="<?= e($bucket['fullLabel'] . ': ' . implode(', ', $tipParts)) ?>">
										<div class="trend-bars">
											<?php foreach ($trendChannels as $channel => $channelStyle): ?>
												<?php
													$amount = $bucket['values'][$channel];
													$height = $trendScale > 0 && $amount > 0 ? max(1.5, ($amount / $trendScale) * 100) : 0;
												?>
												<div class="trend-bar" style="height: <?= e(number_format($height, 2, '.', '')) ?>%; background: <?= e($channelStyle['color']) ?>;"<?= $height <= 0 ? ' data-zero' : '' ?>></div>
											<?php endforeach; ?>
										</div>
										<span class="trend-label"><?= e($bucket['label']) ?></span>
										<div class="trend-tip" aria-hidden="true">
											<strong><?= e($bucket['fullLabel']) ?></strong>
											<?php foreach ($trendChannels as $channel => $channelStyle): ?>
												<span><span class="legend-item"><span class="legend-swatch" style="background: <?= e($channelStyle['color']) ?>;"></span><?= e($channel) ?></span><?= e(dashboardMoney($bucket['values'][$channel])) ?></span>
											<?php endforeach; ?>
										</div>
									</div>
								<?php endforeach; ?>
							</div>
						</div>
					</div>
					<div class="legend" aria-label="Sales trend legend">
						<?php foreach ($trendChannels as $channel => $channelStyle): ?>
							<span class="legend-item"><span class="legend-swatch" style="background: <?= e($channelStyle['color']) ?>;"></span><?= e($channel) ?></span>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</section>

			<section class="cl-card" aria-labelledby="revenue-share-heading">
				<div class="cl-card-header">
					<div>
						<h2 class="cl-card-title" id="revenue-share-heading">Revenue share by channel</h2>
						<p class="cl-card-subtitle"><?= e($sharePeriodLabel) ?> · Completed net revenue</p>
					</div>
				</div>
				<?php if ($loadError === ''): ?>
					<div class="share-chart">
					<svg class="share-pie" viewBox="0 0 200 200" role="img" aria-label="Revenue share for <?= e($sharePeriodLabel) ?>: <?= e(implode(', ', array_map(static fn($channel) => $channel . ' ' . number_format($sharePercentages[$channel], 1) . '%', array_keys($shareTotals)))) ?>">
						<?php if (!$pieSlices): ?>
							<circle class="share-pie-empty" cx="<?= $pieCenter ?>" cy="<?= $pieCenter ?>" r="<?= $pieRadius ?>"><title>No completed revenue in <?= e($sharePeriodLabel) ?></title></circle>
						<?php else: ?>
							<?php foreach ($pieSlices as $slice): ?>
								<?php $sliceTitle = $slice['channel'] . ': ' . dashboardMoney($slice['amount']) . ' (' . number_format($slice['percent'], 1) . '%)'; ?>
								<?php if ($slice['whole']): ?>
									<circle class="share-slice" cx="<?= $pieCenter ?>" cy="<?= $pieCenter ?>" r="<?= $pieRadius ?>" style="fill: <?= e($trendChannels[$slice['channel']]['color']) ?>;"><title><?= e($sliceTitle) ?></title></circle>
								<?php else: ?>
									<path class="share-slice" d="<?= e($slice['path']) ?>" style="fill: <?= e($trendChannels[$slice['channel']]['color']) ?>;"><title><?= e($sliceTitle) ?></title></path>
								<?php endif; ?>
							<?php endforeach; ?>
							<?php foreach ($pieSlices as $slice): ?>
								<?php if ($slice['percent'] >= 12): ?>
									<text class="share-pie-label" x="<?= e(number_format($slice['labelX'], 2, '.', '')) ?>" y="<?= e(number_format($slice['labelY'], 2, '.', '')) ?>"><?= e(number_format($slice['percent'], 0)) ?>%</text>
								<?php endif; ?>
							<?php endforeach; ?>
						<?php endif; ?>
					</svg>
					<ul class="share-list">
						<?php foreach ($shareTotals as $channel => $amount): ?>
							<li>
								<span class="legend-item"><span class="legend-swatch" style="background: <?= e($trendChannels[$channel]['color']) ?>;"></span><?= e($channel) ?></span>
								<span class="cl-money"><?= e(dashboardMoney($amount)) ?></span>
								<span class="share-percent"><?= e(number_format($sharePercentages[$channel], 1)) ?>%</span>
							</li>
						<?php endforeach; ?>
					</ul>
					</div>
				<?php endif; ?>
				<form class="share-filters" method="get" action="dashboard.php" aria-label="Revenue share period">
					<input type="hidden" name="kpi" value="<?= e($kpiPeriod) ?>">
					<input type="hidden" name="trend" value="<?= e($trendMode) ?>">
					<input type="hidden" name="trendAnchor" value="<?= e($trendAnchor->format('Y-m')) ?>">
					<label for="share-month">Month
						<select id="share-month" name="shareMonth">
							<?php for ($optionMonth = 1; $optionMonth <= 12; $optionMonth++): ?>
								<option value="<?= e($optionMonth) ?>" <?= $shareMonth === $optionMonth ? 'selected' : '' ?>><?= e(date('F', mktime(0, 0, 0, $optionMonth, 1))) ?></option>
							<?php endfor; ?>
						</select>
					</label>
					<label for="share-year">Year
						<select id="share-year" name="shareYear">
							<?php for ($optionYear = $firstYear; $optionYear <= $currentYear; $optionYear++): ?>
								<option value="<?= e($optionYear) ?>" <?= $shareYear === $optionYear ? 'selected' : '' ?>><?= e($optionYear) ?></option>
							<?php endfor; ?>
						</select>
					</label>
					<button class="cl-btn cl-btn-secondary" type="submit">Show</button>
				</form>
			</section>
		</div>

		<div class="dashboard-grid">
			<section class="cl-card" aria-labelledby="top-items-heading">
				<div class="cl-card-header">
					<div>
						<h2 class="cl-card-title" id="top-items-heading">Top 5 best-selling items</h2>
						<p class="cl-card-subtitle">Units sold during <?= e($sharePeriodLabel) ?></p>
					</div>
					<nav class="cl-tabs" aria-label="Best-selling items channel">
						<button type="button" data-item-channel-tab="retail" aria-pressed="true">PoS-Retail</button>
						<button type="button" data-item-channel-tab="kiosk" aria-pressed="false">PoS-Kiosk</button>
					</nav>
				</div>
				<?php foreach (['retail' => $topItems, 'kiosk' => $topKioskItems] as $itemChannel => $channelItems): ?>
				<div class="item-channel-panel" data-item-channel-panel="<?= e($itemChannel) ?>"<?= $itemChannel !== 'retail' ? ' hidden' : '' ?>>
					<?php if ($loadError !== ''): ?>
						<p class="cl-alert cl-alert-danger" role="alert"><?= e($loadError) ?></p>
					<?php elseif (!$channelItems): ?>
						<p class="cl-empty"><strong>No completed item sales</strong>Nothing sold through this channel in <?= e($sharePeriodLabel) ?>.</p>
					<?php else: ?>
						<?php $topQuantity = max(1, (int)$channelItems[0]['quantity']); ?>
						<ol class="meter-list">
							<?php foreach ($channelItems as $index => $item): ?>
								<li>
									<span class="meter-rank"><?= e($index + 1) ?></span>
									<span class="meter-name"><?= e($item['name']) ?></span>
									<span class="meter-figure"><?= e($item['quantity']) ?> sold</span>
									<span class="meter-track" aria-hidden="true"><span class="meter-fill" style="width: <?= e(number_format(($item['quantity'] / $topQuantity) * 100, 1, '.', '')) ?>%"></span></span>
								</li>
							<?php endforeach; ?>
						</ol>
					<?php endif; ?>
				</div>
				<?php endforeach; ?>
			</section>

			<section class="cl-card" aria-labelledby="recent-transactions-heading">
				<div class="cl-card-header">
					<div>
						<h2 class="cl-card-title" id="recent-transactions-heading">Recent transactions</h2>
						<p class="cl-card-subtitle">Latest five across all channels</p>
					</div>
					<a class="cl-btn cl-btn-sm cl-btn-ghost" href="/cl-test/salestest/thistory.php">View all <?= clIcon('arrow-right') ?></a>
				</div>
				<?php if ($loadError !== ''): ?>
					<p class="cl-alert cl-alert-danger" role="alert"><?= e($loadError) ?></p>
				<?php elseif (!$recentTransactions): ?>
					<p class="cl-empty"><strong>No transactions yet</strong>Completed sales will appear here.</p>
				<?php else: ?>
					<ul class="recent-list">
						<?php foreach ($recentTransactions as $transaction): ?>
							<?php
								$paymentMode = $transaction['tm-PaymentMode'] === 'Bank' ? 'Bank Transfer' : $transaction['tm-PaymentMode'];
								$status = (string)$transaction['tm-Status'];
								$statusTone = $status === 'Completed' ? 'cl-tag-success' : (stripos($status, 'void') !== false ? 'cl-tag-danger' : 'cl-tag-neutral');
								$channelColor = $trendChannels[$transaction['channel']]['color'] ?? 'var(--cl-faint)';
							?>
							<li class="recent-item">
								<span class="recent-invoice"><?= e($transaction['tm-InvoiceNo']) ?></span>
								<span class="recent-amount cl-money"><?= e(dashboardMoney($transaction['tm-AmountDue'])) ?></span>
								<div class="recent-meta">
									<span class="channel-dot"><span class="legend-swatch" style="background: <?= e($channelColor) ?>;"></span><?= e($transaction['channel']) ?></span>
									<time datetime="<?= e(date('c', strtotime((string)$transaction['tm-TransactionDate']))) ?>"><?= e(date('M j, g:i A', strtotime((string)$transaction['tm-TransactionDate']))) ?></time>
									<span><?= e($paymentMode) ?></span>
									<span class="cl-tag <?= $statusTone ?>"><?= e($status) ?></span>
								</div>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</section>
		</div>
	</main>
	<script>
		(function () {
			'use strict';

			const itemChannelTabs = document.querySelectorAll('[data-item-channel-tab]');
			const itemChannelPanels = document.querySelectorAll('[data-item-channel-panel]');
			itemChannelTabs.forEach(function (tab) {
				tab.addEventListener('click', function () {
					const selectedChannel = tab.dataset.itemChannelTab;
					itemChannelTabs.forEach(function (channelTab) {
						channelTab.setAttribute('aria-pressed', channelTab === tab ? 'true' : 'false');
					});
					itemChannelPanels.forEach(function (panel) {
						panel.hidden = panel.dataset.itemChannelPanel !== selectedChannel;
					});
				});
			});
		}());
	</script>
</body>
</html>
