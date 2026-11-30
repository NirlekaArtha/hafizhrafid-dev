<?php

declare(strict_types=1);

namespace App\Domain\Blog\Services\Sanitizer;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

final class SafeLinkAttributeSanitizer implements AttributeSanitizerInterface
{
    /**
     * @var list<string>
     */
    private const array ALLOWED_REL_TOKENS = [
        'noopener',
        'noreferrer',
        'nofollow',
    ];

    /**
     * @return list<string>
     */
    public function getSupportedElements(): array
    {
        return ['a'];
    }

    /**
     * @return list<string>
     */
    public function getSupportedAttributes(): array
    {
        return ['target', 'rel'];
    }

    public function sanitizeAttribute(
        string $element,
        string $attribute,
        string $value,
        HtmlSanitizerConfig $config,
    ): ?string {
        if ($attribute === 'target') {
            return strtolower(trim($value)) === '_blank' ? '_blank' : null;
        }

        $tokens = preg_split('/\s+/', trim($value), -1, PREG_SPLIT_NO_EMPTY);

        if ($tokens === false || $tokens === []) {
            return null;
        }

        $allowed = [];

        foreach ($tokens as $token) {
            $normalized = strtolower($token);

            if (in_array($normalized, self::ALLOWED_REL_TOKENS, true)) {
                $allowed[] = $normalized;
            }
        }

        $allowed = array_values(array_unique($allowed));

        return $allowed === [] ? null : implode(' ', $allowed);
    }
}
