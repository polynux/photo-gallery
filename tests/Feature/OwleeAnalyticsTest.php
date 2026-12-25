<?php

use App\Models\PhotoGallery;
use Illuminate\Testing\TestResponse;

const OWLEE_TAG = '<script defer src="https://status.polynux.dev/data.js" data-site="pub_test"></script>';

beforeEach(function () {
    config()->set('gallery.generate_thumbnails', false);
    config()->set('services.owlee.site_id', 'pub_test');

    // Migrate first: the lazy migration would ask for confirmation in production.
    PhotoGallery::query()->count();
    app()->detectEnvironment(fn (): string => 'production');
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
