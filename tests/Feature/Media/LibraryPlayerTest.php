<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use LynxCms\Media\Actions\StoreMedia;
use LynxCms\Media\Admin\LibraryFile;
use LynxCms\Media\Admin\Livewire\MediaDetails;

/**
 * The library's details dialog plays a video or an audio file in place of a picture, with the
 * browser's own controls, loading only its metadata until played.
 */
beforeEach(function (): void {
    Storage::fake('public');
    courseSite();
    $this->actingAs(new GenericUser(['id' => 1]));
});

function playerUpload(string $bytes, string $name): int
{
    return (int) lynx()->run(StoreMedia::class, ['base64' => base64_encode($bytes), 'filename' => $name])->value['id'];
}

it('plays a video in its details', function (): void {
    $id = playerUpload(mp4Video(), 'tour.mp4');

    Livewire::test(MediaDetails::class)->call('open', $id)
        ->assertSeeHtml('data-media-player="video"')
        ->assertSeeHtml('preload="metadata"')
        ->assertDontSeeHtml('data-media-player="audio"');
});

it('plays an audio file in its details', function (): void {
    $id = playerUpload(mp3Audio(), 'jingle.mp3');

    Livewire::test(MediaDetails::class)->call('open', $id)
        ->assertSeeHtml('data-media-player="audio"')
        ->assertDontSeeHtml('data-media-player="video"');
});

it('shows a picture, without a player, for an image', function (): void {
    $id = playerUpload(jpeg(30, 20), 'harbor.jpg');

    Livewire::test(MediaDetails::class)->call('open', $id)
        ->assertDontSeeHtml('data-media-player');
});

it('tells video and audio apart by their type', function (string $mime, bool $isVideo, bool $isAudio): void {
    $file = new LibraryFile(1, 'library/1/a', 'a', $mime, 1, null, null, false, null, now(), '/a', null);

    expect($file->isVideo())->toBe($isVideo)->and($file->isAudio())->toBe($isAudio);
})->with([
    'mp4' => ['video/mp4', true, false],
    'mp3' => ['audio/mpeg', false, true],
    'jpeg' => ['image/jpeg', false, false],
]);
