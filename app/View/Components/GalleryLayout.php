<?php

namespace App\View\Components;

use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class GalleryLayout extends Component
{
    /**
     * Shell of the client gallery pages: their own stylesheet and font, no site header or footer.
     */
    public function __construct(
        public string $title,
        public ?string $robots = 'noindex, nofollow',
    ) {}

    /**
     * Get the view / contents that represent the component.
     */
    public function render(): View|Closure|string
    {
        return view('components.gallery-layout');
    }
}
