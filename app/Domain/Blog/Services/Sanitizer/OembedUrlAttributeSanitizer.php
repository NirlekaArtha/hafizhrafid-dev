<?php

declare(strict_types=1);

namespace App\Domain\Blog\Services\Sanitizer;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

final class OembedUrlAttributeSanitizer implements AttributeSanitizerInterface
{
    /**
     * @var list<string>
     */
    private const array ALLOWED_HOSTS = [
        'youtube.com',
        'www.youtube.com',
        'youtu.be',
        'youtube-nocookie.com',
        'www.youtube-nocookie.com',
        'vimeo.com',
        'www.vimeo.com',
        'player.vimeo.com',
    ];

    /**
     * @return list<string>
     */
    public function getSupportedElements(): array
    {
        return ['oembed'];
    }

    /**
     * @return list<string>
     */
    public function getSupportedAttributes(): array
    {
        return ['url'];
    }

    public function sanitizeAttribute(
        string $element,
        string $attribute,
        string $value,
        HtmlSanitizerConfig $config,
    ): ?string {
        $trimmed = trim($value);

        if ($trimmed === '' || preg_match('/[\x00-\x20\x7F]/', $trimmed) === 1) {
            return null;
        }

        $parts = parse_url($trimmed);

        if ($parts === false) {
            return null;
        }

        $scheme = isset($parts['scheme']) ? strtolower($parts['scheme']) : '';
        $host = isset($parts['host']) ? strtolower($parts['host']) : '';

        if ($scheme !== 'https' || $host === '' || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return null;
        }

        if (! in_array($host, self::ALLOWED_HOSTS, true)) {
            return null;
        }

        return $trimmed;
    }
}
