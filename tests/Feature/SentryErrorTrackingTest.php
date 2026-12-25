<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Sentry\ClientBuilder;
use Sentry\Event;
use Sentry\Laravel\Http\SetRequestMiddleware;
use Sentry\SentrySdk;
use Sentry\Serializer\PayloadSerializer;
use Sentry\State\HubInterface;
use Sentry\Transport\Result;
use Sentry\Transport\ResultStatus;
use Sentry\Transport\TransportInterface;

afterEach(fn () => SentrySdk::init());

test('unhandled errors are reported without gallery secrets', function () {
    $transport = new class implements TransportInterface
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

    config()->set('sentry.dsn', 'https://public@owlee.test/1');
    app()->forgetInstance(HubInterface::class);
    app()->extend(ClientBuilder::class, fn (ClientBuilder $builder): ClientBuilder => $builder->setTransport($transport));
    SentrySdk::setCurrentHub(app(HubInterface::class));
    app(Kernel::class)->pushMiddleware(SetRequestMiddleware::class);

    // Random, because events quote the source code around each stack frame.
    $accessCode = Str::upper(Str::random(8));
    $password = Str::random(20);

    Schema::drop('photo_galleries');

    $this->from('/gallery/' . $accessCode)
        ->post('/gallery/' . $accessCode, ['password' => $password], ['Content-Length' => '100'])
        ->assertInternalServerError();

    expect($transport->events)->toHaveCount(1);

    $event = $transport->events[0];
    $payload = (new PayloadSerializer(SentrySdk::getCurrentHub()->getClient()->getOptions()))->serialize($event);

    expect($event->getRequest()['url'])->toEndWith('/gallery/[redacted]')
        ->and($event->getExceptions()[0]->getValue())->toContain('no such table: photo_galleries')
        ->and($payload)->not->toContain($accessCode)
        ->and($payload)->not->toContain($password);
});
