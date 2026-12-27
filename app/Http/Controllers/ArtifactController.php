<?php

namespace App\Http\Controllers;

use App\Models\Artifact;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ArtifactController extends Controller
{
    public function show(Artifact $artifact): StreamedResponse
    {
        return Storage::disk($artifact->disk)->response(
            $artifact->path,
            $artifact->filename,
            [
                'Content-Type' => $artifact->mime_type,
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => 'sandbox',
            ],
            'inline',
        );
    }

    public function download(Artifact $artifact): StreamedResponse
    {
        return Storage::disk($artifact->disk)->download($artifact->path, $artifact->filename, [
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => 'sandbox',
        ]);
    }
}
