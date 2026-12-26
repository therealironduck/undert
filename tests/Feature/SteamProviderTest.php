<?php

use App\Steam\SteamProvider;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\Request;
use Laravel\Socialite\Facades\Socialite;

/** Returns the request with which Steam sends a player back after signing in. */
function steamCallbackRequest(): Request
{
    $claimedId = 'https://steamcommunity.com/openid/id/76561198000000001';

    return Request::create('/auth/callback', 'GET', [
        'openid.ns'             => 'http://specs.openid.net/auth/2.0',
        'openid.mode'           => 'id_res',
        'openid.op_endpoint'    => 'https://steamcommunity.com/openid/login',
        'openid.claimed_id'     => $claimedId,
        'openid.identity'       => $claimedId,
        'openid.return_to'      => url('/auth/callback'),
        'openid.response_nonce' => gmdate('Y-m-d\TH:i:s\Z').'nonce',
        'openid.assoc_handle'   => '1234567890',
        'openid.signed'         => 'signed,op_endpoint,claimed_id,identity,return_to,response_nonce,assoc_handle',
        'openid.sig'            => 'signature',
    ]);
}

it('fetches the Steam profile over HTTPS without the API key in the URL', function (): void {
    config()->set('services.steam.client_secret', 'test-api-key');
    $sentRequests = [];
    $handler = HandlerStack::create(new MockHandler([
        new Response(200, [], "ns:http://specs.openid.net/auth/2.0\nis_valid:true\n"),
        new Response(200, [], json_encode(['response' => ['players' => [[
            'steamid'      => '76561198000000001',
            'personaname'  => 'Uru Puru',
            'avatarmedium' => 'https://example.com/avatar.jpg',
        ]]]])),
    ]));
    $handler->push(Middleware::history($sentRequests));

    $provider = Socialite::driver('steam');
    expect($provider)->toBeInstanceOf(SteamProvider::class);

    $steamUser = $provider
        ->setHttpClient(new Client(['handler' => $handler]))
        ->setRequest(steamCallbackRequest())
        ->user();

    $profileRequest = $sentRequests[1]['request'];
    expect($steamUser->nickname)->toBe('Uru Puru')
        ->and((string) $profileRequest->getUri())->toBe('https://api.steampowered.com/ISteamUser/GetPlayerSummaries/v2?steamids=76561198000000001')
        ->and($profileRequest->getHeaderLine('x-webapi-key'))->toBe('test-api-key');
});

it('stops the sign-in when the Steam API key is missing', function (): void {
    config()->set('services.steam.client_secret', '');
    $handler = new MockHandler([new Response(200, [], "ns:http://specs.openid.net/auth/2.0\nis_valid:true\n")]);

    $provider = Socialite::driver('steam')
        ->setHttpClient(new Client(['handler' => HandlerStack::create($handler)]))
        ->setRequest(steamCallbackRequest());

    expect(fn () => $provider->user())->toThrow(RuntimeException::class, 'The Steam API key has not been specified.');
});
