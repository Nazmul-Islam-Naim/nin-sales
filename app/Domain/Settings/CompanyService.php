<?php

namespace App\Domain\Settings;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class CompanyService
{
    private const FIELDS = ['company_name', 'company_address', 'company_phone', 'bin', 'currency_symbol', 'invoice_footer', 'invoice_language', 'default_language'];

    public function __construct(private SettingService $settings) {}

    public function save(array $data, ?UploadedFile $logo, bool $removeLogo, User $by): void
    {
        // Server-side check so a crafted request cannot bypass the hidden form.
        Gate::forUser($by)->authorize('settings.manage');

        $values = array_intersect_key($data, array_flip(self::FIELDS));
        if ($this->settings->string('tax_mode') === 'off') {
            unset($values['bin']); // BIN exists only when VAT is on (spec 024)
        } elseif ($this->settings->string('tax_mode') === 'registered' && array_key_exists('bin', $values) && blank($values['bin'])) {
            throw ValidationException::withMessages(['bin' => __('vat.errors.bin_required')]);
        }
        Validator::make($data, ['company_name' => ['required', 'string', 'max:150']])->validate();

        $old = $this->settings->get('logo_path');
        $new = $logo ? $this->storeLogo($logo) : null;
        if ($new) {
            $values['logo_path'] = $new;
        } elseif ($removeLogo) {
            $values['logo_path'] = null;
        }

        try {
            $this->settings->setMany($values, $by);
        } catch (Throwable $e) {
            $new && Storage::disk('public')->delete($new);
            throw $e;
        }

        if (array_key_exists('logo_path', $values) && $old) {
            Storage::disk('public')->delete($old); // only after the new one is saved
        }
    }

    /** Validates, re-encodes (GD, max 400px wide, PNG keeps transparency) under a random name; returns the disk path. */
    private function storeLogo(UploadedFile $file): string
    {
        Validator::make(['logo' => $file], ['logo' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:1024']])->validate();

        $bytes = (string) file_get_contents($file->getRealPath());
        $info = @getimagesizefromstring($bytes);
        // 4000x4000 cap keeps decode memory bounded; getimagesize reads the real header, not the extension.
        $img = ($info && $info[0] > 0 && $info[1] > 0 && $info[0] * $info[1] <= 16_000_000) ? @imagecreatefromstring($bytes) : false;
        if (! $img) {
            throw ValidationException::withMessages(['logo' => 'The logo must be a valid image.']);
        }
        if (imagesx($img) > 400) {
            $img = imagescale($img, 400);
        }
        imagealphablending($img, false);
        imagesavealpha($img, true);

        ob_start();
        imagepng($img);
        $png = (string) ob_get_clean();

        $path = 'logos/'.Str::random(40).'.png';
        Storage::disk('public')->put($path, $png);

        return $path;
    }
}
