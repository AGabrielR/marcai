<?php

namespace App\Support;

use Throwable;

class ErrorScrubber
{
    public const MAX_FRAMES = 40;

    public const ENTRY_POINTS = ['artisan', 'public/index.php'];

    public static function mask(?string $text): string
    {
        $text = (string) $text;
        $text = preg_replace('/, SQL: .*\)$/s', ', SQL: [removido])', $text) ?? $text;
        $text = preg_replace("/Duplicate entry '.*?' for key/s", "Duplicate entry '[removido]' for key", $text) ?? $text;
        $text = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[e-mail]', $text) ?? $text;
        $text = preg_replace('/\(?\d{2}\)?[\s.]?9?\d{4}[\s.-]?\d{4}(?!\d)/', '[telefone]', $text) ?? $text;

        return preg_replace('/\d{8,}/', '[número]', $text) ?? $text;
    }

    public static function withoutQuery(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        return strtok(strtok($url, '#') ?: $url, '?') ?: $url;
    }

    public static function relativePath(?string $file): ?string
    {
        if ($file === null || $file === '') {
            return null;
        }

        $base = rtrim(base_path(), '/').'/';

        return str_starts_with($file, $base) ? substr($file, strlen($base)) : $file;
    }

    public static function location(Throwable $e): array
    {
        $candidates = [['file' => $e->getFile(), 'line' => $e->getLine()]];

        foreach ($e->getTrace() as $frame) {
            if (isset($frame['file'], $frame['line'])) {
                $candidates[] = ['file' => $frame['file'], 'line' => $frame['line']];
            }
        }

        foreach ($candidates as $candidate) {
            $relative = self::relativePath($candidate['file']);

            if (! str_starts_with((string) $relative, 'vendor/') && ! in_array($relative, self::ENTRY_POINTS, true)) {
                return ['file' => $relative, 'line' => (int) $candidate['line']];
            }
        }

        return ['file' => self::relativePath($e->getFile()), 'line' => $e->getLine()];
    }

    public static function trace(Throwable $e): string
    {
        $lines = [get_class($e).': '.self::mask($e->getMessage())];
        $lines[] = '#0 '.self::relativePath($e->getFile()).'('.$e->getLine().')';

        foreach (array_slice($e->getTrace(), 0, self::MAX_FRAMES) as $index => $frame) {
            $where = isset($frame['file'])
                ? self::relativePath($frame['file']).'('.($frame['line'] ?? '?').')'
                : '[interno]';
            $call = ($frame['class'] ?? '').($frame['type'] ?? '').($frame['function'] ?? '').'()';

            $lines[] = '#'.($index + 1).' '.$where.': '.$call;
        }

        if ($e->getPrevious()) {
            $lines[] = 'Causa: '.get_class($e->getPrevious()).': '.self::mask($e->getPrevious()->getMessage());
        }

        return self::mask(implode("\n", $lines));
    }
}
