<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use LynxCms\Core\Actions\Pages\SavePage;
use LynxCms\Media\Actions\StoreMedia;
use LynxCms\Media\Values\Pagefile;
use LynxCms\Media\Values\Pageimage;

/*
 * Alt text, decorative images, and the fields a media field lists for each of its files (ADR-0160).
 */

beforeEach(function (): void {
    Storage::fake('public');
    courseSite();
    lynx()->fields->add('copyright', 'text');
    lynx()->fields->add('caption', 'textarea', translatable: true);
    lynx()->fields->add('gallery', 'images', settings: ['fields' => [['name' => 'copyright'], ['name' => 'caption'], ['name' => 'related']]]);
    lynx()->fields->add('downloads', 'files', settings: ['fields' => [['name' => 'copyright', 'required' => true]]]);
    lynx()->templates->update('course', ['add' => ['gallery', 'downloads']]);
    ['alpha' => $alpha, 'beta' => $beta] = createCourses('alpha', 'beta');
    $this->alphaId = (int) $alpha->id;
    $this->betaId = (int) $beta->id;
});

/** @return array<string, mixed> */
function storedPhoto(string $field = 'gallery', string $name = 'harbor.jpg'): array
{
    return lynx()->run(StoreMedia::class, ['page' => test()->alphaId, 'field' => $field, 'base64' => base64_encode(jpeg(400, 300)), 'filename' => $name])->value;
}

/** @param  array<string, mixed>  $values */
function saveGallery(array $values): ?Pageimage
{
    lynx()->run(SavePage::class, ['id' => test()->alphaId, 'values' => ['gallery' => [['values' => storedPhoto() + $values]]]]);

    $image = lynx()->pages->get(test()->alphaId)?->gallery->first();

    return $image instanceof Pageimage ? $image : null;
}

it('keeps alt text per language apart from the description', function (): void {
    $image = saveGallery(['alt' => ['default' => 'A harbor at dawn', 'pt' => 'Um porto ao amanhecer'], 'description' => 'The old harbor, before the bridge was built.']);

    expect($image?->alt())->toBe('A harbor at dawn')
        ->and($image?->description())->toBe('The old harbor, before the bridge was built.')
        ->and(lynx()->language('pt', fn (): string => (string) lynx()->pages->get(test()->alphaId)?->gallery->first()?->alt()))->toBe('Um porto ao amanhecer');
});

it('falls back to the description for alt text nobody wrote', function (): void {
    expect(saveGallery(['description' => 'A harbor at dawn'])?->alt())->toBe('A harbor at dawn');
});

it('gives a decorative image empty alt text, whatever it holds', function (): void {
    $image = saveGallery(['alt' => 'A harbor at dawn', 'decorative' => true]);

    expect($image?->isDecorative())->toBeTrue()
        ->and($image?->alt())->toBe('')
        ->and(Blade::render('<x-lynx-image :image="$image" />', ['image' => $image]))->toContain('alt=""');
});

it('prints the alt text in the image component', function (): void {
    expect(Blade::render('<x-lynx-image :image="$image" />', ['image' => saveGallery(['alt' => 'A harbor at dawn', 'description' => 'Long text'])]))
        ->toContain('alt="A harbor at dawn"');
});

it('saves the fields the media field lists for each file and reads them on the file', function (): void {
    $image = saveGallery(['copyright' => 'Reuters', 'caption' => ['default' => 'Dawn', 'pt' => 'Amanhecer'], 'related' => test()->betaId]);

    expect((string) $image?->copyright)->toBe('Reuters')
        ->and((string) $image?->caption)->toBe('Dawn')
        ->and($image?->get('related')?->first()?->id)->toBe(test()->betaId)
        ->and(lynx()->language('pt', fn (): string => (string) lynx()->pages->get(test()->alphaId)?->gallery->first()?->caption))->toBe('Amanhecer')
        ->and(isset($image->copyright))->toBeTrue()
        ->and($image?->get('unknown'))->toBeNull();
});

it('refuses a file without a value for a required field', function (): void {
    $entry = lynx()->run(StoreMedia::class, ['page' => test()->alphaId, 'field' => 'downloads', 'base64' => base64_encode('%PDF-1.4 test'), 'filename' => 'brochure.pdf'])->value;

    try {
        lynx()->run(SavePage::class, ['id' => test()->alphaId, 'values' => ['downloads' => [['values' => $entry]]]]);
        $errors = [];
    } catch (ValidationException $exception) {
        $errors = $exception->errors();
    }

    expect(array_keys($errors))->toContain('values.downloads.0.copyright');
});

it('refuses fields that store items, and names a file already uses', function (string $name): void {
    lynx()->fields->add('credits', 'repeater', settings: ['fields' => [['name' => 'copyright']]]);

    expect(fn () => lynx()->fields->update('gallery', ['settings' => ['fields' => [['name' => $name]]]]))->toThrow(ValidationException::class);
})->with(['credits', 'description']);

it('keeps the values of fields the media field no longer lists, and drops keys that name no field', function (): void {
    saveGallery(['copyright' => 'Reuters', 'nonsense' => 'x']);
    lynx()->fields->update('gallery', ['settings' => ['fields' => [['name' => 'caption']]]]);
    $page = lynx()->pages->get(test()->alphaId);
    $page->gallery = $page->getUnformatted('gallery');
    $page->save();

    $values = (array) (lynx()->pages->get(test()->alphaId)?->getUnformatted('gallery')[0]['values'] ?? []);

    expect($values['copyright'] ?? null)->toBe('Reuters')
        ->and($values)->not->toHaveKey('nonsense')
        ->and(lynx()->pages->get(test()->alphaId)?->gallery->first()?->get('copyright'))->toBeNull();
});

it('lets selectors compare alt text and a file\'s fields', function (): void {
    saveGallery(['alt' => 'A harbor at dawn', 'copyright' => 'Reuters']);

    expect(lynx()->pages->find('template=course, gallery.copyright=Reuters')->count())->toBe(1)
        ->and(lynx()->pages->find('template=course, gallery.alt%=harbor')->count())->toBe(1)
        ->and(lynx()->pages->find('template=course, gallery.copyright=AP')->count())->toBe(0);
});

it('prints the caption and the copyright in a figure when asked', function (): void {
    $html = Blade::render('<x-lynx-image :image="$image" figure />', ['image' => saveGallery(['caption' => 'Dawn', 'copyright' => 'Reuters'])]);

    expect($html)->toContain('<figure')->toContain('<figcaption')->toContain('Dawn')->toContain('Reuters')
        ->and(Blade::render('<x-lynx-image :image="$image" />', ['image' => lynx()->pages->get(test()->alphaId)?->gallery->first()]))->not->toContain('<figure');
});

it('keeps files without fields reading as before', function (): void {
    $file = lynx()->pages->get(test()->alphaId)?->downloads->first();

    expect($file)->toBeNull()
        ->and(new Pagefile('K', ['file' => '1/a.pdf'])->get('copyright'))->toBeNull();
});
