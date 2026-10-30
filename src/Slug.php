<?php

namespace Actinity\ActiniteClient;

use InvalidArgumentException;

/** @internal */
final class Slug
{
    public static function validate(string $slug): string
    {
        if (! preg_match('/\A[A-Za-z0-9_]+\z/', $slug)) {
            throw new InvalidArgumentException('Slugs must contain only ASCII letters, digits and underscores.');
        }

        return $slug;
    }

    public static function path(string $path): array
    {
        return array_map(self::validate(...), explode('.', $path));
    }

    public static function field(string $slug): string
    {
        self::validate($slug);
        if ($slug === 'id' || str_starts_with($slug, '_')) {
            throw new InvalidArgumentException('Content field slugs cannot be id or start with an underscore.');
        }

        return $slug;
    }
}
