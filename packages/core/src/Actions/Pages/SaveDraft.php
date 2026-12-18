<?php

declare(strict_types=1);

namespace LynxCms\Core\Actions\Pages;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LynxCms\Core\Actions\Action;
use LynxCms\Core\Actions\Runner\ActionContext;
use LynxCms\Core\Actions\Runner\Input;
use LynxCms\Core\Pages\Concerns\ResolvesPages;
use LynxCms\Core\Pages\Drafts;
use LynxCms\Core\Pages\EditLocks;
use LynxCms\Core\Pages\Page;
use LynxCms\Core\Pages\PageGuard;
use LynxCms\Core\Pages\Revisions;
use LynxCms\Core\Support\Tables;
use LynxCms\Core\Support\Value;
use UnexpectedValueException;

/**
 * Saves field values and the page's own template strings (ADR-0048) to the page's draft
 * (ADR-0039), creating it from the live page the first time. The live page does not change until
 * pages.publish_draft. Values are validated like a save. A new draft records its starting point,
 * which pages.publish_draft merges from, and expected_revision refuses a save over a newer draft
 * (ADR-0171).
 *
 * @api
 */
final class SaveDraft extends Action
{
    use ResolvesPages;

    /** The keys of pages.save that say where values come from (ADR-0016). */
    private const array ORIGIN_KEYS = ['origin', 'provider', 'source_hashes', 'source_language'];

    public function __construct(private readonly Drafts $drafts, private readonly PageGuard $guard, private readonly Revisions $revisions) {}

    public static function name(): string
    {
        return 'pages.save_draft';
    }

    public static function permission(): string
    {
        return 'pages.edit';
    }

    public static function description(): string
    {
        return 'Save field values or template texts to the page\'s draft without changing the live page; pages.publish_draft makes them live. Values and strings take the same form as in pages.save.';
    }

    public static function rules(): array
    {
        return [
            'page' => ['required'],
            'values' => ['required_without:strings', 'array'],
            'strings' => ['sometimes', 'array'],
            'expected_revision' => ['sometimes', 'nullable', 'integer', 'min:0'],
            ...array_intersect_key(SavePage::rules(), array_flip(self::ORIGIN_KEYS)),
        ];
    }

    public static function schema(JsonSchema $schema): array
    {
        return [
            'page' => $schema->string()->description('Id, default-language path or page name of the live page.')->required(),
            'values' => $schema->object()->description('Field values, as in pages.save: {"field": value} or {"field": {"code": value}} for translatable fields.'),
            'strings' => $schema->object()->description('Template texts, as in pages.save: {"pt": {"hero.title": "Texto"}}.'),
            'expected_revision' => $schema->integer()->description('The revision of the draft you loaded (get_page on the draft returns it), or 0 if the page had no draft. If the draft was saved, started, published or discarded since, the save is refused instead of overwriting it.'),
        ];
    }

    public function handle(Input $input, ActionContext $context): Page
    {
        $page = $this->resolvePageReference($input->get('page'));
        $this->guard->assertEditable($page);
        $context->authorize('pages.edit', $page);

        $draft = $this->drafts->of((int) $page->id);
        $this->assertCurrent($page, $draft, $input->int('expected_revision'));
        $draft ??= $this->start($page, EditLocks::holder($context->actor));
        // Recorded before the draft's own save: the activity log files an action under its first change, so under the live page.
        $context->changes->updated('page', $page->id, "Save draft of page {$page->name()}", ['draft' => $draft]);
        $saved = $context->run(SavePage::class, ['id' => $draft, 'values' => $input->array('values'), 'strings' => $input->array('strings')] + $this->origin($input));

        return $saved instanceof Page ? $saved : throw new UnexpectedValueException('pages.save did not return the draft.');
    }

    /** A new draft, with its starting point recorded for publishing (ADR-0171). */
    private function start(Page $page, string $by): int
    {
        $draft = $this->drafts->create($page, $by);
        $this->revisions->record($draft, $page->revision, $by);

        return $draft;
    }

    /** Optimistic locking for drafts: 0 stands for "the page had no draft" (ADR-0171). */
    private function assertCurrent(Page $page, ?int $draft, ?int $expected): void
    {
        $row = $draft === null ? null : DB::table(Tables::PAGES)->where('id', $draft)->first(['revision', 'modified_by', 'updated_at']);

        if ($expected === null || ($row === null ? 0 : Value::int($row->revision)) === $expected) {
            return;
        }

        $name = $page->name() !== '' ? $page->name() : '/';

        throw ValidationException::withMessages(['conflict' => Value::string($row === null
            ? __('lynx::validation.draft.gone', ['page' => $name])
            : __('lynx::validation.draft.conflict', ['page' => $name, 'holder' => Value::string($row->modified_by, 'someone'), 'time' => Value::string($row->updated_at)]))]);
    }

    /**
     * Where the values come from (ADR-0016), passed on so the draft keeps it until it is published.
     *
     * @return array<string, mixed>
     */
    private function origin(Input $input): array
    {
        return array_filter(array_intersect_key($input->all(), array_flip(self::ORIGIN_KEYS)), fn (mixed $value): bool => $value !== null);
    }
}
