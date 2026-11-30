<?php

declare(strict_types=1);

use App\Domain\Blog\Actions\AttachStagedContentImages;
use App\Domain\Blog\Actions\UploadArticleContentImage;
use App\Domain\Blog\Models\Article;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

function makeValidPngUpload(string $filename = 'diagram.png'): UploadedFile
{
    $pngBinary = base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
        true,
    );

    return UploadedFile::fake()->createWithContent($filename, (string) $pngBinary);
}

test('guests cannot upload article content images', function (): void {
    Storage::fake('public');

    $this->post(route('admin.articles.content-images.store'), [
        'upload' => makeValidPngUpload(),
    ])
        ->assertRedirect('/login');
});

test('member users receive 403 with noindex header when uploading article content images', function (): void {
    Storage::fake('public');

    $member = User::factory()->create();

    $this->actingAs($member)
        ->postJson(route('admin.articles.content-images.store'), [
            'upload' => makeValidPngUpload(),
        ])
        ->assertForbidden()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertJsonStructure(['error' => ['message']]);
});

test('admin can upload an editor image directly to an existing article content_images collection with a regenerated uuid filename', function (): void {
    Storage::fake('public');

    $admin = User::factory()->admin()->create();
    $article = Article::factory()->create(['author_id' => $admin->id]);

    $response = $this->actingAs($admin)
        ->post(route('admin.articles.content-images.store', ['article' => $article]), [
            'upload' => makeValidPngUpload('My Unsafe Name (1).png'),
        ]);

    $response->assertCreated()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertJsonStructure(['url']);

    $article->refresh();
    $media = $article->getFirstMedia('content_images');

    expect($media)->not->toBeNull()
        ->and($media?->disk)->toBe('public')
        ->and($media?->file_name)->not->toContain('Unsafe')
        ->and(Str::isUuid(pathinfo((string) $media?->file_name, PATHINFO_FILENAME)))->toBeTrue()
        ->and(pathinfo((string) $media?->file_name, PATHINFO_EXTENSION))->toBe('png')
        ->and($response->json('url'))->toBe($media?->getUrl());
});

test('admin can stage an editor image before an article record exists', function (): void {
    Storage::fake('public');

    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)
        ->post(route('admin.articles.content-images.store'), [
            'upload' => makeValidPngUpload('draft-shot.png'),
        ]);

    $response->assertCreated()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertJsonStructure(['url']);

    $stagedDirectory = UploadArticleContentImage::stagingDirectoryForUser($admin);
    $storedFiles = Storage::disk('public')->files($stagedDirectory);

    expect($storedFiles)->toHaveCount(1)
        ->and(Str::isUuid(pathinfo($storedFiles[0], PATHINFO_FILENAME)))->toBeTrue()
        ->and($response->json('url'))->toBe(Storage::disk('public')->url($storedFiles[0]));
});

test('upload endpoint rejects svg, non-image files, oversized files, and missing upload in ckeditor error format', function (): void {
    Storage::fake('public');

    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post(route('admin.articles.content-images.store'), [
            'upload' => UploadedFile::fake()->createWithContent('xss.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
        ])
        ->assertUnprocessable()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertJsonPath('error.message', __('admin.articles.upload.invalid_type'));

    $this->actingAs($admin)
        ->post(route('admin.articles.content-images.store'), [
            'upload' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain'),
        ])
        ->assertUnprocessable()
        ->assertJsonPath('error.message', __('admin.articles.upload.invalid_type'));

    $pngBinary = (string) base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
        true,
    );

    $this->actingAs($admin)
        ->post(route('admin.articles.content-images.store'), [
            'upload' => UploadedFile::fake()->createWithContent('huge.png', $pngBinary.str_repeat("\0", 5121 * 1024)),
        ])
        ->assertUnprocessable()
        ->assertJsonPath('error.message', __('admin.articles.upload.max_size'));

    $this->actingAs($admin)
        ->post(route('admin.articles.content-images.store'), [])
        ->assertUnprocessable()
        ->assertJsonPath('error.message', __('admin.articles.upload.required'));
});

test('attaching staged content images ignores external urls, path traversal, and another admin staging directory', function (): void {
    Storage::fake('public');

    $adminA = User::factory()->admin()->create();
    $adminB = User::factory()->admin()->create();

    $otherUpload = $this->actingAs($adminB)
        ->post(route('admin.articles.content-images.store'), [
            'upload' => makeValidPngUpload('other-admin.png'),
        ])
        ->assertCreated();

    $otherStagedUrl = (string) $otherUpload->json('url');
    $originalHtml = implode('', [
        '<p>Eksternal:</p><img src="https://cdn.example.com/chart.png" alt="Grafik eksternal">',
        '<img src="'.$otherStagedUrl.'" alt="Milik admin lain">',
        '<img src="/storage/content-images/tmp/'.$adminA->getKey().'/../secret.png" alt="Path traversal">',
    ]);

    $article = Article::factory()->create([
        'author_id' => $adminA->id,
        'body_html' => $originalHtml,
    ]);
    $savedHtml = $article->body_html;

    app(AttachStagedContentImages::class)->execute($article, $adminA);
    $article->refresh();

    expect($article->getMedia('content_images'))->toHaveCount(0)
        ->and($article->body_html)->toBe($savedHtml)
        ->and($article->body_html)->toContain('https://cdn.example.com/chart.png')
        ->and($article->body_html)->toContain($otherStagedUrl)
        ->and($article->body_html)->toContain('/storage/content-images/tmp/'.$adminA->getKey().'/../secret.png')
        ->and(Storage::disk('public')->files(UploadArticleContentImage::stagingDirectoryForUser($adminB)))->toHaveCount(1);
});
