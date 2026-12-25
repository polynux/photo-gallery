<?php

use App\Models\PhotoGallery;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Testing\TestResponse;

const OWLEE_TAG = '<script defer src="https://status.polynux.dev/data.js" data-site="pub_test"></script>';

beforeEach(function () {
    config()->set('gallery.generate_thumbnails', false);
    config()->set('services.owlee.site_id', 'pub_test');

    // Migrate first: the lazy migration would ask for confirmation in production.
    PhotoGallery::query()->count();
    app()->detectEnvironment(fn (): string => 'production');

    // Only skipped by itself in the testing environment.
    $this->withoutMiddleware(PreventRequestForgery::class);
});

test('public pages load the owlee tracker in production', function (string $route) {
    $this->get(route($route))->assertSuccessful()->assertSee(OWLEE_TAG, escape: false);
})->with(['home', 'public.select']);

test('the tracker is not loaded without a site id', function (string $route) {
    config()->set('services.owlee.site_id', null);

    $this->get(route($route))->assertSuccessful()->assertDontSee('data-site');
})->with(['home', 'public.select']);

test('the tracker is not loaded outside production', function (string $route) {
    app()->detectEnvironment(fn (): string => 'local');

    $this->get(route($route))->assertSuccessful()->assertDontSee('data-site');
})->with(['home', 'public.select']);

/**
 * @return array<string, ?string>
 */
function maskedPageview(TestResponse $response): array
{
    $response->assertSuccessful()->assertDontSee('data-site');
    preg_match('/data-pageview="([^"]+)"/', $response->getContent(), $matches);

    return json_decode(html_entity_decode($matches[1]), associative: true);
}

test('gallery pages report the gallery id instead of its access code and name', function (string $route) {
    $gallery = PhotoGallery::factory()->create(['access_code' => 'ACCESS12']);

    if ($route === 'public.gallery') {
        $this->withSession(['authenticated_gallery_' . $gallery->id => true]);
    }

    $response = $this->get(route($route, 'access12'), ['referer' => url('/gallery/ACCESS12')]);

    expect(maskedPageview($response))->toBe([
        'site' => 'pub_test',
        'url' => route($route, $gallery->id),
        'title' => 'Galerie #' . $gallery->id,
        'referrer' => route('public.select'),
    ]);
})->with(['public.show', 'public.gallery']);

test('a referrer holding an access code is masked', function (string $route) {
    $response = $this->get(route($route), ['referer' => url('/gallery/ACCESS12/photos')]);

    expect(maskedPageview($response))->toBe([
        'site' => 'pub_test',
        'url' => route($route),
        'title' => null,
        'referrer' => route('public.select'),
    ]);
})->with(['home', 'public.select']);

/**
 * @return array{name: string, data: array<string, ?int>}|null
 */
function pageEvent(TestResponse $response): ?array
{
    $response->assertSuccessful();

    return preg_match('/data-event="([^"]+)"/', $response->getContent(), $matches) === 1
        ? json_decode(html_entity_decode($matches[1]), associative: true)
        : null;
}

test('a successful gallery login is reported once', function () {
    $gallery = PhotoGallery::factory()->create(['access_code' => 'ACCESS12', 'password' => 'secret-password']);

    $response = $this->followingRedirects()
        ->post(route('public.authenticate-select'), ['access_code' => 'ACCESS12', 'password' => 'secret-password']);

    expect(pageEvent($response))->toBe(['name' => 'gallery_opened', 'data' => ['gallery' => $gallery->id]])
        ->and(pageEvent($this->get(route('public.gallery', 'ACCESS12'))))->toBeNull();
});

test('a failed gallery login reports its reason and never what was typed', function (array $input, string $event, bool $knownGallery) {
    $gallery = PhotoGallery::factory()->create(['access_code' => 'ACCESS12', 'password' => 'secret-password']);

    $response = $this->from(route('public.select'))
        ->followingRedirects()
        ->post(route('public.authenticate-select'), $input);

    expect(pageEvent($response))->toBe(['name' => $event, 'data' => ['gallery' => $knownGallery ? $gallery->id : null]]);
})->with([
    'unknown code' => [['access_code' => 'UNKNOWN1', 'password' => 'typed-password'], 'login_wrong_code', false],
    'wrong password' => [['access_code' => 'ACCESS12', 'password' => 'typed-password'], 'login_wrong_password', true],
]);

test('a wrong password on a gallery link reports the gallery', function () {
    $gallery = PhotoGallery::factory()->create(['access_code' => 'ACCESS12', 'password' => 'secret-password']);

    $response = $this->from(route('public.show', 'ACCESS12'))
        ->followingRedirects()
        ->post(route('public.authenticate', 'ACCESS12'), ['password' => 'typed-password']);

    expect(pageEvent($response))->toBe(['name' => 'login_wrong_password', 'data' => ['gallery' => $gallery->id]]);
});

test('logged-in admins are not tracked', function () {
    $gallery = PhotoGallery::factory()->create();
    $this->actingAs(User::factory()->create());

    foreach ([route('home'), route('public.select'), route('public.gallery', $gallery->access_code)] as $url) {
        $this->get($url)->assertSuccessful()->assertDontSee('data-site')->assertDontSee('data-pageview');
    }
});

test('contact links and gallery downloads are tagged with their event', function () {
    $gallery = PhotoGallery::factory()->create();

    $this->get(route('home'))->assertSuccessful()->assertSeeInOrder([
        'contact_email', 'contact_phone', 'contact_facebook', 'contact_instagram',
    ]);

    $this->withSession(['authenticated_gallery_' . $gallery->id => true])
        ->get(route('public.gallery', $gallery->access_code))
        ->assertSuccessful()
        ->assertSeeInOrder([
            'data-owlee-event="download_all" data-owlee-data="' . e(json_encode(['gallery' => $gallery->id])) . '"',
            'data-owlee-event="download_selection" data-owlee-data="' . e(json_encode(['gallery' => $gallery->id])) . '"',
        ], escape: false);
});
