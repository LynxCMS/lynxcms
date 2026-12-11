<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;
use LynxCms\Core\Actions\Pages\SavePage;
use LynxCms\Media\Actions\StoreMedia;
use LynxCms\Media\Values\Pageaudio;

/**
 * <x-lynx-audio> (ADR-0167): an <audio> with its source, and the transcript in a <details>.
 */
beforeEach(function (): void {
    Storage::fake('public');
    courseSite();
    lynx()->fields->add('episodes', 'audio');
    lynx()->templates->update('course', ['add' => ['episodes']]);
    $this->pageId = (int) createCourses('alpha')['alpha']->id;
});

/** A saved audio file with these extra values; returns it as templates read it. */
function componentAudio(int $pageId, array $extra = []): Pageaudio
{
    $values = lynx()->run(StoreMedia::class, ['page' => $pageId, 'field' => 'episodes', 'base64' => base64_encode(mp3Audio()), 'filename' => 'episode.mp3'])->value + $extra;
    lynx()->run(SavePage::class, ['id' => $pageId, 'values' => ['episodes' => [['values' => $values]]]]);

    return lynx()->pages->get((string) $pageId)->episodes->first();
}

function renderAudio(Pageaudio $audio, string $attributes = ''): string
{
    return Blade::render('<x-lynx-audio :audio="$audio" '.$attributes.' />', ['audio' => $audio]);
}

it('shows the audio with its source, controls and metadata preload', function (): void {
    $html = renderAudio(componentAudio($this->pageId));

    expect($html)->toContain('<audio')->toContain(' controls')->toContain('preload="metadata"')
        ->toContain('type="audio/mpeg"')->toContain('.mp3"')->not->toContain('<details');
});

it('shows the transcript in a details element, a paragraph per blank line, escaped', function (): void {
    $html = renderAudio(componentAudio($this->pageId, ['transcript' => ['default' => "Hello <b>there</b>.\nSame paragraph.\n\nSecond one."]]));

    expect($html)->toContain('<details')->toContain('<summary')
        ->and(substr_count($html, '<p>'))->toBe(2)
        ->and($html)->toContain('Hello &lt;b&gt;there&lt;/b&gt;.<br>')->not->toContain('<b>there</b>');
});

it('passes attributes to the audio element', function (): void {
    expect(renderAudio(componentAudio($this->pageId), 'class="w-full"'))->toMatch('/<audio[^>]*class="w-full"/');
});

it('can leave the transcript out', function (): void {
    expect(renderAudio(componentAudio($this->pageId, ['transcript' => ['default' => 'Hello.']]), ':transcript="false"'))->not->toContain('<details');
});

it('renders nothing without audio', function (): void {
    expect(trim(Blade::render('<x-lynx-audio :audio="null" />')))->toBe('');
});
