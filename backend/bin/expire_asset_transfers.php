<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use App\Core\Database;
use App\Domains\Assets\AssetTransferRepository;
use App\Domains\Assets\AssetTransferService;

$options = getopt('', ['dry-run', 'limit:']);
$limit = isset($options['limit']) ? (int) $options['limit'] : 100;
if ($limit < 1 || $limit > 1000) {
    fwrite(STDERR, "--limit must be between 1 and 1000.\n");
    exit(2);
}

$repository = new AssetTransferRepository(Database::getConnection());
$candidates = $repository->findDueTemporaryTransfers($limit);
if (isset($options['dry-run'])) {
    echo count($candidates) . " temporary transfer(s) are due for expiry notification.\n";
    foreach ($candidates as $transfer) {
        echo "{$transfer['serial_number']} due {$transfer['due_date']} (transfer #{$transfer['asset_transfer_id']})\n";
    }
    exit(0);
}

$result = (new AssetTransferService($repository))->processDueTransfers($limit);
echo "Processed {$result['processed']} due transfer(s); notified both branches for {$result['notified']}.\n";
if ($result['without_recipients'] !== []) {
    fwrite(STDERR, 'No active AO/BO recipients; expiry will retry for transfer IDs: '
        . implode(', ', $result['without_recipients']) . "\n");
}
