<?php
require_once __DIR__ . '/pos_shift_helpers.php';

function posValidateBusinessDate(string $businessDate): string
{
	$date = DateTimeImmutable::createFromFormat('!Y-m-d', $businessDate);
	$problems = DateTimeImmutable::getLastErrors();
	if (!$date
		|| ($problems !== false && ($problems['warning_count'] > 0 || $problems['error_count'] > 0))
		|| $date->format('Y-m-d') !== $businessDate) {
		throw new InvalidArgumentException('Choose a valid business date.');
	}
	return $businessDate;
}

// The day's Z-report needs at least POS_MIN_SHIFTS_FOR_Z cashier shifts (at most POS_MAX_SHIFTS),
// all of them closed: no shift of the date may still be open.
function posZShiftsReady(int $shiftCount, int $closedCount): bool
{
	return $shiftCount >= POS_MIN_SHIFTS_FOR_Z
		&& $shiftCount <= POS_MAX_SHIFTS
		&& $closedCount === $shiftCount;
}

function posIsDailyZReportReady(string $businessDate): bool
{
	global $conn;
	$businessDate = posValidateBusinessDate($businessDate);
	$statement = $conn->prepare(
		'SELECT COUNT(*) AS `shiftCount`,
		        SUM(CASE WHEN LOWER(`sxm-status`) = \'closed\' THEN 1 ELSE 0 END) AS `closedCount`
		 FROM `m16_shift_xmaster`
		 WHERE `sxm-businessDate` = ?'
	);
	$statement->bind_param('s', $businessDate);
	$statement->execute();
	$counts = $statement->get_result()->fetch_assoc();
	$statement->close();
	return $counts !== null
		&& posZShiftsReady((int)$counts['shiftCount'], (int)$counts['closedCount']);
}

function posGetDailyZSummary(array $shiftReports): array
{
	global $conn;
	$summary = [
		'transactionCount' => 0,
		'grossSalesCents' => 0,
		'scDiscountCents' => 0,
		'voidCount' => 0,
		'voidAmountCents' => 0,
		'restockedCount' => 0,
		'restockedQuantity' => 0,
		'wastedCount' => 0,
		'wastedQuantity' => 0,
		'netSalesCents' => 0,
		'cashSalesCents' => 0,
		'otherSalesCents' => 0,
		'openingCashCents' => 0,
		'expectedCashCents' => 0,
		'countedCashCents' => 0,
		'varianceCents' => 0,
	];
	$wasteQuery = $conn->prepare(
		'SELECT COUNT(DISTINCT CASE
		            WHEN vm.`vm-Quantity` > COALESCE(waste.`wastedQty`, 0) THEN vm.`vm-Id`
		            ELSE NULL
		        END) AS `restockedCount`,
		        COALESCE(SUM(GREATEST(vm.`vm-Quantity` - COALESCE(waste.`wastedQty`, 0), 0)), 0) AS `restockedQuantity`,
		        COUNT(DISTINCT CASE
		            WHEN COALESCE(waste.`wastedQty`, 0) > 0 THEN vm.`vm-Id`
		            ELSE NULL
		        END) AS `wastedCount`,
		        COALESCE(SUM(COALESCE(waste.`wastedQty`, 0)), 0) AS `wastedQuantity`
		 FROM `m12-void_master` vm
		 LEFT JOIN (
		     SELECT `vm-Id`, SUM(`ptw-WastedQty`) AS `wastedQty`
		     FROM `m10.3-product_waste`
		     WHERE `vm-Id` IS NOT NULL
		     GROUP BY `vm-Id`
		 ) waste ON waste.`vm-Id` = vm.`vm-Id`
		 WHERE vm.`sxm-shiftId` = ? AND vm.`vm-VoidType` = \'Post-Checkout\''
	);

	foreach ($shiftReports as $report) {
		$summary['transactionCount'] += $report['transactionCount'];
		$summary['grossSalesCents'] += $report['grossSalesCents'];
		$summary['scDiscountCents'] += $report['scDiscountCents'];
		$summary['voidCount'] += $report['voidCount'];
		$summary['voidAmountCents'] += $report['voidAmountCents'];
		$summary['netSalesCents'] += $report['netSalesCents'];
		$summary['cashSalesCents'] += $report['cashSalesCents'] - $report['cashVoidCents'];
		$summary['otherSalesCents'] += $report['otherSalesCents']
			- ($report['voidAmountCents'] - $report['cashVoidCents']);
		$summary['openingCashCents'] += $report['openingCashCents'];
		$summary['expectedCashCents'] += $report['expectedCashCents'];
		$summary['countedCashCents'] += $report['countedCashCents'];
		$summary['varianceCents'] += $report['varianceCents'];

		$shiftId = (int)$report['shift']['sxm-shiftId'];
		$wasteQuery->bind_param('i', $shiftId);
		$wasteQuery->execute();
		$waste = $wasteQuery->get_result()->fetch_assoc();
		$summary['restockedCount'] += (int)$waste['restockedCount'];
		$summary['restockedQuantity'] += (int)$waste['restockedQuantity'];
		$summary['wastedCount'] += (int)$waste['wastedCount'];
		$summary['wastedQuantity'] += (int)$waste['wastedQuantity'];
	}
	$wasteQuery->close();
	return $summary;
}

function posGetDailyZState(string $businessDate): array
{
	global $conn;
	$businessDate = posValidateBusinessDate($businessDate);
	$shiftQuery = $conn->prepare(
		'SELECT `sxm-shiftId`, `sxm-status`, `dzm-zReportID`
		 FROM `m16_shift_xmaster`
		 WHERE `sxm-businessDate` = ?
		 ORDER BY `sxm-shiftId` ASC'
	);
	$shiftQuery->bind_param('s', $businessDate);
	$shiftQuery->execute();
	$result = $shiftQuery->get_result();
	$shiftRows = [];
	while ($row = $result->fetch_assoc()) {
		$shiftRows[] = $row;
	}
	$shiftQuery->close();

	$shiftReports = [];
	foreach ($shiftRows as $row) {
		$shiftReports[] = posGetShiftReport((int)$row['sxm-shiftId']);
	}

	$zQuery = $conn->prepare(
		'SELECT `dzm-zReportID`, `dzm-PrevGrandTotal`, `dzm-DayNetSales`,
		        `dzm-NewGrandTotal`, `dzm-GeneratedDate`
		 FROM `m17-day_zmaster`
		 WHERE `dzm-BusinessDate` = ?
		 LIMIT 1'
	);
	$zQuery->bind_param('s', $businessDate);
	$zQuery->execute();
	$zReport = $zQuery->get_result()->fetch_assoc();
	$zQuery->close();

	return [
		'businessDate' => $businessDate,
		'shifts' => $shiftReports,
		'summary' => posGetDailyZSummary($shiftReports),
		'zReport' => $zReport ?: null,
		'closedCount' => posCountClosedShifts($shiftRows),
		'ready' => posZShiftsReady(count($shiftRows), posCountClosedShifts($shiftRows)),
	];
}

function posCountClosedShifts(array $shiftRows): int
{
	return count(array_filter(
		$shiftRows,
		static fn(array $shift): bool => strtolower((string)$shift['sxm-status']) === 'closed'
	));
}

function posGetPreviousUnreportedNetSalesCents(string $businessDate): int
{
	global $conn;
	$statement = $conn->prepare(
		'SELECT
		    (SELECT COALESCE(SUM(t.`tm-AmountDue`), 0)
		     FROM `m16_shift_xmaster` s
		     JOIN `m11.1-transaction_master2` t ON t.`sxm-shiftId` = s.`sxm-shiftId`
		     WHERE s.`sxm-businessDate` < ?
		       AND t.`tm-Status` IN (\'Completed\', \'Voided Order\')
		       AND NOT EXISTS (
		           SELECT 1 FROM `m17-day_zmaster` z
		           WHERE z.`dzm-BusinessDate` = s.`sxm-businessDate`
		       ))
		    -
		    (SELECT COALESCE(SUM(vm.`vm-LineTotal`), 0)
		     FROM `m12-void_master` vm
		     JOIN `m16_shift_xmaster` s ON s.`sxm-shiftId` = vm.`sxm-shiftId`
		     WHERE s.`sxm-businessDate` < ?
		       AND vm.`vm-VoidType` = \'Post-Checkout\'
		       AND NOT EXISTS (
		           SELECT 1 FROM `m17-day_zmaster` z
		           WHERE z.`dzm-BusinessDate` = s.`sxm-businessDate`
		       )) AS `netSales`'
	);
	$statement->bind_param('ss', $businessDate, $businessDate);
	$statement->execute();
	$row = $statement->get_result()->fetch_assoc();
	$statement->close();
	return posAmountToCents($row['netSales'] ?? 0);
}

function posGetOrCreateDailyZReport(string $businessDate): array
{
	global $conn;
	$businessDate = posValidateBusinessDate($businessDate);
	$transactionStarted = false;
	// The same lock as opening a shift (opening_cash.php): no shift can be opened while the day is closed.
	$lockName = 'pos-shift-' . $businessDate;
	$lockQuery = $conn->prepare('SELECT GET_LOCK(?, 5) AS `lockAcquired`');
	$lockQuery->bind_param('s', $lockName);
	$lockQuery->execute();
	$lockAcquired = (int)$lockQuery->get_result()->fetch_assoc()['lockAcquired'] === 1;
	$lockQuery->close();
	if (!$lockAcquired) {
		throw new RuntimeException('A shift is being opened right now. Wait a moment and try again.');
	}
	try {
		$conn->begin_transaction();
		$transactionStarted = true;
		$shiftQuery = $conn->prepare(
			'SELECT `sxm-shiftId`, `sxm-status`, `dzm-zReportID`
			 FROM `m16_shift_xmaster`
			 WHERE `sxm-businessDate` = ?
			 ORDER BY `sxm-shiftId` ASC
			 FOR UPDATE'
		);
		$shiftQuery->bind_param('s', $businessDate);
		$shiftQuery->execute();
		$result = $shiftQuery->get_result();
		$shiftRows = [];
		while ($row = $result->fetch_assoc()) {
			$shiftRows[] = $row;
		}
		$shiftQuery->close();

		if (!posZShiftsReady(count($shiftRows), posCountClosedShifts($shiftRows))) {
			throw new RuntimeException('The Z-report is available once at least ' . POS_MIN_SHIFTS_FOR_Z
				. ' cashier shifts are closed and no shift of the day is still open.');
		}

		$existingQuery = $conn->prepare(
			'SELECT `dzm-zReportID`, `dzm-PrevGrandTotal`, `dzm-DayNetSales`,
			        `dzm-NewGrandTotal`, `dzm-GeneratedDate`
			 FROM `m17-day_zmaster`
			 WHERE `dzm-BusinessDate` = ?
			 LIMIT 1
			 FOR UPDATE'
		);
		$existingQuery->bind_param('s', $businessDate);
		$existingQuery->execute();
		$zReport = $existingQuery->get_result()->fetch_assoc();
		$existingQuery->close();

		$shiftReports = [];
		foreach ($shiftRows as $row) {
			$shiftReports[] = posGetShiftReport((int)$row['sxm-shiftId']);
		}
		$summary = posGetDailyZSummary($shiftReports);

		if ($zReport) {
			$zReportId = (int)$zReport['dzm-zReportID'];
			foreach ($shiftRows as $shift) {
				if ((int)$shift['dzm-zReportID'] !== $zReportId) {
					throw new RuntimeException('The saved Z-report is not linked to every cashier shift of the day.');
				}
			}
			$conn->commit();
			$transactionStarted = false;
			return [
				'businessDate' => $businessDate,
				'shifts' => $shiftReports,
				'summary' => $summary,
				'zReport' => $zReport,
				'ready' => true,
			];
		}

		foreach ($shiftRows as $shift) {
			if ($shift['dzm-zReportID'] !== null) {
				throw new RuntimeException('A cashier shift is already linked to another Z-report.');
			}
		}
		$laterReportQuery = $conn->prepare(
			'SELECT 1 FROM `m17-day_zmaster`
			 WHERE `dzm-BusinessDate` > ?
			 LIMIT 1'
		);
		$laterReportQuery->bind_param('s', $businessDate);
		$laterReportQuery->execute();
		$hasLaterReport = $laterReportQuery->get_result()->num_rows > 0;
		$laterReportQuery->close();
		if ($hasLaterReport) {
			throw new RuntimeException('A historical Z-report cannot be generated after a later business date has been finalized.');
		}

		$previousQuery = $conn->prepare(
			'SELECT `dzm-NewGrandTotal`
			 FROM `m17-day_zmaster`
			 WHERE `dzm-BusinessDate` < ?
			 ORDER BY `dzm-BusinessDate` DESC
			 LIMIT 1'
		);
		$previousQuery->bind_param('s', $businessDate);
		$previousQuery->execute();
		$previous = $previousQuery->get_result()->fetch_assoc();
		$previousQuery->close();
		$previousGrandTotalCents = $previous
			? posAmountToCents($previous['dzm-NewGrandTotal'])
			: 0;
		$previousGrandTotalCents += posGetPreviousUnreportedNetSalesCents($businessDate);
		$newGrandTotalCents = $previousGrandTotalCents + $summary['netSalesCents'];
		$previousGrandTotal = posCentsToDecimal($previousGrandTotalCents);
		$dayNetSales = posCentsToDecimal($summary['netSalesCents']);
		$newGrandTotal = posCentsToDecimal($newGrandTotalCents);

		$insert = $conn->prepare(
			'INSERT INTO `m17-day_zmaster`
			 (`dzm-BusinessDate`, `dzm-PrevGrandTotal`, `dzm-DayNetSales`, `dzm-NewGrandTotal`)
			 VALUES (?, ?, ?, ?)'
		);
		$insert->bind_param('ssss', $businessDate, $previousGrandTotal, $dayNetSales, $newGrandTotal);
		$insert->execute();
		$zReportId = (int)$conn->insert_id;
		$insert->close();

		$linkShifts = $conn->prepare(
			'UPDATE `m16_shift_xmaster`
			 SET `dzm-zReportID` = ?
			 WHERE `sxm-businessDate` = ? AND `dzm-zReportID` IS NULL'
		);
		$linkShifts->bind_param('is', $zReportId, $businessDate);
		$linkShifts->execute();
		if ($linkShifts->affected_rows !== count($shiftRows)) {
			$linkShifts->close();
			throw new RuntimeException('The Z-report could not be linked to every cashier shift of the day.');
		}
		$linkShifts->close();
		$conn->commit();
		$transactionStarted = false;

		$savedReportQuery = $conn->prepare(
			'SELECT `dzm-zReportID`, `dzm-PrevGrandTotal`, `dzm-DayNetSales`,
			        `dzm-NewGrandTotal`, `dzm-GeneratedDate`
			 FROM `m17-day_zmaster`
			 WHERE `dzm-zReportID` = ?
			 LIMIT 1'
		);
		$savedReportQuery->bind_param('i', $zReportId);
		$savedReportQuery->execute();
		$zReport = $savedReportQuery->get_result()->fetch_assoc();
		$savedReportQuery->close();
		if (!$zReport) {
			throw new RuntimeException('The generated Z-report could not be loaded.');
		}
		return [
			'businessDate' => $businessDate,
			'shifts' => $shiftReports,
			'summary' => $summary,
			'zReport' => $zReport,
			'ready' => true,
		];
	} catch (mysqli_sql_exception | RuntimeException | InvalidArgumentException $exception) {
		if ($transactionStarted) {
			$conn->rollback();
		}
		throw $exception;
	} finally {
		$releaseLock = $conn->prepare('SELECT RELEASE_LOCK(?)');
		$releaseLock->bind_param('s', $lockName);
		$releaseLock->execute();
		$releaseLock->close();
	}
}
