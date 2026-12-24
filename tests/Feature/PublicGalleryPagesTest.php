<?php

use App\Models\Photo;
use App\Models\PhotoGallery;
use App\Models\PhotoSection;
use Illuminate\Testing\TestResponse;

function openGalleryPage(PhotoGallery $gallery): TestResponse
{
    return test()->withSession(['authenticated_gallery_' . $gallery->id => true])
        ->get(route('public.gallery', $gallery->access_code))
        ->assertSuccessful();
}

beforeEach(function () {
    config()->set('gallery.generate_thumbnails', false);
});

test('access form asks for the code and the password together', function () {
    $this->get(route('public.select'))
        ->assertSuccessful()
        ->assertSee('action="' . route('public.authenticate-select') . '"', false)
        ->assertSee('name="access_code"', false)
        ->assertSee('name="password"', false)
        ->assertSee('Retour à l’accueil')
        ->assertDontSee('aria-invalid="true"', false);
});

test('access form shows a refusal without telling which field is wrong', function (string $accessCode) {
    PhotoGallery::factory()->create([
        'access_code' => 'KNOWN123',
        'password' => 'secret-password',
    ]);

    $response = $this->from(route('public.select'))
        ->followingRedirects()
        ->post(route('public.authenticate-select'), [
            'access_code' => $accessCode,
            'password' => 'wrong-password',
        ])->assertSuccessful()
        ->assertSee('role="alert">Code ou mot de passe incorrect. Vérifiez les deux, puis réessayez.</p>', false)
        ->assertSee('id="access-code-error"></p>', false)
        ->assertSee('id="password-error"></p>', false)
        ->assertSee('value="' . $accessCode . '"', false)
        ->assertDontSee('wrong-password');

    expect(substr_count($response->getContent(), 'aria-invalid="true"'))->toBe(2);
})->with([
    'unknown code' => 'UNKNOWN1',
    'known code, wrong password' => 'KNOWN123',
]);

test('access form shows the message of an empty field under that field', function () {
    $this->from(route('public.select'))
        ->followingRedirects()
        ->post(route('public.authenticate-select'), ['access_code' => 'KNOWN123'])
        ->assertSuccessful()
        ->assertSee('id="access-code-error"></p>', false)
        ->assertSee('id="password-error">Saisissez le mot de passe reçu avec vos photos.</p>', false)
        ->assertSee('role="alert"></p>', false);
});

test('direct link asks for the password only', function () {
    $gallery = PhotoGallery::factory()->create(['name' => 'Léa <et> Hugo']);

    $this->get(route('public.show', $gallery->access_code))
        ->assertSuccessful()
        ->assertSee('<h1>Léa &lt;et&gt; Hugo</h1>', false)
        ->assertSee('action="' . route('public.authenticate', $gallery->access_code) . '"', false)
        ->assertSee('name="password"', false)
        ->assertDontSee('name="access_code"', false)
        ->assertSee('href="' . route('public.select') . '"', false)
        ->assertSee('Entrer un autre code')
        ->assertSee('noindex, nofollow');
});

test('direct link shows a refused password', function () {
    $gallery = PhotoGallery::factory()->create(['password' => 'secret-password']);

    $this->from(route('public.show', $gallery->access_code))
        ->followingRedirects()
        ->post(route('public.authenticate', $gallery->access_code), ['password' => 'wrong-password'])
        ->assertSuccessful()
        ->assertSee('role="alert">Mot de passe incorrect. Vérifiez les majuscules, puis réessayez.</p>', false)
        ->assertDontSee('wrong-password');
});

test('gallery page shows the title, the description and the photo count', function () {
    $gallery = PhotoGallery::factory()->create([
        'name' => 'Léa et Hugo',
        'description' => 'Un samedi de septembre.',
    ]);
    Photo::factory()->count(3)->forGallery($gallery)->create();

    openGalleryPage($gallery)
        ->assertSeeInOrder(['Autre galerie', '<h1>Léa et Hugo</h1>', 'Un samedi de septembre.', '3 photos'], false)
        ->assertSee('href="' . route('public.select') . '"', false)
        ->assertSee('href="' . route('public.download', $gallery->access_code) . '"', false)
        ->assertSee('id="slideshow-btn"', false)
        ->assertDontSee('class="cover', false)
        ->assertDontSee('id="main-header"', false);
});

test('gallery cover comes after the header and is only cropped in landscape', function (?int $width, ?int $height, string $class) {
    $gallery = PhotoGallery::factory()->create(['name' => 'Léa et Hugo']);
    $cover = Photo::factory()->forGallery($gallery)->create(['width' => $width, 'height' => $height]);
    $gallery->update(['cover_photo_id' => $cover->id]);

    openGalleryPage($gallery)->assertSeeInOrder([
        '<h1>Léa et Hugo</h1>',
        'Tout télécharger',
        '<div class="' . $class . '"',
        route('display.show', ['gallery' => $gallery->id, 'photo' => basename($cover->path)]),
        'class="photo-rows"',
    ], false);
})->with([
    'landscape' => [3000, 2000, 'cover'],
    'unknown dimensions' => [null, null, 'cover'],
    'portrait' => [2000, 3000, 'cover cover-whole'],
    'square' => [2000, 2000, 'cover cover-whole'],
]);

test('gallery sections keep the order of the photographer and leave out empty ones', function () {
    $gallery = PhotoGallery::factory()->create();
    $party = PhotoSection::factory()->for($gallery)->create(['name' => 'Soirée', 'position' => 3]);
    $ceremony = PhotoSection::factory()->for($gallery)->create(['name' => 'Cérémonie', 'position' => 2]);
    [$second, $first] = Photo::factory()->count(2)->forGallery($gallery)->sequence(
        ['position' => 2, 'alt' => 'Les alliances'],
        ['position' => 1, 'alt' => 'La nef'],
    )->create(['photo_section_id' => $ceremony->id]);
    Photo::factory()->forGallery($gallery)->create(['photo_section_id' => $party->id, 'alt' => 'La danse']);
    $emptySection = $gallery->sections()->where('is_default', true)->firstOrFail();

    openGalleryPage($gallery)
        ->assertSeeInOrder([
            'class="section-tabs"', 'Cérémonie', 'Soirée',
            'id="section-' . $ceremony->id . '"', '2 photos', 'cette partie',
            'data-photo-id="' . $first->id . '"', 'data-photo-id="' . $second->id . '"',
            'id="section-' . $party->id . '"', '1 photo', 'cette partie', 'Agrandir : La danse',
        ], false)
        ->assertDontSee('id="section-' . $emptySection->id . '"', false);
});

test('gallery with a single section has no tabs', function () {
    $gallery = PhotoGallery::factory()->create();
    Photo::factory()->forGallery($gallery)->create();

    openGalleryPage($gallery)
        ->assertDontSee('class="section-tabs"', false)
        ->assertDontSee('cette partie');
});

test('gallery page gives the viewer every photo with its files and ratio', function () {
    $gallery = PhotoGallery::factory()->create();
    [$portrait, $unknown] = Photo::factory()->count(2)->forGallery($gallery)->sequence(
        ['position' => 1, 'width' => 2000, 'height' => 3000, 'alt' => '</script>'],
        ['position' => 2, 'alt' => null],
    )->create();

    $state = openGalleryPage($gallery)
        ->assertDontSee('</script>"', false)
        ->viewData('slideshowData');

    $file = fn (Photo $photo): array => ['gallery' => $gallery->id, 'photo' => basename($photo->path)];
    expect($state['sections'])->toHaveCount(1)
        ->and($state['sections'][0]['photos'])->toBe([
            [
                'id' => $portrait->id,
                'src' => route('display.show', $file($portrait)),
                'thumbnail' => route('thumbnails.show', $file($portrait)),
                'original' => route('photos.show', $file($portrait)),
                'ratio' => 0.6667,
                'alt' => '</script>',
            ],
            [
                'id' => $unknown->id,
                'src' => route('display.show', $file($unknown)),
                'thumbnail' => route('thumbnails.show', $file($unknown)),
                'original' => route('photos.show', $file($unknown)),
                'ratio' => 1.5,
                'alt' => 'Photo #' . $unknown->id,
            ],
        ]);
});

test('gallery page shows why a selection could not be downloaded', function () {
    $gallery = PhotoGallery::factory()->create();

    $this->withSession(['authenticated_gallery_' . $gallery->id => true])
        ->followingRedirects()
        ->post(route('public.download-selection', $gallery->access_code), ['photo_ids' => [999999]])
        ->assertSuccessful()
        ->assertSee('role="alert">Aucune photo sélectionnée n&#039;a pu être trouvée dans cette galerie.</p>', false);
});
