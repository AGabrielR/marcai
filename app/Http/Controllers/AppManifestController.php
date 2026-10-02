<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

class AppManifestController extends Controller
{
    protected const SIZES = [180, 192, 512];

    protected const VERSION = 2;

    protected const MARK_BACKGROUND = [24, 24, 27];

    public function __construct(protected TenantContext $context) {}

    public function manifest(): JsonResponse
    {
        $tenant = $this->context->current();

        $name = $tenant?->name ?? config('app.name', 'Marcaí');
        $theme = $tenant?->primary_color ?? '#0D9488';
        $background = $tenant?->secondary_color ?? '#18181B';

        return response()->json([
            'id' => '/',
            'name' => $name,
            'short_name' => $this->shortName($name),
            'description' => $tenant
                ? $this->description($tenant)
                : 'Agendamentos e pedidos para o seu negócio.',
            'lang' => 'pt-BR',
            'dir' => 'ltr',
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'orientation' => 'portrait',
            'theme_color' => $theme,
            'background_color' => $background,
            'icons' => [
                ['src' => '/app-icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/app-icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/app-icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], 200, [
            'Content-Type' => 'application/manifest+json',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }

    public function icon(int $size): Response
    {
        return $this->serve($size, false);
    }

    public function maskable(int $size): Response
    {
        return $this->serve($size, true);
    }

    protected function serve(int $size, bool $maskable): Response
    {
        abort_unless(in_array($size, self::SIZES, true), 404);

        $tenant = $this->context->current();
        $cacheKey = $this->cacheKey($tenant, $size, $maskable);

        if (! Storage::disk('public')->exists($cacheKey)) {
            Storage::disk('public')->put($cacheKey, $this->render($tenant, $size, $maskable));
        }

        return response(Storage::disk('public')->get($cacheKey), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    protected function cacheKey(?Tenant $tenant, int $size, bool $maskable = false): string
    {
        $kind = ($maskable ? 'maskable-' : '').$size.'-v'.self::VERSION;

        if (! $tenant) {
            return "app-icons/central-{$kind}.png";
        }

        $stamp = substr(md5($tenant->logo_path.$tenant->primary_color.$tenant->name), 0, 10);

        return "app-icons/{$tenant->id}-{$stamp}-{$kind}.png";
    }

    protected function render(?Tenant $tenant, int $size, bool $maskable = false): string
    {
        $canvas = imagecreatetruecolor($size, $size);
        imagesavealpha($canvas, true);

        $source = $this->source($tenant);
        $logo = $tenant && $tenant->logo_path && $source;

        if (! $tenant) {
            [$r, $g, $b] = self::MARK_BACKGROUND;
        } elseif ($logo) {
            [$r, $g, $b] = $this->edgeColor($source) ?? $this->rgb($tenant->primary_color ?? '#0D9488');
        } else {
            [$r, $g, $b] = $this->rgb($tenant->primary_color ?? '#0D9488');
        }

        imagefilledrectangle($canvas, 0, 0, $size, $size, imagecolorallocate($canvas, $r, $g, $b));

        if ($source) {
            if ($tenant && ! $tenant->logo_path) {
                $this->recolor($source, $this->readableOn($r, $g, $b));
            }

            if (! $tenant) {
                $this->drawMark($canvas, $source, $size, $maskable);
            } elseif ($logo && ! $maskable && $this->nearlySquare($source)) {
                $this->drawCovered($canvas, $source, $size);
            } else {
                $this->drawContained($canvas, $source, $size, $maskable ? 0.16 : ($logo ? 0.06 : 0.16));
            }

            imagedestroy($source);
        }

        ob_start();
        imagepng($canvas);
        $png = (string) ob_get_clean();
        imagedestroy($canvas);

        return $png;
    }

    protected function source(?Tenant $tenant)
    {
        if ($tenant && $tenant->logo_path && ! str_starts_with($tenant->logo_path, 'http')) {
            $path = Storage::disk('public')->path($tenant->logo_path);
        } elseif ($tenant) {
            $path = public_path('brand/marcai-mark-light-512.png');
        } else {
            $path = public_path('brand/marcai-mark-512.png');
        }

        if (! is_file($path)) {
            return null;
        }

        $image = @imagecreatefromstring((string) file_get_contents($path));

        return $image ?: null;
    }

    protected function readableOn(int $r, int $g, int $b): array
    {
        $channel = function (int $value): float {
            $v = $value / 255;

            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        };

        $luminance = 0.2126 * $channel($r) + 0.7152 * $channel($g) + 0.0722 * $channel($b);
        $contrastComWhite = 1.05 / ($luminance + 0.05);

        return $contrastComWhite >= 3 ? [255, 255, 255] : [24, 24, 27];
    }

    protected function recolor($image, array $color): void
    {
        [$r, $g, $b] = $color;

        $width = imagesx($image);
        $height = imagesy($image);

        imagealphablending($image, false);
        imagesavealpha($image, true);

        for ($x = 0; $x < $width; $x++) {
            for ($y = 0; $y < $height; $y++) {
                $alpha = (imagecolorat($image, $x, $y) >> 24) & 0x7F;

                if ($alpha === 127) {
                    continue;
                }

                imagesetpixel($image, $x, $y, imagecolorallocatealpha($image, $r, $g, $b, $alpha));
            }
        }
    }

    protected function nearlySquare($source): bool
    {
        $ratio = imagesx($source) / max(1, imagesy($source));

        return $ratio >= 0.8 && $ratio <= 1.25;
    }

    protected function edgeColor($source): ?array
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $step = max(1, (int) floor(min($width, $height) / 40));
        $points = [];

        for ($i = 0; $i < $width; $i += $step) {
            $points[] = [$i, 0];
            $points[] = [$i, $height - 1];
        }

        for ($i = 0; $i < $height; $i += $step) {
            $points[] = [0, $i];
            $points[] = [$width - 1, $i];
        }

        $sum = [0, 0, 0];
        $opaque = 0;

        foreach ($points as [$x, $y]) {
            $color = imagecolorsforindex($source, imagecolorat($source, $x, $y));

            if ($color['alpha'] > 40) {
                continue;
            }

            $sum[0] += $color['red'];
            $sum[1] += $color['green'];
            $sum[2] += $color['blue'];
            $opaque++;
        }

        if ($opaque < count($points) / 2) {
            return null;
        }

        return array_map(fn ($total) => (int) round($total / $opaque), $sum);
    }

    protected function drawCovered($canvas, $source, int $size): void
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $side = min($width, $height);

        imagealphablending($canvas, true);
        imagecopyresampled($canvas, $source, 0, 0, (int) floor(($width - $side) / 2), (int) floor(($height - $side) / 2), $size, $size, $side, $side);
    }

    protected function drawMark($canvas, $source, int $size, bool $maskable): void
    {
        $inner = 480 / 512;
        $scaled = $maskable ? $size * 0.8 / $inner * 0.9 : $size / $inner;
        $offset = (int) round(($size - $scaled) / 2);

        imagealphablending($canvas, true);
        imagecopyresampled($canvas, $source, $offset, $offset, 0, 0, (int) round($scaled), (int) round($scaled), imagesx($source), imagesy($source));
    }

    protected function drawContained($canvas, $source, int $size, float $margin = 0.16): void
    {
        $padding = (int) round($size * $margin);
        $box = $size - ($padding * 2);

        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min($box / $width, $box / $height);

        $targetWidth = (int) round($width * $scale);
        $targetHeight = (int) round($height * $scale);

        imagealphablending($canvas, true);
        imagecopyresampled(
            $canvas,
            $source,
            (int) round(($size - $targetWidth) / 2),
            (int) round(($size - $targetHeight) / 2),
            0,
            0,
            $targetWidth,
            $targetHeight,
            $width,
            $height
        );
    }

    protected function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        if (strlen($hex) !== 6 || ! ctype_xdigit($hex)) {
            $hex = '0D9488';
        }

        return [
            hexdec(substr($hex, 0, 2)),
            hexdec(substr($hex, 2, 2)),
            hexdec(substr($hex, 4, 2)),
        ];
    }

    protected function shortName(string $name): string
    {
        if (mb_strlen($name) <= 12) {
            return $name;
        }

        $short = '';

        foreach (explode(' ', $name) as $word) {
            $candidate = trim($short.' '.$word);

            if (mb_strlen($candidate) > 12) {
                break;
            }

            $short = $candidate;
        }

        $short = $this->dropDanglingWord($short);

        return $short !== '' ? $short : mb_substr($name, 0, 12);
    }

    protected function dropDanglingWord(string $short): string
    {
        $connectors = ['e', 'de', 'da', 'do', 'das', 'dos', 'com', 'em', 'por', 'para', '&', '+', '-'];

        $words = array_filter(explode(' ', $short), fn ($word) => $word !== '');

        while ($words !== [] && in_array(mb_strtolower(end($words)), $connectors, true)) {
            array_pop($words);
        }

        return implode(' ', $words);
    }

    protected function description(Tenant $tenant): string
    {
        return $tenant->sellsProducts()
            ? "Faça seu pedido na {$tenant->name}."
            : "Agende seu horário na {$tenant->name}.";
    }
}
