<?php declare(strict_types=1);

namespace Webwerkwien\ContaoAiCoreBundle\Service\Dca;

use Composer\InstalledVersions;
use Contao\Input;
use Contao\InputEncodingMode;

/**
 * Encodes field values the way Contao's back end form stores them.
 *
 * **Contao 5** encodes what a widget submits before it is saved
 * (`Widget::getPost()` → `Input::post()`, `postHtml()` or `postRaw()`), and its
 * output relies on it: back-end lists and the legacy `.html5` templates print
 * text fields as stored. A value written as given — `<img onerror=…>` in a news
 * headline — was therefore live markup in the back end. The mode follows the
 * widget, as `Widget::getAttributesFromDca()` and `getPost()` derive it:
 *
 *  - `useRawRequestData` (the password widget): as given
 *  - `preserveTags` (also set by the option widgets in their constructor): only
 *    normalised (`encodeNone`)
 *  - `allowHtml`, also implied by `rte` tinyMCE or `ace|html`: Contao's HTML
 *    filter with the configured `allowedTags`/`allowedAttributes`
 *  - `decodeEntities`: only `<` encoded
 *  - everything else: `# < > ( ) \ = " '` encoded
 *
 * Insert tags stay usable: the back end passes `false` for `$encodeInsertTags`.
 *
 * **Contao 6** stores raw text and encodes on output; its form reads plain
 * fields from the raw request and only runs rich text through the HTML filter
 * (`Input::postHtml($key, true)`). That is what happens here on Contao 6.
 *
 * Fields without a widget, `fileTree` fields (binary UUIDs by now) and binary
 * columns are never touched: no form writes them as text.
 */
final class InputEncoding
{
    /**
     * Widgets that set `preserveTags` in their constructor (Contao 5.3 to 6.0),
     * by input type and by class, so a subclass behaves like its parent.
     */
    private const PRESERVE_TAGS_WIDGETS = [
        'select'         => 'Contao\SelectMenu',
        'checkbox'       => 'Contao\CheckBox',
        'checkboxWizard' => 'Contao\CheckBoxWizard',
        'radio'          => 'Contao\RadioButton',
        'radioTable'     => 'Contao\RadioTable',
        'rowWizard'      => 'Contao\RowWizard',
    ];

    /** Widgets that read the raw request (`useRawRequestData` in the constructor). */
    private const RAW_WIDGETS = [
        'password' => 'Contao\Password',
    ];

    private readonly bool $encodesInput;

    /** @var array<string, list<string>> field => tags and attributes the HTML filter removed */
    private array $sanitized = [];

    /**
     * @param bool|null $encodesInput true for Contao 5 (input encoding), false for
     *                                Contao 6 (output encoding); null reads the
     *                                installed version
     */
    public function __construct(?bool $encodesInput = null)
    {
        $this->encodesInput = $encodesInput ?? self::encodesInputFor(self::installedContaoVersion());
    }

    /**
     * Whether a Contao version encodes on input (5.x) rather than on output (6.x).
     * An unknown version counts as 5.x: encoding is the safe side there.
     */
    public static function encodesInputFor(?string $version): bool
    {
        if (null === $version) {
            return true;
        }

        if (1 !== preg_match('/^(\d+)\./', $version, $match)) {
            return false; // dev-main and the like: the newest major
        }

        return (int) $match[1] < 6;
    }

    /**
     * The mode the back end form would use for this field; null when it stores
     * the value as given.
     *
     * @param array<string, mixed> $def
     */
    public function mode(array $def): ?InputEncodingMode
    {
        $type = $def['inputType'] ?? null;

        if (!\is_string($type) || '' === $type || 'fileTree' === $type) {
            return null;
        }

        $eval = \is_array($def['eval'] ?? null) ? $def['eval'] : [];

        if (!empty($eval['useRawRequestData']) || self::isWidget($type, self::RAW_WIDGETS)) {
            return null;
        }

        if (!empty($eval['preserveTags']) || self::isWidget($type, self::PRESERVE_TAGS_WIDGETS)) {
            // Contao 5: postRaw(), which still normalises newlines and null bytes.
            // Contao 6: the raw request.
            return $this->encodesInput ? InputEncodingMode::encodeNone : null;
        }

        $allowHtml = \array_key_exists('allowHtml', $eval)
            ? (bool) $eval['allowHtml']
            : self::rteAllowsHtml($eval['rte'] ?? null);

        if ($allowHtml) {
            // getAttributesFromDca() sets decodeEntities for every allowHtml field,
            // so postHtml() filters (Contao 6 always passes true).
            return InputEncodingMode::sanitizeHtml;
        }

        if (!$this->encodesInput) {
            return null;
        }

        return empty($eval['decodeEntities']) ? InputEncodingMode::encodeAll : InputEncodingMode::encodeLessThanSign;
    }

    /**
     * The fields as the back end form would store them. Keys and non-string
     * values are kept; a serialized array (inputUnit, list widgets) is encoded
     * entry by entry and serialized again.
     *
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    public function encodeFields(string $table, array $fields): array
    {
        foreach ($fields as $name => $value) {
            $encoded = $this->encodeValueOf($table, (string) $name, $value);

            if ($encoded !== $value && InputEncodingMode::sanitizeHtml === $this->modeOf($table, (string) $name)) {
                $removed = self::removedMarkup($this->strings($table, (string) $name, $value), $this->strings($table, (string) $name, $encoded));

                if ([] !== $removed) {
                    $this->sanitized[(string) $name] = array_values(array_unique([...$this->sanitized[(string) $name] ?? [], ...$removed]));
                }
            }

            $fields[$name] = $encoded;
        }

        return $fields;
    }

    /**
     * The tag and attribute names the filter removed. Only these are reported:
     * the filter also normalises line breaks and encodes quotes in text, which
     * changes the value without changing what it means.
     *
     * @param list<string> $before
     * @param list<string> $after
     *
     * @return list<string>
     */
    private static function removedMarkup(array $before, array $after): array
    {
        return array_values(array_diff(self::markupNames($before), self::markupNames($after)));
    }

    /**
     * Lower-cased tag names and attribute names (`<b onclick=…>` → b, onclick).
     *
     * @param list<string> $values
     *
     * @return list<string>
     */
    private static function markupNames(array $values): array
    {
        $names = [];

        foreach ($values as $value) {
            preg_match_all('/<\s*\/?\s*([a-zA-Z][a-zA-Z0-9-]*)([^>]*)>?/', $value, $tags, PREG_SET_ORDER);

            foreach ($tags as $tag) {
                $names[] = strtolower($tag[1]);

                // Values out first, so a URL in href="…" is not read as names.
                $plain = (string) preg_replace('/=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/', ' ', $tag[2]);

                preg_match_all('/([a-zA-Z_:@][-a-zA-Z0-9_:.@]*)/', $plain, $attributes);

                foreach ($attributes[1] as $attribute) {
                    $names[] = strtolower($attribute);
                }
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * The strings of a value, a serialized array taken apart.
     *
     * @return list<string>
     */
    private function strings(string $table, string $field, mixed $value): array
    {
        if (\is_string($value) && self::holdsArray($GLOBALS['TL_DCA'][$table]['fields'][$field] ?? [])) {
            $array = @unserialize($value, ['allowed_classes' => false]);
            $value = \is_array($array) ? $array : $value;
        }

        if (!\is_array($value)) {
            return \is_string($value) ? [$value] : [];
        }

        $strings = [];

        array_walk_recursive($value, static function (mixed $leaf) use (&$strings): void {
            if (\is_string($leaf)) {
                $strings[] = $leaf;
            }
        });

        return $strings;
    }

    /**
     * One value as the back end form would store it, without reporting anything —
     * for comparisons with stored data, such as the `unique` check.
     */
    public function encodeValueOf(string $table, string $field, mixed $value): mixed
    {
        $mode = $this->modeOf($table, $field);

        return null === $mode ? $value : $this->encodeValue($GLOBALS['TL_DCA'][$table]['fields'][$field], $value, $mode);
    }

    private function modeOf(string $table, string $field): ?InputEncodingMode
    {
        $def = $GLOBALS['TL_DCA'][$table]['fields'][$field] ?? null;

        if (!\is_array($def) || self::isBinaryColumn($def)) {
            return null;
        }

        return $this->mode($def);
    }

    /**
     * The tags and attributes Contao's HTML filter removed since the last call,
     * by field — said in the answer, because the filter removes what it does not
     * allow without a word.
     *
     * @return array<string, list<string>>
     */
    public function drainSanitized(): array
    {
        $removed         = $this->sanitized;
        $this->sanitized = [];

        return $removed;
    }

    /**
     * @param array<string, mixed> $def
     */
    private function encodeValue(array $def, mixed $value, InputEncodingMode $mode): mixed
    {
        if (\is_array($value)) {
            return self::encodeLeaves($value, $mode);
        }

        if (!\is_string($value) || '' === $value) {
            return $value;
        }

        if (self::holdsArray($def)) {
            $array = @unserialize($value, ['allowed_classes' => false]);

            if (\is_array($array)) {
                return serialize(self::encodeLeaves($array, $mode));
            }
        }

        return self::encode($value, $mode);
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @return array<array-key, mixed>
     */
    private static function encodeLeaves(array $values, InputEncodingMode $mode): array
    {
        foreach ($values as $key => $value) {
            if (\is_array($value)) {
                $values[$key] = self::encodeLeaves($value, $mode);
            } elseif (\is_string($value)) {
                $values[$key] = self::encode($value, $mode);
            }
        }

        return $values;
    }

    /**
     * 🎯 **Plain text is decoded first, so encoding is idempotent.** A value read
     * back from a record holds the stored form (`A &#40;B&#41;`); a caller that
     * changes and writes it back would otherwise get `&#35;` for every `#` of the
     * entities. The back end form has the same round trip and the same answer:
     * the widget prints the value with `StringUtil::specialchars()` without
     * double encoding, the browser shows `A (B)`, and that is what is submitted.
     * Nothing dangerous survives — every `<`, and in most fields every quote and
     * bracket, is encoded again right after.
     *
     * Rich text and preserved values are not decoded: entities are part of HTML.
     *
     * ⚠️ **Encoded braces stay encoded.** Contao's front end stores `{{` from a form
     * as `&#123;&#123;` so it never runs as an insert tag. Decoded here, a value a
     * visitor entered would turn into a live insert tag once written back.
     */
    private static function encode(string $value, InputEncodingMode $mode): string
    {
        if (InputEncodingMode::encodeAll !== $mode && InputEncodingMode::encodeLessThanSign !== $mode) {
            return Input::encodeInput($value, $mode, false);
        }

        $parts = preg_split('/(&(?:#0*12[35]|#x0*7[bd]|[lr]brace|[lr]cub);)/i', $value, -1, PREG_SPLIT_DELIM_CAPTURE);
        $out   = '';

        foreach (false === $parts ? [$value] : $parts as $i => $part) {
            $out .= 1 === $i % 2
                ? (preg_match('/^&(?:#0*123|#x0*7b|lbrace|lcub);$/i', $part) ? '&#123;' : '&#125;')
                : Input::encodeInput(html_entity_decode($part, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $mode, false);
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $def
     */
    private static function holdsArray(array $def): bool
    {
        return 'inputUnit' === ($def['inputType'] ?? null)
            || !empty($def['eval']['multiple'])
            || StructuredFields::storesArray($def);
    }

    /**
     * @param array<string, mixed> $def
     */
    private static function isBinaryColumn(array $def): bool
    {
        $sql = $def['sql'] ?? null;

        if (\is_array($sql)) {
            return \in_array($sql['type'] ?? null, ['binary', 'varbinary'], true);
        }

        return \is_string($sql) && 1 === preg_match('/^\s*(var)?binary\b/i', $sql);
    }

    private static function rteAllowsHtml(mixed $rte): bool
    {
        return \is_string($rte) && ('ace|html' === $rte || str_starts_with($rte, 'tiny'));
    }

    /**
     * @param array<string, string> $widgets
     */
    private static function isWidget(string $type, array $widgets): bool
    {
        if (isset($widgets[$type])) {
            return true;
        }

        $class = $GLOBALS['BE_FFL'][$type] ?? null;

        if (!\is_string($class) || !class_exists($class)) {
            return false;
        }

        foreach ($widgets as $widget) {
            if (is_a($class, $widget, true)) {
                return true;
            }
        }

        return false;
    }

    private static function installedContaoVersion(): ?string
    {
        if (!class_exists(InstalledVersions::class) || !InstalledVersions::isInstalled('contao/core-bundle')) {
            return null;
        }

        return InstalledVersions::getVersion('contao/core-bundle');
    }
}
