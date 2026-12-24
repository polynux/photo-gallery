<?php

use App\Models\Photo;
use App\Models\PhotoGallery;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    config()->set('gallery.generate_thumbnails', false);
});

test('customers can authenticate with a plaintext gallery password', function () {
    $gallery = PhotoGallery::factory()->create([
        'access_code' => 'ACCESS12',
        'password' => 'secret-password',
    ]);

    $this->post(route('public.authenticate', $gallery->access_code), [
        'password' => 'secret-password',
    ])->assertRedirect(route('public.gallery', $gallery->access_code))
        ->assertSessionHas('authenticated_gallery_' . $gallery->id, true);

    expect($gallery->refresh()->password)->toBe('secret-password');
});

test('gallery selection rejects an invalid password', function () {
    $gallery = PhotoGallery::factory()->create([
        'access_code' => 'ACCESS34',
        'password' => 'secret-password',
    ]);

    $this->from(route('public.select'))
        ->post(route('public.authenticate-select'), [
            'access_code' => $gallery->access_code,
            'password' => 'wrong-password',
        ])->assertRedirect(route('public.select'))
        ->assertSessionHasErrors('password');
});

test('gallery selection refuses an unknown code and a wrong password with the same message', function (string $accessCode) {
    PhotoGallery::factory()->create([
        'access_code' => 'KNOWN123',
        'password' => 'secret-password',
    ]);

    $this->from(route('public.select'))
        ->post(route('public.authenticate-select'), [
            'access_code' => $accessCode,
            'password' => 'wrong-password',
        ])->assertRedirect(route('public.select'))
        ->assertSessionHasErrors(['password' => 'Code ou mot de passe incorrect. Vérifiez les deux, puis réessayez.'])
        ->assertSessionDoesntHaveErrors('access_code')
        ->assertSessionHasInput('access_code', $accessCode)
        ->assertSessionMissingInput('password');
})->with([
    'unknown code' => 'UNKNOWN1',
    'known code, wrong password' => 'KNOWN123',
]);

test('gallery selection accepts lowercase access code and authenticates', function () {
    $gallery = PhotoGallery::factory()->create([
        'access_code' => 'SELECT12',
        'password' => 'secret-password',
    ]);

    $this->post(route('public.authenticate-select'), [
        'access_code' => 'select12',
        'password' => 'secret-password',
    ])->assertRedirect(route('public.gallery', $gallery->access_code))
        ->assertSessionHas('authenticated_gallery_' . $gallery->id, true);
});

test('gallery authentication is throttled after repeated failed attempts', function () {
    $gallery = PhotoGallery::factory()->create([
        'access_code' => 'ACCESS56',
        'password' => 'secret-password',
    ]);

    foreach (range(1, 5) as $attempt) {
        $this->post(route('public.authenticate', $gallery->access_code), [
            'password' => 'wrong-password',
        ])->assertRedirect();
    }

    $this->post(route('public.authenticate', $gallery->access_code), [
        'password' => 'wrong-password',
    ])->assertTooManyRequests();
});

test('attempts on different access codes share one limit per ip address', function () {
    config()->set('gallery.login_rate_limit_per_ip', 3);
    $gallery = PhotoGallery::factory()->create([
        'access_code' => 'IPLIMIT1',
        'password' => 'secret-password',
    ]);

    foreach (['GUESS001', 'GUESS002'] as $accessCode) {
        $this->post(route('public.authenticate-select'), [
            'access_code' => $accessCode,
            'password' => 'wrong-password',
        ])->assertRedirect();
    }

    $this->post(route('public.authenticate', $gallery->access_code), [
        'password' => 'wrong-password',
    ])->assertRedirect();

    $this->post(route('public.authenticate-select'), [
        'access_code' => 'GUESS003',
        'password' => 'wrong-password',
    ])->assertTooManyRequests();

    $this->post(route('public.authenticate', $gallery->access_code), [
        'password' => 'secret-password',
    ])->assertTooManyRequests()
        ->assertSessionMissing('authenticated_gallery_' . $gallery->id);

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
        ->post(route('public.authenticate', $gallery->access_code), [
            'password' => 'secret-password',
        ])->assertRedirect(route('public.gallery', $gallery->access_code));
});

test('the limit per ip address leaves room for several galleries by default', function () {
    expect(config('gallery.login_rate_limit_per_ip'))->toBeGreaterThan(config('gallery.login_rate_limit'));
});

test('a rate limited access form says how long to wait and keeps the code', function () {
    $this->freezeSecond();
    config()->set('gallery.login_rate_limit', 1);
    $attempt = ['access_code' => 'LIMITED1', 'password' => 'wrong-password'];

    $this->post(route('public.authenticate-select'), $attempt)->assertRedirect();
    $this->travel(15)->seconds();

    $this->post(route('public.authenticate-select'), $attempt)
        ->assertTooManyRequests()
        ->assertHeader('Retry-After', 45)
        ->assertViewIs('public.gallery-select')
        ->assertSee('role="alert">Trop d’essais. Réessayez dans 1 minute.</p>', false)
        ->assertSee('data-retry-after="45"', false)
        ->assertSee('<button type="submit" class="btn">', false)
        ->assertSee('value="LIMITED1"', false)
        ->assertDontSee('aria-invalid="true"', false)
        ->assertDontSee('wrong-password');
});

test('a rate limited direct link stays on its password page', function () {
    config()->set('gallery.login_rate_limit', 1);
    $gallery = PhotoGallery::factory()->create(['name' => 'Léa et Hugo']);
    $attempt = ['password' => 'wrong-password'];

    $this->post(route('public.authenticate', $gallery->access_code), $attempt)->assertRedirect();

    $this->post(route('public.authenticate', $gallery->access_code), $attempt)
        ->assertTooManyRequests()
        ->assertViewIs('public.login')
        ->assertSee('Léa et Hugo')
        ->assertSee('Trop d’essais. Réessayez dans 1 minute.')
        ->assertSee('<button type="submit" class="btn">', false)
        ->assertDontSee('wrong-password');
});

test('the address limit shows the same rate limited form', function () {
    config()->set('gallery.login_rate_limit_per_ip', 1);

    $this->post(route('public.authenticate-select'), ['access_code' => 'GUESS001', 'password' => 'wrong-password'])
        ->assertRedirect();

    $this->post(route('public.authenticate-select'), ['access_code' => 'GUESS002', 'password' => 'wrong-password'])
        ->assertTooManyRequests()
        ->assertSee('Trop d’essais. Réessayez dans 1 minute.');
});

test('a rate limited direct link to an unknown code falls back to the access form', function () {
    config()->set('gallery.login_rate_limit_per_ip', 1);

    $this->post(route('public.authenticate-select'), ['access_code' => 'GUESS001', 'password' => 'wrong-password'])
        ->assertRedirect();

    $this->post(route('public.authenticate', 'NOPE0000'), ['password' => 'wrong-password'])
        ->assertTooManyRequests()
        ->assertViewIs('public.gallery-select');
});

test('gallery selection refuses an access code sent as an array', function () {
    $this->from(route('public.select'))
        ->post(route('public.authenticate-select'), ['access_code' => ['ACCESS12'], 'password' => 'wrong-password'])
        ->assertRedirect(route('public.select'))
        ->assertSessionHasErrors(['access_code' => 'Code ou mot de passe incorrect. Vérifiez les deux, puis réessayez.']);

    $this->get(route('public.select'))->assertOk();
});

test('a rate limited access form survives an access code sent as an array', function () {
    config()->set('gallery.login_rate_limit_per_ip', 1);
    $attempt = ['access_code' => ['ACCESS12'], 'password' => 'wrong-password'];

    $this->post(route('public.authenticate-select'), $attempt)->assertRedirect();

    $this->post(route('public.authenticate-select'), $attempt)
        ->assertTooManyRequests()
        ->assertViewIs('public.gallery-select');
});

test('look-alike spellings of an access code share its rate limit', function () {
    config()->set('gallery.login_rate_limit', 1);
    PhotoGallery::factory()->create(['access_code' => 'ACCESS12']);

    $this->post(route('public.authenticate-select'), ['access_code' => 'ACCESS12', 'password' => 'wrong-password'])
        ->assertRedirect();

    $this->post(route('public.authenticate-select'), ['access_code' => 'acceſſ12', 'password' => 'wrong-password'])
        ->assertTooManyRequests();
});

test('an overlong password is refused in french on both forms', function () {
    $gallery = PhotoGallery::factory()->create();
    $password = str_repeat('x', 256);

    $this->from(route('public.select'))
        ->post(route('public.authenticate-select'), ['access_code' => $gallery->access_code, 'password' => $password])
        ->assertSessionHasErrors(['password' => 'Code ou mot de passe incorrect. Vérifiez les deux, puis réessayez.']);

    $this->from(route('public.show', $gallery->access_code))
        ->post(route('public.authenticate', $gallery->access_code), ['password' => $password])
        ->assertSessionHasErrors(['password' => 'Mot de passe incorrect. Vérifiez les majuscules, puis réessayez.']);
});

test('gallery selection refuses an overlong access code', function () {
    $this->from(route('public.select'))
        ->post(route('public.authenticate-select'), ['access_code' => str_repeat('A', 25), 'password' => 'wrong-password'])
        ->assertRedirect(route('public.select'))
        ->assertSessionHasErrors(['access_code' => 'Code ou mot de passe incorrect. Vérifiez les deux, puis réessayez.']);
});

test('authenticated customers can access their gallery page', function () {
    $gallery = PhotoGallery::factory()->create([
        'access_code' => 'ACCESS78',
    ]);

    $response = $this->withSession([
        sprintf('authenticated_gallery_%d', $gallery->id) => true,
    ])->get(route('public.gallery', $gallery->access_code));

    $response->assertSuccessful()
        ->assertSee('id="selection-bar"', false)
        ->assertSee('id="select-all-btn"', false)
        ->assertSee('id="deselect-all-btn"', false)
        ->assertSee('id="selection-download-form"', false)
        ->assertSee('id="selection-download-btn"', false)
        ->assertSee(route('public.download-selection', $gallery->access_code), false);
});

test('authenticated admin can view any gallery without password', function () {
    $gallery = PhotoGallery::factory()->create([
        'access_code' => 'ADMINVW1',
    ]);

    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(User::factory()->create(['email' => 'admin@example.com']));

    // Login page redirects straight to the gallery
    $this->get(route('public.show', $gallery->access_code))
        ->assertRedirect(route('public.gallery', $gallery->access_code));

    // Gallery page is viewable without a customer session
    $this->get(route('public.gallery', $gallery->access_code))
        ->assertSuccessful();

    // Download streams without a customer session
    $this->get(route('public.download', $gallery->access_code))
        ->assertSuccessful();
});

test('authenticated admin can view photos without customer session', function () {
    Storage::fake('photo');
    $gallery = PhotoGallery::factory()->create([
        'access_code' => 'ADMINVW2',
    ]);
    $section = $gallery->sections()->where('is_default', true)->firstOrFail();
    Storage::disk('photo')->put($gallery->id . '/pic.jpg', 'content');
    Photo::create([
        'photo_gallery_id' => $gallery->id,
        'photo_section_id' => $section->id,
        'path' => $gallery->id . '/pic.jpg',
        'position' => 1,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(User::factory()->create(['email' => 'admin@example.com']));

    // File paths are prefixed by gallery ID, so the URL uses the ID
    // (Storage disk URLs generate /photos/{galleryId}/{file})
    $this->get(route('photos.show', [$gallery->id, 'pic.jpg']))
        ->assertSuccessful();
});

test('guest without session still needs the password', function () {
    $gallery = PhotoGallery::factory()->create([
        'access_code' => 'NOBYPASS',
    ]);

    $this->get(route('public.show', $gallery->access_code))
        ->assertSuccessful()
        ->assertSee('Mot de passe');

    $this->get(route('public.gallery', $gallery->access_code))
        ->assertRedirect(route('public.show', $gallery->access_code));

    $this->get(route('public.download', $gallery->access_code))
        ->assertRedirect(route('public.show', $gallery->access_code));
});
