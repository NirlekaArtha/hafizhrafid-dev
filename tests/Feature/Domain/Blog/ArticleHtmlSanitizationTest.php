<?php

declare(strict_types=1);

use App\Domain\Blog\Enums\ArticleStatus;
use App\Domain\Blog\Models\Article;
use App\Domain\Localization\Enums\Locale;
use App\Filament\Resources\Articles\Pages\CreateArticle;
use App\Filament\Resources\Articles\Pages\EditArticle;
use App\Models\User;
use Livewire\Livewire;

test('article model sanitizes body_html automatically on create and update while preserving null', function (): void {
    $admin = User::factory()->admin()->create();

    $nullArticle = Article::factory()->create([
        'author_id' => $admin->id,
        'body_html' => null,
    ]);

    expect($nullArticle->fresh()?->body_html)->toBeNull();

    $article = Article::factory()->create([
        'author_id' => $admin->id,
        'body_html' => '<h2>Judul</h2><p onclick="alert(1)">Aman</p><script>alert("xss")</script>',
    ]);

    expect($article->fresh()?->body_html)
        ->toContain('<h2>Judul</h2>')
        ->toContain('<p>Aman</p>')
        ->not->toContain('<script')
        ->not->toContain('onclick')
        ->not->toContain('alert(');

    $article->update([
        'body_html' => '<p><a href="javascript:alert(2)">Tautan</a><img src="/storage/1/ok.png" alt="Ok" onerror="alert(3)"></p>',
    ]);

    expect($article->fresh()?->body_html)
        ->toContain('<img src="/storage/1/ok.png" alt="Ok" />')
        ->not->toContain('javascript:')
        ->not->toContain('onerror')
        ->not->toContain('alert(');
});

test('filament create and edit article sanitize XSS payloads before storing body_html', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(CreateArticle::class)
        ->fillForm([
            'locale' => Locale::Id->value,
            'title' => 'Artikel Uji Sanitasi',
            'slug' => 'artikel-uji-sanitasi',
            'status' => ArticleStatus::Draft->value,
            'body_html' => '<h2>Subjudul</h2><p style="color:red">Paragraf</p><script>alert("create")</script><img src="data:image/svg+xml,<svg onload=alert(1)>" alt="bahaya">',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $article = Article::query()->where('slug', 'artikel-uji-sanitasi')->firstOrFail();

    expect($article->body_html)
        ->toContain('<h2>Subjudul</h2>')
        ->toContain('<p>Paragraf</p>')
        ->not->toContain('<script')
        ->not->toContain('style=')
        ->not->toContain('data:image/svg+xml')
        ->not->toContain('alert(');

    Livewire::test(EditArticle::class, ['record' => $article->getRouteKey()])
        ->fillForm([
            'body_html' => '<p>Diperbarui</p><iframe src="https://evil.example/phish"></iframe><a href="javascript:alert(9)">Klik</a>',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($article->fresh()?->body_html)
        ->toContain('<p>Diperbarui</p>')
        ->not->toContain('<iframe')
        ->not->toContain('evil.example')
        ->not->toContain('javascript:')
        ->not->toContain('alert(');
});
