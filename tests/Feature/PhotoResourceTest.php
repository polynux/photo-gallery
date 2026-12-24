<?php

use App\Filament\Resources\PhotoResource\Pages\ListPhotos;
use App\Models\Photo;
use App\Models\PhotoGallery;
use App\Models\PhotoSection;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    config()->set('gallery.generate_thumbnails', false);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(User::factory()->create(['email' => 'admin@example.com']));

    $this->gallery = PhotoGallery::factory()->create();
    $this->otherGallery = PhotoGallery::factory()->create();
    $this->photos = Photo::factory()->count(2)->forGallery($this->gallery)->create();
    $this->otherPhotos = Photo::factory()->count(2)->forGallery($this->otherGallery)->create();
});

test('bulk deleting every photo of a gallery keeps the photos of other galleries', function () {
    Livewire::withQueryParams(['photo_gallery_id' => $this->gallery->id])
        ->test(ListPhotos::class)
        ->assertCanSeeTableRecords($this->photos)
        ->assertCanNotSeeTableRecords($this->otherPhotos)
        ->set('isTrackingDeselectedTableRecords', true)
        ->callAction(TestAction::make('delete')->table()->bulk());

    expect(Photo::query()->pluck('id')->all())
        ->toEqualCanonicalizing($this->otherPhotos->modelKeys());
});

test('bulk deleting every photo of a section keeps the other photos of the gallery', function () {
    $section = PhotoSection::factory()->for($this->gallery)->create();
    Photo::factory()->forGallery($this->gallery)->create(['photo_section_id' => $section->id]);

    Livewire::withQueryParams([
        'photo_gallery_id' => $this->gallery->id,
        'photo_section_id' => $section->id,
    ])
        ->test(ListPhotos::class)
        ->set('isTrackingDeselectedTableRecords', true)
        ->callAction(TestAction::make('delete')->table()->bulk());

    expect(Photo::query()->pluck('id')->all())
        ->toEqualCanonicalizing([...$this->photos->modelKeys(), ...$this->otherPhotos->modelKeys()]);
});

test('selecting all table records only returns the photos of the current gallery', function () {
    $page = Livewire::withQueryParams(['photo_gallery_id' => $this->gallery->id])
        ->test(ListPhotos::class)
        ->call('getAllSelectableTableRecordKeys');

    expect($page->effects['returns'][0])
        ->toEqualCanonicalizing(array_map(strval(...), $this->photos->modelKeys()));
});

test('move to section only offers the sections of the current gallery', function () {
    $section = PhotoSection::factory()->for($this->gallery)->create();
    $photo = $this->photos->first();

    Livewire::withQueryParams(['photo_gallery_id' => $this->gallery->id])
        ->test(ListPhotos::class)
        ->selectTableRecords([$photo->id])
        ->mountAction(TestAction::make('move_to_section')->table()->bulk())
        ->assertFormFieldExists('photo_section_id', fn (Select $field): bool => $field->getOptions() === $this->gallery->sections()->pluck('name', 'id')->all())
        ->setActionData(['photo_section_id' => $section->id])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($photo->refresh()->photo_section_id)->toBe($section->id);
});

test('the gallery scope cannot be changed from the browser', function () {
    Livewire::withQueryParams(['photo_gallery_id' => $this->gallery->id])
        ->test(ListPhotos::class)
        ->set('photo_gallery_id', (string) $this->otherGallery->id);
})->throws(CannotUpdateLockedPropertyException::class);

test('the section scope cannot be changed from the browser', function () {
    $section = PhotoSection::factory()->for($this->gallery)->create();

    Livewire::withQueryParams([
        'photo_gallery_id' => $this->gallery->id,
        'photo_section_id' => $section->id,
    ])
        ->test(ListPhotos::class)
        ->set('photo_section_id', null);
})->throws(CannotUpdateLockedPropertyException::class);

test('photos of another gallery cannot be bulk deleted by forging their keys', function () {
    Livewire::withQueryParams(['photo_gallery_id' => $this->gallery->id])
        ->test(ListPhotos::class)
        ->selectTableRecords($this->otherPhotos->modelKeys())
        ->callAction(TestAction::make('delete')->table()->bulk());

    expect(Photo::query()->pluck('id')->all())
        ->toEqualCanonicalizing([...$this->photos->modelKeys(), ...$this->otherPhotos->modelKeys()]);
});

test('an unusable scope parameter is rejected instead of listing every gallery', function (array $query) {
    Livewire::withQueryParams($query)
        ->test(ListPhotos::class)
        ->assertNotFound();
})->with([
    'empty gallery' => [['photo_gallery_id' => '']],
    'zero gallery' => [['photo_gallery_id' => '0']],
    'array gallery' => [['photo_gallery_id' => ['5']]],
    'empty section' => [['photo_section_id' => '']],
]);
