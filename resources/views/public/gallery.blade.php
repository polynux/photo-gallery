<x-gallery-layout :title="$photoGallery->name">
    <x-slot name="head">
        @vite('resources/js/gallery.js')
        @production
            <x-plausible::tracking extensions="outbound-links, file-downloads" />
        @endproduction
    </x-slot>

    <script type="application/json" data-gallery-state>{!! json_encode($slideshowData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>

    @php
        $cover = $photoGallery->coverPhoto;
    @endphp

    <main class="gallery">
        <!-- Header -->
        <header class="site-bar">
            <a class="brand" href="{{ route('home') }}">Pinaton Photographie</a>
            <a class="site-link" href="{{ route('public.select') }}">Autre galerie</a>
        </header>

        <div @class(['gallery-head', 'gallery-head-compact' => $cover])>
            <div class="gallery-title">
                <h1>{{ $photoGallery->name }}</h1>
                <p>
                    @if ($photoGallery->description)
                        <span>{{ $photoGallery->description }}</span>
                    @endif
                    <strong>{{ $photoCount }} photo{{ $photoCount > 1 ? 's' : '' }}</strong>
                </p>
            </div>
            @if ($photoCount > 0)
                <div class="gallery-actions">
                    <button type="button" id="slideshow-btn" class="btn btn-light">Diaporama</button>
                    <a href="{{ route('public.download', $photoGallery->access_code) }}" class="btn">
                        <svg fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M12 4v11m-5-5 5 5 5-5M4 20h16" />
                        </svg>
                        Tout télécharger
                    </a>
                </div>
            @endif
        </div>

        @if ($errors->any())
            <p class="notice" role="alert">{{ $errors->first() }}</p>
        @endif

        <!-- Cover: cropped to a banner in landscape, always whole when square or in portrait -->
        @if ($cover)
            <div @class(['cover', 'cover-whole' => $cover->aspectRatio() < 1.3]) style="--ratio: {{ $cover->aspectRatio() }}">
                <img src="{{ route('display.show', ['gallery' => $cover->photo_gallery_id, 'photo' => basename($cover->path)]) }}"
                    alt="{{ $cover->alt ?? 'Couverture de la galerie ' . $photoGallery->name }}"
                    fetchpriority="high">
            </div>
        @endif

        <!-- Section tabs -->
        @if ($sections->count() > 1)
            <nav class="section-tabs" aria-label="Parties de la galerie">
                <ul>
                    @foreach ($sections as $section)
                        <li><a href="#section-{{ $section->id }}">{{ $section->name }}</a></li>
                    @endforeach
                </ul>
            </nav>
        @endif

        <!-- Photos -->
        @foreach ($sections as $section)
            <section id="section-{{ $section->id }}" class="gallery-section">
                @if ($sections->count() > 1)
                    <header>
                        <h2>{{ $section->name }}</h2>
                        <p>{{ $section->photos->count() }} photo{{ $section->photos->count() > 1 ? 's' : '' }}</p>
                        <button type="button" data-select-section="{{ $section->id }}"><span data-label>Sélectionner</span><span class="wide-only"> cette partie</span></button>
                    </header>
                @endif
                <ul class="photo-rows">
                    @foreach ($section->photos as $photo)
                        @php
                            $alt = $photo->alt ?? 'Photo #' . $photo->id;
                        @endphp
                        <li class="photo" data-photo-id="{{ $photo->id }}" style="--ratio: {{ $photo->aspectRatio() }}">
                            <button type="button" class="photo-open" data-open-photo aria-label="Agrandir : {{ $alt }}">
                                <img @if ($photo->width && $photo->height)
                                        src="data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7"
                                        data-src="{{ route('thumbnails.show', ['gallery' => $photo->photo_gallery_id, 'photo' => basename($photo->path)]) }}"
                                        width="{{ $photo->width }}"
                                        height="{{ $photo->height }}"
                                        class="js-lazy-img"
                                    @else
                                        src="{{ route('thumbnails.show', ['gallery' => $photo->photo_gallery_id, 'photo' => basename($photo->path)]) }}"
                                    @endif
                                    alt="{{ $alt }}"
                                    loading="lazy">
                                <span class="js-lazy-spinner photo-spinner"></span>
                            </button>
                            <button type="button" class="photo-check" data-select-photo aria-pressed="false" aria-label="Sélectionner : {{ $alt }}">
                                <svg fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true">
                                    <path d="m5 12.5 4.5 4.5L19 7.5" />
                                </svg>
                            </button>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </main>

    <!-- Selection bar -->
    <div id="selection-bar" class="action-bar" role="region" aria-label="Sélection de photos" inert>
        <strong aria-live="polite"><span data-selection-count>0 photo</span><span data-selection-word> sélectionnée</span></strong>
        <button type="button" id="deselect-all-btn">Effacer</button>
        <button type="button" id="select-all-btn">Tout<span class="wide-only"> sélectionner</span></button>
        <button type="button" id="review-btn" class="btn-review">Revoir<span class="wide-only"> la sélection</span></button>
        <button type="submit" id="selection-download-btn" form="selection-download-form" class="btn-download" data-download-selection disabled>
            <svg fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M12 4v11m-5-5 5 5 5-5M4 20h16" />
            </svg>
            <span><span data-label>Télécharger</span><span class="wide-only" data-label-end> la sélection</span></span>
        </button>
    </div>

    <form id="selection-download-form" action="{{ route('public.download-selection', $photoGallery->access_code) }}" method="POST">
        @csrf
        <div id="selection-ids-container"></div>
    </form>

    <!-- Viewer -->
    <dialog id="viewer" class="viewer" aria-label="Photo agrandie">
        <div class="viewer-top">
            <p aria-live="polite" aria-atomic="true"><span><span id="viewer-index">1</span> / <span id="viewer-total">{{ $photoCount }}</span></span><span id="viewer-section"></span></p>
            <button type="button" id="viewer-select" class="viewer-select" aria-pressed="false">
                <svg fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="m5 12.5 4.5 4.5L19 7.5" />
                </svg>
                <span id="viewer-select-label">Sélectionner</span>
            </button>
            <a id="viewer-download" href="#" download aria-label="Télécharger cette photo">
                <svg fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M12 4v11m-5-5 5 5 5-5M4 20h16" />
                </svg>
                <span class="wide-only">Télécharger</span>
            </a>
            <button type="button" id="viewer-close" aria-label="Fermer">
                <svg fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M6 6l12 12M18 6 6 18" />
                </svg>
            </button>
        </div>
        <div id="viewer-stage" class="viewer-stage">
            <img id="viewer-image" src="data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7" alt="">
            <button type="button" id="viewer-prev" class="viewer-prev" aria-label="Photo précédente">
                <svg fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="m15 5-7 7 7 7" />
                </svg>
            </button>
            <button type="button" id="viewer-next" class="viewer-next" aria-label="Photo suivante">
                <svg fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="m9 5 7 7-7 7" />
                </svg>
            </button>
        </div>
        <p id="viewer-caption" class="viewer-caption" aria-live="polite"></p>
        <div id="viewer-strip" class="viewer-strip" role="group" aria-label="Toutes les photos"></div>
    </dialog>

    <!-- Selection review -->
    <dialog id="review" class="review" aria-labelledby="review-title">
        <div class="review-body">
            <header class="review-head">
                <div>
                    <h2 id="review-title">Votre sélection</h2>
                    <p id="review-hint">Agrandissez une photo pour la comparer, retirez celles à écarter, puis téléchargez.</p>
                </div>
                <button type="button" class="btn btn-light" data-review-close aria-label="Revenir à la galerie">
                    <svg fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M6 6l12 12M18 6 6 18" />
                    </svg>
                    <span class="wide-only">Revenir à la galerie</span>
                </button>
            </header>
            <ul id="review-list" class="photo-rows"></ul>
            <div id="review-empty" class="review-empty" hidden>
                <p>Aucune photo sélectionnée. Cochez dans la galerie celles à garder.</p>
                <button type="button" class="btn" data-review-close>Choisir des photos</button>
            </div>
        </div>
        <div class="action-bar action-bar-static" role="group" aria-label="Actions sur la sélection">
            <strong aria-live="polite"><span data-selection-count>0 photo</span><span data-selection-word> sélectionnée</span></strong>
            <button type="button" id="review-undo" hidden>Annuler<span class="wide-only"> le retrait</span></button>
            <button type="button" id="review-clear">Tout retirer</button>
            <button type="submit" form="selection-download-form" class="btn-download" data-download-selection disabled>
                <svg fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M12 4v11m-5-5 5 5 5-5M4 20h16" />
                </svg>
                <span><span data-label>Télécharger</span><span class="wide-only" data-label-end> la sélection</span></span>
            </button>
        </div>
        <template id="review-template">
            <li class="review-photo">
                <button type="button" class="photo-open"><img alt="" loading="lazy"></button>
                <div><span></span><button type="button" class="review-remove">Retirer</button></div>
            </li>
        </template>
    </dialog>
</x-gallery-layout>
