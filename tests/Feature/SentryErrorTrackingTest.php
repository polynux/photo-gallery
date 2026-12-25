<?php

use App\Filament\Resources\PhotoGalleryResource\Pages\EditPhotoGallery;
use App\Models\PhotoGallery;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Sentry\ClientBuilder;
use Sentry\Event;
use Sentry\Laravel\Integration;
use Sentry\Laravel\ServiceProvider;
use Sentry\SentrySdk;
use Sentry\Serializer\PayloadSerializer;
use Sentry\Transport\Result;
use Sentry\Transport\ResultStatus;
use Sentry\Transport\TransportInterface;

beforeEach(function () {
    config()->set('gallery.generate_thumbnails', false);

    $this->transport = new class implements TransportInterface
    {
        /** @var list<Event> */
        public array $events = [];

        public function send(Event $event): Result
        {
            $this->events[] = $event;

            return new Result(ResultStatus::success(), $event);
        }

        public function close(?int $timeout = null): Result
        {
            return new Result(ResultStatus::success());
        }
    };

    // Boot the SDK again with a DSN, so its Livewire, log and request hooks are registered.
    config()->set('sentry.dsn', 'https://public@owlee.test/1');
    app()->extend(ClientBuilder::class, fn (ClientBuilder $builder): ClientBuilder => $builder->setTransport($this->transport));
    app()->register(ServiceProvider::class, force: true);

    // Random, because events quote the source code around each stack frame.
    $this->accessCode = Str::upper(Str::random(8));
    $this->password = Str::random(20);
    $this->name = Str::random(20);
});

afterEach(function () {
    unset($_SERVER['PATH_INFO']);
    Integration::setTransaction(null);
    SentrySdk::init();
});

function reportedPayload(Event $event): string
{
    return (new PayloadSerializer(SentrySdk::getCurrentHub()->getClient()->getOptions()))->serialize($event);
}

test('a failing gallery login is reported without its code and password', function () {
    Schema::drop('photo_galleries');

    $this->from('/gallery/' . $this->accessCode)
        ->post('/gallery/' . $this->accessCode, ['password' => $this->password], ['Content-Length' => '100'])
        ->assertInternalServerError();

    expect($this->transport->events)->toHaveCount(1);

    $event = $this->transport->events[0];

    expect($event->getRequest()['url'])->toEndWith('/gallery/[redacted]')
        ->and($event->getExceptions()[0]->getValue())->toContain('no such table: photo_galleries')
        ->and(reportedPayload($event))
        ->not->toContain($this->accessCode)
        ->not->toContain($this->password);
});

test('a failing gallery save in the admin is reported without the form data', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(User::factory()->create(['email' => 'admin@example.com']));
    $gallery = PhotoGallery::factory()->create([
        'access_code' => $this->accessCode,
        'password' => $this->password,
        'name' => $this->name,
    ]);
    PhotoGallery::saving(fn () => throw new RuntimeException('Save failed'));

    try {
        Livewire::test(EditPhotoGallery::class, ['record' => $gallery->getKey()])->call('save');
    } catch (RuntimeException $exception) {
        report($exception);
    }

    expect($this->transport->events)->toHaveCount(1)
        ->and(reportedPayload($this->transport->events[0]))
        ->toContain('Save failed')
        ->not->toContain($this->accessCode)
        ->not->toContain($this->password)
        ->not->toContain($this->name);
});

test('log lines and admin searches stay out of reported errors', function () {
    Route::get('/broken', function () {
        Log::error('select * from photo_galleries where access_code = ' . $this->accessCode);

        throw new RuntimeException('Broken page');
    });

    $this->get('/broken?search=' . $this->accessCode, ['referer' => url('/admin/photo-galleries?search=' . $this->name)])
        ->assertInternalServerError();

    expect($this->transport->events)->toHaveCount(1)
        ->and(reportedPayload($this->transport->events[0]))
        ->toContain('Broken page')
        ->not->toContain($this->accessCode)
        ->not->toContain($this->name);
});

test('an error raised before routing does not report the raw gallery path', function () {
    $_SERVER['PATH_INFO'] = '/gallery/' . $this->accessCode;

    report(new RuntimeException('Broken before routing'));

    expect($this->transport->events[0]->getTransaction())->toBe('/gallery/[redacted]');
});
