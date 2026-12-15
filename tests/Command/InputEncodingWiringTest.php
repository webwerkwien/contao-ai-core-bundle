<?php declare(strict_types=1);

namespace Webwerkwien\ContaoAiCoreBundle\Tests\Command;

use Contao\CoreBundle\Framework\ContaoFramework;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Webwerkwien\ContaoAiCoreBundle\Command\ImageSizeUpdateCommand;
use Webwerkwien\ContaoAiCoreBundle\Service\Dca\InputEncoding;

/**
 * How the write path uses InputEncoding besides encoding: the length the back
 * end measures, the `unique` check against stored values, and that
 * convertFields() encodes exactly once.
 */
class InputEncodingWiringTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['TL_DCA']['tl_test']['fields'] = [
            'title'    => ['inputType' => 'text', 'eval' => ['maxlength' => 10]],
            'name'     => ['inputType' => 'text', 'eval' => ['unique' => true]],
            'column'   => ['inputType' => 'text', 'sql' => ['type' => 'string', 'length' => 8]],
            'headline' => ['inputType' => 'inputUnit', 'eval' => ['maxlength' => 10]],
            'items'    => ['inputType' => 'listWizard', 'eval' => ['maxlength' => 3]],
        ];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TL_DCA']['tl_test']);
    }

    /**
     * @param list<string> $taken values held by another record
     */
    private function subject(array $taken = []): ImageSizeUpdateCommand
    {
        $subject = new class ($this->createMock(ContaoFramework::class), $taken) extends ImageSizeUpdateCommand {
            /** @param list<string> $taken */
            public function __construct(ContaoFramework $framework, private readonly array $taken)
            {
                parent::__construct($framework);
            }

            protected function uniqueValueIsFree(string $table, string $field, mixed $value, ?int $excludeId): bool
            {
                return !\in_array((string) $value, $this->taken, true);
            }
        };
        $subject->setInputEncoding(new InputEncoding(true));

        return $subject;
    }

    private function lengthRefusal(array $before): ?string
    {
        $subject = $this->subject();
        $after   = (new InputEncoding(true))->encodeFields('tl_test', $before);

        try {
            (new \ReflectionMethod($subject, 'refuseEncodedLengthViolations'))->invoke($subject, 'tl_test', $before, $after);
        } catch (\InvalidArgumentException $e) {
            return $e->getMessage();
        }

        return null;
    }

    public function testAValueThatOnlyEncodingMakesTooLongIsRefused(): void
    {
        $message = $this->lengthRefusal(['title' => 'a(b)c']); // 5 raw, 13 encoded

        $this->assertNotNull($message);
        $this->assertStringContainsString('title has 13 characters once encoded, 10 allowed', $message);
        $this->assertStringContainsString('Nothing was written', $message);
    }

    public function testTheColumnLengthIsTheLimitWithoutMaxlength(): void
    {
        $this->assertNotNull($this->lengthRefusal(['column' => '<b>']));
        $this->assertNull($this->lengthRefusal(['column' => 'abcdefgh']));
    }

    public function testTheValueOfAnInputUnitIsMeasured(): void
    {
        $this->assertNotNull($this->lengthRefusal(['headline' => serialize(['value' => '(((', 'unit' => 'h2'])]));
        $this->assertNull($this->lengthRefusal(['headline' => serialize(['value' => 'abc', 'unit' => 'h2'])]));
    }

    public function testValuesTheEncodingDoesNotChangeAreNotMeasuredAgain(): void
    {
        $this->assertNull($this->lengthRefusal(['title' => str_repeat('x', 30)]));
    }

    public function testListsAreLeftToTheWidgetCheck(): void
    {
        $this->assertNull($this->lengthRefusal(['items' => serialize(['((('])]));
    }

    private function uniqueRefusal(array $taken, array $fields): ?string
    {
        $subject = $this->subject($taken);

        try {
            (new \ReflectionMethod($subject, 'refuseTakenUniqueValues'))->invoke($subject, 'tl_test', $fields, null);
        } catch (\InvalidArgumentException $e) {
            return $e->getMessage();
        }

        return null;
    }

    public function testAValueTakenInItsStoredFormIsTaken(): void
    {
        $this->assertNotNull($this->uniqueRefusal(['Team &#40;Wien&#41;'], ['name' => 'Team (Wien)']));
    }

    public function testAValueTakenInItsRawFormIsStillTaken(): void
    {
        $this->assertNotNull($this->uniqueRefusal(['Team (Wien)'], ['name' => 'Team (Wien)']));
    }

    public function testAFreeValueIsFree(): void
    {
        $this->assertNull($this->uniqueRefusal(['Team &#40;Graz&#41;'], ['name' => 'Team (Wien)']));
    }

    /**
     * One place, so every write path that passes convertFields() gets the
     * length check and the `sanitized` report with it; the create commands
     * reach it through preparedFields().
     */
    public function testConvertFieldsIsTheOnlyPlaceThatEncodes(): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../../src/Command/AbstractWriteCommand.php');

        $this->assertSame(1, substr_count($source, '->encodeFields('));
        $this->assertMatchesRegularExpression(
            '/function convertFields\(.*?->encodeFields\(\$table, \$fields\).*?\n    }\n/s',
            $source,
        );
    }

    /**
     * A command is a service: in the chat and in contao:ai:apply one instance
     * serves several runs. A run that failed after encoding must not hand its
     * `sanitized` report to the next one.
     */
    public function testEachRunStartsWithoutAnEarlierSanitizedReport(): void
    {
        $encoding = new InputEncoding(true);
        (new \ReflectionProperty($encoding, 'sanitized'))->setValue($encoding, ['text' => ['script']]);

        $subject = new ImageSizeUpdateCommand($this->createMock(ContaoFramework::class));
        $subject->setInputEncoding($encoding);

        (new CommandTester($subject))->execute([]);

        $this->assertSame([], $encoding->drainSanitized());
    }
}
