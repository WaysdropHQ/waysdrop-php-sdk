<?php

// A small stand-in for practice mode, which refuses a step out of order. The config is
// `['examples' => [operation => data], 'drops' => number of drop-offs]`.

declare(strict_types=1);

return static function (array $request, int $index, array $config): array {
    static $state = ['taken' => false, 'arrived' => false, 'next' => 0];

    $examples = $config['examples'];
    $jobId = $examples['createPracticeJob']['jobId'];
    $riderId = $examples['listJobRequests']['items'][0]['offers'][0]['riderId'];
    $stops = [];
    for ($i = 0; $i <= $config['drops']; $i++) {
        $stops[] = ['id' => "stop-{$i}", 'kind' => $i === 0 ? 'PICKUP' : 'DROPOFF', 'position' => $i + 1, 'codeRequired' => true] + $examples['getJob']['stops'][0];
    }
    $place = ['lat' => 6 + $state['next'] / 10, 'lon' => 3.5];
    $stop = $stops[$state['next']] ?? null;

    $ok = static fn (mixed $data, int $status = 200): array => ['status' => $status, 'body' => ['success' => true, 'message' => 'OK', 'data' => $data]];
    $refuse = static fn (int $status, string $code): array => ['status' => $status, 'body' => [
        'statusCode' => $status,
        'correlationId' => '0f9a6c1e-7b8d-4c2a-9e51-3d2f1a7b6c90',
        'message' => "Words about {$code}.",
        'details' => ['code' => $code, 'nextStep' => "What to do about {$code}."],
    ]];
    $finish = static function () use (&$state, $ok): array {
        $state['next']++;
        $state['arrived'] = false;
        return $ok(new stdClass());
    };
    $job = static function () use ($examples, $jobId, $riderId, $stops, $stop, $place, &$state): array {
        return [
            'id' => $jobId,
            'riderId' => $riderId,
            'status' => $stop === null ? 'DELIVERED' : 'IN_TRANSIT',
            'nextStopId' => $stop['id'] ?? null,
            'stops' => $stops,
            'practice' => ['dropoffCode' => '0482', 'standHere' => $place] + $examples['listJobRequests']['items'][0]['practice'],
        ] + $examples['getJob'];
    };

    $json = json_decode($request['body'], true);
    $here = ($json['riderId'] ?? null) === $riderId && ($json['location'] ?? null) == $place;
    $at = static fn (string $action): string => 'POST /stops/' . ($stop['id'] ?? '-') . "/{$action}";
    $call = $request['method'] . ' ' . str_replace(['/api/courier', $jobId], ['', '{job}'], $request['path']);

    if ($request['headers']['api-key'] !== 'wsc_test_' . str_repeat('ab12', 16)) {
        return $refuse(401, 'API_KEY_REVOKED');
    }
    switch ($call) {
        case 'GET /me':
            return $ok($examples['getCourierAccount']);
        case 'POST /practice/jobs':
            return $ok($examples['createPracticeJob'], 201);
        case 'GET /jobs/requests':
            return $ok($examples['listJobRequests']);
        case 'POST /jobs/{job}/accept':
            $state['taken'] = $json['riderId'] === $riderId;
            return $ok(['status' => 'ASSIGNED', 'payBy' => null, 'job' => null]);
        case 'GET /jobs/{job}':
            return $ok($state['taken'] ? $job() : ['object' => 'job_request'] + $examples['listJobRequests']['items'][0]);
        case $at('arrive'):
            $state['arrived'] = $here;
            return $here ? $ok(new stdClass()) : $refuse(422, 'TOO_FAR_FROM_STOP');
        case 'GET /stops/' . ($stop['id'] ?? '-') . '/pickup-code':
            return $state['arrived'] ? $ok($examples['getPickupCode']) : $refuse(409, 'STOP_TRANSITION_CONFLICT');
        case 'POST /practice/jobs/{job}/events':
            return $state['arrived'] && $state['next'] === 0 && $json['event'] === 'sender_confirms_pickup' ? $finish() : $refuse(409, 'STOP_TRANSITION_CONFLICT');
        case $at('complete'):
            return $state['arrived'] && $here && $state['next'] > 0 && ($json['code'] ?? null) === '0482' ? $finish() : $refuse(409, 'STOP_TRANSITION_CONFLICT');
        case 'GET /practice/events':
            return $ok($examples['listPracticeEvents']);
        default:
            return $refuse(404, 'NOT_FOUND');
    }
};
