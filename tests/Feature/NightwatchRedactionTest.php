<?php

use GuzzleHttp\Psr7\Request as OutgoingRequest;
use GuzzleHttp\Psr7\Response as OutgoingResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Nightwatch\Contracts\Ingest;
use Laravel\Nightwatch\Core;

use function Pest\Laravel\mock;

/** Returns the record exactly as Nightwatch would send it. */
function recordedByNightwatch(Closure $capture): array
{
    $recorded = [];
    $ingest = mock(Ingest::class);
    $ingest->shouldReceive('write', 'writeNow')->andReturnUsing(function (array $record) use (&$recorded): void {
        $recorded = $record;
    });

    $nightwatch = app(Core::class);
    $nightwatch->ingest = $ingest;
    $capture($nightwatch);

    return $recorded;
}

it('records outgoing requests without their query string', function (): void {
    $record = recordedByNightwatch(fn (Core $nightwatch) => $nightwatch->outgoingRequest(
        1.0,
        2.0,
        new OutgoingRequest('GET', 'https://api.steampowered.com/ISteamUser/GetFriendList/v1?key=secret&steamid=76561198000000001'),
        new OutgoingResponse(200),
    ));

    expect($record['url'])->toBe('https://api.steampowered.com/ISteamUser/GetFriendList/v1');
});

it('records incoming requests without query strings and visitor IPs', function (): void {
    $request = Request::create('https://undert.test/auth/callback?openid.sig=secret', 'GET', server: [
        'REMOTE_ADDR'          => '203.0.113.7',
        'HTTP_X_FORWARDED_FOR' => '203.0.113.7',
        'HTTP_X_REAL_IP'       => '203.0.113.7',
        'HTTP_REFERER'         => 'https://undert.test/library?q=private-search',
        'HTTP_USER_AGENT'      => 'Test Browser',
    ]);

    $record = recordedByNightwatch(fn (Core $nightwatch) => $nightwatch->request($request, new Response));

    expect($record['url'])->toBe('https://undert.test/auth/callback')
        ->and($record['ip'])->toBe('')
        ->and($record['headers'])
        ->toContain('Test Browser', 'https://undert.test/library')
        ->not->toContain('203.0.113.7')
        ->not->toContain('private-search')
        ->and($request->headers->get('x-forwarded-for'))->toBe('203.0.113.7');
});

it('records exceptions without SteamIDs', function (): void {
    $record = recordedByNightwatch(function (Core $nightwatch): void {
        $nightwatch->config['enabled'] = true;
        $nightwatch->report(new RuntimeException('Duplicate entry 76561198000000001 for user 42'), handled: true);
    });

    expect($record['message'])->toBe('Duplicate entry [steam-id] for user 42');
});
