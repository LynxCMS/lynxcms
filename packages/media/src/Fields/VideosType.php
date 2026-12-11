<?php

declare(strict_types=1);

namespace LynxCms\Media\Fields;

use Closure;
use LynxCms\Core\Fields\Items\Subfield;
use LynxCms\Core\Support\Value;
use LynxCms\Media\Library\LibraryRows;
use LynxCms\Media\MediaPaths;
use LynxCms\Media\Values\Pagevideo;

/**
 * Videos of a page (ADR-0167): each with a poster from the media library and captions per
 * language, besides a description per language and tags. Templates show them with <x-lynx-video>.
 *
 * @internal
 */
final class VideosType extends MediaFieldType
{
    /** Image types a poster may have. */
    private const array POSTER_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'avif'];

    public static function name(): string
    {
        return 'videos';
    }

    public static function description(): string
    {
        return 'Videos that belong to the page, sortable, each with a poster ("poster": the file of a media library image), captions per language ("captions": {"en": file}, WebVTT files stored with media.store to this field) and a description and tags. Upload with media.store, then save the returned entries.';
    }

    protected function defaultExtensions(): string
    {
        return 'mp4 webm mov m4v';
    }

    /** Its own types, and WebVTT captions. */
    public function uploadExtensions(array $settings): array
    {
        return [...$this->extensions($settings), Captions::EXTENSION];
    }

    public function relatedFiles(array $values): array
    {
        return array_values(Captions::of($values));
    }

    protected function mapRelatedFiles(array $values, Closure $map): array
    {
        $captions = Captions::of($values);

        return $captions === [] ? $values : ['captions' => array_map(fn (string $file): string => Value::string($map($file)), $captions)] + $values;
    }

    protected function details(array $values, string $key, array &$errors, array $settings): array
    {
        return [
            'poster' => $this->poster(Value::string($values['poster'] ?? ''), "{$key}.poster", $errors),
            'captions' => $this->captions(Value::map($values['captions'] ?? []), $settings, "{$key}.captions", $errors),
        ];
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, Subfield>  $subfields
     * @param  array<string, mixed>  $library  a library file's details (LibraryFallback)
     */
    protected function file(string $key, array $values, array $subfields, array $library = []): Pagevideo
    {
        return new Pagevideo($key, $values, $subfields, $library);
    }

    protected function fileClass(): string
    {
        return Pagevideo::class;
    }

    /**
     * A library image's file, the actor may see when a page is saved; library files are public.
     *
     * @param  array<string, string>  $errors
     */
    private function poster(string $file, string $key, array &$errors): ?string
    {
        if ($file === '') {
            return null;
        }

        $facts = app(StoredFileCheck::class)->facts($file, false, true, self::POSTER_EXTENSIONS);

        // No facts: nothing is checked, as for the site's code and superusers (StoredFileCheck).
        if ($facts !== [] && (is_string($facts) || ! $this->isLibraryImage($file))) {
            $errors[$key] = Value::string(__('lynx-media::validation.poster'));
        }

        return $file;
    }

    private function isLibraryImage(string $file): bool
    {
        $row = app(LibraryRows::class)->findByPath(app(MediaPaths::class)->diskName(false), $file);

        return $row !== null && $row->home_page_id === null && str_starts_with(Value::string($row->mime), 'image/');
    }

    /**
     * WebVTT files by a language's code, stored for the page on the field's disk.
     *
     * @param  array<array-key, mixed>  $captions
     * @param  array<string, mixed>  $settings
     * @param  array<string, string>  $errors
     * @return array<string, string>
     */
    private function captions(array $captions, array $settings, string $key, array &$errors): array
    {
        $kept = [];

        foreach ($captions as $language => $file) {
            $file = Value::string($file);

            if ($file === '') {
                continue;
            }

            $facts = app(StoredFileCheck::class)->facts($file, self::isPrivate($settings), false, [Captions::EXTENSION]);
            $isValid = ! is_string($facts) && lynx()->languages->find((string) $language) !== null
                && strtolower(pathinfo($file, PATHINFO_EXTENSION)) === Captions::EXTENSION;

            if (! $isValid) {
                $errors["{$key}.{$language}"] = Value::string(__('lynx-media::validation.captions_file'));
            }

            $kept[(string) $language] = $file;
        }

        return $kept;
    }
}
