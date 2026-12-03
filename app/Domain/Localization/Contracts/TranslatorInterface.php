<?php

declare(strict_types=1);

namespace App\Domain\Localization\Contracts;

use App\Domain\Localization\Data\TranslationResult;
use App\Domain\Localization\Enums\Locale;

interface TranslatorInterface
{
    /**
     * Translate an HTML fragment from the source locale to the target locale.
     */
    public function translateHtml(string $html, Locale $sourceLocale, Locale $targetLocale): TranslationResult;

    /**
     * Translate plain text (such as a title or excerpt) from the source locale to the target locale.
     */
    public function translateText(string $text, Locale $sourceLocale, Locale $targetLocale): TranslationResult;
}
