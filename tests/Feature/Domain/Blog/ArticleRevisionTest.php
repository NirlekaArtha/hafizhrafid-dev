<?php

declare(strict_types=1);

use App\Domain\Blog\Actions\RecordArticleRevision;
use App\Domain\Blog\Enums\ArticleStatus;
use App\Domain\Blog\Models\Article;
use App\Domain\Localization\Enums\Locale;
use App\Filament\Resources\Articles\Pages\CreateArticle;
use App\Filament\Resources\Articles\Pages\EditArticle;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

test('creating an article records an initial revision with sanitized body_html and empty string fallback for null', function (): void {
    $admin = User::factory()->admin()->create();

    $article = Article::factory()->create([
        'author_id' => $admin->id,
        'title' => 'Arsitektur Awal',
        'body_html' => '<p>Halo dunia</p><script>alert("xss")</script>',
    ]);

    $revisions = $article->revisions()->get();

    expect($revisions)->toHaveCount(1)
        ->and($revisions->first()?->title)->toBe('Arsitektur Awal')
        ->and($revisions->first()?->body_html)->toBe('<p>Halo dunia</p>')
        ->and($revisions->first()?->body_html)->not->toContain('<script');

    $emptyArticle = Article::factory()->create([
        'author_id' => $admin->id,
        'title' => 'Draf Kosong',
        'body_html' => null,
    ]);

    $emptyRevisions = $emptyArticle->revisions()->get();

    expect($emptyRevisions)->toHaveCount(1)
        ->and($emptyRevisions->first()?->title)->toBe('Draf Kosong')
        ->and($emptyRevisions->first()?->body_html)->toBe('');
});

test('updating title or body_html records a new revision while non-content updates do not', function (): void {
    $admin = User::factory()->admin()->create();

    $article = Article::factory()->create([
        'author_id' => $admin->id,
        'title' => 'Versi 1',
        'body_html' => '<p>Konten 1</p>',
    ]);

    $article->update([
        'status' => ArticleStatus::Published,
        'published_at' => now(),
        'meta_title' => 'SEO Title',
        'excerpt' => 'Ringkasan singkat.',
    ]);

    expect($article->revisions()->count())->toBe(1);

    $article->update(['title' => 'Versi 2']);
    $article->update(['body_html' => '<p>Konten 2</p>']);

    $revisions = $article->revisions()->orderBy('id')->get();

    expect($revisions)->toHaveCount(3)
        ->and($revisions[0]->title)->toBe('Versi 1')
        ->and($revisions[0]->body_html)->toBe('<p>Konten 1</p>')
        ->and($revisions[1]->title)->toBe('Versi 2')
        ->and($revisions[1]->body_html)->toBe('<p>Konten 1</p>')
        ->and($revisions[2]->title)->toBe('Versi 2')
        ->and($revisions[2]->body_html)->toBe('<p>Konten 2</p>');
});

test('revisions are automatically pruned to the latest 20 per article without affecting other articles', function (): void {
    $admin = User::factory()->admin()->create();

    $otherArticle = Article::factory()->create([
        'author_id' => $admin->id,
        'title' => 'Artikel Lain',
        'body_html' => '<p>Tetap aman</p>',
    ]);

    $article = Article::factory()->create([
        'author_id' => $admin->id,
        'title' => 'Revisi 1',
        'body_html' => '<p>Isi 1</p>',
    ]);

    for ($version = 2; $version <= 25; $version++) {
        $article->update([
            'title' => 'Revisi '.$version,
            'body_html' => '<p>Isi '.$version.'</p>',
        ]);
    }

    $keptTitles = $article->revisions()
        ->orderBy('id')
        ->pluck('title')
        ->all();

    expect($keptTitles)->toHaveCount(RecordArticleRevision::MAX_REVISIONS)
        ->and($keptTitles)->toBe(array_map(
            static fn (int $version): string => 'Revisi '.$version,
            range(6, 25),
        ))
        ->and($otherArticle->revisions()->count())->toBe(1);
});

test('filament create with staged image and publish records a single revision with the final image url', function (): void {
    Storage::fake('public');

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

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
            'title' => 'Artikel Dengan Gambar',
            'slug' => 'artikel-dengan-gambar',
            'status' => ArticleStatus::Published->value,
            'body_html' => '<p>Pengantar</p><img src="'.$stagedUrl.'" alt="Diagram">',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $article = Article::query()->where('slug', 'artikel-dengan-gambar')->firstOrFail();
    $promotedMedia = $article->getFirstMedia('content_images');
    $revisionsAfterCreate = $article->revisions()->orderBy('id')->get();

    expect($promotedMedia)->not->toBeNull()
        ->and($article->body_rendered)
        ->toContain((string) $promotedMedia?->getUrl())
        ->not->toContain('content-images/tmp/')
        ->and($revisionsAfterCreate)->toHaveCount(1)
        ->and($revisionsAfterCreate->first()?->title)->toBe('Artikel Dengan Gambar')
        ->and($revisionsAfterCreate->first()?->body_html)
        ->toContain((string) $promotedMedia?->getUrl())
        ->not->toContain('content-images/tmp/');

    Livewire::test(EditArticle::class, ['record' => $article->getRouteKey()])
        ->fillForm([
            'title' => 'Artikel Dengan Gambar (Revisi)',
            'body_html' => '<p>Diperbarui</p><img src="'.(string) $promotedMedia?->getUrl().'" alt="Diagram">',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $revisionsAfterEdit = $article->revisions()->orderBy('id')->get();

    expect($revisionsAfterEdit)->toHaveCount(2)
        ->and($revisionsAfterEdit[1]->title)->toBe('Artikel Dengan Gambar (Revisi)')
        ->and($revisionsAfterEdit[1]->body_html)->toContain('<p>Diperbarui</p>');
});
