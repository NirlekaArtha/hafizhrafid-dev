<?php

declare(strict_types=1);

namespace App\Domain\Portfolio\Services;

use App\Domain\Portfolio\Models\Setting;
use Illuminate\Support\Facades\Cache;

class ProfileSettingsRepository
{
    public function __construct(
        private readonly ProfileSettingsNormalizer $normalizer,
    ) {}

    public const string CACHE_KEY = 'portfolio.profile_settings';

    public const string KEY_ABOUT = 'profile.about';

    public const string KEY_HERO_SUBTITLE = 'profile.hero_subtitle';

    public const string KEY_OPEN_TO_WORK = 'profile.open_to_work';

    public const string KEY_SKILLS = 'profile.skills';

    public const string KEY_TIMELINE = 'profile.timeline';

    public const string KEY_SOCIAL_LINKS = 'social.links';

    public const string KEY_CV_PATHS = 'cv.paths';

    /**
     * @var list<string>
     */
    public const array KEYS = [
        self::KEY_ABOUT,
        self::KEY_HERO_SUBTITLE,
        self::KEY_OPEN_TO_WORK,
        self::KEY_SKILLS,
        self::KEY_TIMELINE,
        self::KEY_SOCIAL_LINKS,
        self::KEY_CV_PATHS,
    ];

    /**
     * Return all profile settings in a single batched, cached payload matching TDD §4.3.
     *
     * @return array{
     *     about: array{id: string, en: string},
     *     hero_subtitle: array{id: string, en: string},
     *     open_to_work: bool,
     *     skills: list<array{group: array{id: string, en: string}, items: list<string>}>,
     *     timeline: list<array{period: string, type: string, title: array{id: string, en: string}, organization: string, description: array{id: string, en: string}}>,
     *     social: array{github: ?string, linkedin: ?string, email: ?string},
     *     cv: array{id: ?string, en: ?string}
     * }
     */
    public function all(): array
    {
        /** @var array{
         *     about: array{id: string, en: string},
         *     hero_subtitle: array{id: string, en: string},
         *     open_to_work: bool,
         *     skills: list<array{group: array{id: string, en: string}, items: list<string>}>,
         *     timeline: list<array{period: string, type: string, title: array{id: string, en: string}, organization: string, description: array{id: string, en: string}}>,
         *     social: array{github: ?string, linkedin: ?string, email: ?string},
         *     cv: array{id: ?string, en: ?string}
         * } $cached
         */
        $cached = Cache::rememberForever(self::CACHE_KEY, function (): array {
            $rows = Setting::query()
                ->whereIn('key', self::KEYS)
                ->get()
                ->keyBy('key');

            $get = static fn (string $key): mixed => $rows->get($key)?->value;

            return [
                'about' => $this->normalizer->bilingualText($get(self::KEY_ABOUT)),
                'hero_subtitle' => $this->normalizer->bilingualText($get(self::KEY_HERO_SUBTITLE)),
                'open_to_work' => (bool) ($get(self::KEY_OPEN_TO_WORK) ?? false),
                'skills' => $this->normalizer->skills($get(self::KEY_SKILLS)),
                'timeline' => $this->normalizer->timeline($get(self::KEY_TIMELINE)),
                'social' => $this->normalizer->socialLinks($get(self::KEY_SOCIAL_LINKS)),
                'cv' => $this->normalizer->cvPaths($get(self::KEY_CV_PATHS)),
            ];
        });

        return $cached;
    }

    /**
     * Prepare profile settings for Filament form hydration.
     *
     * @return array<string, mixed>
     */
    public function toFormData(): array
    {
        $settings = $this->all();
        $email = $settings['social']['email'];

        if (is_string($email) && str_starts_with(strtolower($email), 'mailto:')) {
            $email = substr($email, 7);
        }

        return [
            'about' => $settings['about'],
            'hero_subtitle' => $settings['hero_subtitle'],
            'open_to_work' => $settings['open_to_work'],
            'skills' => $settings['skills'],
            'timeline' => $settings['timeline'],
            'social' => [
                'github' => $settings['social']['github'],
                'linkedin' => $settings['social']['linkedin'],
                'email' => $email,
            ],
            'cv' => $settings['cv'],
        ];
    }

    public function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
