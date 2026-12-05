<?php

declare(strict_types=1);

namespace Localization;

use Illuminate\Routing\Route;
use Illuminate\Support\Str;
use LogicException;

final readonly class LocalizedRoute
{
    /** @internal Its value stays a plain array: route:cache var_exports it. */
    public const string ACTION = 'localization_locale';

    /** @internal */
    public function __construct(
        /** @internal Typed with the internal Locales; the package's middleware and provider read it. */
        public Locales $locales,
        public string $locale,
    ) {}

    /** @internal */
    public function isDefault(): bool
    {
        return $this->locale === $this->locales->default;
    }

    /** null outside Route::localized() */
    public static function of(?Route $route): ?self
    {
        $marker = $route?->getAction(self::ACTION);

        return is_array($marker) ? new self(new Locales($marker['codes'], $marker['default']), $marker['locale']) : null;
    }

    /**
     * $path (one $route matched) in this copy, then in every code's in config order; null outside Route::localized().
     * On the fr copy, '/fr/terms' (or '/%66r/terms') → ['path' => '/fr/terms', 'alternates' =>
     * ['en' => '/terms', 'fr' => '/fr/terms']].
     *
     * @return array{path: string, alternates: array<string, string>}|null
     *
     * @throws LogicException
     */
    public static function copies(Route $route, string $path): ?array
    {
        $localized = self::of($route);

        if ($localized === null) {
            return null;
        }

        $codes = $localized->locales->codes;

        return [
            'path'       => $localized->path($path, $localized->locale),
            'alternates' => array_combine($codes, array_map(static fn (string $code): string => $localized->path($path, $code), $codes)),
        ];
    }

    /**
     * @internal Apps read copies()['alternates'][$code].
     *
     * This copy's $path as $code's: on the fr copy, '/fr/terms' → '/terms' (default en), '/ar/terms' (ar).
     *
     * @throws LogicException
     */
    public function path(string $path, string $code): string
    {
        $base = $this->isDefault() ? $path : self::withoutPrefix($path, $this->locale);

        // One leading slash: browsers read a catch-all's `//host` as a host.
        return $code === $this->locales->default ? '/' . ltrim($base, '/') : '/' . $code . rtrim($base, '/');
    }

    /**
     * @internal May leave a leading `//`.
     *
     * @throws LogicException
     */
    public static function withoutPrefix(string $path, string $code): string
    {
        // The router matches decoded paths: decode the prefix only, keep the rest as spelt.
        preg_match('~^(?:%[0-9A-Fa-f]{2}|.){' . (strlen($code) + 1) . '}~s', $path, $prefix);
        $rest = (string)preg_replace('~^%2F~i', '/', substr($path, strlen($prefix[0] ?? '')));

        if (rawurldecode($prefix[0] ?? '') !== '/' . $code || ! in_array(substr($rest, 0, 1), ['', '/'], true)) {
            throw new LogicException("[{$path}] is not a path of the {$code} copy.");
        }

        return $rest ?: '/';
    }

    /** @internal */
    public function name(Route $route): ?string
    {
        $name = (string)$route->getName();

        if (! $this->isDefault()) {
            $name = Str::replaceFirst(self::namePrefix($this->locale), '', $name);
        }

        return $name === '' ? null : $name;
    }

    /** @internal */
    public static function namePrefix(string $code): string
    {
        return "localization.{$code}.";
    }

    /** @internal */
    public function unprefixedUri(Route $route): string
    {
        $uri = trim($route->uri(), '/');

        if ($this->isDefault()) {
            return $uri;
        }

        return $uri === $this->locale ? '' : Str::after($uri, "{$this->locale}/");
    }
}
