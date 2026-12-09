<?php
function recordExpiredProductStock(mysqli $conn, ?int $productId = null): void
{
	$transactionStarted = false;
	try {
		$conn->begin_transaction();
		$transactionStarted = true;

		if ($productId === null) {
			$expiredStock = $conn->query(
				'SELECT s.`pts-Id`, s.`pts-Quantity`, p.`pti-Price`
				 FROM `m10.2-product_stock` s
				 JOIN `m10.1-product_information` p ON p.`pti-Id` = s.`pti-Id`
				 WHERE s.`pts-Expiry` <= CURDATE() AND s.`pts-Quantity` > 0
				 ORDER BY s.`pts-Expiry` ASC, s.`pts-Id` ASC
				 FOR UPDATE'
			);
		} else {
			$expiredStock = $conn->prepare(
				'SELECT s.`pts-Id`, s.`pts-Quantity`, p.`pti-Price`
				 FROM `m10.2-product_stock` s
				 JOIN `m10.1-product_information` p ON p.`pti-Id` = s.`pti-Id`
				 WHERE s.`pti-Id` = ? AND s.`pts-Expiry` <= CURDATE() AND s.`pts-Quantity` > 0
				 ORDER BY s.`pts-Expiry` ASC, s.`pts-Id` ASC
				 FOR UPDATE'
			);
			$expiredStock->bind_param('i', $productId);
			$expiredStock->execute();
			$expiredStock = $expiredStock->get_result();
		}

		$stockRows = [];
		while ($stock = $expiredStock->fetch_assoc()) {
			$stockRows[] = $stock;
		}

		foreach ($stockRows as $stock) {
			$stockId = (int)$stock['pts-Id'];
			$expiredQuantity = (int)$stock['pts-Quantity'];
			$wasteType = 'Expired';
			$totalCost = number_format((float)$stock['pti-Price'] * $expiredQuantity, 2, '.', '');

			$wasteInsert = $conn->prepare(
				'INSERT INTO `m10.3-product_waste`
				 (`pts-Id`, `ptw-WastedQty`, `ptw-WasteType`, `ptw-TotalCost`)
				 VALUES (?, ?, ?, ?)'
			);
			$wasteInsert->bind_param('iiss', $stockId, $expiredQuantity, $wasteType, $totalCost);
			$wasteInsert->execute();
			$wasteInsert->close();

			$stockUpdate = $conn->prepare(
				'UPDATE `m10.2-product_stock`
				 SET `pts-Quantity` = 0
				 WHERE `pts-Id` = ? AND `pts-Quantity` = ? AND `pts-Expiry` <= CURDATE()'
			);
			$stockUpdate->bind_param('ii', $stockId, $expiredQuantity);
			$stockUpdate->execute();
			if ($stockUpdate->affected_rows !== 1) {
				$stockUpdate->close();
				throw new RuntimeException('An expired stock batch changed before it could be recorded as waste.');
			}
			$stockUpdate->close();
		}

		$conn->commit();
		$transactionStarted = false;
	} catch (mysqli_sql_exception | RuntimeException $exception) {
		if ($transactionStarted) {
			$conn->rollback();
		}
		throw $exception;
	}
}

// Slices cut from whole cakes. A slice product names the whole cake it is cut from (`pti-CutFrom`)
// and how many slices one cake gives (`pti-CutYield`); other products return null.
function posSliceSource(mysqli $conn, int $productId): ?array
{
	$query = $conn->prepare(
		'SELECT `pti-CutFrom`, `pti-CutYield`
		 FROM `m10.1-product_information`
		 WHERE `pti-Id` = ? AND `pti-CutFrom` IS NOT NULL AND `pti-CutYield` > 0'
	);
	$query->bind_param('i', $productId);
	$query->execute();
	$row = $query->get_result()->fetch_assoc();
	$query->close();
	return $row ? ['wholeId' => (int)$row['pti-CutFrom'], 'yield' => (int)$row['pti-CutYield']] : null;
}

// Cuts as many whole cakes as needed so that $slicesNeeded slices of $sliceProductId are in stock,
// keeping $wholeToKeep whole cakes uncut (whole cakes in the same cart). Must run inside the caller's
// transaction. Oldest cakes are cut first; each cut lowers the whole batch by one and adds a slice
// batch that records the cake it came from and when. Cut slices are good for at most two days after
// cutting, and never past the cake's own best-before date. Returns the number of cakes cut; the caller
// still checks that enough stock is there.
function posCutWholeCakesForSlices(mysqli $conn, int $sliceProductId, int $slicesNeeded, int $wholeToKeep,
	?int $shiftId): int
{
	$source = posSliceSource($conn, $sliceProductId);
	if ($source === null || $slicesNeeded < 1) {
		return 0;
	}

	$sliceQuery = $conn->prepare(
		'SELECT COALESCE(SUM(`pts-Quantity`), 0) AS `available`
		 FROM `m10.2-product_stock`
		 WHERE `pti-Id` = ? AND (`pts-Expiry` IS NULL OR `pts-Expiry` > CURDATE()) AND `pts-Quantity` > 0
		 FOR UPDATE'
	);
	$sliceQuery->bind_param('i', $sliceProductId);
	$sliceQuery->execute();
	$shortfall = $slicesNeeded - (int)$sliceQuery->get_result()->fetch_assoc()['available'];
	$sliceQuery->close();
	if ($shortfall <= 0) {
		return 0;
	}

	$wholeQuery = $conn->prepare(
		'SELECT `pts-Id`, `pts-Quantity`, `pts-Expiry`
		 FROM `m10.2-product_stock`
		 WHERE `pti-Id` = ? AND (`pts-Expiry` IS NULL OR `pts-Expiry` > CURDATE()) AND `pts-Quantity` > 0
		 ORDER BY `pts-Expiry` IS NULL, `pts-Expiry` ASC, `pts-Id` ASC
		 FOR UPDATE'
	);
	$wholeQuery->bind_param('i', $source['wholeId']);
	$wholeQuery->execute();
	$wholeBatches = $wholeQuery->get_result()->fetch_all(MYSQLI_ASSOC);
	$wholeQuery->close();
	$cuttable = array_sum(array_map(static fn($batch) => (int)$batch['pts-Quantity'], $wholeBatches)) - $wholeToKeep;
	$cakesToCut = min((int)ceil($shortfall / $source['yield']), max($cuttable, 0));

	$takeWhole = $conn->prepare(
		'UPDATE `m10.2-product_stock` SET `pts-Quantity` = `pts-Quantity` - 1
		 WHERE `pts-Id` = ? AND `pts-Quantity` >= 1'
	);
	$addSlices = $conn->prepare(
		'INSERT INTO `m10.2-product_stock`
		 (`pti-Id`, `sxm-shiftId`, `ua-managerUserId`, `pts-Quantity`, `pts-Expiry`, `pts-CutFromId`, `pts-CutAt`)
		 VALUES (?, ?, NULL, ?, IF(? IS NULL, CURDATE() + INTERVAL 2 DAY, LEAST(?, CURDATE() + INTERVAL 2 DAY)), ?, NOW())'
	);
	$cut = 0;
	foreach ($wholeBatches as $batch) {
		$left = (int)$batch['pts-Quantity'];
		while ($cut < $cakesToCut && $left > 0) {
			$wholeId = (int)$batch['pts-Id'];
			$takeWhole->bind_param('i', $wholeId);
			$takeWhole->execute();
			if ($takeWhole->affected_rows !== 1) {
				throw new RuntimeException('A whole cake changed before it could be cut.');
			}
			$expiry = $batch['pts-Expiry'];
			$addSlices->bind_param('iiissi', $sliceProductId, $shiftId, $source['yield'], $expiry, $expiry, $wholeId);
			$addSlices->execute();
			$left--;
			$cut++;
		}
		if ($cut >= $cakesToCut) {
			break;
		}
	}
	$takeWhole->close();
	$addSlices->close();
	return $cut;
}

// Slices that can still be sold for each slice product: cut slices in stock plus the whole cakes
// in stock that can be cut. Keyed by slice product id.
function posSlicesFromWholeCakes(mysqli $conn): array
{
	$result = $conn->query(
		'SELECT slice.`pti-Id`, slice.`pti-CutYield` * COALESCE(SUM(s.`pts-Quantity`), 0) AS `slices`
		 FROM `m10.1-product_information` slice
		 LEFT JOIN `m10.2-product_stock` s
		   ON s.`pti-Id` = slice.`pti-CutFrom`
		  AND (s.`pts-Expiry` IS NULL OR s.`pts-Expiry` > CURDATE())
		  AND s.`pts-Quantity` > 0
		 WHERE slice.`pti-CutFrom` IS NOT NULL AND slice.`pti-CutYield` > 0
		 GROUP BY slice.`pti-Id`, slice.`pti-CutYield`'
	);
	$slices = [];
	while ($row = $result->fetch_assoc()) {
		$slices[(int)$row['pti-Id']] = (int)$row['slices'];
	}
	return $slices;
}
