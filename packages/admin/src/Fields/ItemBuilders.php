<?php

declare(strict_types=1);

namespace LynxCms\Admin\Fields;

use LynxCms\Core\Fields\FieldTypeRegistry;
use LynxCms\Core\Fields\Items\ItemFieldType;
use LynxCms\Core\Fields\Types\MatrixType;
use LynxCms\Core\Fields\Types\RepeaterType;

/**
 * Which field types the field form gives a builder (EditsItemSettings): repeaters and matrices,
 * whose items editors add within limits, and item fields that list fields for each of their items
 * without being repeaters, such as images and files (ADR-0160). Those are known by their "fields"
 * setting, as the admin doesn't depend on the media module.
 *
 * @internal
 */
final readonly class ItemBuilders
{
    public function __construct(private FieldTypeRegistry $types) {}

    /** Repeaters and matrices: the builder, and the limits of their items. */
    public function hasLimits(string $type): bool
    {
        return in_array($type, [RepeaterType::name(), MatrixType::name()], true);
    }

    /** Images, files and other item fields with a "fields" setting and no item limits. */
    public function listsFileFields(string $type): bool
    {
        $fieldType = $this->types->has($type) ? $this->types->get($type) : null;

        return $fieldType instanceof ItemFieldType && ! $this->hasLimits($type) && array_key_exists('fields', $fieldType->settingsRules());
    }
}
