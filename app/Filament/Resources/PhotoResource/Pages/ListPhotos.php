<?php

namespace App\Filament\Resources\PhotoResource\Pages;

use App\Filament\Resources\PhotoResource;
use App\Services\PhotoPositionService;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

class ListPhotos extends ListRecords
{
    protected static string $resource = PhotoResource::class;

    #[Locked]
    #[Url]
    public ?string $photo_gallery_id = null;

    #[Locked]
    #[Url]
    public ?string $photo_section_id = null;

    public function getTitle(): string
    {
        return __('admin.photo.page_title_index');
    }

    public function mount(): void
    {
        parent::mount();

        foreach (['photo_gallery_id', 'photo_section_id'] as $key) {
            abort_if(request()->query->has($key) && (int) $this->{$key} < 1, 404);
        }
    }

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query): Builder => $query
            ->when($this->photo_gallery_id, fn (Builder $query, string $galleryId): Builder => $query->where('photo_gallery_id', $galleryId))
            ->when($this->photo_section_id, fn (Builder $query, string $sectionId): Builder => $query->where('photo_section_id', $sectionId)));
    }

    public function reorder(array $orderIds): void
    {
        $positionService = app(PhotoPositionService::class);

        if ($this->photo_section_id) {
            $positionService->reindexSection($orderIds, (int) $this->photo_section_id);
        } elseif ($this->photo_gallery_id) {
            $positionService->reindexGallery($orderIds, (int) $this->photo_gallery_id);
        } else {
            parent::reorder($orderIds);
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
