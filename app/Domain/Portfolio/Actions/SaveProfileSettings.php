<?php

declare(strict_types=1);

namespace App\Domain\Portfolio\Actions;

use App\Domain\Portfolio\Models\Setting;
use App\Domain\Portfolio\Services\ProfileSettingsNormalizer;
use App\Domain\Portfolio\Services\ProfileSettingsRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class SaveProfileSettings
{
    public function __construct(
        private readonly ProfileSettingsRepository $repository,
        private readonly ProfileSettingsNormalizer $normalizer,
    ) {}

    /**
     * Persist all profile settings keys atomically according to TDD §4.3,
     * remove superseded CV files on the local disk, and invalidate the cache.
     *
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data): void
    {
        $about = $this->normalizer->bilingualText($data['about'] ?? null);
        $heroSubtitle = $this->normalizer->bilingualText($data['hero_subtitle'] ?? null);
        $openToWork = (bool) ($data['open_to_work'] ?? false);
        $skills = $this->normalizer->skills($data['skills'] ?? null);
        $timeline = $this->normalizer->timeline($data['timeline'] ?? null);
        $social = $this->normalizer->socialLinks($data['social'] ?? null, ensureMailtoPrefix: true);
        $cv = $this->normalizer->cvPaths($data['cv'] ?? null);

        $staleCvPaths = [];

        DB::transaction(function () use (
            $about,
            $heroSubtitle,
            $openToWork,
            $skills,
            $timeline,
            $social,
            $cv,
            &$staleCvPaths,
        ): void {
            $previousCv = $this->normalizer->cvPaths(
                Setting::getValue(ProfileSettingsRepository::KEY_CV_PATHS),
            );

            $activePaths = array_values(array_filter($cv, static fn (?string $path): bool => $path !== null));

            foreach ($previousCv as $oldPath) {
                if ($oldPath !== null && ! in_array($oldPath, $activePaths, true)) {
                    $staleCvPaths[] = $oldPath;
                }
            }

            Setting::setValue(ProfileSettingsRepository::KEY_ABOUT, $about);
            Setting::setValue(ProfileSettingsRepository::KEY_HERO_SUBTITLE, $heroSubtitle);
            Setting::setValue(ProfileSettingsRepository::KEY_OPEN_TO_WORK, $openToWork);
            Setting::setValue(ProfileSettingsRepository::KEY_SKILLS, $skills);
            Setting::setValue(ProfileSettingsRepository::KEY_TIMELINE, $timeline);
            Setting::setValue(ProfileSettingsRepository::KEY_SOCIAL_LINKS, $social);
            Setting::setValue(ProfileSettingsRepository::KEY_CV_PATHS, $cv);
        });

        $this->deleteStaleCvFiles($staleCvPaths);
        $this->repository->forgetCache();
    }

    /**
     * @param  list<string>  $paths
     */
    private function deleteStaleCvFiles(array $paths): void
    {
        $disk = Storage::disk('local');

        foreach ($paths as $path) {
            if (! str_starts_with($path, 'cv/') || str_contains($path, '..')) {
                continue;
            }

            if ($disk->exists($path)) {
                $disk->delete($path);
            }
        }
    }
}
