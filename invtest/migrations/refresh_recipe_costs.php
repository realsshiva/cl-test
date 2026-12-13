<?php
// Works out the cost of every recipe size (m222-recipe_variant3.recvar-RecCost) from its ingredient
// list and the stock on hand, with the recipe page's own rules (invtest/rmaster.php: FIFO by expiry,
// units converted within weight/volume/count). A size whose ingredients are not all in stock gets
// no cost (NULL), as on the recipe page.
// Run from the command line only:  php invtest/migrations/refresh_recipe_costs.php [recipe Id prefix] [--as-of=YYYY-MM-DD]
// With a prefix (for example CUS-) only those recipes are refreshed and the rest keep their costs.
// --as-of judges expiry on that day instead of today (the sample history ends on 2026-12-09).
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../db.php';

// Use rmaster.php's cost functions as they are, so this never drifts from the recipe page.
$source = (string) file_get_contents(__DIR__ . '/../rmaster.php');
$start = strpos($source, 'function convertToBaseUnit(');
$end = strpos($source, "if (\$_SERVER['REQUEST_METHOD']");
if ($start === false || $end === false || $end < $start) {
    fwrite(STDERR, "Could not find the cost functions in rmaster.php.\n");
    exit(1);
}
eval(substr($source, $start, $end - $start));

$prefix = '%';
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--as-of=(\d{4}-\d{2}-\d{2})$/', $arg, $m)) {
        // CURDATE() in the cost query follows the session timestamp.
        $conn->query("SET timestamp = UNIX_TIMESTAMP('{$m[1]} 12:00:00')");
    } elseif (preg_match('/^[A-Za-z0-9-]+$/', $arg)) {
        $prefix = $arg . '%';
    } else {
        fwrite(STDERR, "Unknown argument: {$arg}\n");
        exit(1);
    }
}
$query = $conn->prepare(
    'SELECT v.`recvar-Id`, r.`rec-Name`, v.`recvar-Type`
     FROM `m222-recipe_variant3` v
     JOIN `m22-recipe_master` r ON r.`rec-Id` = v.`rec-Id`
     WHERE v.`rec-Id` LIKE ?
       AND EXISTS (SELECT 1 FROM `m2222-recipe_ingredient` i WHERE i.`recvar-Id` = v.`recvar-Id`)
     ORDER BY r.`rec-Name`, v.`recvar-Type`'
);
$query->bind_param('s', $prefix);
$query->execute();
$result = $query->get_result();
$costed = 0;
$missing = [];
foreach ($result->fetch_all(MYSQLI_ASSOC) as $row) {
    $cost = refreshVariantCost($conn, (string) $row['recvar-Id']);
    if ($cost === null) {
        $missing[] = $row['rec-Name'] . ' (' . $row['recvar-Type'] . ')';
    } else {
        $costed++;
    }
}
echo "Costed: {$costed}\n";
if ($missing) {
    echo 'No cost (an ingredient is short or expired): ' . implode(', ', $missing) . "\n";
}
