<?php

use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\travelTo;

it('shows the legal pages to guests and signed-in users', function (string $routeName, string $heading): void {
    get(route($routeName))->assertOk()->assertSee('<h1>'.$heading.'</h1>', false)->assertSee('Sign in');

    actingAs(User::factory()->create())->get(route($routeName))
        ->assertOk()
        ->assertSee('<h1>'.$heading.'</h1>', false)
        ->assertSee('Logout');
})->with([
    ['legal-notice', 'Legal Notice (Impressum)'],
    ['privacy-policy', 'Privacy Policy'],
]);

it('shows the legal links and the Steam disclaimer in the footer', function (): void {
    $disclaimer = 'undert is not affiliated with or endorsed by Valve or Steam.';

    get(route('login'))
        ->assertOk()
        ->assertSee(route('legal-notice'))
        ->assertSee(route('privacy-policy'))
        ->assertSeeText($disclaimer);

    actingAs(User::factory()->create())->get(route('dashboard'))
        ->assertOk()
        ->assertSee(route('legal-notice'))
        ->assertSee(route('privacy-policy'))
        ->assertSeeText($disclaimer);
});

it('keeps email addresses out of the page source', function (string $routeName): void {
    $source = get(route($routeName))->assertOk()->getContent();

    expect(preg_match('/[\w.+-]+@[\w-]+\.\w+/', html_entity_decode(strip_tags($source, '<span>'))))->toBe(0)
        ->and($source)->not->toContain('mailto:')
        ->and($source)->toContain('data-contact="'.base64_encode('undert@jkniest.de').'"');
})->with(['legal-notice', 'privacy-policy']);

it('keeps the copyright years up to date', function (string $date, string $notice): void {
    travelTo($date);

    get(route('login'))->assertOk()->assertSeeText($notice);
})->with([
    'first year'  => ['2026-12-31 12:00:00', 'Copyright © 2026 Jordan Kniest'],
    'later years' => ['2028-01-01 12:00:00', 'Copyright © 2026 - 2028 Jordan Kniest'],
]);
