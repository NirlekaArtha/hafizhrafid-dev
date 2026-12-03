<?php

declare(strict_types=1);

namespace App\Domain\Localization\Exceptions;

use RuntimeException;
use Throwable;

class TranslationException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?string $provider = null,
        public readonly ?int $statusCode = null,
        ?Throwable $previous = null,
        public readonly ?string $missingPlaceholders = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function missingApiKey(string $provider, string $envKey): self
    {
        return new self(
            message: sprintf('%s is not configured.', $envKey),
            provider: $provider,
        );
    }

    public static function unsupportedProvider(string $provider): self
    {
        return new self(
            message: sprintf('Unsupported translation provider [%s].', $provider),
            provider: $provider,
        );
    }

    public static function connectionFailed(string $provider, Throwable $previous): self
    {
        return new self(
            message: sprintf('%s API connection failed.', $provider),
            provider: $provider,
            previous: $previous,
        );
    }

    public static function apiError(string $provider, int $statusCode, ?string $providerMessage = null): self
    {
        $suffix = $providerMessage !== null && trim($providerMessage) !== ''
            ? ': '.mb_strimwidth(trim($providerMessage), 0, 200, '...')
            : '';

        return new self(
            message: sprintf('%s API error (%d)%s', $provider, $statusCode, $suffix),
            provider: $provider,
            statusCode: $statusCode,
        );
    }

    public static function emptyResponse(string $provider): self
    {
        return new self(
            message: sprintf('%s API returned an empty translation.', $provider),
            provider: $provider,
        );
    }

    /**
     * @param  non-empty-list<string>  $missingTokens
     */
    public static function corruptedPlaceholders(array $missingTokens): self
    {
        $joined = implode(', ', $missingTokens);

        return new self(
            message: 'Missing or corrupted translation placeholders: '.$joined,
            missingPlaceholders: $joined,
        );
    }

    /**
     * Structured context for Laravel's exception reporter without secrets or article payloads.
     *
     * @return array<string, int|string|null>
     */
    public function context(): array
    {
        return array_filter([
            'provider' => $this->provider,
            'status_code' => $this->statusCode,
            'missing_placeholders' => $this->missingPlaceholders,
        ], static fn (int|string|null $value): bool => $value !== null);
    }
}
