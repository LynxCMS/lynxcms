<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use LynxCms\Media\Actions\StoreMedia;

/*
 * An upload's content is checked as well as its name: a file whose content a browser would run
 * (HTML, XML, SVG, script) is refused whatever its extension, as its extension is refused.
 */

beforeEach(function (): void {
    Storage::fake('public');
    courseSite();
    lynx()->fields->add('downloads', 'files');
    lynx()->templates->update('course', ['add' => ['downloads']]);
    $this->alphaId = (int) createCourses('alpha')['alpha']->id;
});

function storeDownload(string $name, string $bytes): array
{
    return lynx()->run(StoreMedia::class, ['page' => test()->alphaId, 'field' => 'downloads', 'base64' => base64_encode($bytes), 'filename' => $name])->value;
}

it('refuses a file whose content a browser runs, whatever its name', function (string $name, string $bytes): void {
    expect(fn (): array => storeDownload($name, $bytes))->toThrow(ValidationException::class);
    expect(Storage::disk('public')->allFiles())->toBe([]);
})->with([
    'html as pdf' => ['report.pdf', '<!DOCTYPE html><html><body><script>alert(1)</script></body></html>'],
    'svg as txt' => ['notes.txt', '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
    'xml as csv' => ['data.csv', '<?xml version="1.0"?><root><a>1</a></root>'],
]);

it('takes documents whose content matches a safe type', function (string $name, string $bytes): void {
    expect(storeDownload($name, $bytes)['file'])->toEndWith('.'.pathinfo($name, PATHINFO_EXTENSION));
})->with([
    'pdf' => ['report.pdf', '%PDF-1.4 test'],
    'text' => ['notes.txt', "Plain notes, with a < and a > sign.\n"],
    'csv' => ['data.csv', "name,price\nTea,3\n"],
]);
