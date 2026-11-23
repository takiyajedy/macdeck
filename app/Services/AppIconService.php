<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\ProcessEnvironment;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Extracts the real icon of an installed .app so an app key looks like the app.
 *
 * @see MAC_DECK_PLAN.md section 6
 */
class AppIconService
{
    /** Where extracted icons live on the public disk. */
    public const DIRECTORY = 'icons';

    /** Pixel size icons are stored at. */
    public const SIZE = 256;

    /** Searched in order before falling back to Spotlight. */
    private const SEARCH_PATHS = [
        '/Applications',
        '/System/Applications',
        '/System/Applications/Utilities',
        '/Applications/Utilities',
        '~/Applications',
    ];

    public function __construct(
        private readonly ProcessEnvironment $environment,
    ) {}

    /**
     * Extract the icon for an app name and return its path on the public disk,
     * or null when the app is not installed or the extraction fails.
     */
    public function extract(string $appName, bool $force = false): ?string
    {
        $appName = trim($appName);

        if ($appName === '') {
            return null;
        }

        $relative = self::DIRECTORY.'/'.$this->slug($appName).'.png';
        $disk = Storage::disk('public');

        if (! $force && $disk->exists($relative)) {
            return $relative;
        }

        $appPath = $this->resolve($appName);

        if ($appPath === null) {
            return null;
        }

        $disk->makeDirectory(self::DIRECTORY);
        $target = $disk->path($relative);

        if (! $this->writeIcon($appPath, $target)) {
            return null;
        }

        $this->resize($target);

        return $relative;
    }

    /** The .app bundle for a name like "Visual Studio Code". */
    public function resolve(string $appName): ?string
    {
        $bundle = str_ends_with($appName, '.app') ? $appName : $appName.'.app';

        // An absolute path can be given straight through.
        if (str_starts_with($bundle, '/') && is_dir($bundle)) {
            return $bundle;
        }

        foreach (self::SEARCH_PATHS as $directory) {
            $path = str_replace('~', (string) $this->environment->home(), $directory).'/'.$bundle;

            if (is_dir($path)) {
                return $path;
            }
        }

        return $this->spotlight($bundle);
    }

    public function slug(string $appName): string
    {
        return Str::slug(Str::beforeLast($appName, '.app') ?: $appName) ?: 'app';
    }

    /** Apps installed somewhere unusual still turn up in Spotlight. */
    private function spotlight(string $bundle): ?string
    {
        $query = sprintf(
            'kMDItemContentType == "com.apple.application-bundle" && kMDItemFSName == "%s"',
            str_replace('"', '', $bundle),
        );

        $output = $this->run(['mdfind', $query]);
        $first = trim(strtok((string) $output, "\n") ?: '');

        return $first !== '' && is_dir($first) ? $first : null;
    }

    private function writeIcon(string $appPath, string $target): bool
    {
        $this->run([
            'osascript', '-l', 'JavaScript',
            base_path('resources/scripts/app-icon.js'),
            $appPath,
            $target,
        ]);

        // Process::fake() in tests reports success without writing anything,
        // and a failed JXA run leaves nothing behind either.
        return is_file($target) && filesize($target) > 0;
    }

    private function resize(string $target): void
    {
        $this->run(['sips', '-Z', (string) self::SIZE, $target]);
    }

    /** @param  list<string>  $command */
    private function run(array $command): ?string
    {
        try {
            $result = Process::env($this->environment->toArray())
                ->timeout(15)
                ->run($command);
        } catch (Throwable) {
            return null;
        }

        return $result->successful() ? $result->output() : null;
    }
}
