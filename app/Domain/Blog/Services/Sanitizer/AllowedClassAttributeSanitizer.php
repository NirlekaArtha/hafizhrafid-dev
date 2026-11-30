<?php

declare(strict_types=1);

namespace App\Domain\Blog\Services\Sanitizer;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

final class AllowedClassAttributeSanitizer implements AttributeSanitizerInterface
{
    private const string CODE_LANGUAGE_PATTERN = '/^language-[a-z0-9_-]+$/i';

    /**
     * @var list<string>
     */
    private const array ALLOWED_FIGURE_CLASSES = [
        'image',
        'image-inline',
        'image-style-align-left',
        'image-style-align-right',
        'image-style-block-align-left',
        'image-style-block-align-right',
        'image-style-side',
        'table',
        'media',
    ];

    /**
     * @return list<string>
     */
    public function getSupportedElements(): array
    {
        return ['code', 'figure'];
    }

    /**
     * @return list<string>
     */
    public function getSupportedAttributes(): array
    {
        return ['class'];
    }

    public function sanitizeAttribute(
        string $element,
        string $attribute,
        string $value,
        HtmlSanitizerConfig $config,
    ): ?string {
        $tokens = preg_split('/\s+/', trim($value), -1, PREG_SPLIT_NO_EMPTY);

        if ($tokens === false || $tokens === []) {
            return null;
        }

        $allowed = [];

        foreach ($tokens as $token) {
            $normalized = strtolower($token);

            if ($element === 'code' && preg_match(self::CODE_LANGUAGE_PATTERN, $normalized) === 1) {
                $allowed[] = $normalized;
            } elseif ($element === 'figure' && in_array($normalized, self::ALLOWED_FIGURE_CLASSES, true)) {
                $allowed[] = $normalized;
            }
        }

        $allowed = array_values(array_unique($allowed));

        return $allowed === [] ? null : implode(' ', $allowed);
    }
}
