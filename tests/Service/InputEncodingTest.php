<?php declare(strict_types=1);

namespace Webwerkwien\ContaoAiCoreBundle\Tests\Service;

use Contao\InputEncodingMode;
use PHPUnit\Framework\TestCase;
use Webwerkwien\ContaoAiCoreBundle\Service\Dca\InputEncoding;

/**
 * A value is stored the way Contao's back end form stores it.
 *
 * Contao 5 encodes what a widget submits (`Widget::getPost()` → `Input::post()`,
 * `postHtml()` or `postRaw()`) and relies on that in its output: back-end lists
 * and legacy templates print text fields as they are stored. This write path
 * stored them as given, so markup in a news headline, an event title, an FAQ
 * question or an article title was live HTML in the back-end lists.
 *
 * Contao 6 stores raw text and encodes on output instead; its form only runs
 * rich-text fields through the HTML filter. Both are covered here.
 */
class InputEncodingTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['TL_DCA']['tl_test']['fields'] = [
            'title'     => ['inputType' => 'text', 'eval' => ['maxlength' => 255], 'sql' => "varchar(255) NOT NULL default ''"],
            'url'       => ['inputType' => 'text', 'eval' => ['rgxp' => 'url', 'decodeEntities' => true]],
            'text'      => ['inputType' => 'textarea', 'eval' => ['rte' => 'tinyMCE']],
            'answer'    => ['inputType' => 'textarea', 'eval' => ['allowHtml' => true]],
            'html'      => ['inputType' => 'textarea', 'eval' => ['preserveTags' => true, 'rte' => 'ace|html']],
            'code'      => ['inputType' => 'textarea', 'eval' => ['rte' => 'ace|html']],
            'headline'  => ['inputType' => 'inputUnit', 'options' => ['h1', 'h2'], 'eval' => ['maxlength' => 200]],
            'items'     => ['inputType' => 'listWizard', 'sql' => 'blob NULL'],
            'type'      => ['inputType' => 'select', 'options' => ['a=b', 'text']],
            'flags'     => ['inputType' => 'checkbox', 'eval' => ['multiple' => true], 'options' => ['x(1)']],
            'password'  => ['inputType' => 'password'],
            'singleSRC' => ['inputType' => 'fileTree', 'sql' => 'binary(16) NULL'],
            'uuid'      => ['inputType' => 'text', 'sql' => ['type' => 'binary', 'length' => 16, 'fixed' => true]],
            'raw'       => ['inputType' => 'text', 'eval' => ['useRawRequestData' => true]],
            'internal'  => ['sql' => "varchar(64) NOT NULL default ''"],
        ];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TL_DCA']['tl_test']);
    }

    /**
     * @param array<string, mixed> $def
     */
    private static function mode(array $def, bool $contao5 = true): ?InputEncodingMode
    {
        return (new InputEncoding($contao5))->mode($def);
    }

    public function testAPlainTextFieldIsEncodedCompletely(): void
    {
        $this->assertSame(InputEncodingMode::encodeAll, self::mode($GLOBALS['TL_DCA']['tl_test']['fields']['title']));
    }

    public function testDecodeEntitiesOnlyEncodesTheLessThanSign(): void
    {
        $this->assertSame(InputEncodingMode::encodeLessThanSign, self::mode($GLOBALS['TL_DCA']['tl_test']['fields']['url']));
    }

    /**
     * `Widget::getAttributesFromDca()` turns `rte` = tinyMCE or `ace|html` into
     * `allowHtml`, and `allowHtml` into `decodeEntities` — so `postHtml()` filters.
     */
    public function testRichTextIsFilteredLikePostHtml(): void
    {
        $fields = $GLOBALS['TL_DCA']['tl_test']['fields'];

        $this->assertSame(InputEncodingMode::sanitizeHtml, self::mode($fields['text']));
        $this->assertSame(InputEncodingMode::sanitizeHtml, self::mode($fields['answer']));
        $this->assertSame(InputEncodingMode::sanitizeHtml, self::mode($fields['code']));
    }

    public function testPreserveTagsKeepsTheValue(): void
    {
        $this->assertSame(InputEncodingMode::encodeNone, self::mode($GLOBALS['TL_DCA']['tl_test']['fields']['html']));
    }

    /**
     * `SelectMenu`, `CheckBox`, `CheckBoxWizard`, `RadioButton`, `RadioTable` and
     * `RowWizard` set `preserveTags` in their constructor: an option key is kept.
     */
    public function testOptionWidgetsKeepTheirKeys(): void
    {
        $fields = $GLOBALS['TL_DCA']['tl_test']['fields'];

        $this->assertSame(InputEncodingMode::encodeNone, self::mode($fields['type']));
        $this->assertSame(InputEncodingMode::encodeNone, self::mode($fields['flags']));
        $this->assertSame(InputEncodingMode::encodeNone, self::mode(['inputType' => 'rowWizard']));
    }

    public function testValuesWithoutAWidgetOrWithRawDataAreLeftAlone(): void
    {
        $fields = $GLOBALS['TL_DCA']['tl_test']['fields'];

        $this->assertNull(self::mode($fields['password']));
        $this->assertNull(self::mode($fields['raw']));
        $this->assertNull(self::mode($fields['internal']));
        $this->assertNull(self::mode($fields['singleSRC']));
    }

    /**
     * Contao 6 reads plain fields from the raw request and only filters rich text.
     */
    public function testContao6StoresPlainTextRawAndFiltersRichText(): void
    {
        $fields = $GLOBALS['TL_DCA']['tl_test']['fields'];

        $this->assertNull(self::mode($fields['title'], false));
        $this->assertNull(self::mode($fields['url'], false));
        $this->assertNull(self::mode($fields['html'], false));
        $this->assertNull(self::mode($fields['type'], false));
        $this->assertSame(InputEncodingMode::sanitizeHtml, self::mode($fields['text'], false));
    }

    public function testMarkupInAPlainTextFieldIsEncoded(): void
    {
        $encoding = new InputEncoding(true);
        $result   = $encoding->encodeFields('tl_test', ['title' => '<img src=x onerror=alert(1)>Team']);

        $this->assertSame('&#60;img src&#61;x onerror&#61;alert&#40;1&#41;&#62;Team', $result['title']);
    }

    /**
     * The back end passes `false` for `$encodeInsertTags` (`!$isBackend`).
     */
    public function testInsertTagsStayUsable(): void
    {
        $result = (new InputEncoding(true))->encodeFields('tl_test', ['title' => '{{date::Y}} Team']);

        $this->assertSame('{{date::Y}} Team', $result['title']);
    }

    public function testAnUrlKeepsItsQueryString(): void
    {
        $result = (new InputEncoding(true))->encodeFields('tl_test', ['url' => 'https://example.com/?a=1&b=<2>']);

        $this->assertSame('https://example.com/?a=1&b=&#60;2>', $result['url']);
    }

    public function testASerializedPairIsEncodedInsideAndStaysSerialized(): void
    {
        $stored = serialize(['value' => 'A (B) <i>C</i>', 'unit' => 'h2']);
        $result = (new InputEncoding(true))->encodeFields('tl_test', ['headline' => $stored]);

        $this->assertSame(
            ['value' => 'A &#40;B&#41; &#60;i&#62;C&#60;/i&#62;', 'unit' => 'h2'],
            unserialize($result['headline']),
        );
    }

    public function testAListIsEncodedEntryByEntry(): void
    {
        $result = (new InputEncoding(true))->encodeFields('tl_test', ['items' => serialize(['a<b>', 'c'])]);

        $this->assertSame(['a&#60;b&#62;', 'c'], unserialize($result['items']));
    }

    public function testAnArrayValueIsEncodedEntryByEntry(): void
    {
        $result = (new InputEncoding(true))->encodeFields('tl_test', ['items' => ['x=1', 2]]);

        $this->assertSame(['x&#61;1', 2], $result['items']);
    }

    public function testOptionKeysAndOtherFieldsAreUnchanged(): void
    {
        $fields = [
            'type'     => 'a=b',
            'flags'    => serialize(['x(1)']),
            'password' => '$2y$13$abc(def)',
            'uuid'     => "\x3c\x3e" . str_repeat("\0", 14),
            'internal' => 'tl_article',
            'unknown'  => '<b>',
            'flag'     => true,
            'number'   => 3,
        ];

        $this->assertSame($fields, (new InputEncoding(true))->encodeFields('tl_test', $fields));
    }

    /**
     * A value read back holds the stored form; written back, it must not be
     * encoded a second time (`&#40;` → `&&#35;40;`).
     */
    public function testAValueReadBackIsNotEncodedAgain(): void
    {
        $encoding = new InputEncoding(true);
        $once     = $encoding->encodeFields('tl_test', ['title' => 'A (B) "C" #1 <x>', 'url' => 'https://example.com/?a=<1>'])['title'];
        $twice    = $encoding->encodeFields('tl_test', ['title' => $once])['title'];

        $this->assertSame('A &#40;B&#41; &#34;C&#34; &#35;1 &#60;x&#62;', $once);
        $this->assertSame($once, $twice);
    }

    /**
     * Contao's front end stores `{{` from a form as `&#123;&#123;`; decoded, a
     * visitor's text would become a live insert tag once written back.
     */
    public function testEncodedBracesStayEncoded(): void
    {
        $encoding = new InputEncoding(true);
        $result   = $encoding->encodeFields('tl_test', [
            'title' => '&#123;&#123;env::host&#125;&#125; (x) &lbrace;&#x7B;',
            'url'   => '&#123;&#123;a&#125;&#125;',
        ]);

        $this->assertSame('&#123;&#123;env::host&#125;&#125; &#40;x&#41; &#123;&#123;', $result['title']);
        $this->assertSame('&#123;&#123;a&#125;&#125;', $result['url']);
        $this->assertSame($result['title'], $encoding->encodeFields('tl_test', ['title' => $result['title']])['title']);

        // Without the semicolon PHP decodes nothing, so no brace can appear either.
        $this->assertSame('&&#35;123&&#35;x7b', $encoding->encodeFields('tl_test', ['title' => '&#123&#x7b'])['title']);
    }

    public function testEncodedMarkupIsEncodedAfterDecoding(): void
    {
        $result = (new InputEncoding(true))->encodeFields('tl_test', [
            'title' => '&lt;script&gt;alert(1)&lt;/script&gt; Tom &amp; Jerry',
            'url'   => '&lt;b&gt;',
        ]);

        $this->assertSame('&#60;script&#62;alert&#40;1&#41;&#60;/script&#62; Tom & Jerry', $result['title']);
        $this->assertSame('&#60;b>', $result['url']);
    }

    public function testContao6LeavesPlainTextAsGiven(): void
    {
        $result = (new InputEncoding(false))->encodeFields('tl_test', ['title' => '<b>A (B)</b>']);

        $this->assertSame('<b>A (B)</b>', $result['title']);
    }

    public function testNoFieldIsReportedWhenNothingWasFiltered(): void
    {
        $encoding = new InputEncoding(true);
        $encoding->encodeFields('tl_test', ['title' => '<b>x</b>']);

        $this->assertSame([], $encoding->drainSanitized());
    }

    /**
     * The filter itself needs Contao's configuration; what is reported is decided
     * from the value before and after, so it is tested on those.
     */
    public function testOnlyRemovedTagsAndAttributesAreReported(): void
    {
        $method = new \ReflectionMethod(InputEncoding::class, 'removedMarkup');

        $this->assertSame(
            ['onclick', 'script', 'onerror'],
            $method->invoke(
                null,
                ['<p onclick="x()">a<script>alert(1)</script><img src=x onerror=alert(1)></p>'],
                ['<p>a&#60;script&#62;alert(1)&#60;/script&#62;<img src="x"></p>'],
            ),
        );

        // Line breaks and quotes in text change the value, not the markup.
        $this->assertSame([], $method->invoke(
            null,
            ["<p>\"Zitat\"</p>\r\n<p><a href=\"https://example.com/?a=1&amp;b=2\">Link</a></p>"],
            ["<p>&#34;Zitat&#34;</p>\n<p><a href=\"https://example.com/?a=1&amp;b=2\">Link</a></p>"],
        ));

        // A removed href does not report the parts of its URL.
        $this->assertSame(['href'], $method->invoke(null, ['<a href="https://example.com/x">a</a>'], ['<a>a</a>']));
    }

    public function testTheContaoVersionDecidesByDefault(): void
    {
        $this->assertTrue(InputEncoding::encodesInputFor('5.3.56.0'));
        $this->assertTrue(InputEncoding::encodesInputFor('5.7.19.0'));
        $this->assertFalse(InputEncoding::encodesInputFor('6.0.9.0'));
        $this->assertFalse(InputEncoding::encodesInputFor('6.1.x-dev'));
        $this->assertFalse(InputEncoding::encodesInputFor('dev-main'));
        $this->assertTrue(InputEncoding::encodesInputFor(null));
    }
}
