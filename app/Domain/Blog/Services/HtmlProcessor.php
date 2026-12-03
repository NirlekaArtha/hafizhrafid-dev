<?php

declare(strict_types=1);

namespace App\Domain\Blog\Services;

use App\Domain\Blog\Contracts\CodeHighlighterInterface;
use App\Domain\Blog\Data\ProcessedHtml;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Support\Str;

final class HtmlProcessor
{
    private readonly LocalImageDimensionResolver $imageDimensionResolver;

    private readonly CodeHighlighterInterface $codeHighlighter;

    public function __construct(
        ?LocalImageDimensionResolver $imageDimensionResolver = null,
        private readonly ?string $internalHost = null,
        ?CodeHighlighterInterface $codeHighlighter = null,
    ) {
        $this->codeHighlighter = $codeHighlighter ?? new PhikiCodeHighlighter;

        $this->imageDimensionResolver = $imageDimensionResolver ?? new LocalImageDimensionResolver(
            internalHost: $internalHost,
        );
    }

    public function process(?string $html): ProcessedHtml
    {
        if ($html === null || trim($html) === '') {
            return new ProcessedHtml('', []);
        }

        $document = HTMLDocument::createFromString(
            '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>'.$html.'</body></html>',
            LIBXML_NOERROR,
        );

        $body = $document->body;

        if ($body === null) {
            return new ProcessedHtml('', []);
        }

        $toc = $this->processHeadings($body);
        $this->processCodeBlocks($document, $body);
        $this->processImages($body);
        $this->processLinks($body);

        return new ProcessedHtml($body->innerHTML, $toc);
    }

    /**
     * @return list<array{id: string, text: string, level: int}>
     */
    private function processHeadings(Element $body): array
    {
        $toc = [];
        $usedIds = [];

        foreach ($body->querySelectorAll('h2, h3, h4') as $node) {
            $text = trim((string) preg_replace('/\s+/u', ' ', $node->textContent));

            if ($text === '') {
                continue;
            }

            $baseId = Str::slug($text);

            if ($baseId === '') {
                $baseId = 'section';
            }

            $id = $this->uniqueHeadingId($baseId, $usedIds);
            $node->setAttribute('id', $id);

            $level = (int) substr(strtolower($node->tagName), 1);

            $toc[] = [
                'id' => $id,
                'text' => $text,
                'level' => $level,
            ];
        }

        return $toc;
    }

    /**
     * Replace each CKEditor code block with a highlighted, wrapped block. The copy button is
     * added client-side so the stored HTML carries no locale-bound UI text.
     */
    private function processCodeBlocks(HTMLDocument $document, Element $body): void
    {
        foreach ($body->querySelectorAll('pre') as $pre) {
            // Already processed (re-saving rendered HTML must not nest wrappers).
            if ($pre->closest('.code-block') !== null) {
                continue;
            }

            $code = $pre->querySelector('code');
            $language = $code !== null ? $this->languageFromClass((string) $code->getAttribute('class')) : null;

            $highlighted = $this->codeHighlighter->highlight(
                rtrim($pre->textContent, "\r\n"),
                $language,
            );

            $wrapper = $document->createElement('div');
            $wrapper->setAttribute('class', 'code-block');

            if ($language !== null) {
                $wrapper->setAttribute('data-language', $language);
            }

            $header = $document->createElement('div');
            $header->setAttribute('class', 'code-block__header');

            $label = $document->createElement('span');
            $label->setAttribute('class', 'code-block__language');
            $label->textContent = $language ?? '';
            $header->appendChild($label);

            $content = $document->createElement('div');
            $content->setAttribute('class', 'code-block__body');
            $content->innerHTML = $highlighted;

            $highlightedPre = $content->querySelector('pre');

            if ($highlightedPre !== null) {
                $highlightedPre->setAttribute('tabindex', '0');
            }

            $wrapper->appendChild($header);
            $wrapper->appendChild($content);
            $pre->replaceWith($wrapper);
        }
    }

    private function languageFromClass(string $class): ?string
    {
        if (preg_match('/(?:^|\s)language-([a-z0-9_-]+)(?:\s|$)/i', $class, $matches) !== 1) {
            return null;
        }

        return strtolower($matches[1]);
    }

    /**
     * @param  array<string, true>  $usedIds
     */
    private function uniqueHeadingId(string $baseId, array &$usedIds): string
    {
        if (! isset($usedIds[$baseId])) {
            $usedIds[$baseId] = true;

            return $baseId;
        }

        $suffix = 2;

        while (isset($usedIds["{$baseId}-{$suffix}"])) {
            $suffix++;
        }

        $candidate = "{$baseId}-{$suffix}";
        $usedIds[$candidate] = true;

        return $candidate;
    }

    private function processImages(Element $body): void
    {
        foreach ($body->querySelectorAll('img') as $node) {
            if (! $node->hasAttribute('alt')) {
                $node->setAttribute('alt', '');
            }

            $node->setAttribute('loading', 'lazy');
            $node->setAttribute('decoding', 'async');

            $hasWidth = $this->hasPositiveIntegerAttribute($node, 'width');
            $hasHeight = $this->hasPositiveIntegerAttribute($node, 'height');

            if ((! $hasWidth || ! $hasHeight) && $node->hasAttribute('src')) {
                $dimensions = $this->imageDimensionResolver->resolve((string) $node->getAttribute('src'));

                if ($dimensions !== null) {
                    $node->setAttribute('width', (string) $dimensions['width']);
                    $node->setAttribute('height', (string) $dimensions['height']);
                }
            }
        }
    }

    private function processLinks(Element $body): void
    {
        $internalHost = $this->resolveInternalHost();

        foreach ($body->querySelectorAll('a') as $node) {
            $href = trim((string) $node->getAttribute('href'));
            $isExternal = $this->isExternalHref($href, $internalHost);
            $opensNewTab = strtolower(trim((string) $node->getAttribute('target'))) === '_blank';

            if ($isExternal) {
                $this->mergeRelTokens($node, ['noopener', 'noreferrer']);
            } elseif ($opensNewTab) {
                $this->mergeRelTokens($node, ['noopener']);
            }
        }
    }

    private function isExternalHref(string $href, ?string $internalHost): bool
    {
        if ($href === '' || str_starts_with($href, '#') || str_starts_with($href, '?')) {
            return false;
        }

        if (str_starts_with($href, '//')) {
            $host = parse_url('https:'.$href, PHP_URL_HOST);

            if (! is_string($host) || $host === '') {
                return false;
            }

            return $internalHost === null || strcasecmp($host, $internalHost) !== 0;
        }

        if (str_starts_with($href, '/')) {
            return false;
        }

        $scheme = parse_url($href, PHP_URL_SCHEME);

        if (! is_string($scheme) || ! in_array(strtolower($scheme), ['http', 'https'], true)) {
            return false;
        }

        $host = parse_url($href, PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return false;
        }

        return $internalHost === null || strcasecmp($host, $internalHost) !== 0;
    }

    /**
     * @param  list<string>  $requiredTokens
     */
    private function mergeRelTokens(Element $element, array $requiredTokens): void
    {
        $existing = trim((string) $element->getAttribute('rel'));
        $tokens = $existing === ''
            ? []
            : (preg_split('/\s+/', $existing, -1, PREG_SPLIT_NO_EMPTY) ?: []);

        $normalized = array_map(static fn (string $token): string => strtolower($token), $tokens);

        foreach ($requiredTokens as $token) {
            if (! in_array($token, $normalized, true)) {
                $normalized[] = $token;
            }
        }

        $element->setAttribute('rel', implode(' ', array_values(array_unique($normalized))));
    }

    private function hasPositiveIntegerAttribute(Element $element, string $attribute): bool
    {
        if (! $element->hasAttribute($attribute)) {
            return false;
        }

        $value = trim((string) $element->getAttribute($attribute));

        return ctype_digit($value) && (int) $value > 0;
    }

    private function resolveInternalHost(): ?string
    {
        if ($this->internalHost !== null && trim($this->internalHost) !== '') {
            return strtolower(trim($this->internalHost));
        }

        return $this->imageDimensionResolver->resolveInternalHost();
    }
}
