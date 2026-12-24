<?php

/**
 * One practice job, from request to delivered. It rings nobody and moves no money. You need
 * a test key: the company's owner makes one on the courier website, under API.
 *
 *     export WAYSDROP_COURIER_KEY="wsc_test_..."
 *     php examples/courier/practice-job.php              # one drop-off
 *     php examples/courier/practice-job.php three_drops  # three of them
 *
 * In your own project the first line after `use` is `require 'vendor/autoload.php';`.
 */

declare(strict_types=1);

use Waysdrop\Courier\CourierClient;
use Waysdrop\Courier\CourierError;

// From this repository, or from your project's vendor folder.
require is_file(__DIR__ . '/../../vendor/autoload.php')
    ? __DIR__ . '/../../vendor/autoload.php'
    : __DIR__ . '/../../../../autoload.php';

function run(CourierClient $courier, string $scenario): void
{
    $account = $courier->getCourierAccount();
    if ($account['livemode']) {
        throw new RuntimeException('This is a live key. Use a test key here.');
    }
    echo "Hello, {$account['company']['name']}\n";

    // 1. A customer books a delivery. In real life you hear it from `job.requested`.
    $jobId = $courier->createPracticeJob(['scenario' => $scenario])['jobId'];

    // 2. Find the request, and a rider who can take it.
    $request = findRequest($courier, $jobId);
    ['riderId' => $riderId, 'riderName' => $riderName] = $request['offers'][0];
    echo "A request, for {$request['pay']['amountMinor']} {$request['pay']['currency']} (in the smallest unit)\n";

    // 3. Accept it for that rider.
    $status = $courier->acceptJob($jobId, ['riderId' => $riderId])['status'];
    if ($status !== 'ASSIGNED') {
        throw new RuntimeException("Now {$status}: the customer has to pay first.");
    }
    echo "{$riderName} has the job\n";

    // 4. Run it, stop by stop. `nextStopId` is null when the job is over.
    $job = $courier->getJob($jobId);
    while ($job['object'] === 'job' && $job['nextStopId'] !== null) {
        $stop = array_column($job['stops'], null, 'id')[$job['nextStopId']];
        runStop($courier, $job, $stop);
        echo "{$stop['kind']} {$stop['position']} done\n";
        $job = $courier->getJob($jobId);
    }
    echo "The job is {$job['status']}\n";

    // 5. What your webhook address would have received.
    $types = [];
    foreach (array_reverse($courier->listPracticeEvents()['items']) as $event) {
        if ($event['data']['object']['id'] === $jobId) {
            $types[] = $event['type'];
        }
    }
    echo 'Events: ' . implode(', ', $types) . "\n";
}

/** @return array<string, mixed> the request for this job */
function findRequest(CourierClient $courier, string $jobId): array
{
    foreach ($courier->listJobRequests() as $request) {
        if ($request['id'] === $jobId) {
            return $request;
        }
    }
    throw new RuntimeException('The request is gone already. Run this again.');
}

/**
 * @param array<string, mixed> $job
 * @param array<string, mixed> $stop
 */
function runStop(CourierClient $courier, array $job, array $stop): void
{
    $riderId = $job['riderId'];
    // In real life: where the rider's phone says they are.
    $here = ['riderId' => $riderId, 'location' => $job['practice']['standHere']];
    $courier->arriveAtStop($stop['id'], $here);

    if ($stop['kind'] === 'PICKUP' && $stop['codeRequired']) {
        // The rider shows this code, and the sender confirms it. Never log it.
        $courier->getPickupCode($stop['id'], ['riderId' => $riderId]);
        $courier->playPracticeEvent($job['id'], ['event' => 'sender_confirms_pickup']);
        return;
    }
    // At a drop-off the receiver tells the rider their code.
    $code = $stop['codeRequired'] ? ['code' => $job['practice']['dropoffCode']] : [];
    $courier->completeStop($stop['id'], $here + $code);
}

try {
    $courier = new CourierClient(
        getenv('WAYSDROP_COURIER_KEY'),
        getenv('WAYSDROP_COURIER_BASE_URL') ?: null, // leave it unset: only for a test server of your own
    );
    run($courier, $argv[1] ?? 'simple');
} catch (CourierError $error) {
    fwrite(STDERR, "{$error->operation}: {$error->getMessage()} ({$error->errorCode})\n");
    fwrite(STDERR, "{$error->nextStep}\n");
    fwrite(STDERR, "For support: {$error->correlationId}\n");
    exit(1);
}
