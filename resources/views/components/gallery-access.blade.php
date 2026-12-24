@php
    $refused = ! $retryAfter && session('refused');
    $waitMinutes = (int) ceil($retryAfter / 60);
@endphp

<x-gallery-layout :title="$title" :robots="$robots">
    <x-slot name="head">
        @vite('resources/js/gallery-access.js')
    </x-slot>

    <main class="access">
        {{-- Photo by Adrian Ordonez, Unsplash License (cropped):
             https://unsplash.com/photos/a-close-up-of-two-people-holding-hands-VqGJD-cEASA --}}
        <picture>
            <source media="(max-width: 900px)" srcset="{{ asset('img/mains-bande.webp') }}" width="1200" height="760">
            <img src="{{ asset('img/mains.webp') }}" width="1600" height="1700" alt="" fetchpriority="high">
        </picture>

        <div class="access-side">
            <div class="site-bar">
                <a class="brand" href="{{ route('home') }}">Pinaton Photographie</a>
                <a class="site-link" href="{{ route('home') }}">Retour à l’accueil</a>
            </div>

            <form action="{{ $action }}" method="POST" data-access-form @if ($retryAfter) data-retry-after="{{ $retryAfter }}" @endif>
                @csrf

                <h1>{{ $heading }}</h1>
                <p class="access-intro">{{ $intro }}</p>
                <p class="notice" id="access-notice" role="alert">@if ($retryAfter)Trop d’essais. Réessayez dans {{ $waitMinutes }} minute{{ $waitMinutes > 1 ? 's' : '' }}.@elseif ($refused){{ $errors->first('password') }}@endif</p>

                {{ $slot }}

                <div class="field">
                    <label for="password">Mot de passe</label>
                    <div class="password-input">
                        <input type="password" id="password" name="password" maxlength="255" autocomplete="current-password"
                            required aria-invalid="{{ ! $retryAfter && $errors->has('password') ? 'true' : 'false' }}" aria-describedby="password-error access-notice">
                        <button type="button" data-toggle-password aria-pressed="false" aria-controls="password">Afficher</button>
                    </div>
                    <p class="field-error" id="password-error">{{ $refused || $retryAfter ? '' : $errors->first('password') }}</p>
                </div>

                <button type="submit" class="btn" @disabled($retryAfter)>Ouvrir la galerie</button>

                {{ $help }}
            </form>
        </div>
    </main>
</x-gallery-layout>
