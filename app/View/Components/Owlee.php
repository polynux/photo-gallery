<?php

namespace App\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\Component;

class Owlee extends Component
{
    public function __construct(private Request $request) {}

    /**
     * The tracker sends the page URL, title and referrer as they are, so it is
     * left out whenever one of them would reveal a gallery access code.
     */
    public function shouldRender(): bool
    {
        return filled(config('services.owlee.site_id'))
            && $this->request->route('access_code') === null
            && ! Str::contains((string) $this->request->headers->get('referer'), '/gallery/', ignoreCase: true);
    }

    public function render(): View
    {
        return view('components.owlee');
    }
}
