<?php

declare(strict_types=1);

use App\Domain\Blog\Actions\PublishArticle;
use App\Domain\Blog\Enums\ArticleStatus;
use App\Domain\Blog\Models\Article;
use App\Models\User;
use Illuminate\Validation\ValidationException;

test('publish article rejects publishing when body_html contains an image without alt text', function (): void {
    $admin = User::factory()->admin()->create();
    $article = Article::factory()->create([
        'author_id' => $admin->id,
        'status' => ArticleStatus::Draft,
        'published_at' => null,
        'body_html' => '<p>Intro</p><img src="/storage/1/diagram.png"><img src="/storage/2/blank.png" alt="   ">',
    ]);

    expect(fn (): Article => app(PublishArticle::class)->execute($article, ArticleStatus::Published))
        ->toThrow(ValidationException::class);

    $article->refresh();

    expect($article->status)->toBe(ArticleStatus::Draft)
        ->and($article->published_at)->toBeNull();
});

test('publish article rejects scheduling when body_html contains an image without alt text', function (): void {
    $admin = User::factory()->admin()->create();
    $article = Article::factory()->create([
        'author_id' => $admin->id,
        'status' => ArticleStatus::Draft,
        'published_at' => null,
        'body_html' => '<figure><img src="/storage/1/diagram.png" alt=""></figure>',
    ]);

    expect(fn (): Article => app(PublishArticle::class)->execute($article, ArticleStatus::Scheduled, now()->addDay()))
        ->toThrow(ValidationException::class);

    $article->refresh();

    expect($article->status)->toBe(ArticleStatus::Draft)
        ->and($article->published_at)->toBeNull();
});

test('publish article publishes when all images have alt text and defaults published_at to now', function (): void {
    $admin = User::factory()->admin()->create();
    $article = Article::factory()->create([
        'author_id' => $admin->id,
        'status' => ArticleStatus::Draft,
        'published_at' => null,
        'body_html' => '<p>Intro</p><img src="/storage/1/diagram.png" alt="Arsitektur aplikasi">',
    ]);

    $published = app(PublishArticle::class)->execute($article, ArticleStatus::Published);

    expect($published->status)->toBe(ArticleStatus::Published)
        ->and($published->published_at)->not->toBeNull();
});

test('publish article schedules with a future published_at and rejects past dates', function (): void {
    $admin = User::factory()->admin()->create();
    $article = Article::factory()->create([
        'author_id' => $admin->id,
        'status' => ArticleStatus::Draft,
        'published_at' => null,
        'body_html' => '<p>Artikel terjadwal tanpa gambar.</p>',
    ]);

    expect(fn (): Article => app(PublishArticle::class)->execute($article, ArticleStatus::Scheduled, now()->subMinute()))
        ->toThrow(ValidationException::class);

    $futureDate = now()->addDays(3)->startOfMinute();
    $scheduled = app(PublishArticle::class)->execute($article, ArticleStatus::Scheduled, $futureDate);

    expect($scheduled->status)->toBe(ArticleStatus::Scheduled)
        ->and($scheduled->published_at?->equalTo($futureDate))->toBeTrue();
});

test('publish article rejects draft as target status', function (): void {
    $admin = User::factory()->admin()->create();
    $article = Article::factory()->create(['author_id' => $admin->id]);

    expect(fn (): Article => app(PublishArticle::class)->execute($article, ArticleStatus::Draft))
        ->toThrow(InvalidArgumentException::class);
});
