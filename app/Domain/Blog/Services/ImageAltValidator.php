<?php

declare(strict_types=1);

namespace App\Domain\Blog\Services;

use DOMDocument;

final class ImageAltValidator
{
    /**
     * Count <img> elements in an HTML fragment that are missing a non-empty alt attribute.
     */
    public function countMissingAlt(?string $html): int
    {
        if ($html === null || trim($html) === '') {
            return 0;
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previousErrorState = libxml_use_internal_errors(true);

        try {
            $document->loadHTML(
                '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>'.$html.'</body></html>',
                LIBXML_NOERROR | LIBXML_NOWARNING,
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorState);
        }

        $missing = 0;

        foreach ($document->getElementsByTagName('img') as $image) {
            if (! $image->hasAttribute('alt')) {
                $missing++;

                continue;
            }

            $normalizedAlt = preg_replace('/^[\pZ\pC]+|[\pZ\pC]+$/u', '', $image->getAttribute('alt'));

            if ($normalizedAlt === null || $normalizedAlt === '') {
                $missing++;
            }
        }

        return $missing;
    }

    public function hasMissingAlt(?string $html): bool
    {
        return $this->countMissingAlt($html) > 0;
    }
}
