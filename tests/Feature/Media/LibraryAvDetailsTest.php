<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use LynxCms\Core\Actions\Pages\SavePage;
use LynxCms\Core\Actions\Runner\ActionResult;
use LynxCms\Insights\InsightPeriod;
use LynxCms\Media\Actions\DeleteMedia;
use LynxCms\Media\Actions\PruneMedia;
use LynxCms\Media\Actions\StoreMedia;
use LynxCms\Media\Actions\UpdateMedia;
use LynxCms\Media\Insights\UnusedMedia;
use LynxCms\Media\MediaPaths;
use LynxCms\Media\MediaTables;

/**
 * A library video's poster and captions, and a library audio file's transcript (ADR-0167, amended
 * 2026-12-11): set with media.update, read by pages under their own.
 */
beforeEach(function (): void {
    Storage::fake('public');
    courseSite();
    lynx()->fields->add('clips', 'videos');
    lynx()->fields->add('episodes', 'audio');
    lynx()->templates->update('course', ['add' => ['clips', 'episodes']]);
    $this->pageId = (int) createCourses('alpha')['alpha']->id;
    $this->video = lynx()->run(StoreMedia::class, ['base64' => base64_encode(mp4Video()), 'filename' => 'tour.mp4'])->value;
    $this->audio = lynx()->run(StoreMedia::class, ['base64' => base64_encode(mp3Audio()), 'filename' => 'talk.mp3'])->value;
    $this->still = lynx()->run(StoreMedia::class, ['base64' => base64_encode(jpeg(640, 360)), 'filename' => 'still.jpg'])->value;
});

function libraryVtt(string $line = 'Hello'): string
{
    return "WEBVTT\n\n00:00.000 --> 00:02.000\n{$line}\n";
}

/** The page's first item of a field after saving it with these values. */
function pageUses(int $pageId, string $field, array $values): mixed
{
    lynx()->run(SavePage::class, ['id' => $pageId, 'values' => [$field => [['values' => $values]]]]);

    return lynx()->pages->get((string) $pageId)->{$field}->first();
}

function captionsPath(int $mediaId, string $language): ?string
{
    $languageId = lynx()->languages->find($language)->id;

    return DB::table(MediaTables::TEXTS)->where('media_id', $mediaId)->where('language_id', $languageId)->value('captions');
}

it('gives a library video a poster and captions per language', function (): void {
    lynx()->run(UpdateMedia::class, ['id' => $this->video['id'], 'poster' => $this->still['id'], 'captions' => ['default' => libraryVtt()]]);
    $path = captionsPath($this->video['id'], 'default');

    expect(DB::table(MediaTables::MEDIA)->where('id', $this->video['id'])->value('poster_id'))->toBe($this->still['id'])
        ->and($path)->toStartWith('library/'.$this->video['id'].'/')->toEndWith('.vtt')
        ->and(Storage::disk('public')->get(app(MediaPaths::class)->path($path)))->toBe(libraryVtt());
});

it('gives a library audio file a transcript per language', function (): void {
    lynx()->run(UpdateMedia::class, ['id' => $this->audio['id'], 'transcript' => ['default' => 'Hello.', 'pt' => 'Olá.']]);

    expect(pageUses($this->pageId, 'episodes', $this->audio)->transcript())->toBe('Hello.');
});

it('refuses details that do not fit the file', function (array $input): void {
    expect(fn (): ActionResult => lynx()->run(UpdateMedia::class, ['id' => test()->{$input[0]}['id']] + $input[1]))->toThrow(ValidationException::class);
})->with([
    'a poster on audio' => fn (): array => ['audio', ['poster' => test()->still['id']]],
    'a transcript on a video' => fn (): array => ['video', ['transcript' => ['default' => 'Hello.']]],
    'captions on an image' => fn (): array => ['still', ['captions' => ['default' => libraryVtt()]]],
    'a video as poster' => fn (): array => ['video', ['poster' => test()->video['id']]],
    'a missing poster' => fn (): array => ['video', ['poster' => 999999]],
    'captions that are not WebVTT' => fn (): array => ['video', ['captions' => ['default' => 'Hello']]],
    'captions for an unknown language' => fn (): array => ['video', ['captions' => ['xx' => libraryVtt()]]],
]);

it('deletes a captions file when it is replaced or removed', function (): void {
    lynx()->run(UpdateMedia::class, ['id' => $this->video['id'], 'captions' => ['default' => libraryVtt('One')]]);
    $first = captionsPath($this->video['id'], 'default');
    lynx()->run(UpdateMedia::class, ['id' => $this->video['id'], 'captions' => ['default' => libraryVtt('Two')]]);
    $second = captionsPath($this->video['id'], 'default');
    lynx()->run(UpdateMedia::class, ['id' => $this->video['id'], 'captions' => ['default' => null]]);

    $disk = Storage::disk('public');
    $paths = app(MediaPaths::class);

    expect($second)->not->toBe($first)
        ->and($disk->exists($paths->path($first)))->toBeFalse()
        ->and($disk->exists($paths->path($second)))->toBeFalse()
        ->and(captionsPath($this->video['id'], 'default'))->toBeNull();
});

it('deletes a library video\'s captions with it', function (): void {
    lynx()->run(UpdateMedia::class, ['id' => $this->video['id'], 'captions' => ['default' => libraryVtt()]]);
    $path = captionsPath($this->video['id'], 'default');

    lynx()->run(DeleteMedia::class, ['id' => $this->video['id']]);

    expect(Storage::disk('public')->exists(app(MediaPaths::class)->path($path)))->toBeFalse();
});

it('reads the library\'s poster on a page without its own, and the page\'s own first', function (): void {
    lynx()->run(UpdateMedia::class, ['id' => $this->video['id'], 'poster' => $this->still['id']]);
    $own = lynx()->run(StoreMedia::class, ['base64' => base64_encode(jpeg(320, 180)), 'filename' => 'own.jpg'])->value;

    expect(pageUses($this->pageId, 'clips', $this->video)->poster()->file())->toBe($this->still['file'])
        ->and(pageUses($this->pageId, 'clips', $this->video + ['poster' => $own['file']])->poster()->file())->toBe($own['file']);
});

it('reads the library\'s captions for the languages the page has none in', function (): void {
    lynx()->run(UpdateMedia::class, ['id' => $this->video['id'], 'captions' => ['default' => libraryVtt(), 'pt' => libraryVtt('Olá')]]);
    $own = lynx()->run(StoreMedia::class, ['page' => $this->pageId, 'field' => 'clips', 'base64' => base64_encode(libraryVtt('Mine')), 'filename' => 'mine.vtt'])->value['file'];

    $captions = pageUses($this->pageId, 'clips', $this->video + ['captions' => ['pt' => $own]])->captions();

    expect(array_keys($captions))->toEqualCanonicalizing(['default', 'pt'])
        ->and($captions['pt']->file())->toBe($own)
        ->and($captions['default']->file())->toBe(captionsPath($this->video['id'], 'default'));
});

it('reads the page\'s transcript first, and the library\'s for other languages', function (): void {
    lynx()->run(UpdateMedia::class, ['id' => $this->audio['id'], 'transcript' => ['default' => 'Library.', 'pt' => 'Biblioteca.']]);
    $audio = pageUses($this->pageId, 'episodes', $this->audio + ['transcript' => ['default' => 'Page.']]);

    expect($audio->transcript())->toBe('Page.')
        ->and(lynx()->language('pt', fn (): string => $audio->transcript()))->toBe('Biblioteca.');
});

it('counts a library video\'s poster as used', function (): void {
    $this->travel(-40)->days();
    $poster = lynx()->run(StoreMedia::class, ['base64' => base64_encode(jpeg(40, 30)), 'filename' => 'poster.jpg'])->value;
    $this->travelBack();
    DB::table(MediaTables::MEDIA)->whereIn('id', [$this->video['id'], $this->audio['id'], $this->still['id']])->delete();
    $video = lynx()->run(StoreMedia::class, ['base64' => base64_encode(mp4Video()), 'filename' => 'kept.mp4'])->value;
    lynx()->run(UpdateMedia::class, ['id' => $video['id'], 'poster' => $poster['id']]);

    expect(app(UnusedMedia::class)->insights(InsightPeriod::lastDays(30)))->toBe([]);
});

it('keeps a library video\'s captions when unused media files are pruned', function (): void {
    lynx()->run(UpdateMedia::class, ['id' => $this->video['id'], 'captions' => ['default' => libraryVtt()]]);

    lynx()->run(PruneMedia::class, ['older_than_hours' => 0]);

    Storage::disk('public')->assertExists(app(MediaPaths::class)->path(captionsPath($this->video['id'], 'default')));
});
