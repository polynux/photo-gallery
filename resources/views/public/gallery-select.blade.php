<x-gallery-access
    title="Ouvrir ma galerie"
    heading="Ouvrir ma galerie"
    intro="Le code et le mot de passe se trouvent dans le message reçu avec vos photos."
    :action="route('public.authenticate-select')"
    :retry-after="$retryAfter ?? null"
    :robots="null"
>
    <div class="field">
        <label for="access-code">Code d’accès</label>
        <div class="code-input">
            <input type="text" id="access-code" name="access_code" value="{{ is_string(old('access_code')) ? old('access_code') : '' }}" maxlength="24"
                autocomplete="username" autocapitalize="characters" spellcheck="false" required
                aria-invalid="{{ ! isset($retryAfter) && ($errors->has('access_code') || session('refused')) ? 'true' : 'false' }}"
                aria-describedby="access-code-error access-notice">
            @for ($box = 0; $box < 8; $box++)
                <span data-code-box aria-hidden="true"></span>
            @endfor
        </div>
        <p class="field-error" id="access-code-error">{{ $errors->first('access_code') }}</p>
    </div>

    <x-slot name="help">
        <p class="help">Message introuvable&nbsp;? <a href="mailto:contact@pinatonphotos.fr">Écrivez-moi</a>, je vous le renvoie.</p>
    </x-slot>
</x-gallery-access>
