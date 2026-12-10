<?php

declare(strict_types=1);

namespace LynxCms\Core\Languages;

use Illuminate\Support\Str;
use Locale;
use LynxCms\Core\Models\Language;

/**
 * A site language's name in the language the editor reads the admin in (ADR-0164), from the
 * names PHP's intl extension knows: "Inglês" for English to a Portuguese editor. With two site
 * languages of one language, the region tells them apart: "Portuguese (Brazil)". Null outside
 * the admin, without intl, or for a locale it can't name, so the stored name shows.
 *
 * @internal
 */
final readonly class LanguageNames
{
    public function __construct(private EditorLanguage $editor, private LanguageRegistry $languages) {}

    public function for(Language $language): ?string
    {
        $editorLocale = $this->editor->locale();

        if ($editorLocale === null || ! class_exists(Locale::class)) {
            return null;
        }

        $locale = $language->appLocale();
        $primary = Locale::getPrimaryLanguage($locale);
        $name = $this->sharesLanguage($language, $primary)
            ? Locale::getDisplayName($locale, $editorLocale)
            : Locale::getDisplayLanguage($locale, $editorLocale);

        // intl returns the code itself for a language it has no name for.
        return $name === false || $name === '' || $name === $primary || $name === $locale ? null : Str::ucfirst($name);
    }

    private function sharesLanguage(Language $language, ?string $primary): bool
    {
        return $this->languages->all()->contains(
            fn (Language $other): bool => $other->id !== $language->id && Locale::getPrimaryLanguage($other->appLocale()) === $primary,
        );
    }
}
