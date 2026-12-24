<?php

namespace App\View\Components;

use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class GalleryAccess extends Component
{
    /**
     * Page shared by the two access forms: side photo, notice, password field and button.
     */
    public function __construct(
        public string $title,
        public string $heading,
        public string $intro,
        public string $action,
        public ?int $retryAfter = null,
        public ?string $robots = 'noindex, nofollow',
    ) {}

    /**
     * Get the view / contents that represent the component.
     */
    public function render(): View|Closure|string
    {
        return view('components.gallery-access');
    }
}
