<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Http\UploadedFile;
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
 * A videos field in the page editor (ADR-0167): a poster chosen from the library or uploaded to
 * it, captions uploaded per language, and a mark on a video without captions.
 */
beforeEach(function (): void {
    Storage::fake('public');
    courseSite();
    lynx()->fields->add('clips', 'videos');
    lynx()->templates->update('course', ['add' => ['clips']]);
    $this->pageId = (int) createCourses('alpha')['alpha']->id;
    $this->video = lynx()->run(StoreMedia::class, ['page' => $this->pageId, 'field' => 'clips', 'base64' => base64_encode(mp4Video()), 'filename' => 'intro.mp4'])->value;
    $this->still = lynx()->run(StoreMedia::class, ['base64' => base64_encode(jpeg(640, 360)), 'filename' => 'still.jpg'])->value;
    $this->actingAs(new GenericUser(['id' => 1]));
});

/** The field's form items for one video with these extra values. */
function videoItems(array $values, array $extra = []): array
{
    return app(MediaConverter::class)->toForm([['key' => 'K1', 'values' => $values + $extra]], lynx()->fields->get('clips'));
}

function videoField(array $items): Testable
{
    return Livewire::test(MediaField::class, ['pageId' => test()->pageId, 'field' => 'clips', 'items' => $items]);
}

it('lists Videos among the field types', function (): void {
    expect(app(FieldKinds::class)->for('videos')['icon'])->toBe('video');
});

it('turns a video\'s poster and captions into form items and back, sending cleared ones', function (): void {
    $converter = app(MediaConverter::class);
    $items = videoItems($this->video, ['poster' => $this->still['file'], 'captions' => ['default' => '1/subs-aaaaaaaaaaaaaaaa.vtt']]);

    expect($items[0]['poster'])->toBe($this->still['file'])
        ->and($items[0]['captions'])->toBe(['default' => '1/subs-aaaaaaaaaaaaaaaa.vtt', 'pt' => '']);

    $items[0]['poster'] = '';
    $items[0]['captions']['default'] = '';
    $values = $converter->fromForm($items, lynx()->fields->get('clips'))[0]['values'];

    expect($values['poster'])->toBeNull()->and($values['captions'])->toBe(['default' => null, 'pt' => null]);
});

it('uploads captions for a language', function (): void {
    $component = videoField(videoItems($this->video))
        ->set('captionUploads.K1.pt', UploadedFile::fake()->createWithContent('legendas.vtt', "WEBVTT\n"));

    expect($component->get('items')[0]['captions']['pt'])->toMatch('#^'.$this->pageId.'/legendas-[a-z0-9]{16}\.vtt$#')
        ->and($component->get('items')[0]['captions']['default'])->toBe('');
});

it('refuses captions that are not WebVTT', function (): void {
    videoField(videoItems($this->video))
        ->set('captionUploads.K1.pt', UploadedFile::fake()->createWithContent('legendas.vtt', 'Not captions'))
        ->assertHasErrors('captionUploads.K1.pt');
});

it('removes a language\'s captions and the poster', function (): void {
    $component = videoField(videoItems($this->video, ['poster' => $this->still['file'], 'captions' => ['default' => '1/subs-aaaaaaaaaaaaaaaa.vtt']]))
        ->call('removeCaptions', 0, 'default')
        ->call('removePoster', 0);

    expect($component->get('items')[0]['captions']['default'])->toBe('')
        ->and($component->get('items')[0]['poster'])->toBe('');
});

it('sets a library image as the poster, and nothing else', function (): void {
    $clip = lynx()->run(StoreMedia::class, ['base64' => base64_encode(mp4Video()), 'filename' => 'clip.mp4'])->value;
    $component = videoField(videoItems($this->video))->call('pickPoster', 'K1');

    $component->call('choosePoster', [$clip['id']]);
    expect($component->get('items')[0]['poster'])->toBe('');

    $component->call('pickPoster', 'K1')->call('choosePoster', [$this->still['id']]);
    expect($component->get('items')[0]['poster'])->toBe($this->still['file']);
});

it('uploads a poster to the library', function (): void {
    $component = videoField(videoItems($this->video))
        ->call('pickPoster', 'K1')
        ->set('posterUpload', UploadedFile::fake()->createWithContent('frame.jpg', jpeg(320, 180)));

    expect($component->get('items')[0]['poster'])->toMatch('#^library/\d+/frame-[a-z0-9]{16}\.jpg$#');
});

it('lists only images in the poster picker', function (): void {
    $clip = lynx()->run(StoreMedia::class, ['base64' => base64_encode(mp4Video()), 'filename' => 'clip.mp4'])->value;

    Livewire::test(LibraryPicker::class, ['field' => 'clips', 'owner' => 'x', 'kind' => 'poster'])
        ->assertSeeHtml('data-picker-file="'.$this->still['id'].'"')
        ->assertDontSeeHtml('data-picker-file="'.$clip['id'].'"');
});

it('marks a video without captions', function (): void {
    videoField(videoItems($this->video))->assertSeeHtml('data-media-no-captions');

    videoField(videoItems($this->video, ['captions' => ['default' => '1/subs-aaaaaaaaaaaaaaaa.vtt']]))->assertDontSeeHtml('data-media-no-captions');
});

it('saves a poster and captions chosen in the editor', function (): void {
    $captions = lynx()->run(StoreMedia::class, ['page' => $this->pageId, 'field' => 'clips', 'base64' => base64_encode("WEBVTT\n"), 'filename' => 'subs.vtt'])->value['file'];
    $items = videoItems($this->video, ['poster' => $this->still['file'], 'captions' => ['default' => $captions]]);

    lynx()->run(SavePage::class, ['id' => $this->pageId, 'values' => ['clips' => app(MediaConverter::class)->fromForm($items, lynx()->fields->get('clips'))]]);
    $video = lynx()->pages->get((string) $this->pageId)->clips->first();

    expect($video->poster()?->file())->toBe($this->still['file'])
        ->and(array_keys($video->captions()))->toBe(['default']);
});

it('names the poster picker\'s button for the poster', function (): void {
    Livewire::test(LibraryPicker::class, ['field' => 'clips', 'owner' => 'x', 'kind' => 'poster', 'remaining' => 1])
        ->assertDontSeeHtml('data-picker-limit');
});

it('plays a video in the field\'s dialog', function (): void {
    videoField(videoItems($this->video))
        ->assertSeeHtml('data-media-play')
        ->assertSeeHtml('data-media-viewer')
        ->assertSeeHtml('data-media-player');
});

it('shows a video\'s first frame where it has no poster', function (): void {
    videoField(videoItems($this->video))->assertSeeHtml('data-media-first-frame');

    videoField(videoItems($this->video, ['poster' => $this->still['file']]))->assertDontSeeHtml('data-media-first-frame');
});

it('stores a frame of the video as its poster', function (): void {
    $component = videoField(videoItems($this->video))
        ->set('frameUploads.K1', UploadedFile::fake()->createWithContent('frame.jpg', jpeg(480, 270)));
    $item = $component->get('items')[0];

    expect($item['poster'])->toMatch('#^'.$this->pageId.'/intro-poster-[a-z0-9]{16}\.jpg$#')
        ->and([$item['poster_width'], $item['poster_height']])->toBe([480, 270]);
});

it('drops a frame poster\'s flag and size when a library image replaces it', function (): void {
    $component = videoField(videoItems($this->video))
        ->set('frameUploads.K1', UploadedFile::fake()->createWithContent('frame.jpg', jpeg(480, 270)))
        ->call('pickPoster', 'K1')->call('choosePoster', [$this->still['id']]);
    $item = $component->get('items')[0];

    expect($item['poster'])->toBe($this->still['file'])
        ->and(array_intersect_key($item, array_flip(['poster_frame', 'poster_width', 'poster_height'])))->toBe([]);
});

it('refuses a frame that is not an image', function (): void {
    videoField(videoItems($this->video))
        ->set('frameUploads.K1', UploadedFile::fake()->createWithContent('frame.jpg', 'not an image'))
        ->assertHasErrors('frameUploads.K1');
});

it('offers to use the playing frame as poster', function (): void {
    videoField(videoItems($this->video))->assertSeeHtml('data-media-use-frame');
});
