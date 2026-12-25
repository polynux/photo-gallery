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

    public function shouldRender(): bool
    {
        return filled(config('services.owlee.site_id'));
    }

    public function render(): View
    {
        return view('components.owlee', ['pageview' => $this->maskedPageview()]);
    }

    /**
     * The Owlee tracker sends the page URL, title and referrer as they are. When
     * one of them would reveal a gallery access code, the page sends this
     * pageview instead, with the gallery id in place of the code.
     *
     * @return array{site: string, url: string, title: ?string, referrer: ?string}|null
     */
    private function maskedPageview(): ?array
    {
        $accessCode = $this->request->route('access_code');
        $referrer = $this->request->headers->get('referer');
        $referrerHasCode = Str::contains((string) $referrer, '/gallery/', ignoreCase: true);

        if ($accessCode === null && ! $referrerHasCode) {
            return null;
        }

        $galleryId = $accessCode === null
            ? null
            : PhotoGallery::query()->where('access_code', Str::upper($accessCode))->value('id');

        return [
            'site' => config('services.owlee.site_id'),
            'url' => $accessCode === null
                ? $this->request->fullUrl()
                : route($this->request->route()->getName(), $galleryId ?? 0),
            'title' => $accessCode === null ? null : 'Galerie #' . $galleryId,
            'referrer' => $referrerHasCode ? route('public.select') : $referrer,
        ];
    }
}
