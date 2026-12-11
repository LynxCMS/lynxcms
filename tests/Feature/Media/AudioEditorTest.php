<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use LynxCms\Admin\Editor\FieldKinds;
use LynxCms\Core\Actions\Pages\SavePage;
use LynxCms\Media\Actions\StoreMedia;
use LynxCms\Media\Admin\Livewire\LibraryPicker;
use LynxCms\Media\Admin\Livewire\MediaField;
use LynxCms\Media\Admin\MediaConverter;

/**
 * An audio field in the page editor (ADR-0167): a transcript per language, a mark on audio
 * without one, and a player in the field's dialog.
 */
beforeEach(function (): void {
    Storage::fake('public');
    courseSite();
    lynx()->fields->add('episodes', 'audio');
    lynx()->templates->update('course', ['add' => ['episodes']]);
    $this->pageId = (int) createCourses('alpha')['alpha']->id;
    $this->audio = lynx()->run(StoreMedia::class, ['page' => $this->pageId, 'field' => 'episodes', 'base64' => base64_encode(mp3Audio()), 'filename' => 'episode.mp3'])->value;
    $this->actingAs(new GenericUser(['id' => 1]));
});

/** The field's form items for one audio file with these extra values. */
function audioItems(array $values, array $extra = []): array
{
    return app(MediaConverter::class)->toForm([['key' => 'K1', 'values' => $values + $extra]], lynx()->fields->get('episodes'));
}

function audioField(array $items): Testable
{
    return Livewire::test(MediaField::class, ['pageId' => test()->pageId, 'field' => 'episodes', 'items' => $items]);
}

it('lists Audio among the field types', function (): void {
    expect(app(FieldKinds::class)->for('audio')['icon'])->toBe('audio-lines');
});

it('turns a transcript into form items and back, sending cleared languages', function (): void {
    $items = audioItems($this->audio, ['transcript' => ['default' => 'Hello.']]);

    expect($items[0]['transcript'])->toBe(['default' => 'Hello.', 'pt' => '']);

    $items[0]['transcript']['default'] = '';
    $values = app(MediaConverter::class)->fromForm($items, lynx()->fields->get('episodes'))[0]['values'];

    expect($values['transcript'])->toBe(['default' => null, 'pt' => null]);
});

it('marks audio without a transcript', function (): void {
    audioField(audioItems($this->audio))->assertSeeHtml('data-media-no-transcript');
    audioField(audioItems($this->audio, ['transcript' => ['pt' => 'Olá.']]))->assertDontSeeHtml('data-media-no-transcript');
});

it('edits the transcript per language in the file\'s details', function (): void {
    audioField(audioItems($this->audio))->set('editing', 'K1')
        ->assertSeeHtml('wire:model="items.0.transcript.default"')
        ->assertSeeHtml('wire:model="items.0.transcript.pt"');
});

it('plays the audio in the field\'s dialog', function (): void {
    audioField(audioItems($this->audio))->assertSeeHtml('data-media-play')->assertSeeHtml('data-media-audio-player');
});

it('saves a transcript written in the editor', function (): void {
    $items = audioItems($this->audio);
    $items[0]['transcript']['pt'] = 'Olá.';
    lynx()->run(SavePage::class, ['id' => $this->pageId, 'values' => ['episodes' => app(MediaConverter::class)->fromForm($items, lynx()->fields->get('episodes'))]]);

    expect(lynx()->language('pt', fn (): string => lynx()->pages->get((string) $this->pageId)->episodes->first()->transcript()))->toBe('Olá.');
});

it('chooses audio from the library, and nothing else', function (): void {
    $recording = lynx()->run(StoreMedia::class, ['base64' => base64_encode(mp3Audio()), 'filename' => 'talk.mp3'])->value;
    $clip = lynx()->run(StoreMedia::class, ['base64' => base64_encode(mp4Video()), 'filename' => 'clip.mp4'])->value;

    audioField([])->assertSeeHtml('data-media-choose');
    Livewire::test(LibraryPicker::class, ['field' => 'episodes', 'owner' => 'x'])
        ->assertSeeHtml('data-picker-file="'.$recording['id'].'"')
        ->assertDontSeeHtml('data-picker-file="'.$clip['id'].'"');
});
