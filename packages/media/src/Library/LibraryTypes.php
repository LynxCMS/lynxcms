<?php

declare(strict_types=1);

namespace LynxCms\Media\Library;

use LynxCms\Core\Support\Value;
use LynxCms\Media\Fields\FilesType;
use LynxCms\Media\Fields\FileTypes;
use LynxCms\Media\Fields\ImagesType;
use LynxCms\Media\Fields\MediaFieldType;

/**
 * The files the media library takes (ADR-0161): images by an images field's defaults, and
 * documents, video and audio by lynx-media.library.extensions, less any type FileTypes refuses.
 *
 * @internal
 */
final readonly class LibraryTypes
{
    /** Used when the config leaves the setting out. */
    public const string DEFAULT_EXTENSIONS = 'pdf doc docx xls xlsx ppt pptx odt ods odp txt csv zip mp4 webm mov m4v mp3 m4a wav ogg';

    public function __construct(private ImagesType $images, private FilesType $files) {}

    /** @return list<string> every extension the library takes */
    public function extensions(): array
    {
        return array_values(array_unique([...$this->images->extensions([]), ...$this->fileExtensions()]));
    }

    /** The field type whose rules a file with this name follows. */
    public function typeOf(string $name): MediaFieldType
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        return in_array($extension, $this->images->extensions([]), true) ? $this->images : $this->files;
    }

    /**
     * The settings a file of that type is checked with, besides its size.
     *
     * @return array<string, mixed>
     */
    public function settingsFor(MediaFieldType $type): array
    {
        return $type === $this->files ? ['extensions' => implode(' ', $this->fileExtensions())] : [];
    }

    /** @return list<string> */
    private function fileExtensions(): array
    {
        $setting = Value::string(config('lynx-media.library.extensions'), self::DEFAULT_EXTENSIONS) ?: self::DEFAULT_EXTENSIONS;

        return FileTypes::allowed(array_values(array_filter(explode(' ', strtolower($setting)))));
    }
}
