<?php

namespace App\Http\Controllers;

use App\Models\Photo;
use App\Models\PhotoGallery;
use App\Models\PhotoSection;
use App\Services\GalleryZipStream;
use App\Services\ThumbnailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PublicController extends Controller
{
    private const CODE_OR_PASSWORD_REFUSED = 'Code ou mot de passe incorrect. Vérifiez les deux, puis réessayez.';

    private const PASSWORD_REFUSED = 'Mot de passe incorrect. Vérifiez les majuscules, puis réessayez.';

    public function show(string $accessCode): RedirectResponse|View
    {
        $photoGallery = PhotoGallery::query()->where('access_code', Str::upper($accessCode))->firstOrFail();

        if ($this->canViewGallery($photoGallery)) {
            return redirect()->route('public.gallery', $photoGallery->access_code);
        }

        return view('public.login', ['photoGallery' => $photoGallery]);
    }

    public function showForm(): View
    {
        return view('public.gallery-select');
    }

    public function authenticate(Request $request, string $accessCode): RedirectResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string', 'max:255'],
        ], [
            'password.required' => 'Saisissez le mot de passe reçu avec vos photos.',
            'password.string' => self::PASSWORD_REFUSED,
            'password.max' => self::PASSWORD_REFUSED,
        ]);

        $photoGallery = PhotoGallery::query()->where('access_code', Str::upper($accessCode))->firstOrFail();

        return $this->attemptGalleryAuthentication(
            $request,
            $photoGallery,
            $validated['password'],
            self::PASSWORD_REFUSED,
        );
    }

    public function authenticateSelect(Request $request): RedirectResponse
    {
        $accessCode = $request->input('access_code');

        if (is_string($accessCode)) {
            $request->merge(['access_code' => Str::upper(trim($accessCode))]);
        }

        $validated = $request->validate([
            'access_code' => ['required', 'string', 'max:24'],
            'password' => ['required', 'string', 'max:255'],
        ], [
            'access_code.required' => 'Saisissez le code reçu avec vos photos.',
            'access_code.string' => self::CODE_OR_PASSWORD_REFUSED,
            'access_code.max' => self::CODE_OR_PASSWORD_REFUSED,
            'password.required' => 'Saisissez le mot de passe reçu avec vos photos.',
            'password.string' => self::CODE_OR_PASSWORD_REFUSED,
            'password.max' => self::CODE_OR_PASSWORD_REFUSED,
        ]);

        $photoGallery = PhotoGallery::query()->where('access_code', $validated['access_code'])->first();

        return $this->attemptGalleryAuthentication(
            $request,
            $photoGallery,
            $validated['password'],
            self::CODE_OR_PASSWORD_REFUSED,
        );
    }

    /**
     * Response of the gallery-auth limiter: the form the visitor was using, with the time left to wait.
     *
     * @param  array<string, int>  $headers
     */
    public function tooManyAttempts(Request $request, array $headers): Response
    {
        $photoGallery = PhotoGallery::query()
            ->where('access_code', Str::upper((string) $request->route('access_code')))
            ->first();

        $request->flashOnly('access_code');

        return response()->view($photoGallery ? 'public.login' : 'public.gallery-select', [
            'photoGallery' => $photoGallery,
            'retryAfter' => max($headers['Retry-After'], 1),
        ], Response::HTTP_TOO_MANY_REQUESTS, $headers);
    }

    public function gallery(string $accessCode): RedirectResponse|View
    {
        $photoGallery = PhotoGallery::query()->where('access_code', Str::upper($accessCode))
            ->with(['coverPhoto', 'sections' => function ($query) {
                $query->orderBy('position')->with(['photos' => function ($q) {
                    $q->orderBy('position');
                }]);
            }])
            ->firstOrFail();

        if (! $this->canViewGallery($photoGallery)) {
            return redirect()->route('public.show', $photoGallery->access_code);
        }

        $sections = $photoGallery->sections
            ->filter(fn (PhotoSection $section): bool => $section->photos->isNotEmpty())
            ->values();

        $slideshowData = [
            'lazyRootMargin' => config('gallery.lazy_root_margin', 800),
            'sections' => $sections->map(function ($section) {
                return [
                    'id' => $section->id,
                    'name' => $section->name,
                    'photos' => $section->photos->map(function ($photo) {
                        $file = ['gallery' => $photo->photo_gallery_id, 'photo' => basename($photo->path)];

                        return [
                            'id' => $photo->id,
                            'src' => route('display.show', $file),
                            'thumbnail' => route('thumbnails.show', $file),
                            'original' => route('photos.show', $file),
                            'ratio' => $photo->aspectRatio(),
                            'alt' => $photo->alt ?? 'Photo #' . $photo->id,
                        ];
                    })->values()->toArray(),
                ];
            })->values()->toArray(),
        ];

        return view('public.gallery', [
            'photoGallery' => $photoGallery,
            'sections' => $sections,
            'photoCount' => $sections->sum(fn (PhotoSection $section): int => $section->photos->count()),
            'slideshowData' => $slideshowData,
        ]);
    }

    public function download(string $accessCode): RedirectResponse|StreamedResponse
    {
        $photoGallery = PhotoGallery::query()->where('access_code', Str::upper($accessCode))->firstOrFail();

        if (! $this->canViewGallery($photoGallery)) {
            return redirect()->route('public.show', $photoGallery->access_code);
        }

        $zipStream = app(GalleryZipStream::class);
        $zipName = $zipStream->slugArchiveName($photoGallery);

        return response()->streamDownload(function () use ($zipStream, $photoGallery, $zipName): void {
            set_time_limit(0);
            $zipStream->stream($photoGallery, $zipName);
            set_time_limit(30);
        }, $zipName);
    }

    public function downloadSelection(Request $request, string $accessCode): RedirectResponse|StreamedResponse
    {
        $photoGallery = PhotoGallery::query()->where('access_code', Str::upper($accessCode))->firstOrFail();

        if (! $this->canViewGallery($photoGallery)) {
            return redirect()->route('public.show', $photoGallery->access_code);
        }

        $validated = $request->validate([
            'photo_ids' => ['required', 'array'],
            'photo_ids.*' => ['integer'],
        ]);

        $validPhotoIds = $photoGallery->photos()
            ->whereIn('id', $validated['photo_ids'])
            ->pluck('id');

        if ($validPhotoIds->isEmpty()) {
            return redirect()
                ->route('public.gallery', $photoGallery->access_code)
                ->withErrors(['selection' => 'Aucune photo sélectionnée n\'a pu être trouvée dans cette galerie.']);
        }

        $zipStream = app(GalleryZipStream::class);
        $zipName = $zipStream->slugArchiveName($photoGallery);

        return response()->streamDownload(function () use ($zipStream, $photoGallery, $zipName, $validPhotoIds): void {
            set_time_limit(0);
            $zipStream->stream($photoGallery, $zipName, $validPhotoIds->all());
            set_time_limit(30);
        }, $zipName);
    }

    public function showPhoto(string $gallery, string $photo)
    {
        $photo = Photo::where('path', $gallery . '/' . $photo)
            ->where('photo_gallery_id', $gallery)
            ->firstOrFail();

        if (! $this->canViewGallery($photo->photoGallery)) {
            Log::info('User not authenticated for gallery: ' . $gallery);

            return redirect()->route('public.select');
        }

        return Storage::disk('photo')->response($photo->path, headers: [
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    public function showThumbnail(string $gallery, string $photo)
    {
        $photo = Photo::where('path', $gallery . '/' . $photo)
            ->where('photo_gallery_id', $gallery)
            ->firstOrFail();

        if (! $this->canViewGallery($photo->photoGallery)) {
            Log::info('User not authenticated for gallery: ' . $gallery);

            return redirect()->route('public.select');
        }

        $thumbnails = Storage::disk('thumbnails');
        $path = app(ThumbnailService::class)->thumbnailPath($photo->path);

        if (! $thumbnails->exists($path)) {
            return abort(404, 'Thumbnail not found');
        }

        return $thumbnails->response($path, headers: [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, max-age=604800',
        ]);
    }

    public function showDisplay(string $gallery, string $photo)
    {
        $photo = Photo::where('path', $gallery . '/' . $photo)
            ->where('photo_gallery_id', $gallery)
            ->firstOrFail();

        if (! $this->canViewGallery($photo->photoGallery)) {
            Log::info('User not authenticated for gallery: ' . $gallery);

            return redirect()->route('public.select');
        }

        $thumbnails = Storage::disk('thumbnails');
        $service = app(ThumbnailService::class);
        $displayPath = $service->displayPath($photo->path);

        if ($thumbnails->exists($displayPath)) {
            return $thumbnails->response($displayPath, headers: [
                'Content-Type' => 'image/webp',
                'Cache-Control' => 'private, max-age=604800',
            ]);
        }

        $thumbnailPath = $service->thumbnailPath($photo->path);

        if ($thumbnails->exists($thumbnailPath)) {
            return $thumbnails->response($thumbnailPath, headers: [
                'Content-Type' => 'image/webp',
                'Cache-Control' => 'private, max-age=604800',
            ]);
        }

        return abort(404, 'Display image not found');
    }

    /**
     * An unknown gallery and a wrong password must stay indistinguishable:
     * both get the same refusal message.
     */
    private function attemptGalleryAuthentication(
        Request $request,
        ?PhotoGallery $photoGallery,
        string $password,
        string $refusal,
    ): RedirectResponse {
        if (! $photoGallery || ! hash_equals($photoGallery->password, $password)) {
            return back()
                ->with('refused', true)
                ->withErrors(['password' => $refusal])
                ->onlyInput('access_code');
        }

        $request->session()->regenerate();
        $request->session()->put($this->gallerySessionKey($photoGallery), true);

        return redirect()->route('public.gallery', $photoGallery->access_code);
    }

    /**
     * Whether the current visitor may view the gallery: either a
     * password-authenticated customer session, or any authenticated
     * admin (intentional bypass so the photographer can preview any
     * gallery from the admin panel without knowing client passwords).
     */
    private function canViewGallery(PhotoGallery $photoGallery): bool
    {
        return session($this->gallerySessionKey($photoGallery)) || auth()->check();
    }

    private function gallerySessionKey(PhotoGallery $photoGallery): string
    {
        return 'authenticated_gallery_' . $photoGallery->id;
    }
}
