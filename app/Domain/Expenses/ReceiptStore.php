<?php

namespace App\Domain\Expenses;

use finfo;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Receipts live on the private `local` disk; only ExpenseReceiptController serves them. */
class ReceiptStore
{
    private const MAX_BYTES = 2 * 1024 * 1024;

    private const MAX_SIDE = 1600;

    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];

    /** Validates, re-encodes images (strips metadata) and writes under a random name; returns the path. */
    public function store(UploadedFile $file): string
    {
        if ($file->getSize() > self::MAX_BYTES || ! in_array(strtolower($file->getClientOriginalExtension()), ['jpg', 'jpeg', 'png', 'webp', 'pdf'], true)) {
            $this->reject();
        }
        $bytes = (string) file_get_contents($file->getRealPath());
        $ext = self::TYPES[(new finfo(FILEINFO_MIME_TYPE))->buffer($bytes)] ?? $this->reject();
        if ($ext !== 'pdf') {
            $bytes = $this->reencode($bytes, $ext, $file->getRealPath());
        }

        $path = 'receipts/'.now()->format('Y/m').'/'.Str::random(40).'.'.$ext;
        if (! Storage::disk('local')->put($path, $bytes)) {
            throw ValidationException::withMessages(['receipt' => __('expenses.errors.receipt_store_failed')]);
        }

        return $path;
    }

    public function remove(string $path): void
    {
        Storage::disk('local')->delete($path);
    }

    private function reencode(string $bytes, string $ext, string $source): string
    {
        $info = @getimagesizefromstring($bytes);
        // Pixel cap: a tiny file can decode into gigabytes.
        $img = $info && $info[0] * $info[1] <= 16_000_000 ? @imagecreatefromstring($bytes) : false;
        if (! $img) {
            $this->reject();
        }

        $long = max(imagesx($img), imagesy($img));
        if ($long > self::MAX_SIDE) {
            $img = imagescale($img, max(1, (int) round(imagesx($img) * self::MAX_SIDE / $long)), max(1, (int) round(imagesy($img) * self::MAX_SIDE / $long))) ?: throw new RuntimeException('receipt resize failed');
        }
        if ($ext === 'jpg') {
            $img = $this->upright($img, $source);
        }

        ob_start();
        if ($ext === 'jpg') {
            imagejpeg($img, null, 85);
        } else {
            imagepalettetotruecolor($img);
            imagealphablending($img, false);
            imagesavealpha($img, true);
            $ext === 'png' ? imagepng($img) : imagewebp($img, null, 85);
        }

        return (string) ob_get_clean();
    }

    /** Phone photos carry their rotation in EXIF, which re-encoding drops. */
    private function upright(GdImage $img, string $source): GdImage
    {
        $exif = function_exists('exif_read_data') ? @exif_read_data($source) : false;
        $angle = [3 => 180, 6 => -90, 8 => 90][$exif['Orientation'] ?? 0] ?? 0;

        return $angle ? (imagerotate($img, $angle, 0) ?: $img) : $img;
    }

    private function reject(): never
    {
        throw ValidationException::withMessages(['receipt' => __('expenses.errors.receipt_invalid')]);
    }
}
