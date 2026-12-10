<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use LynxCms\Media\Actions\StoreMedia;
use LynxCms\Media\Admin\Livewire\MediaLibrary;

/*
 * Uploads to the media library take images, and the video and audio types
 * lynx-media.library.extensions lists (ADR-0166), less any type FileTypes refuses.
 */

beforeEach(function (): void {
    Storage::fake('public');
    courseSite();
});

it('takes video and audio files', function (): void {
    $video = lynx()->run(StoreMedia::class, ['base64' => base64_encode(mp4Video()), 'filename' => 'tour.mp4'])->value;
    $audio = lynx()->run(StoreMedia::class, ['base64' => base64_encode(mp3Audio()), 'filename' => 'interview.mp3'])->value;

    expect($video['mime'])->toStartWith('video/')
        ->and($audio['mime'])->toStartWith('audio/');
});

it('follows the extensions the site sets', function (): void {
    config(['lynx-media.library.extensions' => 'mp3']);

    lynx()->run(StoreMedia::class, ['base64' => base64_encode(mp4Video()), 'filename' => 'tour.mp4']);
})->throws(ValidationException::class);

it('takes no document, even when the site lists it', function (): void {
    config(['lynx-media.library.extensions' => 'mp3 pdf']);

    lynx()->run(StoreMedia::class, ['base64' => base64_encode('%PDF-1.4 test'), 'filename' => 'notes.pdf']);
})->throws(ValidationException::class);

it('never takes a type FileTypes refuses, even when the site lists it', function (): void {
    config(['lynx-media.library.extensions' => 'mp3 html']);

    lynx()->run(StoreMedia::class, ['base64' => base64_encode('<p>Hi</p>'), 'filename' => 'page.html']);
})->throws(ValidationException::class);

it('offers the same types in the upload dialog', function (): void {
    test()->actingAs(new GenericUser(['id' => 1]));

    $html = Livewire::test(MediaLibrary::class)->html();

    expect($html)->toContain('.mp4')
        ->and($html)->toContain('.mp3')
        ->and($html)->toContain('.jpg')
        ->and($html)->not->toContain('.pdf');
});
