<?php

declare(strict_types=1);

use App\Domain\Blog\Services\LocalImageDimensionResolver;

beforeEach(function (): void {
    $this->storageRoot = sys_get_temp_dir().'/hafizhrafid-img-test-'.bin2hex(random_bytes(6));
    mkdir($this->storageRoot.'/articles', 0755, true);

    // Minimal valid 2x3 PNG (base64-encoded).
    $png = base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAIAAAADCAIAAAD2iOjMAAAADklEQVR4nGP4z8DAwMAAAA8BAwX34p5/AAAAAElFTkSuQmCC',
        true,
    );

    if ($png === false) {
        throw new RuntimeException('Failed to decode PNG fixture.');
    }

    file_put_contents($this->storageRoot.'/articles/diagram.png', $png);
    file_put_contents($this->storageRoot.'/articles/not-an-image.txt', 'plain text');
});

afterEach(function (): void {
    $files = [
        $this->storageRoot.'/articles/diagram.png',
        $this->storageRoot.'/articles/not-an-image.txt',
    ];

    foreach ($files as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }

    if (is_dir($this->storageRoot.'/articles')) {
        rmdir($this->storageRoot.'/articles');
    }

    if (is_dir($this->storageRoot)) {
        rmdir($this->storageRoot);
    }
});

test('resolves intrinsic dimensions for local storage paths and matching internal URLs', function (): void {
    $resolver = new LocalImageDimensionResolver(
        publicStorageRoot: $this->storageRoot,
        internalHost: 'hafizhrafid.dev',
    );

    expect($resolver->resolve('/storage/articles/diagram.png'))
        ->toBe(['width' => 2, 'height' => 3]);

    expect($resolver->resolve('/storage/articles/diagram.png?v=123'))
        ->toBe(['width' => 2, 'height' => 3]);

    expect($resolver->resolve('https://hafizhrafid.dev/storage/articles/diagram.png'))
        ->toBe(['width' => 2, 'height' => 3]);
});

test('returns null safely for external URLs, path traversal, missing files, and non-image files', function (string $src): void {
    $resolver = new LocalImageDimensionResolver(
        publicStorageRoot: $this->storageRoot,
        internalHost: 'hafizhrafid.dev',
    );

    expect($resolver->resolve($src))->toBeNull();
})->with([
    'external URL' => ['https://cdn.example.com/storage/articles/diagram.png'],
    'protocol-relative external URL' => ['//cdn.example.com/storage/articles/diagram.png'],
    'path traversal' => ['/storage/articles/../../etc/passwd'],
    'encoded path traversal' => ['/storage/%2e%2e/%2e%2e/etc/passwd'],
    'outside storage prefix' => ['/images/articles/diagram.png'],
    'missing file' => ['/storage/articles/missing.png'],
    'non-image file' => ['/storage/articles/not-an-image.txt'],
    'empty string' => [''],
]);
