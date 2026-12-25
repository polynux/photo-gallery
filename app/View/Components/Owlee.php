<?php

namespace App\View\Components;

use App\Models\PhotoGallery;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\Component;

class Owlee extends Component
{
    public function __construct(private Request $request) {}

    /**
     * Logged-in users are admins previewing the site, not visitors.
     */
    public function shouldRender(): bool
    {
        return filled(config('services.owlee.site_id')) && ! auth()->check();
    }

    public function render(): View
    {
        $galleryId = $this->galleryId();

        return view('components.owlee', [
            'pageview' => $this->maskedPageview($galleryId),
            'event' => $this->pageEvent($galleryId),
        ]);
    }

    /**
     * The code comes from the URL or, after a failed login, from the access form.
     */
    private function galleryId(): ?int
    {
        $accessCode = $this->request->route('access_code') ?? old('access_code');

        return $accessCode === null
            ? null
            : PhotoGallery::query()->where('access_code', Str::upper($accessCode))->value('id');
    }

    /**
     * The Owlee tracker sends the page URL, title and referrer as they are. When
     * one of them would reveal a gallery access code, the page sends this
     * pageview instead, with the gallery id in place of the code.
     *
     * @return array{site: string, url: string, title: ?string, referrer: ?string}|null
     */
    private function maskedPageview(?int $galleryId): ?array
    {
        $accessCode = $this->request->route('access_code');
        $referrer = $this->request->headers->get('referer');
        $referrerHasCode = Str::contains((string) $referrer, '/gallery/', ignoreCase: true);

        if ($accessCode === null && ! $referrerHasCode) {
            return null;
        }

        return [
            'site' => config('services.owlee.site_id'),
            'url' => $accessCode === null
                ? $this->request->fullUrl()
                : route($this->request->route()->getName(), $galleryId ?? 0),
            'title' => $accessCode === null ? null : 'Galerie #' . $galleryId,
            'referrer' => $referrerHasCode ? route('public.select') : $referrer,
        ];
    }

    /**
     * The outcome of a gallery login, sent by the page it leads to.
     *
     * @return array{name: string, data: array<string, ?int>}|null
     */
    private function pageEvent(?int $galleryId): ?array
    {
        $errors = session('errors');

        $name = match (true) {
            (bool) session('gallery_opened') => 'gallery_opened',
            (bool) $errors?->has('access_code') => 'login_wrong_code',
            (bool) $errors?->has('password') => 'login_wrong_password',
            default => null,
        };

        return $name === null ? null : ['name' => $name, 'data' => ['gallery' => $galleryId]];
    }
}
