<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;
use Sentry\Breadcrumb;
use Sentry\Event;
use Sentry\EventHint;
use Sentry\UserDataBag;
use Throwable;

class ErrorReportScrubber
{
    public static function scrub(Event $event, ?EventHint $hint = null): ?Event
    {
        $request = $event->getRequest();

        if ($request !== []) {
            $event->setRequest(array_filter([
                'method' => $request['method'] ?? null,
                'url' => isset($request['url']) ? self::withoutQuery((string) $request['url']) : null,
            ]));
        }

        foreach ($event->getExceptions() as $exception) {
            $exception->setValue(self::mask($exception->getValue()));
        }

        if ($event->getMessage() !== null) {
            $formatted = $event->getMessageFormatted();
            $event->setMessage(self::mask($event->getMessage()), [], $formatted !== null ? self::mask($formatted) : null);
        }

        $event->setBreadcrumb(array_values(array_filter(
            array_map(fn (Breadcrumb $breadcrumb) => self::breadcrumb($breadcrumb), $event->getBreadcrumbs())
        )));

        self::identify($event);

        return $event;
    }

    public static function breadcrumb(Breadcrumb $breadcrumb): ?Breadcrumb
    {
        if ($breadcrumb->getMessage() !== null) {
            $breadcrumb = $breadcrumb->withMessage(self::mask($breadcrumb->getMessage()));
        }

        foreach ($breadcrumb->getMetadata() as $key => $value) {
            $breadcrumb = $breadcrumb->withMetadata((string) $key, self::clean($value));
        }

        return $breadcrumb;
    }

    public static function mask(string $text): string
    {
        $text = preg_replace('/\(Connection: ([^,]+), SQL: .*\)$/s', '(Connection: $1, SQL: [removido])', $text) ?? $text;
        $text = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[e-mail]', $text) ?? $text;
        $text = preg_replace('/\(?\d{2}\)?[\s.]?9?\d{4}[\s.-]?\d{4}(?!\d)/', '[telefone]', $text) ?? $text;

        return preg_replace('/\d{8,}/', '[número]', $text) ?? $text;
    }

    public static function withoutQuery(string $url): string
    {
        return strtok(strtok($url, '#') ?: $url, '?') ?: $url;
    }

    protected static function clean(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(fn ($item) => self::clean($item), $value);
        }

        if (! is_string($value)) {
            return $value;
        }

        return preg_match('#^(https?://|/)#', $value) === 1
            ? self::mask(self::withoutQuery($value))
            : self::mask($value);
    }

    protected static function identify(Event $event): void
    {
        try {
            $user = Auth::user();
            $tenant = app(TenantContext::class)->current();
        } catch (Throwable) {
            return;
        }

        $event->setUser($user ? UserDataBag::createFromUserIdentifier($user->id) : null);

        if ($user?->role) {
            $event->setTag('role', $user->role->label());
        }

        if ($tenant) {
            $event->setTag('tenant', $tenant->slug);
        }
    }
}
