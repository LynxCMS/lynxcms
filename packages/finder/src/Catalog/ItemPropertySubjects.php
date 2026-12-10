<?php

declare(strict_types=1);

namespace LynxCms\Finder\Catalog;

use Closure;
use LynxCms\Contracts\Fields\Comparison;
use LynxCms\Core\Fields\FieldAccess;
use LynxCms\Core\Fields\Items\HasItemProperties;
use LynxCms\Core\Fields\Items\ItemFieldType;
use LynxCms\Core\Fields\Items\ItemProperty;
use LynxCms\Core\Models\Field;
use LynxCms\Core\Support\Value;

/**
 * The conditions on the items of a field whose type names their properties, such as a media
 * field's files (ADR-0049): each property and each field the items add, as "Gallery: Alt text".
 * A condition matches a page when one of its items does.
 *
 * @internal
 */
final readonly class ItemPropertySubjects
{
    /** Properties left out: sizes in bytes mean little to editors. */
    private const array LEFT_OUT = ['bytes'];

    /** Shown only when the field keeps a file per language (ADR-0150). */
    private const string LANGUAGE = 'language';

    public function __construct(private FieldAccess $access) {}

    /**
     * @param  list<string>  $templates  the searched templates that have the field, when some lack it
     * @param  Closure(Field): ?Kind  $kindOf  the kind of a field the items add
     * @return list<Subject>
     */
    public function of(Field $field, string $label, array $templates, Closure $kindOf): array
    {
        $type = $field->fieldType();

        if (! $type instanceof ItemFieldType || ! $type instanceof HasItemProperties) {
            return [];
        }

        $name = Value::string($field->name);
        $subjects = [];

        foreach ($type->itemProperties() as $property => $definition) {
            $kind = $this->propertyKind($field, $property, $definition);

            if ($kind instanceof Kind) {
                $subjects[] = $this->subject($name, $property, $label, $this->propertyLabel($property), $kind, $templates, $this->options($field, $property, $kind));
            }
        }

        foreach ($type->subfields($field->config(), null) as $subfield) {
            $kind = $this->access->canView($subfield->field) ? $kindOf($subfield->field) : null;

            if (in_array($kind, [Kind::Text, Kind::Number, Kind::Boolean, Kind::Date], true)) {
                $subjects[] = $this->subject($name, $subfield->name(), $label, $subfield->label(), $kind, $templates, []);
            }
        }

        return $subjects;
    }

    /**
     * @param  list<string>  $templates
     * @param  array<string, string>  $options
     */
    private function subject(string $field, string $property, string $fieldLabel, string $propertyLabel, Kind $kind, array $templates, array $options): Subject
    {
        $label = Value::string(__('lynx-finder::admin.item_property', ['field' => $fieldLabel, 'property' => $propertyLabel]));

        return new Subject("{$field}.{$property}", $label, $kind, "{$field}.{$property}", $options, $templates, $field);
    }

    private function propertyKind(Field $field, string $property, ItemProperty $definition): ?Kind
    {
        if (in_array($property, self::LEFT_OUT, true)) {
            return null;
        }

        if ($property === self::LANGUAGE) {
            return (bool) ($field->config()['per_language'] ?? false) ? Kind::Choice : null;
        }

        if ($definition->isList && Value::strings($field->config()['tags'] ?? []) !== []) {
            return Kind::Choice;
        }

        return match ($definition->comparison) {
            Comparison::Text => Kind::Text,
            Comparison::Integer, Comparison::Decimal => Kind::Number,
            Comparison::Boolean => Kind::Boolean,
            Comparison::Date => Kind::Date,
            Comparison::None => null,
        };
    }

    /** @return array<string, string> */
    private function options(Field $field, string $property, Kind $kind): array
    {
        if ($kind !== Kind::Choice) {
            return [];
        }

        if ($property === self::LANGUAGE) {
            return lynx()->languages->all()->mapWithKeys(fn (object $language): array => [Value::string($language->code) => Value::string($language->name)])->all();
        }

        $tags = Value::strings($field->config()['tags'] ?? []);

        return array_combine($tags, $tags);
    }

    private function propertyLabel(string $property): string
    {
        $key = "lynx-finder::admin.item_properties.{$property}";
        $label = __($key);

        return is_string($label) && $label !== $key ? $label : ucfirst(str_replace('_', ' ', $property));
    }
}
