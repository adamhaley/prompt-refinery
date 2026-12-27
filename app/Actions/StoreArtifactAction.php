<?php

namespace App\Actions;

use App\Models\Artifact;
use App\Models\TestRun;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class StoreArtifactAction
{
    private const DIMENSION_MIME_TYPES = ['image/png', 'image/jpeg', 'image/webp'];

    public function __invoke(TestRun $testRun, string $filename, string $mimeType, string $contents): Artifact
    {
        $disk = config('filesystems.artifacts_disk');
        $safeName = $this->sanitiseFilename($filename);
        $path = "test-runs/{$testRun->id}/".Str::uuid().'-'.$safeName;

        Storage::disk($disk)->put($path, $contents);

        $width = null;
        $height = null;

        if (in_array($mimeType, self::DIMENSION_MIME_TYPES, true)) {
            $size = @getimagesizefromstring($contents);

            if ($size !== false) {
                [$width, $height] = $size;
            }
        }

        return $testRun->artifacts()->create([
            'disk' => $disk,
            'path' => $path,
            'filename' => $safeName,
            'mime_type' => $mimeType,
            'size_bytes' => strlen($contents),
            'checksum' => hash('sha256', $contents),
            'width' => $width,
            'height' => $height,
        ]);
    }

    private function sanitiseFilename(string $filename): string
    {
        $basename = basename(str_replace('\\', '/', $filename));
        $safe = preg_replace('/[^A-Za-z0-9._-]+/', '_', $basename);
        $safe = ltrim((string) $safe, '.');

        return $safe === '' ? 'file' : $safe;
    }
}
