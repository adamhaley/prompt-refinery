<?php

namespace App\Services;

use App\Models\PromptReferenceImage;
use App\Models\PromptVersion;
use Illuminate\Support\Collection;

class StyleSpecInjector
{
    public function systemPromptFor(PromptVersion $version): ?string
    {
        $styleSpec = $version->styleSpecVersion;

        if ($styleSpec === null) {
            return $version->system_prompt;
        }

        $lines = ["Style spec: {$styleSpec->prompt?->name} ({$styleSpec->branch_name} v{$styleSpec->version_number})"];

        foreach ([$styleSpec->system_prompt, $styleSpec->user_prompt_template, $styleSpec->developer_prompt] as $text) {
            if ($text !== null && $text !== '') {
                $lines[] = $text;
            }
        }

        foreach ($styleSpec->referenceImages as $image) {
            $lines[] = "Reference image: {$image->filename}".($image->caption ? " - {$image->caption}" : '');
        }

        $block = implode("\n", $lines);

        return $version->system_prompt ? $version->system_prompt."\n\n".$block : $block;
    }

    /**
     * @return Collection<int, PromptReferenceImage>
     */
    public function referenceImagesFor(PromptVersion $version): Collection
    {
        return $version->styleSpecVersion?->referenceImages ?? new Collection;
    }
}
