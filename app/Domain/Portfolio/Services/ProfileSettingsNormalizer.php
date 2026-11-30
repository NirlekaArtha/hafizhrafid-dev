<?php

declare(strict_types=1);

namespace App\Domain\Portfolio\Services;

use App\Domain\Portfolio\Enums\TimelineItemType;

/**
 * Normalizes profile settings payloads to match the TDD §4.3 JSON contract.
 */
final class ProfileSettingsNormalizer
{
    /**
     * @return array{id: string, en: string}
     */
    public function bilingualText(mixed $value): array
    {
        if (! is_array($value)) {
            return ['id' => '', 'en' => ''];
        }

        return [
            'id' => is_string($value['id'] ?? null) ? trim($value['id']) : '',
            'en' => is_string($value['en'] ?? null) ? trim($value['en']) : '',
        ];
    }

    /**
     * @return list<array{group: array{id: string, en: string}, items: list<string>}>
     */
    public function skills(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $result = [];

        foreach ($value as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $rawItems = is_array($entry['items'] ?? null) ? $entry['items'] : [];
            $items = [];

            foreach ($rawItems as $item) {
                if (is_string($item) && trim($item) !== '') {
                    $items[] = trim($item);
                }
            }

            $result[] = [
                'group' => $this->bilingualText($entry['group'] ?? null),
                'items' => $items,
            ];
        }

        return $result;
    }

    /**
     * @return list<array{period: string, type: string, title: array{id: string, en: string}, organization: string, description: array{id: string, en: string}}>
     */
    public function timeline(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $result = [];

        foreach ($value as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $rawType = $entry['type'] ?? null;
            $type = match (true) {
                $rawType instanceof TimelineItemType => $rawType->value,
                is_string($rawType) => (TimelineItemType::tryFrom($rawType) ?? TimelineItemType::Experience)->value,
                default => TimelineItemType::Experience->value,
            };

            $result[] = [
                'period' => is_string($entry['period'] ?? null) ? trim($entry['period']) : '',
                'type' => $type,
                'title' => $this->bilingualText($entry['title'] ?? null),
                'organization' => is_string($entry['organization'] ?? null) ? trim($entry['organization']) : '',
                'description' => $this->bilingualText($entry['description'] ?? null),
            ];
        }

        return $result;
    }

    /**
     * @return array{github: ?string, linkedin: ?string, email: ?string}
     */
    public function socialLinks(mixed $value, bool $ensureMailtoPrefix = false): array
    {
        if (! is_array($value)) {
            return ['github' => null, 'linkedin' => null, 'email' => null];
        }

        $email = $this->nullableString($value['email'] ?? null);

        if ($ensureMailtoPrefix && $email !== null && ! str_starts_with(strtolower($email), 'mailto:')) {
            $email = 'mailto:'.$email;
        }

        return [
            'github' => $this->nullableString($value['github'] ?? null),
            'linkedin' => $this->nullableString($value['linkedin'] ?? null),
            'email' => $email,
        ];
    }

    /**
     * @return array{id: ?string, en: ?string}
     */
    public function cvPaths(mixed $value): array
    {
        if (! is_array($value)) {
            return ['id' => null, 'en' => null];
        }

        return [
            'id' => $this->nullableString($value['id'] ?? null),
            'en' => $this->nullableString($value['en'] ?? null),
        ];
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
