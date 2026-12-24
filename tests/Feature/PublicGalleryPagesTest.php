<?php

use App\Models\PhotoGallery;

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
