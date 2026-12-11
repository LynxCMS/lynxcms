<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use LynxCms\Core\Actions\Pages\SavePage;
use LynxCms\Media\Actions\StoreMedia;
use LynxCms\Media\Actions\UpdateMedia;
use LynxCms\Media\Admin\Livewire\LibraryPicker;
use LynxCms\Media\Admin\Livewire\MediaDetails;
use LynxCms\Media\Admin\Livewire\MediaField;
use LynxCms\Media\Admin\MediaConverter;

/**
 * A library video's poster and captions, and an audio file's transcript, on the Media library
 * screen; and what the page editor shows of them (ADR-0167, amended 2026-12-11).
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
    $this->actingAs(new GenericUser(['id' => 1]));
});

function screenVtt(): string
{
    return "WEBVTT\n\n00:00.000 --> 00:02.000\nHello\n";
}

/** The page editor's field for one item of a field with these values. */
function editorField(string $field, array $values): mixed
{
    $items = app(MediaConverter::class)->toForm([['key' => 'K1', 'values' => $values]], lynx()->fields->get($field));

    return Livewire::test(MediaField::class, ['pageId' => test()->pageId, 'field' => $field, 'items' => $items]);
}

it('sets a library video\'s poster and captions in its details', function (): void {
    $details = Livewire::test(MediaDetails::class)->call('open', $this->video['id'])
        ->assertSeeHtml('data-media-library-av')
        ->call('choosePoster', [$this->still['id']])
        ->set('captionUploads.default', UploadedFile::fake()->createWithContent('subs.vtt', screenVtt()));

    $details->assertHasNoErrors()->assertSeeHtml('captions-default-');
    lynx()->run(SavePage::class, ['id' => $this->pageId, 'values' => ['clips' => [['values' => $this->video]]]]);
    $video = lynx()->pages->get((string) $this->pageId)->clips->first();

    expect($video->poster()->file())->toBe($this->still['file'])
        ->and(array_keys($video->captions()))->toBe(['default']);
});

it('refuses captions that are not WebVTT in a library video\'s details', function (): void {
    Livewire::test(MediaDetails::class)->call('open', $this->video['id'])
        ->set('captionUploads.default', UploadedFile::fake()->createWithContent('subs.vtt', 'Hello'))
        ->assertHasErrors('captionUploads.default');
});

it('lists library images in a library video\'s poster picker', function (): void {
    Livewire::test(LibraryPicker::class, ['field' => '', 'owner' => MediaDetails::POSTER_OWNER, 'kind' => 'poster'])
        ->assertSeeHtml('data-picker-file="'.$this->still['id'].'"')
        ->assertDontSeeHtml('data-picker-file="'.$this->video['id'].'"');
});

it('saves a library audio file\'s transcript per language', function (): void {
    Livewire::test(MediaDetails::class)->call('open', $this->audio['id'])
        ->assertSeeHtml('data-media-library-transcript="pt"')
        ->set('transcript.pt', 'Olá.')->call('save')->assertHasNoErrors();

    lynx()->run(SavePage::class, ['id' => $this->pageId, 'values' => ['episodes' => [['values' => $this->audio]]]]);

    expect(lynx()->language('pt', fn (): string => lynx()->pages->get((string) $this->pageId)->episodes->first()->transcript()))->toBe('Olá.');
});

it('shows no poster or captions controls for an image or audio', function (): void {
    Livewire::test(MediaDetails::class)->call('open', $this->audio['id'])->assertDontSeeHtml('data-media-library-av');
    Livewire::test(MediaDetails::class)->call('open', $this->still['id'])->assertDontSeeHtml('data-media-library-av')->assertDontSeeHtml('data-media-library-transcript');
});

it('shows the library\'s transcript as a placeholder in the page editor, and drops the mark', function (): void {
    lynx()->run(UpdateMedia::class, ['id' => $this->audio['id'], 'transcript' => ['default' => 'From the library.']]);

    editorField('episodes', $this->audio)->assertDontSeeHtml('data-media-no-transcript')
        ->set('editing', 'K1')->assertSeeHtml('placeholder="From the library."');
});

it('shows the library\'s poster and captions in the page editor', function (): void {
    lynx()->run(UpdateMedia::class, ['id' => $this->video['id'], 'poster' => $this->still['id'], 'captions' => ['default' => screenVtt()]]);

    editorField('clips', $this->video)->assertDontSeeHtml('data-media-no-captions')
        ->assertSeeHtml(basename($this->still['file']))
        ->set('editing', 'K1')->assertSeeHtml('data-media-library-caption="default"');
});
