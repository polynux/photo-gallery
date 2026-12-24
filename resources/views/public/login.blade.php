<x-gallery-access
    :title="$photoGallery->name"
    :heading="$photoGallery->name"
    intro="Cette galerie est privée. Son mot de passe se trouve dans le message qui contenait ce lien."
    :action="route('public.authenticate', $photoGallery->access_code)"
    :retry-after="$retryAfter ?? null"
>
    <x-slot name="help">
        <p class="help">Mot de passe introuvable&nbsp;? <a href="mailto:contact@pinatonphotos.fr">Écrivez-moi</a>, je vous le renvoie.</p>
        <p class="help">Ce n’est pas votre galerie&nbsp;? <a href="{{ route('public.select') }}">Entrer un autre code</a></p>
    </x-slot>
</x-gallery-access>
