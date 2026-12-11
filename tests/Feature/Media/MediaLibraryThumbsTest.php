<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use LynxCms\Media\Actions\StoreMedia;
use LynxCms\Media\Actions\UpdateMedia;
use LynxCms\Media\Admin\LibraryFile;
use LynxCms\Media\Library\MakeLibraryThumb;
use LynxCms\Media\MediaTables;

/**
 * The library's thumbnails: made when a library file is uploaded, and queued by
 * lynx:media:backfill for images stored before, so opening the library doesn't make 60 at once.
 */
beforeEach(function (): void {
    Storage::fake('public');
    courseSite();
});

/** @return array{id: int, file: string} */
function thumbUpload(string $filename, string $contents): array
{
    $value = lynx()->run(StoreMedia::class, ['base64' => base64_encode($contents), 'filename' => $filename])->value;

    return ['id' => (int) $value['id'], 'file' => (string) $value['file']];
}

it('makes the thumbnail when an image is uploaded to the library', function (): void {
    $upload = thumbUpload('harbor.jpg', jpeg(900, 600));

    expect(Storage::disk('public')->files('lynx/library/'.$upload['id']))->toHaveCount(2);
});

it('makes no thumbnail for an audio file or a dry run', function (): void {
    $document = thumbUpload('interview.mp3', mp3Audio());
    lynx()->run(StoreMedia::class, ['base64' => base64_encode(jpeg(900, 600)), 'filename' => 'draft.jpg'], dryRun: true);

    expect(Storage::disk('public')->files('lynx/library/'.$document['id']))->toHaveCount(1)
        ->and(Storage::disk('public')->allFiles('lynx/library'))->toHaveCount(1);
});

it('queues a thumbnail for every image in the library on backfill', function (): void {
    thumbUpload('harbor.jpg', jpeg(900, 600));
    thumbUpload('bridge.jpg', jpeg(900, 600));
    thumbUpload('interview.mp3', mp3Audio());
    Queue::fake();

    $this->artisan('lynx:media:backfill')->assertSuccessful();

    Queue::assertPushed(MakeLibraryThumb::class, 2);
});

it('queues no thumbnails on a dry run of backfill', function (): void {
    thumbUpload('harbor.jpg', jpeg(900, 600));
    Queue::fake();

    $this->artisan('lynx:media:backfill', ['--dry-run' => true])->assertSuccessful();

    Queue::assertNothingPushed();
});

it('makes a queued thumbnail that is missing', function (): void {
    $upload = thumbUpload('harbor.jpg', jpeg(900, 600));
    $folder = 'lynx/library/'.$upload['id'];
    Storage::disk('public')->delete(array_values(array_filter(Storage::disk('public')->files($folder), fn (string $path): bool => ! str_ends_with($path, '/'.basename($upload['file'])))));

    dispatch_sync(new MakeLibraryThumb($upload['id']));

    expect(Storage::disk('public')->files($folder))->toHaveCount(2);
});

it('makes a new thumbnail when the focus point changes', function (): void {
    $upload = thumbUpload('harbor.jpg', jpeg(900, 600));
    $thumbnail = fn (): ?string => LibraryFile::fromRow(DB::table(MediaTables::MEDIA)->find($upload['id']))->thumbnail;
    $before = $thumbnail();

    lynx()->run(UpdateMedia::class, ['id' => $upload['id'], 'focus' => ['x' => 25, 'y' => 30]]);

    expect($thumbnail())->not->toBe($before)->toContain('-f25x30');
});
