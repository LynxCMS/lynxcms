<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use LynxCms\Media\Actions\StoreMedia;
use LynxCms\Media\Admin\Livewire\MediaDetails;

/**
 * The library's details dialog shows a library file's texts one language at a time, in language
 * tabs, and marks the tabs of an image whose alt text is blank.
 */
beforeEach(function (): void {
    Storage::fake('public');
    $this->actingAs(new GenericUser(['id' => 1]));
});

/** A library image; returns its row id. */
function tabsLibraryImage(): int
{
    return (int) lynx()->run(StoreMedia::class, ['base64' => base64_encode(jpeg(30, 20)), 'filename' => 'harbor.jpg'])->value['id'];
}

it('shows a tab per language when the site has several', function (): void {
    courseSite();

    Livewire::test(MediaDetails::class)
        ->call('open', tabsLibraryImage())
        ->assertSeeHtml('data-media-text-tabs')
        ->assertSeeHtml('data-media-text-tab="default"')
        ->assertSeeHtml('data-media-text-tab="pt"');
});

it('shows no tabs on a site with one language', function (): void {
    installLynx();

    Livewire::test(MediaDetails::class)
        ->call('open', tabsLibraryImage())
        ->assertSeeHtml('data-media-texts')
        ->assertDontSeeHtml('data-media-text-tabs');
});

it('marks the tabs whose alt text is blank', function (): void {
    courseSite();
    $file = tabsLibraryImage();
    Livewire::test(MediaDetails::class)->call('open', $file)->set('alt.default', 'A harbor at dawn')->call('save')->assertHasNoErrors();

    Livewire::test(MediaDetails::class)
        ->call('open', $file)
        ->assertSeeHtml('data-media-alt-blank="pt"')
        ->assertDontSeeHtml('data-media-alt-blank="default"');
});

it('marks no tab for a file without alt text', function (): void {
    courseSite();
    $video = (int) lynx()->run(StoreMedia::class, ['base64' => base64_encode(mp4Video()), 'filename' => 'clip.mp4'])->value['id'];

    Livewire::test(MediaDetails::class)
        ->call('open', $video)
        ->assertSeeHtml('data-media-text-tabs')
        ->assertDontSeeHtml('data-media-alt-blank');
});
