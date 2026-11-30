<?php

// Offline tests with a fake transport (no real API requests).
// Run: php tests/run.php

require __DIR__ . '/../src/ApiException.php';
require __DIR__ . '/../src/Client.php';

use Elitesocialpulse\SmmApi\ApiException;
use Elitesocialpulse\SmmApi\Client;

$failures = 0;
function check(bool $ok, string $name): void
{
    global $failures;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n";
    if (!$ok) {
        $failures++;
    }
}

$last = null;
$reply = '{}';
$fake = function (string $url, array $fields, int $timeout) use (&$last, &$reply): string {
    $last = ['url' => $url, 'fields' => $fields, 'timeout' => $timeout];
    return $reply;
};

$api = new Client('k123', Client::DEFAULT_ENDPOINT, 30, $fake);

$reply = '{"balance":"100.84292","currency":"USD"}';
$r = $api->balance();
check($last['fields'] === ['key' => 'k123', 'action' => 'balance'], 'balance sends key and action');
check($r['currency'] === 'USD', 'balance decodes JSON');
check($last['url'] === 'https://elitesocialpulse.com/api/v2', 'default endpoint');

$reply = '{"order":23501}';
$r = $api->add(266, 'https://www.linkedin.com/in/x/', 100, ['runs' => 10, 'interval' => 60]);
check($last['fields'] === ['key' => 'k123', 'action' => 'add', 'service' => 266, 'link' => 'https://www.linkedin.com/in/x/', 'quantity' => 100, 'runs' => 10, 'interval' => 60], 'add with drip-feed fields');
check($r['order'] === 23501, 'add returns order');

$api->add(5, 'https://x', null, ['comments' => "a\nb"]);
check(!array_key_exists('quantity', $last['fields']) && $last['fields']['comments'] === "a\nb", 'add without quantity');

$reply = '{"1":{"status":"Partial"},"10":{"error":"Incorrect order ID"}}';
$r = $api->multiStatus([1, 10]);
check($last['fields']['orders'] === '1,10' && $last['fields']['action'] === 'status', 'multiStatus joins IDs');
check(isset($r['10']['error']), 'multiStatus keeps per-item errors');

$api->refillStatus(7);
check($last['fields'] === ['key' => 'k123', 'action' => 'refill_status', 'refill' => 7], 'refillStatus fields');
$api->multiRefillStatus([1, 2]);
check($last['fields']['refills'] === '1,2', 'multiRefillStatus fields');
$api->cancel([9, 2]);
check($last['fields']['action'] === 'cancel' && $last['fields']['orders'] === '9,2', 'cancel fields');
$api->refill(3);
check($last['fields']['order'] === 3 && $last['fields']['action'] === 'refill', 'refill fields');
$api->multiRefill([3, 4]);
check($last['fields']['orders'] === '3,4', 'multiRefill fields');

$reply = '{"error":"Incorrect order ID"}';
try {
    $api->status(99);
    check(false, 'status throws on error');
} catch (ApiException $e) {
    check($e->getMessage() === 'Incorrect order ID', 'status throws on error');
}

$reply = '<html>oops</html>';
try {
    $api->services();
    check(false, 'invalid JSON throws');
} catch (ApiException $e) {
    check(true, 'invalid JSON throws');
}

try {
    $api->multiStatus(range(1, 101));
    check(false, 'more than 100 IDs rejected');
} catch (InvalidArgumentException $e) {
    check(true, 'more than 100 IDs rejected');
}

try {
    new Client('  ');
    check(false, 'empty key rejected');
} catch (InvalidArgumentException $e) {
    check(true, 'empty key rejected');
}

echo $failures === 0 ? "\nAll tests passed.\n" : "\n$failures test(s) failed.\n";
exit($failures === 0 ? 0 : 1);
