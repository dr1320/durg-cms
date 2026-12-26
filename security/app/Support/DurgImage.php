<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Logo / favicon upload guard, the counterpart of DURG-FW's GUI_HARDEN_PICTURE,
 * GUI_UPLOAD_GUARDS and GUI_LOGO_MAX_KB / GUI_LOGO_MAX_PIXELS:
 *  - only real PNG, JPEG or GIF (magic bytes), never SVG or HTML;
 *  - at most DURG_LOGO_MAX_KB and DURG_LOGO_MAX_PIXELS in each direction;
 *  - the picture is decoded and REBUILT as a fresh PNG with GD, so metadata,
 *    trailing data and polyglot payloads (the gap DURG-FW lists as known) are dropped;
 *  - stored under a random name; nginx serves /storage with nosniff and a
 *    sandboxing Content-Security-Policy.
 * A favicon may also be a Windows .ico (checked by its header, size-limited, stored as is).
 */
class DurgImage
{
    public static function store(UploadedFile $file, string $field, bool $allowIco = false): string
    {
        $maxKb = (int) config('durg-security.uploads.logo_max_kb', 512);
        $maxPx = (int) config('durg-security.uploads.logo_max_pixels', 1000);
        $fail = fn (string $m) => throw ValidationException::withMessages([$field => $m]);

        if (!$file->isValid()) {
            $fail('The upload failed.');
        }
        if ($file->getSize() > $maxKb * 1024 || $file->getSize() < 16) {
            $fail("The image must be between 16 bytes and {$maxKb} kB.");
        }
        $bytes = (string) file_get_contents($file->getRealPath());
        $head = substr($bytes, 0, 8);

        if ($allowIco && str_starts_with($head, "\x00\x00\x01\x00")) {
            $name = 'customization/' . Str::random(40) . '.ico';
            Storage::disk('public')->put($name, $bytes);
            return Storage::url($name);
        }

        $isPng = str_starts_with($head, "\x89PNG\r\n\x1a\n");
        $isJpg = str_starts_with($head, "\xFF\xD8\xFF");
        $isGif = str_starts_with($head, 'GIF87a') || str_starts_with($head, 'GIF89a');
        if (!($isPng || $isJpg || $isGif)) {
            $fail('Only PNG, JPEG or GIF images are accepted' . ($allowIco ? ' (or a .ico icon)' : '') . '. SVG is not accepted.');
        }
        $info = @getimagesizefromstring($bytes);
        if ($info === false || $info[0] < 1 || $info[1] < 1) {
            $fail('The file is not a readable image.');
        }
        if ($info[0] > $maxPx || $info[1] > $maxPx) {
            $fail("The image may be at most {$maxPx} x {$maxPx} pixels.");
        }
        if (!function_exists('imagecreatefromstring')) {
            $fail('Image processing (GD) is not available on this server.');
        }
        $img = @imagecreatefromstring($bytes);
        if ($img === false) {
            $fail('The image could not be decoded.');
        }
        // rebuild: a new true-colour canvas with alpha, the decoded pixels copied in
        $w = imagesx($img);
        $h = imagesy($img);
        $out = imagecreatetruecolor($w, $h);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopy($out, $img, 0, 0, 0, 0, $w, $h);
        ob_start();
        imagepng($out, null, 9);
        $png = (string) ob_get_clean();
        imagedestroy($img);
        imagedestroy($out);

        $name = 'customization/' . Str::random(40) . '.png';
        Storage::disk('public')->put($name, $png);
        return Storage::url($name);
    }
}
