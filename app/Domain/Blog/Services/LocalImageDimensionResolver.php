<?php

declare(strict_types=1);

namespace App\Domain\Blog\Services;

use Illuminate\Container\Container;
use Illuminate\Support\Facades\Storage;

final class LocalImageDimensionResolver
{
    private const string STORAGE_URL_PREFIX = '/storage/';

    public function __construct(
        private readonly ?string $publicStorageRoot = null,
        private readonly ?string $internalHost = null,
    ) {}

    /**
     * Resolve intrinsic pixel dimensions for an image stored on the local public disk.
     *
     * @return array{width: int, height: int}|null
     */
    public function resolve(string $src): ?array
    {
        $relativePath = $this->extractRelativeStoragePath($src);

        if ($relativePath === null) {
            return null;
        }

        $storageRoot = $this->resolvePublicStorageRoot();

        if ($storageRoot === null) {
            return null;
        }

        $resolvedRoot = realpath($storageRoot);

        if ($resolvedRoot === false) {
            return null;
        }

        $candidate = $resolvedRoot.DIRECTORY_SEPARATOR.ltrim($relativePath, '/\\');
        $resolvedFile = realpath($candidate);

        if (
            $resolvedFile === false
            || ! str_starts_with($resolvedFile, $resolvedRoot.DIRECTORY_SEPARATOR)
            || ! is_file($resolvedFile)
        ) {
            return null;
        }

        $size = @getimagesize($resolvedFile);

        if (! is_array($size)) {
            return null;
        }

        $width = (int) $size[0];
        $height = (int) $size[1];

        if ($width <= 0 || $height <= 0) {
            return null;
        }

        return [
            'width' => $width,
            'height' => $height,
        ];
    }

    private function extractRelativeStoragePath(string $src): ?string
    {
        $trimmed = trim($src);

        if ($trimmed === '') {
            return null;
        }

        $scheme = parse_url($trimmed, PHP_URL_SCHEME);
        $host = parse_url($trimmed, PHP_URL_HOST);

        if (is_string($scheme) && ! in_array(strtolower($scheme), ['http', 'https'], true)) {
            return null;
        }

        if (is_string($host) && $host !== '') {
            $internalHost = $this->resolveInternalHost();

            if ($internalHost === null || strcasecmp($host, $internalHost) !== 0) {
                return null;
            }
        }

        $path = parse_url($trimmed, PHP_URL_PATH);

        if (! is_string($path) || ! str_starts_with($path, self::STORAGE_URL_PREFIX)) {
            return null;
        }

        $relative = rawurldecode(substr($path, strlen(self::STORAGE_URL_PREFIX)));

        if ($relative === '' || str_contains($relative, "\0")) {
            return null;
        }

        return $relative;
    }

    private function resolvePublicStorageRoot(): ?string
    {
        if ($this->publicStorageRoot !== null) {
            return $this->publicStorageRoot;
        }

        $container = Container::getInstance();

        if (! $container->bound('filesystem')) {
            return null;
        }

        return Storage::disk('public')->path('');
    }

    public function resolveInternalHost(): ?string
    {
        if ($this->internalHost !== null && trim($this->internalHost) !== '') {
            return strtolower(trim($this->internalHost));
        }

        $container = Container::getInstance();

        if (! $container->bound('config')) {
            return null;
        }

        $appUrl = config('app.url');

        if (! is_string($appUrl) || $appUrl === '') {
            return null;
        }

        $host = parse_url($appUrl, PHP_URL_HOST);

        return is_string($host) && $host !== '' ? strtolower($host) : null;
    }
}
