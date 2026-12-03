<?php

declare(strict_types=1);

use App\Domain\Blog\Contracts\CodeHighlighterInterface;
use App\Domain\Blog\Enums\ArticleStatus;
use App\Domain\Blog\Models\Article;
use App\Domain\Localization\Enums\Locale;
use App\Filament\Resources\Articles\Pages\CreateArticle;
use App\Filament\Resources\Articles\Pages\EditArticle;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

test('saving an article populates body_rendered, toc, and reading_time_min automatically', function (): void {
    $admin = User::factory()->admin()->create();
    $longParagraph = implode(' ', array_fill(0, 210, 'arsitektur'));

    $article = Article::factory()->create([
        'author_id' => $admin->id,
        'body_html' => implode('', [
            '<h2>Pengenalan Sistem</h2>',
            '<p>'.$longParagraph.'</p>',
            '<h3>Contoh Kode</h3>',
            '<pre><code class="language-php">echo "hello";</code></pre>',
            '<p><a href="https://laravel.com/docs">Dokumentasi</a></p>',
            '<script>alert("xss")</script>',
        ]),
    ]);

    $fresh = $article->fresh();

    expect($fresh)->not->toBeNull()
        ->and($fresh?->body_html)->not->toContain('<script')
        ->and($fresh?->body_rendered)
        ->toContain('<h2 id="pengenalan-sistem">Pengenalan Sistem</h2>')
        ->toContain('<h3 id="contoh-kode">Contoh Kode</h3>')
        ->toContain('<div class="code-block" data-language="php">')
        ->toContain('rel="noopener noreferrer"')
        ->not->toContain('<script')
        ->and($fresh?->toc)->toBe([
            ['id' => 'pengenalan-sistem', 'text' => 'Pengenalan Sistem', 'level' => 2],
            ['id' => 'contoh-kode', 'text' => 'Contoh Kode', 'level' => 3],
        ])
        ->and($fresh?->reading_time_min)->toBe(2);
});

test('clearing body_html to null resets body_rendered, toc, and reading_time_min', function (): void {
    $admin = User::factory()->admin()->create();

    $article = Article::factory()->create([
        'author_id' => $admin->id,
        'body_html' => '<h2>Bagian Awal</h2><p>Isi artikel singkat.</p>',
    ]);

    expect($article->reading_time_min)->toBe(1)
        ->and($article->toc)->toHaveCount(1)
        ->and($article->body_rendered)->not->toBeNull();

    $article->update(['body_html' => null]);

    $fresh = $article->fresh();

    expect($fresh?->body_html)->toBeNull()
        ->and($fresh?->body_rendered)->toBeNull()
        ->and($fresh?->toc)->toBe([])
        ->and($fresh?->reading_time_min)->toBe(0);
});

test('updating non-body attributes does not re-run the content rendering pipeline', function (): void {
    $highlightCalls = 0;

    $this->app->instance(CodeHighlighterInterface::class, new class($highlightCalls) implements CodeHighlighterInterface
    {
        public function __construct(private int &$calls) {}

        public function highlight(string $code, ?string $language = null): string
        {
            $this->calls++;

            return '<pre class="phiki"><code>'.htmlspecialchars($code, ENT_QUOTES | ENT_HTML5, 'UTF-8').'</code></pre>';
        }
    });

    $admin = User::factory()->admin()->create();

    $article = Article::factory()->create([
        'author_id' => $admin->id,
        'body_html' => '<h2>Judul</h2><pre><code class="language-php">$x = 1;</code></pre>',
    ]);

    expect($highlightCalls)->toBe(1);

    $article->update([
        'title' => 'Judul Baru Tanpa Ubah Konten',
        'status' => ArticleStatus::Published,
        'published_at' => now(),
    ]);

    expect($highlightCalls)->toBe(1);
});

test('filament create and edit article persist body_rendered, toc, reading_time_min, and final promoted image urls', function (): void {
    Storage::fake('public');

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    // Minimal valid 2x3 PNG.
    $pngBinary = base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAIAAAADCAIAAAD2iOjMAAAADklEQVR4nGP4z8DAwMAAAA8BAwX34p5/AAAAAElFTkSuQmCC',
        true,
    );

    if ($pngBinary === false) {
        throw new RuntimeException('Failed to decode PNG fixture.');
    }

    $uploadResponse = $this->post(route('admin.articles.content-images.store'), [
        'upload' => UploadedFile::fake()->createWithContent('diagram.png', $pngBinary),
    ])->assertCreated();

    $stagedUrl = (string) $uploadResponse->json('url');

    Livewire::test(CreateArticle::class)
        ->fillForm([
            'locale' => Locale::Id->value,
            'title' => 'Pipeline Konten Lengkap',
            'slug' => 'pipeline-konten-lengkap',
            'status' => ArticleStatus::Draft->value,
            'body_html' => '<h2>Arsitektur</h2><p>Penjelasan singkat gambar.</p><img src="'.$stagedUrl.'" alt="Diagram arsitektur">',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $article = Article::query()->where('slug', 'pipeline-konten-lengkap')->firstOrFail();
    $promotedMedia = $article->getFirstMedia('content_images');

    expect($promotedMedia)->not->toBeNull()
        ->and($article->body_rendered)
        ->toContain('<h2 id="arsitektur">Arsitektur</h2>')
        ->toContain((string) $promotedMedia?->getUrl())
        ->toContain('loading="lazy"')
        ->toContain('width="2"')
        ->toContain('height="3"')
        ->not->toContain('content-images/tmp/')
        ->and($article->toc)->toBe([
            ['id' => 'arsitektur', 'text' => 'Arsitektur', 'level' => 2],
        ])
        ->and($article->reading_time_min)->toBe(1)
        ->and($article->revisions()->count())->toBe(1);

    Livewire::test(EditArticle::class, ['record' => $article->getRouteKey()])
        ->fillForm([
            'body_html' => '<h2>Diperbarui</h2><p>'.implode(' ', array_fill(0, 250, 'konten')).'</p>',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $updated = $article->fresh();

    expect($updated?->body_rendered)->toContain('<h2 id="diperbarui">Diperbarui</h2>')
        ->and($updated?->toc)->toBe([
            ['id' => 'diperbarui', 'text' => 'Diperbarui', 'level' => 2],
        ])
        ->and($updated?->reading_time_min)->toBe(2)
        ->and($updated?->revisions()->count())->toBe(2);
});
