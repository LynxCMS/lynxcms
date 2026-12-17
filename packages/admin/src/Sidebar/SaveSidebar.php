<?php

declare(strict_types=1);

namespace LynxCms\Admin\Sidebar;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use LynxCms\Admin\Navigation;
use LynxCms\Core\Actions\Action;
use LynxCms\Core\Actions\Runner\ActionContext;
use LynxCms\Core\Actions\Runner\Input;
use LynxCms\Core\Models\Setting;
use LynxCms\Core\Support\Value;

/**
 * Arranges the admin's sidebar for everyone (ADR-0169): the order of its links, the sections they
 * are in, and the links left out. A hidden link's screen still opens by its address: permissions
 * decide who may use it. Without entries the sidebar goes back to its default.
 *
 * @phpstan-import-type Entry from SidebarLayout
 *
 * @api
 */
final class SaveSidebar extends Action
{
    public const string PERMISSION = 'sidebar.manage';

    public const int MAX_LABEL = 40;

    /** Section keys end up in the page and in the browser's storage. */
    private const string GROUP_KEY = '/^[a-z][a-z0-9_-]{0,60}$/';

    public function __construct(private readonly Navigation $navigation) {}

    public static function name(): string
    {
        return 'admin.sidebar';
    }

    public static function permission(): string
    {
        return self::PERMISSION;
    }

    public static function description(): string
    {
        return 'Arrange the admin\'s sidebar for everyone: the order of its links, their sections, and the links to hide. Links are route names, such as "lynx.admin.pages". Send entries as null to go back to the default. Links left out of entries keep their default section, after the others. Hiding a link does not close its screen.';
    }

    public static function rules(): array
    {
        return [
            'entries' => ['present', 'nullable', 'array', 'max:200'],
            'entries.*' => ['array'],
            'entries.*.item' => ['required_without:entries.*.group', 'string'],
            'entries.*.group' => ['sometimes', 'string', 'regex:'.self::GROUP_KEY],
            'entries.*.label' => ['sometimes', 'nullable', 'string', 'max:'.self::MAX_LABEL],
            'entries.*.items' => ['sometimes', 'array', 'max:200'],
            'entries.*.items.*' => ['string'],
            'hidden' => ['sometimes', 'array', 'max:200'],
            'hidden.*' => ['string'],
        ];
    }

    public static function schema(JsonSchema $schema): array
    {
        return [
            'entries' => $schema->array()->description('The sidebar from top to bottom: {"item": "lynx.admin.pages"} for a link, {"group": "settings", "items": ["lynx.admin.fields"]} for a section. A section Lynx does not have needs a "label". Null: the default sidebar.')->required(),
            'hidden' => $schema->array()->description('Route names of the links to leave out of the sidebar.'),
        ];
    }

    /** @return array{entries: list<Entry>, hidden: list<string>}|null the layout saved, null for the default */
    public function handle(Input $input, ActionContext $context): ?array
    {
        $layout = $input->get('entries') === null ? null : SidebarLayout::fromArray(Value::list($input->get('entries')), Value::list($input->get('hidden')));

        if ($layout instanceof SidebarLayout) {
            $this->assertLinks($layout);
            $this->assertSections($layout);
        }

        $saved = $layout?->toArray();
        Setting::write(SidebarLayout::SETTING, $saved === null ? null : json_encode($saved, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $context->changes->updated('setting', SidebarLayout::SETTING, 'Arrange the admin\'s sidebar', $saved ?? []);

        return $saved;
    }

    private function assertLinks(SidebarLayout $layout): void
    {
        $named = [];

        foreach ($layout->entries as $entry) {
            array_push($named, ...(isset($entry['item']) ? [$entry['item']] : $entry['items']));
        }

        $known = array_column($this->navigation->registered(), 'route');
        $unknown = array_diff([...$named, ...$layout->hidden], $known);
        $repeated = array_diff_key($named, array_unique($named));

        if ($unknown !== []) {
            $this->refuse('unknown', ['link' => reset($unknown), 'links' => implode(', ', $known)]);
        }

        if ($repeated !== []) {
            $this->refuse('repeated', ['link' => reset($repeated)]);
        }

        if (in_array(SidebarLayout::ROUTE, $layout->hidden, true)) {
            $this->refuse('own_link');
        }
    }

    private function assertSections(SidebarLayout $layout): void
    {
        $keys = [];

        foreach ($layout->entries as $entry) {
            if (isset($entry['item'])) {
                continue;
            }

            if (in_array($entry['group'], $keys, true)) {
                $this->refuse('repeated_section', ['section' => $entry['group']]);
            }

            if (! isset($this->navigation->groups()[$entry['group']]) && trim((string) $entry['label']) === '') {
                $this->refuse('section_name', ['section' => $entry['group']]);
            }

            $keys[] = $entry['group'];
        }
    }

    /** @param  array<string, string>  $replace */
    private function refuse(string $problem, array $replace = []): never
    {
        throw ValidationException::withMessages(['entries' => Value::string(__('lynx-admin::validation.sidebar.'.$problem, $replace))]);
    }
}
