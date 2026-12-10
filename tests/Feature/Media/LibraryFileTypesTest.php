<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use LynxCms\Media\Actions\StoreMedia;
use LynxCms\Media\Admin\Livewire\MediaLibrary;

/*
 * The media library holds images, documents, video and audio (ADR-0161). Files that are not images
 * follow lynx-media.library.extensions, which never allows a type FileTypes refuses.
 */

beforeEach(function (): void {
    Storage::fake('public');
    courseSite();
});

/** The start of an MP4 file: an ftyp box. */
function mp4Bytes(): string
{
    return "\x00\x00\x00\x20ftypisom\x00\x00\x02\x00isomiso2avc1mp41".str_repeat("\x00", 256);
}

/** The start of an MP3 file: an ID3 tag and a frame header. */
function mp3Bytes(): string
{
    return 'ID3'."\x04\x00\x00\x00\x00\x00\x00"."\xFF\xFB\x90\x00".str_repeat("\x00", 256);
}

it('takes video and audio files', function (): void {
    $video = lynx()->run(StoreMedia::class, ['base64' => base64_encode(mp4Bytes()), 'filename' => 'tour.mp4'])->value;
    $audio = lynx()->run(StoreMedia::class, ['base64' => base64_encode(mp3Bytes()), 'filename' => 'interview.mp3'])->value;

    expect($video['mime'])->toStartWith('video/')
        ->and($audio['mime'])->toStartWith('audio/');
});

it('takes the documents it took before', function (): void {
    expect(lynx()->run(StoreMedia::class, ['base64' => base64_encode('%PDF-1.4 test'), 'filename' => 'notes.pdf'])->value['mime'])->toBe('application/pdf');
});

it('follows the extensions the site sets', function (): void {
    config(['lynx-media.library.extensions' => 'pdf']);

    lynx()->run(StoreMedia::class, ['base64' => base64_encode(mp4Bytes()), 'filename' => 'tour.mp4']);
})->throws(ValidationException::class);

it('never takes a type FileTypes refuses, even when the site lists it', function (): void {
    config(['lynx-media.library.extensions' => 'pdf html']);

    lynx()->run(StoreMedia::class, ['base64' => base64_encode('<p>Hi</p>'), 'filename' => 'page.html']);
})->throws(ValidationException::class);

it('offers the same types in the upload dialog', function (): void {
    test()->actingAs(new GenericUser(['id' => 1]));

    $html = Livewire::test(MediaLibrary::class)->html();

    expect($html)->toContain('.mp4')
        ->and($html)->toContain('.mp3')
        ->and($html)->toContain('.pdf')
        ->and($html)->toContain('.jpg');
});
