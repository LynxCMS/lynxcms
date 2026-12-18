<?php

declare(strict_types=1);

namespace LynxCms\Forms\Admin;

use Closure;
use LynxCms\Admin\Home\AttentionItem;
use LynxCms\Admin\Home\AttentionList;
use LynxCms\Admin\Home\HomeScreen;
use LynxCms\Core\Support\Value;
use LynxCms\Forms\Definition\Form;
use LynxCms\Forms\Models\Submission;
use LynxCms\Forms\SubmissionPresenter;

/**
 * The new form submissions in the admin home screen's "Needs attention", and the stat of last
 * month's, for those who may see them.
 *
 * @internal
 */
final class FormsHomePanel
{
    public const int LIMIT = 5;

    /** The stat counts the submissions of the last month. */
    private const int STAT_DAYS = 30;

    /** @param  Closure(): bool  $canSee */
    public static function register(Closure $canSee): void
    {
        $home = app(HomeScreen::class);
        $home->attention('forms', self::attention(...), $canSee, order: 20);
        $home->stat('form-submissions', 'lynx-forms::admin.home.stat', fn (): int => Submission::query()->where('created_at', '>=', now()->subDays(self::STAT_DAYS))->count(),
            url: fn (): string => route('lynx.admin.forms'), icon: 'inbox', visible: $canSee, order: 40);
    }

    private static function attention(): AttentionList
    {
        ['total' => $total, 'submissions' => $submissions] = self::data();

        return new AttentionList(array_map(fn (array $submission): AttentionItem => new AttentionItem(
            $submission['summary'],
            $submission['url'],
            Value::string(__('lynx-forms::admin.home.new', ['form' => $submission['form']])),
            aside: $submission['date'],
            asideTitle: $submission['at'],
        ), $submissions), $total, route('lynx.admin.forms'), trans_choice('lynx-forms::admin.home.more', $total));
    }

    /**
     * @return array{total: int, submissions: list<array{summary: string, form: string, url: string, date: string, at: string}>}
     */
    public static function data(): array
    {
        $query = Submission::query()->where('status', 'new');
        $forms = array_map(fn (Form $form): string => $form->text('label')->in(), lynx()->forms()->all());
        $presenter = new SubmissionPresenter;
        $submissions = [];

        foreach ((clone $query)->orderByDesc('id')->limit(self::LIMIT)->get() as $submission) {
            $submissions[] = [
                'summary' => $presenter->summary($submission) ?: __('lynx-forms::admin.inbox.submission', ['id' => $submission->id]),
                'form' => $forms[$submission->form] ?? $submission->form,
                'url' => route('lynx.admin.forms.show', $submission->uuid),
                'date' => $submission->created_at->isoFormat('ll'),
                'at' => $submission->created_at->isoFormat('llll'),
            ];
        }

        return ['total' => $query->count(), 'submissions' => $submissions];
    }
}
