<?php

// Quick start: list services, place an order and check its status.
// Run from the command line:  ESP_API_KEY=your_key php examples/quick-start.php

require __DIR__ . '/../vendor/autoload.php';
// Not using Composer? Require the two files instead:
// require __DIR__ . '/../src/ApiException.php';
// require __DIR__ . '/../src/Client.php';

use Elitesocialpulse\SmmApi\ApiException;
use Elitesocialpulse\SmmApi\Client;

$api = new Client(getenv('ESP_API_KEY') ?: 'YOUR_API_KEY');

try {
    // 1. Your balance
    $balance = $api->balance();
    echo "Balance: {$balance['balance']} {$balance['currency']}\n";

    // 2. Services (IDs can change, so always look them up)
    foreach ($api->services() as $service) {
        echo "{$service['service']}  {$service['name']}  ({$service['rate']} per 1,000)\n";
    }

    // 3. Place an order (uncomment and use a real service ID and public link)
    // $order = $api->add(266, 'https://www.linkedin.com/in/username/', 100);
    // echo "Order ID: {$order['order']}\n";

    // 4. Check an order
    // print_r($api->status($order['order']));
} catch (ApiException $e) {
    echo 'API error: ' . $e->getMessage() . "\n";
}
