<?php

namespace App\Services;

use Sentry\Event;

class SentryEventScrubber
{
    /**
     * Remove gallery access codes and passwords before an event leaves the app.
     *
     * Referenced as a static callable because config:cache cannot serialize closures.
     */
    public static function scrub(Event $event): Event
    {
        // Breadcrumbs hold Livewire form state, log lines and console input.
        $event->setBreadcrumb([]);

        if ($event->getTransaction() !== null) {
            $event->setTransaction(self::redactUrl($event->getTransaction()));
        }

        $request = $event->getRequest();
        unset($request['query_string']);

        array_walk_recursive($request, function (mixed &$value): void {
            if (is_string($value)) {
                $value = self::redactUrl($value);
            }
        });

        $event->setRequest($request);

        foreach ($event->getExceptions() as $exception) {
            $exception->setValue(self::redactUrl(self::withoutSqlBindings($exception->getValue())));

            foreach ($exception->getStacktrace()?->getFrames() ?? [] as $frame) {
                $frame->setVars([]);
            }
        }

        return $event;
    }

    /**
     * Query strings go too: the admin gallery search puts codes and names there.
     */
    private static function redactUrl(string $value): string
    {
        return preg_replace(
            ['~/gallery/[^/?#\s"\']+~i', '~(https?://[^?\s"\']*)\?[^\s"\']*~i'],
            ['/gallery/[redacted]', '$1'],
            $value,
        ) ?? '[redacted]';
    }

    /**
     * QueryException messages end with the SQL statement, bound values included.
     */
    private static function withoutSqlBindings(string $message): string
    {
        return preg_replace('/ \(Connection: .*/s', ' (SQL redacted)', $message) ?? '[redacted]';
    }
}
