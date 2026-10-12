<?php

namespace App\Services;

use App\Models\Professional;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProfilePhotoService
{
    public const FOLDER = 'profiles';

    public const SIZE = 512;

    public const MAX_KB = 8192;

    public const MAX_PIXELS = 40_000_000;

    public const QUALITY = 84;

    public static function url(?string $path): ?string
    {
        return $path ? '/storage/'.$path : null;
    }

    public function linkedProfessional(User $user): ?Professional
    {
        if (! $user->isStaff() || ! $user->professional_id) {
            return null;
        }

        return Professional::withoutGlobalScope('tenant')
            ->where('tenant_id', $user->tenant_id)
            ->find($user->professional_id);
    }

    public function urlForUser(User $user): ?string
    {
        $professional = $this->linkedProfessional($user);

        return self::url($professional ? $professional->photo_path : $user->photo_path);
    }

    public function setForUser(User $user, ?UploadedFile $photo): void
    {
        $professional = $this->linkedProfessional($user);

        if ($professional) {
            $this->setForProfessional($professional, $photo);

            return;
        }

        $old = $user->photo_path;
        $user->forceFill(['photo_path' => $photo ? $this->store($photo) : null])->save();
        $this->delete($old);
    }

    public function setForProfessional(Professional $professional, ?UploadedFile $photo): void
    {
        $old = $professional->photo_path;
        $professional->update(['photo_path' => $photo ? $this->store($photo) : null]);
        $this->delete($old);
    }

    public function store(UploadedFile $photo): string
    {
        $source = $this->open($photo);
        $width = imagesx($source);
        $height = imagesy($source);
        $side = min($width, $height);
        $size = min(self::SIZE, $side);

        $square = imagecreatetruecolor($size, $size);
        imagefill($square, 0, 0, imagecolorallocate($square, 255, 255, 255));
        imagecopyresampled($square, $source, 0, 0, intdiv($width - $side, 2), intdiv($height - $side, 2), $size, $size, $side, $side);
        imagedestroy($source);

        ob_start();
        imagejpeg($square, null, self::QUALITY);
        $jpeg = ob_get_clean();
        imagedestroy($square);

        $path = self::FOLDER.'/'.Str::random(40).'.jpg';
        Storage::disk('public')->put($path, $jpeg);

        return $path;
    }

    public function delete(?string $path): void
    {
        if ($path && str_starts_with($path, self::FOLDER.'/')) {
            Storage::disk('public')->delete($path);
        }
    }

    public function purgeOrphanFiles(): int
    {
        $used = collect()
            ->merge(DB::table('users')->whereNotNull('photo_path')->pluck('photo_path'))
            ->merge(DB::table('professionals')->whereNotNull('photo_path')->pluck('photo_path'))
            ->flip();

        $removed = 0;

        foreach (Storage::disk('public')->files(self::FOLDER) as $file) {
            if (! $used->has($file)) {
                Storage::disk('public')->delete($file);
                $removed++;
            }
        }

        return $removed;
    }

    protected function open(UploadedFile $photo): \GdImage
    {
        $path = $photo->getRealPath();
        $image = @imagecreatefromstring((string) file_get_contents($path));

        if (! $image) {
            throw ValidationException::withMessages(['photo' => 'Não conseguimos ler essa imagem. Tente uma foto JPG ou PNG.']);
        }

        $orientation = 1;

        if (function_exists('exif_read_data') && in_array(@exif_imagetype($path), [IMAGETYPE_JPEG], true)) {
            $orientation = (int) (@exif_read_data($path)['Orientation'] ?? 1);
        }

        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };

        if ($rotated !== $image) {
            imagedestroy($image);
        }

        return $rotated;
    }
}
