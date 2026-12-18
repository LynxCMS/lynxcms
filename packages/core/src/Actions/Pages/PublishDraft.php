<?php

declare(strict_types=1);

namespace LynxCms\Core\Actions\Pages;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LynxCms\Core\Actions\Action;
use LynxCms\Core\Actions\Runner\ActionContext;
use LynxCms\Core\Actions\Runner\Input;
use LynxCms\Core\Languages\LanguageRegistry;
use LynxCms\Core\Pages\Concerns\ResolvesPages;
use LynxCms\Core\Pages\DraftConflictNames;
use LynxCms\Core\Pages\DraftMerger;
use LynxCms\Core\Pages\DraftPlan;
use LynxCms\Core\Pages\Drafts;
use LynxCms\Core\Pages\Page;
use LynxCms\Core\Pages\PageGuard;
use LynxCms\Core\Pages\PageLoader;
use LynxCms\Core\Support\Tables;
use LynxCms\Core\Support\Value;
use LynxCms\Core\Templates\TemplateRegistry;

/**
 * Makes a page's draft live (ADR-0039): what the draft changed in its values and its own template
 * strings (ADR-0048) is saved onto the page through pages.save, so validation, hooks, activity
 * and a revision apply, and the draft is deleted. What the live page changed meanwhile stays; a
 * value both changed differently refuses the publish unless "overwrite" is set (ADR-0171). The
 * values taken keep the origins the draft recorded (ADR-0016, ADR-0099).
 *
 * @api
 */
final class PublishDraft extends Action
{
    use ResolvesPages;

    public function __construct(
        private readonly Drafts $drafts,
        private readonly PageGuard $guard,
        private readonly PageLoader $loader,
        private readonly DraftMerger $merger,
        private readonly DraftConflictNames $names,
        private readonly LanguageRegistry $languages,
        private readonly TemplateRegistry $templates,
    ) {}

    public static function name(): string
    {
        return 'pages.publish_draft';
    }

    public static function permission(): string
    {
        return 'pages.edit';
    }

    public static function description(): string
    {
        return 'Make the page\'s draft live: the values and texts it changed replace the page\'s, changes made to the live page since the draft started stay, and the draft is deleted. A value both changed differently refuses the publish, naming it, unless overwrite is true.';
    }

    public static function rules(): array
    {
        return ['page' => ['required'], 'overwrite' => ['sometimes', 'boolean']];
    }

    public static function schema(JsonSchema $schema): array
    {
        return [
            'page' => $schema->string()->description('Id, default-language path or page name of the live page.')->required(),
            'overwrite' => $schema->boolean()->description('Publish the draft\'s value where the live page changed the same value differently since the draft started. Without it such a conflict refuses the publish.'),
        ];
    }

    public function handle(Input $input, ActionContext $context): Page
    {
        $page = $this->resolvePageReference($input->get('page'));
        $draftId = $this->drafts->of((int) $page->id) ?? throw ValidationException::withMessages(['page' => Value::string(__('lynx::validation.draft.none', ['page' => $page->name()]))]);
        $this->guard->assertEditable($page);
        $context->authorize('pages.edit', $page);

        $draft = $this->loader->find($draftId) ?? throw ValidationException::withMessages(['page' => Value::string(__('lynx::validation.draft.unreadable', ['page' => $page->name()]))]);
        $plan = $this->merger->plan($page, $draft, $input->bool('overwrite'));
        $this->assertNoConflicts($page, $draft, $plan);
        $saved = $context->run(SavePage::class, ['id' => $page->id, 'values' => $plan->values, 'strings' => $plan->strings]);
        $this->keepOrigins($page, $draftId, $plan);
        $this->drafts->delete($draftId);
        // A draft published or discarded by hand no longer has a time to go live (ADR-0092).
        DB::table(Tables::SCHEDULES)->where('page_id', $page->id)->where('action', SchedulePage::PUBLISH_DRAFT)->delete();
        $this->loader->forget($draftId);
        $context->changes->updated('page', $page->id, "Publish the draft of page {$page->name()}", ['draft' => $draftId]);

        return $saved instanceof Page ? $saved : $page;
    }

    /** A value both the draft and the live page changed differently needs someone to choose (ADR-0171). */
    private function assertNoConflicts(Page $page, Page $draft, DraftPlan $plan): void
    {
        if (! $plan->hasConflicts()) {
            return;
        }

        $names = array_map(fn (array $conflict): string => $this->names->describe($page, $draft, $conflict), $plan->conflicts);

        throw ValidationException::withMessages(['conflict' => Value::string(__('lynx::validation.draft.conflicts', ['page' => $page->name() !== '' ? $page->name() : '/', 'values' => implode(', ', $names)]))]);
    }

    /**
     * The save above records the values it writes, those taken from the draft, as human. The draft
     * began with the live page's origins and recorded each later save's, so its rows are the true
     * ones (ADR-0099). Shared fields keep no origins.
     */
    private function keepOrigins(Page $page, int $draftId, DraftPlan $plan): void
    {
        $fields = $this->templates->fields($page->templateId);

        foreach ($plan->taken as $taken) {
            if ($taken['language'] === '*') {
                continue;
            }

            $key = ['field_id' => (int) $fields->get($taken['field'])?->field->id, 'language_id' => $this->languages->get($taken['language'])->id];
            $row = DB::table(Tables::FIELD_VALUE_META)->where(['page_id' => $draftId] + $key)->first();
            DB::table(Tables::FIELD_VALUE_META)->where(['page_id' => $page->id] + $key)->delete();

            if ($row !== null) {
                DB::table(Tables::FIELD_VALUE_META)->insert(['page_id' => $page->id] + (array) $row);
            }
        }
    }
}
