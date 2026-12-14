<?php

namespace App\Domain\Products;

use App\Models\Product;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProductImageService
{
    /** Validates, re-encodes (GD) to 1200px max plus a 200px thumb under a random name; returns the main disk path. Touches nothing else. */
    public function store(Product $p, UploadedFile $file): string
    {
        Validator::make(['image' => $file], ['image' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:2048']])->validate();

        $bytes = (string) file_get_contents($file->getRealPath());
        $info = @getimagesizefromstring($bytes);
        $img = ($info && $info[0] > 0 && $info[1] > 0 && $info[0] * $info[1] <= 16_000_000) ? @imagecreatefromstring($bytes) : false;
        if (! $img) {
            throw ValidationException::withMessages(['image' => 'The image must be a valid image.']);
        }

        $png = $info[2] === IMAGETYPE_PNG;
        $ext = $png ? 'png' : 'jpg';
        $name = Str::random(40);
        $dir = "products/{$p->id}";

        Storage::disk('public')->put("$dir/$name.$ext", $this->encode($this->fit($img, 1200), $png));
        Storage::disk('public')->put("$dir/{$name}_t.$ext", $this->encode($this->fit($img, 200), $png));

        return "$dir/$name.$ext";
    }

    public function remove(Product $p): void
    {
        $this->removePath($p->image_path);
    }

    /** Deletes a stored main image and its thumbnail. */
    public function removePath(?string $path): void
    {
        if ($path) {
            Storage::disk('public')->delete([$path, preg_replace('/(\.\w+)$/', '_t$1', $path)]);
        }
    }

    private function fit(\GdImage $img, int $max): \GdImage
    {
        return max(imagesx($img), imagesy($img)) > $max
            ? (imagescale($img, imagesx($img) >= imagesy($img) ? $max : (int) round($max * imagesx($img) / imagesy($img))) ?: $img)
            : $img;
    }

    private function encode(\GdImage $img, bool $png): string
    {
        ob_start();
        if ($png) {
            imagealphablending($img, false);
            imagesavealpha($img, true);
            imagepng($img);
        } else {
            imagejpeg($img, null, 85);
        }

        return (string) ob_get_clean();
    }
}
