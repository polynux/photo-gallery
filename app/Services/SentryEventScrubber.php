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
        $request = $event->getRequest();

        array_walk_recursive($request, function (mixed &$value): void {
            if (is_string($value)) {
                $value = self::redactAccessCode($value);
            }
        });

        $event->setRequest($request);

        foreach ($event->getExceptions() as $exception) {
            $exception->setValue(self::redactAccessCode(self::withoutSqlBindings($exception->getValue())));

            foreach ($exception->getStacktrace()?->getFrames() ?? [] as $frame) {
                $frame->setVars([]);
            }
        }

        return $event;
    }

    private static function redactAccessCode(string $value): string
    {
        return preg_replace('~/gallery/[^/?#\s"\']+~i', '/gallery/[redacted]', $value) ?? '[redacted]';
    }

    /**
     * QueryException messages end with the SQL statement, bound values included.
     */
    private static function withoutSqlBindings(string $message): string
    {
        return preg_replace('/ \(Connection: .*/s', ' (SQL redacted)', $message) ?? '[redacted]';
    }
}
