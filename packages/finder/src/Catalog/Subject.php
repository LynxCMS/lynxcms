<?php

declare(strict_types=1);

namespace LynxCms\Finder\Catalog;

/**
 * Something a finder condition can look at: a page property or a field. $name is what the
 * selector calls it; $options are the values a choice offers (template, status and choice fields), by value;
 * $templates are the searched templates that have a field, when some lack it (empty otherwise);
 * $itemField names the field when the subject is a property of its items, such as a media field's alt text.
 *
 * @internal
 */
final readonly class Subject
{
    /**
     * @param  array<string, string>  $options
     * @param  list<string>  $templates
     */
    public function __construct(
        public string $key,
        public string $label,
        public Kind $kind,
        public string $name,
        public array $options = [],
        public array $templates = [],
        public ?string $itemField = null,
    ) {}

    public function allows(Operator $operator): bool
    {
        return in_array($operator, $this->kind->operators(), true);
    }
}
