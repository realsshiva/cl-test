<?php
require_once __DIR__ . '/auth.php';
invtestRequireLogin();
require_once __DIR__ . '/db.php';

function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function bindHistoryParams(mysqli_stmt $statement, string $types, array &$values): void
{
    $params = [$types];
    foreach ($values as $key => &$value) {
        $params[] = &$value;
    }
    unset($value);
    if (!call_user_func_array([$statement, 'bind_param'], $params)) {
        throw new mysqli_sql_exception('History query parameters could not be bound.');
    }
}

function historyPageUrl(string $fromDate, string $toDate, int $page): string
{
    $params = [];
    if ($fromDate !== '') $params['from'] = $fromDate;
    if ($toDate !== '') $params['to'] = $toDate;
    if ($page > 1) $params['page'] = $page;
    return 'history.php' . ($params === [] ? '' : '?' . http_build_query($params));
}

function isValidHistoryDate(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = $date !== false ? DateTimeImmutable::getLastErrors() : false;
    return $date !== false
        && $date->format('Y-m-d') === $value
        && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0));
}

$history = [];
$error = '';
$fromInput = $_GET['from'] ?? '';
$toInput = $_GET['to'] ?? '';
$fromDate = is_string($fromInput) ? trim($fromInput) : '';
$toDate = is_string($toInput) ? trim($toInput) : '';

if ((!is_string($fromInput) && $fromInput !== '') || (!is_string($toInput) && $toInput !== '')) {
    $error = 'Choose valid start and end dates.';
} elseif (($fromDate !== '' && !isValidHistoryDate($fromDate))
    || ($toDate !== '' && !isValidHistoryDate($toDate))) {
    $error = 'Choose valid start and end dates.';
} elseif ($fromDate !== '' && $toDate !== '' && $fromDate > $toDate) {
    $error = 'The start date must be on or before the end date.';
}

$pageInput = $_GET['page'] ?? '1';
$pageValue = is_string($pageInput) ? filter_var($pageInput, FILTER_VALIDATE_INT) : false;
$page = $pageValue !== false && $pageValue > 0 ? (int)$pageValue : 1;
$perPage = 10;
$totalEntries = 0;

if ($error === '') {
    try {
        $conditions = [];
        $filterTypes = '';
        $filterValues = [];
        if ($fromDate !== '') {
            $conditions[] = 'h.`hist-Timestamp` >= ?';
            $filterTypes .= 's';
            $filterValues[] = $fromDate . ' 00:00:00';
        }
        if ($toDate !== '') {
            $conditions[] = 'h.`hist-Timestamp` < DATE_ADD(?, INTERVAL 1 DAY)';
            $filterTypes .= 's';
            $filterValues[] = $toDate;
        }
        $whereSql = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);
        $fromSql = ' FROM `m6-history` h' . $whereSql;

        $countStatement = $conn->prepare('SELECT COUNT(*) AS `total`' . $fromSql);
        if ($filterTypes !== '') {
            bindHistoryParams($countStatement, $filterTypes, $filterValues);
        }
        $countStatement->execute();
        $totalEntries = (int)$countStatement->get_result()->fetch_assoc()['total'];
        $countStatement->close();

        $totalPages = max(1, (int)ceil($totalEntries / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;
        $rowTypes = $filterTypes . 'ii';
        $rowValues = array_merge($filterValues, [$perPage, $offset]);
        $rowStatement = $conn->prepare(
            'SELECT
                    CASE
                        WHEN h.`ing-Id` IS NOT NULL THEN h.`ing-Id`
                        WHEN h.`fgm-Id` IS NOT NULL THEN h.`fgm-Id`
                        WHEN h.`recing-Id` IS NOT NULL THEN h.`recing-Id`
                        WHEN h.`prodbatch-Id` IS NOT NULL THEN h.`prodbatch-Id`
                        ELSE NULL
                    END AS `display-id`,
                    CASE
                        WHEN h.`ing-Id` IS NOT NULL THEN \'Raw Ingredients\'
                        WHEN h.`fgm-Id` IS NOT NULL THEN \'Finished Goods\'
                        WHEN h.`recing-Id` IS NOT NULL THEN \'Recipe Ingredient Table\'
                        WHEN h.`prodbatch-Id` IS NOT NULL THEN \'Production Queue\'
                        ELSE h.`hist-Source`
                    END AS `display-source`,
                    h.`hist-Action`, h.`hist-Timestamp`'
            . $fromSql .
            ' ORDER BY h.`hist-Timestamp` DESC, h.`hist-Id` DESC
              LIMIT ? OFFSET ?'
        );
        bindHistoryParams($rowStatement, $rowTypes, $rowValues);
        $rowStatement->execute();
        $history = $rowStatement->get_result()->fetch_all(MYSQLI_ASSOC);
        $rowStatement->close();
    } catch (mysqli_sql_exception $exception) {
        http_response_code(500);
        $error = 'History could not be loaded: ' . $exception->getMessage();
    }
}

$totalPages = max(1, (int)ceil($totalEntries / $perPage));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>History · CakeLab Inventory</title>
    <?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('inventory'); ?>
    <style>
        .cl-main { max-width: 1200px; }
        .nowrap { white-space: nowrap; }
        .history-action { min-width: 170px; }
        .table-footer { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; }
        .pagination { display: flex; align-items: center; gap: 10px; margin: 0; }
        .pagination .disabled { pointer-events: none; }
    </style>
</head>
<body>
    <?php include 'nav.php'; ?>
    <main class="cl-main">
        <header class="cl-page-header">
            <div>
                <p class="cl-eyebrow">Records</p>
                <h1 class="cl-title">History</h1>
                <p class="cl-subtitle">Changes recorded across raw ingredients, finished goods, recipe ingredients, and the production queue.</p>
            </div>
        </header>

        <form class="cl-toolbar timeframe" method="get" action="history.php">
            <div class="cl-field date-field">
                <label for="date-from">From</label>
                <input id="date-from" type="date" name="from" value="<?php echo e($fromDate); ?>">
            </div>
            <div class="cl-field date-field">
                <label for="date-to">To</label>
                <input id="date-to" type="date" name="to" value="<?php echo e($toDate); ?>">
            </div>
            <button class="cl-btn cl-btn-secondary" type="submit">Apply dates</button>
            <a class="cl-btn cl-btn-ghost" href="history.php">Clear dates</a>
        </form>

        <?php if ($error !== ''): ?>
            <p class="cl-alert cl-alert-danger" role="alert"><?php echo e($error); ?></p>
        <?php else: ?>
            <section class="cl-card cl-card-flush" aria-label="History entries">
                <div class="cl-table-wrap">
                    <table class="cl-table">
                        <thead>
                            <tr>
                                <th>Timestamp</th>
                                <th>Source</th>
                                <th>ID</th>
                                <th>Implemented</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($history === []): ?>
                                <tr><td colspan="4" class="cl-empty"><strong>No history</strong>No history is recorded for this timeframe.</td></tr>
                            <?php else: ?>
                                <?php foreach ($history as $entry): ?>
                                    <tr>
                                        <td class="cl-muted nowrap"><time datetime="<?php echo e($entry['hist-Timestamp']); ?>"><?php echo e($entry['hist-Timestamp']); ?></time></td>
                                        <td><span class="cl-tag cl-tag-neutral cl-tag-plain"><?php echo e($entry['display-source']); ?></span></td>
                                        <td class="cl-strong"><?php echo e($entry['display-id'] ?? '-'); ?></td>
                                        <td class="history-action"><?php echo e($entry['hist-Action']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <div class="cl-card-footer table-footer">
                    <span>Total records for timeframe: <strong><?php echo number_format($totalEntries); ?></strong></span>
                    <?php if ($totalPages > 1): ?>
                        <nav class="pagination" aria-label="History pages">
                            <a class="cl-btn cl-btn-secondary cl-btn-sm <?php echo $page <= 1 ? 'disabled' : ''; ?>"
                                href="<?php echo e(historyPageUrl($fromDate, $toDate, max(1, $page - 1))); ?>"
                                <?php echo $page <= 1 ? 'aria-disabled="true"' : ''; ?>>Previous</a>
                            <span class="cl-muted">Page <?php echo e($page); ?> of <?php echo e($totalPages); ?></span>
                            <a class="cl-btn cl-btn-secondary cl-btn-sm <?php echo $page >= $totalPages ? 'disabled' : ''; ?>"
                                href="<?php echo e(historyPageUrl($fromDate, $toDate, min($totalPages, $page + 1))); ?>"
                                <?php echo $page >= $totalPages ? 'aria-disabled="true"' : ''; ?>>Next</a>
                        </nav>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>
    </main>
</body>
</html>
