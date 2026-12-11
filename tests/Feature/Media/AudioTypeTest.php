<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use LynxCms\Core\Actions\Pages\SavePage;
use LynxCms\Media\Actions\StoreMedia;
use LynxCms\Media\Values\Pageaudio;

/**
 * The audio field type (ADR-0167): audio files with a transcript per language, read by templates
 * as Pageaudio.
 */
beforeEach(function (): void {
    Storage::fake('public');
    courseSite();
    lynx()->fields->add('episodes', 'audio');
    lynx()->fields->add('downloads', 'files', settings: ['extensions' => 'mp3']);
    lynx()->templates->update('course', ['add' => ['episodes', 'downloads']]);
    $this->pageId = (int) createCourses('alpha')['alpha']->id;
});

/** An audio entry with these extra values, saved on the page; returns it as templates read it. */
function savedAudio(int $pageId, array $extra = [], string $field = 'episodes'): mixed
{
    $values = lynx()->run(StoreMedia::class, ['page' => $pageId, 'field' => $field, 'base64' => base64_encode(mp3Audio()), 'filename' => 'episode.mp3'])->value + $extra;
    lynx()->run(SavePage::class, ['id' => $pageId, 'values' => [$field => [['values' => $values]]]]);

    return lynx()->pages->get((string) $pageId)->{$field}->first();
}

it('stores audio files for an audio field, and refuses a video', function (): void {
    $stored = lynx()->run(StoreMedia::class, ['page' => $this->pageId, 'field' => 'episodes', 'base64' => base64_encode(mp3Audio()), 'filename' => 'Episode 1.mp3'])->value;

    expect($stored['mime'])->toBe('audio/mpeg')
        ->and(fn (): mixed => lynx()->run(StoreMedia::class, ['page' => $this->pageId, 'field' => 'episodes', 'base64' => base64_encode(mp4Video()), 'filename' => 'clip.mp4']))->toThrow(ValidationException::class);
});

it('reads the transcript in the current language, with fallback', function (): void {
    $audio = savedAudio($this->pageId, ['transcript' => ['default' => "Hello.\n\nWelcome."]]);

    expect($audio)->toBeInstanceOf(Pageaudio::class)
        ->and($audio->transcript())->toBe("Hello.\n\nWelcome.")
        ->and(lynx()->language('pt', fn (): string => $audio->transcript()))->toBe("Hello.\n\nWelcome.");
});

it('reads the transcript of the language being shown', function (): void {
    $audio = savedAudio($this->pageId, ['transcript' => ['default' => 'Hello.', 'pt' => 'Olá.']]);

    expect(lynx()->language('pt', fn (): string => $audio->transcript()))->toBe('Olá.');
});

it('reads an empty transcript for audio without one', function (): void {
    expect(savedAudio($this->pageId)->transcript())->toBe('');
});

it('refuses a transcript for an unknown language', function (): void {
    expect(fn (): mixed => savedAudio($this->pageId, ['transcript' => ['xx' => 'Hello.']]))->toThrow(ValidationException::class);
});

it('keeps a long transcript whole', function (): void {
    $text = str_repeat('Word ', 10000);

    expect(savedAudio($this->pageId, ['transcript' => ['default' => $text]])->transcript())->toBe(trim($text));
});

it('keeps no transcript in a files field', function (): void {
    $file = savedAudio($this->pageId, ['transcript' => ['default' => 'Hello.']], 'downloads');

    expect($file->stored())->not->toHaveKey('transcript');
});
