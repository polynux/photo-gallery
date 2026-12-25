<?php

use App\Models\PhotoGallery;

test('client gallery pages ask search engines not to index them', function (string $route) {
    config()->set('gallery.generate_thumbnails', false);
    $gallery = PhotoGallery::factory()->create();

    if ($route === 'public.gallery') {
        $this->withSession(['authenticated_gallery_' . $gallery->id => true]);
    }

    $this->get(route($route, $gallery->access_code))
        ->assertSuccessful()
        ->assertSee('<meta name="robots" content="noindex, nofollow">', escape: false);
})->with(['public.show', 'public.gallery']);

test('the home page stays indexable', function () {
    $this->get(route('home'))
        ->assertSuccessful()
        ->assertSee('<meta name="robots" content="index, follow">', escape: false);
});
