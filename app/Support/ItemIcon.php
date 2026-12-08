<?php

namespace App\Support;

use BladeUI\Icons\Factory;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Icon of a project or a wiki page.
 *
 * The `icon` column holds either an emoji (stored as is) or an SVG icon
 * written `set:name`: `si:laravel` is a technology logo from Simple Icons,
 * painted with its brand color, and `tabler:database` is a technical line
 * icon from Tabler that takes the text color. SVGs come from the Blade Icons
 * packages, so they render on the server without external requests.
 */
class ItemIcon
{
    public const string BRAND = 'si';

    public const string TECHNICAL = 'tabler';

    /**
     * Blade Icons prefix of each set.
     */
    private const array SETS = [
        self::BRAND => 'si',
        self::TECHNICAL => 'tabler',
    ];

    /**
     * Icons offered before typing a search, by set.
     */
    private const array FEATURED = [
        self::BRAND => [
            'laravel', 'php', 'livewire', 'alpinedotjs', 'tailwindcss', 'vite', 'javascript', 'typescript',
            'vuedotjs', 'react', 'nextdotjs', 'nuxt', 'angular', 'svelte', 'nodedotjs', 'python',
            'go', 'rust', 'dotnet', 'flutter', 'docker', 'kubernetes', 'postgresql', 'mysql',
            'mariadb', 'sqlite', 'redis', 'mongodb', 'elasticsearch', 'rabbitmq', 'git', 'github',
            'gitlab', 'bitbucket', 'githubactions', 'jenkins', 'terraform', 'ansible', 'linux', 'ubuntu',
            'debian', 'nginx', 'apache', 'cloudflare', 'digitalocean', 'googlecloud', 'vercel', 'netlify',
            'grafana', 'prometheus', 'postman', 'jetbrains', 'phpstorm', 'figma', 'jira', 'confluence',
            'wordpress', 'woocommerce', 'shopify', 'stripe', 'anthropic', 'claude', 'google', 'apple', 'android',
        ],
        self::TECHNICAL => [
            'server', 'server-2', 'database', 'database-cog', 'terminal-2', 'code', 'file-code', 'api',
            'webhook', 'git-branch', 'cloud', 'cloud-computing', 'cpu', 'network', 'router', 'wifi',
            'plug', 'bug', 'lock', 'key', 'shield-lock', 'world', 'device-desktop', 'device-laptop',
            'device-mobile', 'printer', 'headset', 'settings', 'tool', 'rocket', 'robot', 'brain',
            'binary-tree', 'sitemap', 'topology-star-3', 'stack-2', 'package', 'box', 'container', 'flask',
            'atom', 'bolt', 'layout-dashboard', 'chart-bar', 'folder', 'book', 'clipboard-list', 'checklist',
            'calendar', 'mail', 'message', 'users', 'building', 'briefcase', 'receipt', 'file-invoice',
            'scale', 'gavel', 'home',
        ],
    ];

    private const string PATTERN = '/^(si|tabler):([a-z0-9][a-z0-9-]*)$/';

    /**
     * Names of each set, read once per request.
     *
     * @var array<string, list<string>>
     */
    private array $names = [];

    /**
     * Title and color of every Simple Icons logo (php artisan icons:brand-colors).
     *
     * @var array<string, array{title: string, hex: string}>|null
     */
    private ?array $brands = null;

    public function __construct(private Factory $factory) {}

    /**
     * Set and name of an SVG icon value, or null for an emoji or plain text.
     *
     * @return array{set: string, name: string}|null
     */
    public function parse(?string $value): ?array
    {
        if ($value === null || ! preg_match(self::PATTERN, $value, $matches)) {
            return null;
        }

        return ['set' => $matches[1], 'name' => $matches[2]];
    }

    public function isSvg(?string $value): bool
    {
        return $this->parse($value) !== null;
    }

    /**
     * Whether an SVG icon value points to an icon that exists.
     */
    public function exists(string $value): bool
    {
        $icon = $this->parse($value);

        return $icon !== null && in_array($icon['name'], $this->names($icon['set']), true);
    }

    /**
     * The value when it is an emoji, for plain-text labels (selects) that
     * cannot show an SVG; null for an SVG icon.
     */
    public function emoji(?string $value): ?string
    {
        return $this->isSvg($value) ? null : $value;
    }

    /**
     * Inline SVG of an icon value, or null when it is not an existing SVG icon.
     */
    public function svg(?string $value, string $class = 'size-[1em]'): ?string
    {
        if ($value === null || ! $this->exists($value)) {
            return null;
        }

        ['set' => $set, 'name' => $name] = $this->parse($value);
        $attributes = ['aria-hidden' => 'true', 'focusable' => 'false'];
        $color = $set === self::BRAND ? $this->brandColor($name) : null;

        if ($color !== null) {
            $attributes['style'] = "color: #{$color}";
        }

        $svg = $this->factory->svg(self::SETS[$set].'-'.$name, $class, $attributes)->toHtml();

        return preg_replace('#<title>.*?</title>#s', '', $svg) ?? $svg;
    }

    /**
     * Human name of an icon value: the brand ("Laravel") or the Tabler name
     * in words ("git branch"); the value itself for an emoji.
     */
    public function label(string $value): string
    {
        $icon = $this->parse($value);

        return match ($icon['set'] ?? null) {
            self::BRAND => $this->brands()[$icon['name']]['title'] ?? $icon['name'],
            self::TECHNICAL => str_replace('-', ' ', $icon['name']),
            default => $value,
        };
    }

    /**
     * Official color of a Simple Icons logo (hex without #), or null when it
     * is too dark or too light to show on both themes: the logo then takes
     * the text color.
     */
    public function brandColor(string $slug): ?string
    {
        $hex = $this->brands()[$slug]['hex'] ?? null;

        if ($hex === null || ! preg_match('/^[0-9A-Fa-f]{6}$/', $hex)) {
            return null;
        }

        $luminance = $this->relativeLuminance($hex);

        return $luminance < 0.05 || $luminance > 0.8 ? null : strtoupper($hex);
    }

    /**
     * Icons of a set whose name (or brand title) contains the query, the ones
     * that start with it first; a selection of common ones for an empty query.
     *
     * @return list<array{value: string, label: string, svg: string}>
     */
    public function search(string $set, string $query, int $limit = 96): array
    {
        if (! array_key_exists($set, self::SETS)) {
            return [];
        }

        $needle = Str::of($query)->lower()->ascii()->trim()->replace(' ', '-')->toString();

        $names = $needle === ''
            ? array_values(array_intersect(self::FEATURED[$set], $this->names($set)))
            : Collection::make($this->names($set))
                ->map(fn (string $name): array => [
                    'name' => $name,
                    'haystack' => $name.' '.Str::lower(Str::ascii($this->label("{$set}:{$name}"))),
                ])
                ->filter(fn (array $icon): bool => str_contains($icon['haystack'], $needle) || str_contains($icon['haystack'], str_replace('-', ' ', $needle)))
                ->sortBy(fn (array $icon): array => [
                    $icon['name'] === $needle ? 0 : (str_starts_with($icon['haystack'], $needle) ? 1 : 2),
                    str_ends_with($icon['name'], '-filled') || str_ends_with($icon['name'], '-off') ? 1 : 0,
                    strlen($icon['name']),
                    $icon['name'],
                ])
                ->pluck('name')
                ->all();

        return Collection::make($names)
            ->take($limit)
            ->map(fn (string $name): array => $this->option("{$set}:{$name}"))
            ->values()
            ->all();
    }

    /**
     * Picker option of an existing SVG icon value, or null.
     *
     * @return array{value: string, label: string, svg: string}|null
     */
    public function find(string $value): ?array
    {
        return $this->exists($value) ? $this->option($value) : null;
    }

    /**
     * @return array{value: string, label: string, svg: string}
     */
    private function option(string $value): array
    {
        return ['value' => $value, 'label' => $this->label($value), 'svg' => (string) $this->svg($value, 'size-full')];
    }

    /**
     * File names (without extension) of a set's SVGs.
     *
     * @return list<string>
     */
    private function names(string $set): array
    {
        if (isset($this->names[$set])) {
            return $this->names[$set];
        }

        $prefix = self::SETS[$set] ?? null;
        $definition = Collection::make($this->factory->all())->first(fn (array $options): bool => ($options['prefix'] ?? null) === $prefix);
        $names = [];

        foreach ($definition['paths'] ?? [] as $path) {
            foreach (glob($path.'/*.svg') ?: [] as $file) {
                $names[] = basename($file, '.svg');
            }
        }

        sort($names);

        return $this->names[$set] = $names;
    }

    /**
     * @return array<string, array{title: string, hex: string}>
     */
    private function brands(): array
    {
        return $this->brands ??= (function (): array {
            $path = resource_path('data/simple-icons.php');

            return is_file($path) ? require $path : [];
        })();
    }

    private function relativeLuminance(string $hex): float
    {
        $channels = array_map(function (string $pair): float {
            $value = hexdec($pair) / 255;

            return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split($hex, 2));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }
}
