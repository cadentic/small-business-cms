<?php

namespace App\Support;

use App\Access\Access;
use App\Builder\PageBuilder;
use App\Security\ContentGuard;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Legal pages (terms of service, privacy policy, cookie policy and any others), kept as
 * JSON in legal/ in the content folder. Staff with "legal.edit" change a draft and publish
 * it as a new numbered version with an effective date; visitors see only the published
 * version, and the last versions are kept so the text people accepted on a date can be shown.
 */
final class Legal
{
    public const SLUG = '/^[a-z0-9][a-z0-9-]{0,59}$/';

    private const KEEP = 20;

    /** The pages every site starts with. Their text is a draft to be reviewed before publishing. */
    public const STARTERS = [
        'terms' => 'Terms of Service',
        'privacy' => 'Privacy Policy',
        'cookies' => 'Cookie Policy',
    ];

    public static function dir(): string
    {
        return app(PageBuilder::class)->root('legal');
    }

    public static function path(string $slug): string
    {
        self::assertSlug($slug);

        return self::dir()."/{$slug}.json";
    }

    /** Every legal page, for the admin screen. */
    public static function all(): array
    {
        $slugs = collect(File::glob(self::dir().'/*.json'))->map(fn ($f) => basename($f, '.json'))
            ->merge(array_keys(self::STARTERS))->unique()->values();

        return $slugs->map(fn ($slug) => self::find($slug))->filter()->values()->all();
    }

    /** Published pages only, for visitors (footer, sign-up, sitemap). */
    public static function published(): array
    {
        return collect(self::all())
            ->filter(fn ($d) => $d['published'] !== null)
            ->map(fn ($d) => ['slug' => $d['slug']] + collect($d['published'])->only(['title', 'version', 'effective_date', 'published_at'])->all())
            ->values()->all();
    }

    public static function find(string $slug): ?array
    {
        if (! preg_match(self::SLUG, $slug)) {
            return null;
        }

        $doc = JsonStore::readArray(self::path($slug));

        if ($doc === [] && isset(self::STARTERS[$slug])) {
            $doc = ['slug' => $slug, 'draft' => ['title' => self::STARTERS[$slug], 'body' => self::starterText($slug), 'effective_date' => null], 'published' => null, 'history' => []];
        }

        return $doc === [] ? null : $doc + ['slug' => $slug, 'published' => null, 'history' => []];
    }

    /** What visitors see, optionally an older version. */
    public static function visible(string $slug, ?int $version = null): ?array
    {
        $doc = self::find($slug);
        if (! $doc || ! $doc['published']) {
            return null;
        }

        if ($version !== null && $version !== (int) $doc['published']['version']) {
            $old = collect($doc['history'])->firstWhere('version', $version);

            return $old ? ['slug' => $slug, 'current_version' => (int) $doc['published']['version']] + $old : null;
        }

        return ['slug' => $slug, 'current_version' => (int) $doc['published']['version'], 'versions' => array_map(
            fn ($v) => collect($v)->only(['version', 'effective_date', 'published_at'])->all(),
            array_merge([$doc['published']], $doc['history']),
        )] + $doc['published'];
    }

    public static function publishedVersion(string $slug): ?int
    {
        $doc = self::find($slug);

        return $doc && $doc['published'] ? (int) $doc['published']['version'] : null;
    }

    public static function saveDraft(string $slug, array $data): array
    {
        ContentGuard::assertSafe($data, 'legal');
        $by = Access::account()['email'] ?? null;

        return JsonStore::update(self::path($slug), function (array $doc) use ($slug, $data, $by) {
            $doc = ($doc ?: (self::find($slug) ?? [])) + ['slug' => $slug, 'published' => null, 'history' => []];
            $doc['draft'] = [
                'title' => Str::limit(trim((string) $data['title']), 150, ''),
                'body' => (string) $data['body'],
                'effective_date' => $data['effective_date'] ?? null,
                'updated_at' => now()->toIso8601String(),
                'updated_by' => $by,
            ];

            return $doc;
        }, [], true);
    }

    /** Publishes the draft as the next version. The version before it goes to history. */
    public static function publish(string $slug): array
    {
        $by = Access::account()['email'] ?? null;

        return JsonStore::update(self::path($slug), function (array $doc) use ($slug, $by) {
            $doc = ($doc ?: (self::find($slug) ?? [])) + ['slug' => $slug, 'published' => null, 'history' => []];
            $draft = $doc['draft'] ?? null;

            if (! $draft || trim((string) ($draft['body'] ?? '')) === '') {
                throw ValidationException::withMessages(['body' => 'Write the page before publishing it.']);
            }
            if (str_contains((string) $draft['body'], self::DRAFT_MARK)) {
                throw ValidationException::withMessages(['body' => 'This text still has the draft notice at the top. Review it (with a lawyer if you can), take the notice out, then publish.']);
            }

            if ($doc['published']) {
                array_unshift($doc['history'], $doc['published']);
                $doc['history'] = array_slice($doc['history'], 0, self::KEEP);
            }

            $doc['published'] = [
                'version' => (int) ($doc['published']['version'] ?? 0) + 1,
                'title' => $draft['title'],
                'body' => $draft['body'],
                'effective_date' => $draft['effective_date'] ?: now()->toDateString(),
                'published_at' => now()->toIso8601String(),
                'published_by' => $by,
            ];

            return $doc;
        }, [], true);
    }

    public static function unpublish(string $slug): array
    {
        return JsonStore::update(self::path($slug), function (array $doc) use ($slug) {
            $doc = ($doc ?: (self::find($slug) ?? [])) + ['slug' => $slug, 'history' => []];
            if (! empty($doc['published'])) {
                array_unshift($doc['history'], $doc['published']);
                $doc['history'] = array_slice($doc['history'], 0, self::KEEP);
            }
            $doc['published'] = null;

            return $doc;
        }, [], true);
    }

    public static function create(string $slug, string $title): array
    {
        self::assertSlug($slug);
        if (is_file(self::path($slug)) || isset(self::STARTERS[$slug])) {
            throw ValidationException::withMessages(['slug' => 'A legal page with this address already exists.']);
        }

        return self::saveDraft($slug, ['title' => $title, 'body' => '', 'effective_date' => null]);
    }

    private static function assertSlug(string $slug): void
    {
        if (! preg_match(self::SLUG, $slug)) {
            throw ValidationException::withMessages(['slug' => 'Use lowercase letters, digits and dashes.']);
        }
    }

    public const DRAFT_MARK = '[DRAFT - NEEDS YOUR LEGAL REVIEW]';

    private static function starterText(string $slug): string
    {
        $path = resource_path("legal/{$slug}.md");

        return is_file($path) ? (string) file_get_contents($path) : self::DRAFT_MARK."\n";
    }
}
