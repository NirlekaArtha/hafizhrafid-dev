<?php

declare(strict_types=1);

use App\Domain\Portfolio\Actions\SaveProfileSettings;
use App\Domain\Portfolio\Enums\TimelineItemType;
use App\Domain\Portfolio\Models\Setting;
use App\Domain\Portfolio\Services\ProfileSettingsRepository;
use App\Filament\Pages\ProfileSettings;
use App\Models\User;
use Database\Seeders\SettingSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function makeFakePdfUpload(string $filename = 'cv.pdf'): UploadedFile
{
    $pdfContent = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

    return UploadedFile::fake()->createWithContent($filename, $pdfContent);
}

test('guests are redirected to admin login when visiting profile settings page', function (): void {
    $this->get(ProfileSettings::getUrl())
        ->assertRedirect('/admin/login')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

test('member users cannot access profile settings page', function (): void {
    $member = User::factory()->create();

    $this->actingAs($member)
        ->get(ProfileSettings::getUrl())
        ->assertForbidden()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    expect(ProfileSettings::canAccess())->toBeFalse();
});

test('admin can render profile settings page with empty or seeded settings', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get(ProfileSettings::getUrl())
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    $this->seed(SettingSeeder::class);
    app(ProfileSettingsRepository::class)->forgetCache();

    $this->actingAs($admin)
        ->get(ProfileSettings::getUrl())
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

test('profile settings form hydrates seeded values and strips mailto prefix from email', function (): void {
    Storage::fake('local');
    $this->seed(SettingSeeder::class);
    app(ProfileSettingsRepository::class)->forgetCache();

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $seededAbout = Setting::getValue(ProfileSettingsRepository::KEY_ABOUT);
    $seededSubtitle = Setting::getValue(ProfileSettingsRepository::KEY_HERO_SUBTITLE);

    Livewire::test(ProfileSettings::class)
        ->assertSchemaStateSet([
            'open_to_work' => true,
            'about.id' => $seededAbout['id'],
            'about.en' => $seededAbout['en'],
            'hero_subtitle.id' => $seededSubtitle['id'],
            'hero_subtitle.en' => $seededSubtitle['en'],
            'social.github' => Setting::getValue(ProfileSettingsRepository::KEY_SOCIAL_LINKS)['github'],
            'social.linkedin' => Setting::getValue(ProfileSettingsRepository::KEY_SOCIAL_LINKS)['linkedin'],
            'social.email' => 'hafizhrhidayat@gmail.com',
        ]);
});

test('admin can save all profile settings keys matching TDD 4.3 JSON contract', function (): void {
    Storage::fake('local');
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(ProfileSettings::class)
        ->fillForm([
            'open_to_work' => true,
            'hero_subtitle' => [
                'id' => 'Membangun aplikasi web yang rapi dan cepat.',
                'en' => 'Building clean and fast web applications.',
            ],
            'about' => [
                'id' => 'Saya mahasiswa Teknik Informatika yang fokus pada backend dan AI.',
                'en' => 'I am an Informatics student focused on backend engineering and AI.',
            ],
            'skills' => [
                [
                    'group' => ['id' => 'Backend', 'en' => 'Backend'],
                    'items' => ['Laravel', 'PostgreSQL', 'Redis'],
                ],
                [
                    'group' => ['id' => 'DevOps & Perkakas', 'en' => 'DevOps & Tooling'],
                    'items' => ['Docker', 'Pest'],
                ],
            ],
            'timeline' => [
                [
                    'period' => '2023–kini',
                    'type' => TimelineItemType::Education->value,
                    'organization' => 'Universitas Pamulang',
                    'title' => [
                        'id' => 'S1 Teknik Informatika',
                        'en' => 'B.Sc. in Informatics',
                    ],
                    'description' => [
                        'id' => 'Fokus rekayasa perangkat lunak dan basis data.',
                        'en' => 'Focused on software engineering and databases.',
                    ],
                ],
                [
                    'period' => '2026',
                    'type' => TimelineItemType::Achievement->value,
                    'organization' => 'hafizhrafid.dev',
                    'title' => [
                        'id' => 'Rilis Awal',
                        'en' => 'Initial Launch',
                    ],
                    'description' => [
                        'id' => 'Meluncurkan portofolio dan blog dua bahasa.',
                        'en' => 'Launched bilingual portfolio and blog.',
                    ],
                ],
            ],
            'social' => [
                'github' => 'https://github.com/NirlekaArtha',
                'linkedin' => 'https://www.linkedin.com/in/hafizh-rafid/',
                'email' => 'hello@hafizhrafid.dev',
            ],
            'cv' => [
                'id' => makeFakePdfUpload('cv-indonesia.pdf'),
                'en' => makeFakePdfUpload('cv-english.pdf'),
            ],
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified();

    expect(Setting::getValue(ProfileSettingsRepository::KEY_OPEN_TO_WORK))->toBeTrue()
        ->and(Setting::getValue(ProfileSettingsRepository::KEY_HERO_SUBTITLE))->toBe([
            'id' => 'Membangun aplikasi web yang rapi dan cepat.',
            'en' => 'Building clean and fast web applications.',
        ])
        ->and(Setting::getValue(ProfileSettingsRepository::KEY_ABOUT))->toBe([
            'id' => 'Saya mahasiswa Teknik Informatika yang fokus pada backend dan AI.',
            'en' => 'I am an Informatics student focused on backend engineering and AI.',
        ])
        ->and(Setting::getValue(ProfileSettingsRepository::KEY_SKILLS))->toBe([
            [
                'group' => ['id' => 'Backend', 'en' => 'Backend'],
                'items' => ['Laravel', 'PostgreSQL', 'Redis'],
            ],
            [
                'group' => ['id' => 'DevOps & Perkakas', 'en' => 'DevOps & Tooling'],
                'items' => ['Docker', 'Pest'],
            ],
        ])
        ->and(Setting::getValue(ProfileSettingsRepository::KEY_TIMELINE))->toBe([
            [
                'period' => '2023–kini',
                'type' => 'education',
                'title' => [
                    'id' => 'S1 Teknik Informatika',
                    'en' => 'B.Sc. in Informatics',
                ],
                'organization' => 'Universitas Pamulang',
                'description' => [
                    'id' => 'Fokus rekayasa perangkat lunak dan basis data.',
                    'en' => 'Focused on software engineering and databases.',
                ],
            ],
            [
                'period' => '2026',
                'type' => 'achievement',
                'title' => [
                    'id' => 'Rilis Awal',
                    'en' => 'Initial Launch',
                ],
                'organization' => 'hafizhrafid.dev',
                'description' => [
                    'id' => 'Meluncurkan portofolio dan blog dua bahasa.',
                    'en' => 'Launched bilingual portfolio and blog.',
                ],
            ],
        ])
        ->and(Setting::getValue(ProfileSettingsRepository::KEY_SOCIAL_LINKS))->toBe([
            'github' => 'https://github.com/NirlekaArtha',
            'linkedin' => 'https://www.linkedin.com/in/hafizh-rafid/',
            'email' => 'mailto:hello@hafizhrafid.dev',
        ]);

    $cvPaths = Setting::getValue(ProfileSettingsRepository::KEY_CV_PATHS);

    expect($cvPaths['id'])->toBeString()->toStartWith('cv/')->toEndWith('.pdf')
        ->and($cvPaths['id'])->not->toContain('cv-indonesia.pdf')
        ->and($cvPaths['en'])->toBeString()->toStartWith('cv/')->toEndWith('.pdf')
        ->and($cvPaths['en'])->not->toContain('cv-english.pdf');

    Storage::disk('local')->assertExists($cvPaths['id']);
    Storage::disk('local')->assertExists($cvPaths['en']);
});

test('replacing or removing a CV through the form deletes superseded files from local storage', function (): void {
    Storage::fake('local');
    Storage::disk('local')->put('cv/old-id.pdf', '%PDF-1.4 old-id');
    Storage::disk('local')->put('cv/old-en.pdf', '%PDF-1.4 old-en');

    Setting::setValue(ProfileSettingsRepository::KEY_ABOUT, ['id' => 'Tentang', 'en' => 'About']);
    Setting::setValue(ProfileSettingsRepository::KEY_HERO_SUBTITLE, ['id' => 'Subjudul', 'en' => 'Subtitle']);
    Setting::setValue(ProfileSettingsRepository::KEY_CV_PATHS, [
        'id' => 'cv/old-id.pdf',
        'en' => 'cv/old-en.pdf',
    ]);

    app(ProfileSettingsRepository::class)->forgetCache();

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(ProfileSettings::class)
        ->set('data.cv.id', [])
        ->set('data.cv.en', [])
        ->fillForm([
            'about' => ['id' => 'Tentang', 'en' => 'About'],
            'hero_subtitle' => ['id' => 'Subjudul', 'en' => 'Subtitle'],
            'open_to_work' => false,
            'cv' => [
                'id' => makeFakePdfUpload('replacement-id.pdf'),
                'en' => null,
            ],
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified();

    $cvPaths = Setting::getValue(ProfileSettingsRepository::KEY_CV_PATHS);

    Storage::disk('local')->assertMissing('cv/old-id.pdf');
    Storage::disk('local')->assertMissing('cv/old-en.pdf');
    expect($cvPaths['id'])->toBeString()->toStartWith('cv/')->toEndWith('.pdf')
        ->and($cvPaths['en'])->toBeNull();
    Storage::disk('local')->assertExists($cvPaths['id']);
});

test('stale CV cleanup ignores paths outside the cv directory or containing path traversal', function (): void {
    Storage::fake('local');
    Storage::disk('local')->put('secrets/keep.pdf', '%PDF-1.4 secret');
    Storage::disk('local')->put('cv/../secrets/keep.pdf', '%PDF-1.4 traversal');

    Setting::setValue(ProfileSettingsRepository::KEY_CV_PATHS, [
        'id' => 'secrets/keep.pdf',
        'en' => 'cv/../secrets/keep.pdf',
    ]);

    app(SaveProfileSettings::class)->handle([
        'about' => ['id' => 'Tentang', 'en' => 'About'],
        'hero_subtitle' => ['id' => 'Subjudul', 'en' => 'Subtitle'],
        'open_to_work' => false,
        'skills' => [],
        'timeline' => [],
        'social' => ['github' => null, 'linkedin' => null, 'email' => null],
        'cv' => ['id' => null, 'en' => null],
    ]);

    Storage::disk('local')->assertExists('secrets/keep.pdf');
});

test('profile settings form validates social URLs, email, timeline type, and CV MIME type', function (): void {
    Storage::fake('local');
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(ProfileSettings::class)
        ->fillForm([
            'hero_subtitle' => ['id' => 'Subjudul', 'en' => 'Subtitle'],
            'about' => ['id' => 'Tentang', 'en' => 'About'],
            'social' => [
                'github' => 'javascript:alert(1)',
                'linkedin' => 'ftp://example.com/profile',
                'email' => 'not-an-email',
            ],
            'timeline' => [
                [
                    'period' => '2026',
                    'type' => 'invalid-type',
                    'organization' => 'Org',
                    'title' => ['id' => 'Judul', 'en' => 'Title'],
                    'description' => ['id' => 'Deskripsi', 'en' => 'Description'],
                ],
            ],
            'cv' => [
                'id' => UploadedFile::fake()->createWithContent('malicious.png', 'not-a-pdf'),
            ],
        ])
        ->call('save')
        ->assertHasFormErrors([
            'social.github',
            'social.linkedin',
            'social.email',
            'timeline.0.type',
            'cv.id',
        ]);
});

test('profile settings repository batches reads with cache and invalidates on save', function (): void {
    $this->seed(SettingSeeder::class);
    Cache::forget(ProfileSettingsRepository::CACHE_KEY);

    $repository = app(ProfileSettingsRepository::class);

    DB::enableQueryLog();
    DB::flushQueryLog();

    $firstRead = $repository->all();
    $queriesAfterFirstRead = count(DB::getQueryLog());

    DB::flushQueryLog();
    $secondRead = $repository->all();
    $queriesAfterSecondRead = count(DB::getQueryLog());

    expect($queriesAfterFirstRead)->toBe(1)
        ->and($queriesAfterSecondRead)->toBe(0)
        ->and($secondRead)->toBe($firstRead)
        ->and($firstRead['open_to_work'])->toBeTrue();

    app(SaveProfileSettings::class)->handle([
        'about' => ['id' => 'Baru ID', 'en' => 'New EN'],
        'hero_subtitle' => ['id' => 'Hero ID', 'en' => 'Hero EN'],
        'open_to_work' => false,
        'skills' => [],
        'timeline' => [],
        'social' => ['github' => null, 'linkedin' => null, 'email' => null],
        'cv' => ['id' => null, 'en' => null],
    ]);

    $afterSave = $repository->all();

    expect($afterSave['open_to_work'])->toBeFalse()
        ->and($afterSave['about'])->toBe(['id' => 'Baru ID', 'en' => 'New EN']);
});
