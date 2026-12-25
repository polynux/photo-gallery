<?php

use App\Models\PhotoGallery;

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

test('pages with an access code in their url never load the tracker', function (string $route) {
    $gallery = PhotoGallery::factory()->create(['access_code' => 'ACCESS12']);

    if ($route === 'public.gallery') {
        $this->withSession(['authenticated_gallery_' . $gallery->id => true]);
    }

    $this->get(route($route, $gallery->access_code))->assertSuccessful()->assertDontSee('data-site');
})->with(['public.show', 'public.gallery']);

test('the tracker is not loaded when the referrer holds an access code', function (string $route) {
    $this->get(route($route), ['referer' => url('/gallery/ACCESS12/photos')])
        ->assertSuccessful()
        ->assertDontSee('data-site');
})->with(['home', 'public.select']);

test('the tracker comes before plausible so an unreachable plausible cannot delay it', function () {
    config()->set('plausible.tracking_domain', 'plausible.test');

    $this->get(route('home'))->assertSeeInOrder(['data-site="pub_test"', 'data-domain="plausible.test"'], escape: false);
});
