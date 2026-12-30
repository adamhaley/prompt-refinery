<?php

namespace App\Http\Controllers;

use App\Models\PromptReferenceImage;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PromptReferenceImageController extends Controller
{
    public function show(PromptReferenceImage $referenceImage): StreamedResponse
    {
        return Storage::disk($referenceImage->disk)->response(
            $referenceImage->path,
            $referenceImage->filename,
            [
                'Content-Type' => $referenceImage->mime_type,
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => 'sandbox',
            ],
            'inline',
        );
    }
}
