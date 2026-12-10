<?php

declare(strict_types=1);

namespace LynxCms\Media\Admin;

use Illuminate\Support\Carbon;
use LynxCms\Core\Support\Value;
use LynxCms\Media\MediaPaths;
use LynxCms\Media\Values\Pageimage;
use Throwable;

/**
 * A library row as the library screen shows it: name, type, size, dimensions, its address and, for
 * an image, a thumbnail made from the thumb preset.
 *
 * @internal
 */
final readonly class LibraryFile
{
    private const string THUMB_PRESET = 'thumb';

    public function __construct(
        public int $id,
        public string $file,
        public string $name,
        public string $mime,
        public int $bytes,
        public ?int $width,
        public ?int $height,
        public bool $isPageFile,
        public ?int $folder,
        public Carbon $uploadedAt,
        public string $url,
        public ?string $thumbnail,
    ) {}

    public static function fromRow(object $row): self
    {
        $file = Value::string($row->path ?? '');
        $mime = Value::string($row->mime ?? '');
        $width = isset($row->width) ? Value::int($row->width) : null;
        $height = isset($row->height) ? Value::int($row->height) : null;
        $focus = Value::map(json_decode(Value::string($row->focus ?? ''), true));

        return new self(
            id: Value::int($row->id ?? 0),
            file: $file,
            name: Value::string($row->name ?? ''),
            mime: $mime,
            bytes: Value::int($row->bytes ?? 0),
            width: $width,
            height: $height,
            isPageFile: ($row->home_page_id ?? null) !== null,
            folder: isset($row->folder_id) ? Value::int($row->folder_id) : null,
            uploadedAt: Carbon::parse(Value::string($row->created_at ?? 'now')),
            url: app(MediaPaths::class)->url($file),
            thumbnail: str_starts_with($mime, 'image/') ? self::thumbnail($file, $width, $height, $focus) : null,
        );
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }

    /** The extension in capitals, shown on files without a picture. */
    public function extension(): string
    {
        return strtoupper(pathinfo($this->file, PATHINFO_EXTENSION));
    }

    /**
     * The thumb preset's address, or the original's when the size can't be made (a file missing on
     * this machine, an image the driver can't read); the failure is reported.
     *
     * @param  array<array-key, mixed>  $focus
     */
    private static function thumbnail(string $file, ?int $width, ?int $height, array $focus): string
    {
        $image = new Pageimage('library', ['file' => $file, 'width' => $width ?? 0, 'height' => $height ?? 0, 'focus' => $focus]);

        try {
            return $image->preset(self::THUMB_PRESET)->url();
        } catch (Throwable $exception) {
            report($exception);

            return $image->url();
        }
    }
}
