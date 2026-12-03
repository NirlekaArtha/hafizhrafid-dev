<?php

declare(strict_types=1);

namespace App\Domain\Localization\Services;

use App\Domain\Localization\Data\ProtectedHtml;
use App\Domain\Localization\Exceptions\TranslationException;
use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;

final readonly class PlaceholderProtector
{
    private const string PLACEHOLDER_TOKEN_PATTERN = '/(?:\[\[\s*(X\d+)\s*\]\]|%5B%5B\s*(X\d+)\s*%5D%5D)/i';

    private const string BARE_URL_PATTERN = '/(?:https?:\/\/|mailto:)[^\s<>"{}|\\\\^`]+/i';

    /**
     * Replace <pre>, <code>, URL attributes, and bare URLs with LLM-safe tokens like [[X0]].
     */
    public function protect(string $html): ProtectedHtml
    {
        if (trim($html) === '') {
            return new ProtectedHtml($html);
        }

        $document = HTMLDocument::createFromString(
            '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>'.$html.'</body></html>',
            LIBXML_NOERROR,
        );

        $body = $document->body;

        if ($body === null) {
            return new ProtectedHtml($html);
        }

        $reservedIds = $this->findExistingTokenIds($html);
        $placeholders = [];
        $counter = 0;

        // 1. Protect <pre> blocks first so nested <code> inside <pre> is captured as one unit.
        foreach ($body->querySelectorAll('pre') as $node) {
            if (! $node->isConnected) {
                continue;
            }

            $id = $this->nextId($counter, $reservedIds);
            $placeholders[$id] = [
                'type' => 'html',
                'value' => $document->saveHtml($node),
            ];

            $node->parentNode?->replaceChild($document->createTextNode("[[{$id}]]"), $node);
        }

        // 2. Protect remaining inline <code> elements.
        foreach ($body->querySelectorAll('code') as $node) {
            if (! $node->isConnected) {
                continue;
            }

            $id = $this->nextId($counter, $reservedIds);
            $placeholders[$id] = [
                'type' => 'html',
                'value' => $document->saveHtml($node),
            ];

            $node->parentNode?->replaceChild($document->createTextNode("[[{$id}]]"), $node);
        }

        // 3. Protect URL attributes (href, src, and oembed[url]).
        foreach ($body->querySelectorAll('[href], [src], oembed[url]') as $node) {
            $attributes = strtolower($node->tagName) === 'oembed'
                ? ['href', 'src', 'url']
                : ['href', 'src'];

            foreach ($attributes as $attribute) {
                if (! $node->hasAttribute($attribute)) {
                    continue;
                }

                $value = $node->getAttribute($attribute);

                if ($value === null || trim($value) === '') {
                    continue;
                }

                $id = $this->nextId($counter, $reservedIds);
                $placeholders[$id] = [
                    'type' => 'url',
                    'value' => $value,
                ];

                $node->setAttribute($attribute, "[[{$id}]]");
            }
        }

        // 4. Protect bare URLs in remaining text nodes.
        $this->protectBareUrls($body, $placeholders, $counter, $reservedIds);

        return new ProtectedHtml(
            html: $body->innerHTML,
            placeholders: $placeholders,
        );
    }

    /**
     * Restore protected <pre>, <code>, and URL placeholders into translated HTML in a single pass.
     */
    public function restore(string $translatedHtml, ProtectedHtml $protected): string
    {
        if ($protected->isEmpty()) {
            return $translatedHtml;
        }

        $placeholders = $protected->placeholders;
        $restoredIds = [];

        $restored = preg_replace_callback(
            self::PLACEHOLDER_TOKEN_PATTERN,
            static function (array $matches) use ($placeholders, &$restoredIds): string {
                $rawId = strtoupper($matches[1] !== '' ? $matches[1] : $matches[2]);

                if (! isset($placeholders[$rawId])) {
                    return $matches[0];
                }

                $restoredIds[$rawId] = true;
                $item = $placeholders[$rawId];

                return $item['type'] === 'url'
                    ? htmlspecialchars($item['value'], ENT_QUOTES | ENT_HTML5, 'UTF-8')
                    : $item['value'];
            },
            $translatedHtml,
        );

        if ($restored === null) {
            throw TranslationException::corruptedPlaceholders(
                array_map(static fn (string $id): string => "[[{$id}]]", array_keys($placeholders)),
            );
        }

        $missing = [];

        foreach (array_keys($placeholders) as $id) {
            if (! isset($restoredIds[$id])) {
                $missing[] = "[[{$id}]]";
            }
        }

        if ($missing !== []) {
            throw TranslationException::corruptedPlaceholders($missing);
        }

        return $restored;
    }

    /**
     * @param  array<string, array{type: 'html'|'url', value: string}>  $placeholders
     * @param  array<string, true>  $reservedIds
     */
    private function protectBareUrls(
        Element $root,
        array &$placeholders,
        int &$counter,
        array $reservedIds,
    ): void {
        foreach ($this->collectTextNodes($root) as $textNode) {
            $text = $textNode->data;

            if (preg_match(self::BARE_URL_PATTERN, $text) !== 1) {
                continue;
            }

            $updated = preg_replace_callback(
                self::BARE_URL_PATTERN,
                function (array $matches) use (&$placeholders, &$counter, $reservedIds): string {
                    [$url, $trailing] = $this->splitTrailingPunctuation($matches[0]);

                    if (preg_match('/^(?:https?:\/\/|mailto:).+/i', $url) !== 1) {
                        return $matches[0];
                    }

                    $id = $this->nextId($counter, $reservedIds);
                    $placeholders[$id] = [
                        'type' => 'url',
                        'value' => $url,
                    ];

                    return "[[{$id}]]".$trailing;
                },
                $text,
            );

            if ($updated !== null) {
                $textNode->data = $updated;
            }
        }
    }

    /**
     * @return list<Text>
     */
    private function collectTextNodes(Node $root): array
    {
        $nodes = [];
        $stack = [$root];

        while ($stack !== []) {
            $current = array_pop($stack);

            if ($current instanceof Text) {
                $nodes[] = $current;

                continue;
            }

            $children = [];

            foreach ($current->childNodes as $child) {
                $children[] = $child;
            }

            for ($index = count($children) - 1; $index >= 0; $index--) {
                $stack[] = $children[$index];
            }
        }

        return $nodes;
    }

    /**
     * Separate sentence-ending punctuation and unbalanced closing brackets from a bare URL.
     *
     * @return array{0: string, 1: string}
     */
    private function splitTrailingPunctuation(string $candidate): array
    {
        $url = $candidate;
        $trailing = '';

        while ($url !== '') {
            $last = substr($url, -1);

            if (in_array($last, ['.', ',', ';', ':', '!', '?', "'", '"'], true)) {
                $url = substr($url, 0, -1);
                $trailing = $last.$trailing;

                continue;
            }

            if ($last === ')' && substr_count($url, ')') > substr_count($url, '(')) {
                $url = substr($url, 0, -1);
                $trailing = $last.$trailing;

                continue;
            }

            if ($last === ']' && substr_count($url, ']') > substr_count($url, '[')) {
                $url = substr($url, 0, -1);
                $trailing = $last.$trailing;

                continue;
            }

            break;
        }

        return [$url, $trailing];
    }

    /**
     * @return array<string, true>
     */
    private function findExistingTokenIds(string $html): array
    {
        if (preg_match_all(self::PLACEHOLDER_TOKEN_PATTERN, $html, $matches, PREG_SET_ORDER) < 1) {
            return [];
        }

        $reserved = [];

        foreach ($matches as $match) {
            $rawId = strtoupper($match[1] !== '' ? $match[1] : ($match[2] ?? ''));

            if ($rawId !== '') {
                $reserved[$rawId] = true;
            }
        }

        return $reserved;
    }

    /**
     * @param  array<string, true>  $reservedIds
     */
    private function nextId(int &$counter, array $reservedIds): string
    {
        do {
            $id = 'X'.$counter++;
        } while (isset($reservedIds[$id]));

        return $id;
    }
}
