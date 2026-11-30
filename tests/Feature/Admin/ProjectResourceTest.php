<?php

declare(strict_types=1);

use App\Domain\Blog\Models\Article;
use App\Domain\Blog\Models\Category;
use App\Domain\Localization\Enums\Locale;
use App\Domain\Portfolio\Models\Project;
use App\Filament\Resources\Projects\Pages\CreateProject;
use App\Filament\Resources\Projects\Pages\EditProject;
use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Filament\Resources\Projects\ProjectResource;
use App\Models\User;
use App\Policies\ProjectPolicy;
use Filament\Actions\DeleteAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\MediaLibrary\Conversions\Jobs\PerformConversionsJob;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

function makeFakeProjectPngUpload(string $filename = 'thumbnail.png'): UploadedFile
{
    // Minimal valid 1x1 transparent PNG so upload tests do not depend on ext-gd.
    $pngBinary = base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
        true,
    );

    return UploadedFile::fake()->createWithContent($filename, (string) $pngBinary);
}

test('guests are redirected to admin login when visiting projects resource', function (): void {
    $this->get(ProjectResource::getUrl('index'))
        ->assertRedirect('/admin/login')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

test('member users cannot access project resource pages', function (): void {
    $member = User::factory()->create();
    $project = Project::factory()->create();

    $this->actingAs($member)
        ->get(ProjectResource::getUrl('index'))
        ->assertForbidden()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    $this->actingAs($member)
        ->get(ProjectResource::getUrl('create'))
        ->assertForbidden()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    $this->actingAs($member)
        ->get(ProjectResource::getUrl('edit', ['record' => $project]))
        ->assertForbidden()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

test('project policy only permits admin users', function (): void {
    $admin = User::factory()->admin()->make();
    $member = User::factory()->make();
    $project = Project::factory()->make();
    $policy = new ProjectPolicy;

    expect(Gate::getPolicyFor(Project::class))->toBeInstanceOf(ProjectPolicy::class)
        ->and($policy->viewAny($admin))->toBeTrue()
        ->and($policy->view($admin, $project))->toBeTrue()
        ->and($policy->create($admin))->toBeTrue()
        ->and($policy->update($admin, $project))->toBeTrue()
        ->and($policy->delete($admin, $project))->toBeTrue()
        ->and($policy->deleteAny($admin))->toBeTrue()
        ->and($policy->reorder($admin))->toBeTrue()
        ->and($policy->viewAny($member))->toBeFalse()
        ->and($policy->view($member, $project))->toBeFalse()
        ->and($policy->create($member))->toBeFalse()
        ->and($policy->update($member, $project))->toBeFalse()
        ->and($policy->delete($member, $project))->toBeFalse()
        ->and($policy->deleteAny($member))->toBeFalse()
        ->and($policy->reorder($member))->toBeFalse();
});

test('admin can render project resource pages with noindex header', function (): void {
    $admin = User::factory()->admin()->create();
    $project = Project::factory()->create();

    $this->actingAs($admin)
        ->get(ProjectResource::getUrl('index'))
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    $this->actingAs($admin)
        ->get(ProjectResource::getUrl('create'))
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    $this->actingAs($admin)
        ->get(ProjectResource::getUrl('edit', ['record' => $project]))
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

test('admin can list, search, and filter projects ordered by sort order', function (): void {
    $admin = User::factory()->admin()->create();

    $categoryWeb = Category::factory()->create([
        'name' => ['id' => 'Rekayasa Web', 'en' => 'Web Engineering'],
        'slug' => ['id' => 'rekayasa-web', 'en' => 'web-engineering'],
    ]);
    $categoryAi = Category::factory()->create([
        'name' => ['id' => 'Kecerdasan Buatan', 'en' => 'Artificial Intelligence'],
        'slug' => ['id' => 'kecerdasan-buatan', 'en' => 'artificial-intelligence'],
    ]);

    $second = Project::factory()->create([
        'title' => ['id' => 'Mesin Inferensi', 'en' => 'Inference Engine'],
        'slug' => ['id' => 'mesin-inferensi', 'en' => 'inference-engine'],
        'is_featured' => false,
        'sort_order' => 2,
        'published_at' => null,
    ]);
    $second->categories()->attach($categoryAi);

    $first = Project::factory()->published()->featured()->create([
        'title' => ['id' => 'Sistem Kasir', 'en' => 'POS System'],
        'slug' => ['id' => 'sistem-kasir', 'en' => 'pos-system'],
        'sort_order' => 1,
    ]);
    $first->categories()->attach($categoryWeb);

    $article = Article::factory()->create(['author_id' => $admin->id]);
    $first->articles()->attach($article);

    $this->actingAs($admin);

    Livewire::test(ListProjects::class)
        ->assertCanSeeTableRecords([$first, $second], inOrder: true)
        ->assertTableColumnStateSet('articles_count', 1, $first)
        ->searchTable('Sistem Kasir')
        ->assertCanSeeTableRecords([$first])
        ->assertCanNotSeeTableRecords([$second])
        ->searchTable('inference-engine')
        ->assertCanSeeTableRecords([$second])
        ->assertCanNotSeeTableRecords([$first])
        ->searchTable('')
        ->filterTable('is_featured', true)
        ->assertCanSeeTableRecords([$first])
        ->assertCanNotSeeTableRecords([$second])
        ->resetTableFilters()
        ->filterTable('published', false)
        ->assertCanSeeTableRecords([$second])
        ->assertCanNotSeeTableRecords([$first])
        ->resetTableFilters()
        ->filterTable('categories', [$categoryWeb->id])
        ->assertCanSeeTableRecords([$first])
        ->assertCanNotSeeTableRecords([$second]);
});

test('admin can create a project with case study fields, relations, and media', function (): void {
    Storage::fake('public');
    Queue::fake([PerformConversionsJob::class]);

    $admin = User::factory()->admin()->create();
    $category = Category::factory()->create();
    $articleId = Article::factory()->forLocale(Locale::Id)->create([
        'title' => 'Arsitektur Platform',
        'author_id' => $admin->id,
    ]);
    $articleEn = Article::factory()->forLocale(Locale::En)->create([
        'title' => 'Platform Architecture',
        'author_id' => $admin->id,
    ]);

    $publishedAt = now()->subHour()->startOfMinute();

    $this->actingAs($admin);

    Livewire::test(CreateProject::class)
        ->fillForm([
            'title' => [
                'id' => 'Website Pribadi',
                'en' => 'Personal Website',
            ],
            'slug' => [
                'id' => 'website-pribadi',
                'en' => 'personal-website',
            ],
            'summary' => [
                'id' => 'Portofolio dan blog teknis dua bahasa.',
                'en' => 'Bilingual portfolio and engineering blog.',
            ],
            'role' => [
                'id' => 'Full-stack Developer',
                'en' => 'Full-stack Developer',
            ],
            'problem' => [
                'id' => 'Profil teknis tersebar di banyak tempat.',
                'en' => 'Technical profile scattered across platforms.',
            ],
            'solution' => [
                'id' => 'Membangun modular monolith Laravel + Filament.',
                'en' => 'Built a Laravel + Filament modular monolith.',
            ],
            'technical_decisions' => [
                'id' => 'Memilih PostgreSQL dan Phiki tanpa Node runtime.',
                'en' => 'Chose PostgreSQL and Phiki without Node runtime.',
            ],
            'result' => [
                'id' => 'Skor Lighthouse mobile >= 95.',
                'en' => 'Mobile Lighthouse score >= 95.',
            ],
            'tech_stack' => ['Laravel', 'PostgreSQL', 'Tailwind CSS'],
            'demo_url' => 'https://hafizhrafid.dev',
            'repo_url' => 'https://github.com/NirlekaArtha/hafizhrafid-dev',
            'is_featured' => true,
            'sort_order' => 1,
            'published_at' => $publishedAt->format('Y-m-d H:i:s'),
            'categories' => [$category->id],
            'articles' => [$articleId->id, $articleEn->id],
            'thumbnail' => makeFakeProjectPngUpload('thumb.png'),
            'gallery' => [
                makeFakeProjectPngUpload('shot-1.png'),
                makeFakeProjectPngUpload('shot-2.png'),
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $project = Project::query()->where('slug->id', 'website-pribadi')->first();

    expect($project)->not->toBeNull()
        ->and($project->getTranslation('title', 'id'))->toBe('Website Pribadi')
        ->and($project->getTranslation('title', 'en'))->toBe('Personal Website')
        ->and($project->getTranslation('slug', 'en'))->toBe('personal-website')
        ->and($project->getTranslation('technical_decisions', 'id'))->toContain('Phiki')
        ->and($project->getTranslation('technical_decisions', 'en'))->toContain('Phiki')
        ->and($project->tech_stack)->toBe(['Laravel', 'PostgreSQL', 'Tailwind CSS'])
        ->and($project->demo_url)->toBe('https://hafizhrafid.dev')
        ->and($project->repo_url)->toBe('https://github.com/NirlekaArtha/hafizhrafid-dev')
        ->and($project->is_featured)->toBeTrue()
        ->and($project->sort_order)->toBe(1)
        ->and($project->published_at?->format('Y-m-d H:i'))->toBe($publishedAt->format('Y-m-d H:i'))
        ->and($project->categories->pluck('id')->all())->toBe([$category->id])
        ->and($project->articles->pluck('id')->sort()->values()->all())->toBe(collect([$articleId->id, $articleEn->id])->sort()->values()->all())
        ->and($project->getMedia('thumbnail'))->toHaveCount(1)
        ->and($project->getMedia('gallery'))->toHaveCount(2);

    Queue::assertPushed(PerformConversionsJob::class);
});

test('create project form auto-generates slugs when blank and enforces validation rules', function (): void {
    Storage::fake('public');

    $admin = User::factory()->admin()->create();
    Project::factory()->create([
        'slug' => ['id' => 'slug-terpakai', 'en' => 'taken-slug'],
    ]);

    $this->actingAs($admin);

    Livewire::test(CreateProject::class)
        ->set('data.title.id', 'Aplikasi Catatan')
        ->set('data.title.en', 'Notes App')
        ->assertSchemaStateSet([
            'slug.id' => 'aplikasi-catatan',
            'slug.en' => 'notes-app',
        ])
        ->set('data.slug.id', 'slug-kustom')
        ->set('data.title.id', 'Judul Baru Tidak Menimpa Slug')
        ->assertSchemaStateSet([
            'slug.id' => 'slug-kustom',
        ]);

    Livewire::test(CreateProject::class)
        ->fillForm([
            'title' => ['id' => '', 'en' => ''],
            'slug' => ['id' => 'Invalid Slug!', 'en' => 'taken-slug'],
            'summary' => ['id' => '', 'en' => ''],
            'demo_url' => 'javascript:alert(1)',
            'repo_url' => 'ftp://example.com/repo',
            'sort_order' => -5,
            'thumbnail' => UploadedFile::fake()->createWithContent('bad.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
        ])
        ->call('create')
        ->assertHasFormErrors([
            'title.id' => 'required',
            'title.en' => 'required',
            'slug.id' => 'regex',
            'slug.en',
            'summary.id' => 'required',
            'summary.en' => 'required',
            'demo_url',
            'repo_url',
            'sort_order' => 'min',
            'thumbnail',
        ]);

    // Duplicate ID slug must also be rejected.
    Livewire::test(CreateProject::class)
        ->fillForm([
            'title' => ['id' => 'Duplikat', 'en' => 'Duplicate'],
            'slug' => ['id' => 'slug-terpakai', 'en' => 'unique-en-slug'],
            'summary' => ['id' => 'Ringkasan', 'en' => 'Summary'],
        ])
        ->call('create')
        ->assertHasFormErrors(['slug.id']);
});

test('admin can edit a project, replace single-file thumbnail, update gallery, and delete it', function (): void {
    Storage::fake('public');
    Queue::fake([PerformConversionsJob::class]);

    $admin = User::factory()->admin()->create();
    $project = Project::factory()->create([
        'title' => ['id' => 'Proyek Lama', 'en' => 'Old Project'],
        'slug' => ['id' => 'proyek-lama', 'en' => 'old-project'],
    ]);
    $oldThumb = $project->addMedia(makeFakeProjectPngUpload('old-thumb.png'))->toMediaCollection('thumbnail', 'public');
    $oldShot = $project->addMedia(makeFakeProjectPngUpload('old-shot.png'))->toMediaCollection('gallery', 'public');

    $this->actingAs($admin);

    Livewire::test(EditProject::class, ['record' => $project->getRouteKey()])
        ->fillForm([
            'title' => ['id' => 'Proyek Baru', 'en' => 'New Project'],
            'slug' => ['id' => 'proyek-lama', 'en' => 'old-project'],
            'summary' => ['id' => 'Ringkasan baru', 'en' => 'New summary'],
            'technical_decisions' => ['id' => 'Keputusan baru', 'en' => 'New decision'],
            'is_featured' => true,
            'thumbnail' => makeFakeProjectPngUpload('new-thumb.png'),
            'gallery' => [
                makeFakeProjectPngUpload('new-shot-1.png'),
                makeFakeProjectPngUpload('new-shot-2.png'),
            ],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $project->refresh();

    expect($project->getTranslation('title', 'id'))->toBe('Proyek Baru')
        ->and($project->getTranslation('technical_decisions', 'en'))->toBe('New decision')
        ->and($project->is_featured)->toBeTrue()
        ->and($project->getMedia('thumbnail'))->toHaveCount(1)
        ->and($project->getFirstMedia('thumbnail')?->getKey())->not->toBe($oldThumb->getKey())
        ->and($project->getFirstMedia('thumbnail')?->name)->toBe('new-thumb')
        ->and($project->getMedia('gallery'))->toHaveCount(2)
        ->and($project->getMedia('gallery')->pluck('id')->all())->not->toContain($oldShot->getKey())
        ->and($project->getMedia('gallery')->pluck('name')->all())->toBe(['new-shot-1', 'new-shot-2']);

    $projectId = $project->getKey();

    Livewire::test(EditProject::class, ['record' => $project->getRouteKey()])
        ->callAction(DeleteAction::class);

    $this->assertModelMissing($project);
    expect(Media::query()->where('model_type', Project::class)->where('model_id', $projectId)->count())->toBe(0);
});

test('project registers thumbnail and gallery media collections and webp conversions', function (): void {
    $project = new Project;
    $project->registerMediaCollections();
    $project->registerMediaConversions();

    $thumbnail = $project->getMediaCollection('thumbnail');
    $gallery = $project->getMediaCollection('gallery');
    $conversionNames = collect($project->mediaConversions)->map(static fn ($conversion): string => $conversion->getName())->all();

    expect($thumbnail)->not->toBeNull()
        ->and($thumbnail->singleFile)->toBeTrue()
        ->and($thumbnail->diskName)->toBe('public')
        ->and($thumbnail->acceptsMimeTypes)->toBe(['image/jpeg', 'image/png', 'image/webp'])
        ->and($gallery)->not->toBeNull()
        ->and($gallery->singleFile)->toBeFalse()
        ->and($gallery->diskName)->toBe('public')
        ->and($gallery->acceptsMimeTypes)->toBe(['image/jpeg', 'image/png', 'image/webp'])
        ->and($conversionNames)->toContain('webp', 'thumb', 'gallery_webp');
});
