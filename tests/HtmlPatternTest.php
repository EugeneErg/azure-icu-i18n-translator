<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\AzureIcuI18nTranslator\HtmlPattern;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class HtmlPatternTest extends TestCase
{
    #[Test]
    public function variablesBecomeUntranslatedSpans(): void
    {
        $this->assertSame(
            'Tom &amp; <span translate="no">0</span> say "1 &lt; 2"<br>bye',
            HtmlPattern::encode(['Tom & ', new Variable(0), " say \"1 < 2\"\r\nbye"]),
        );
    }

    #[Test]
    public function aTranslationComesBackAsAPattern(): void
    {
        $this->assertEquals(
            ['Том & ', new Variable(0), " «1 < 2»\nпока"],
            HtmlPattern::decode('Том &amp; <span translate="no">0</span> &laquo;1 &lt; 2&raquo; <br /> пока', ['Tom & ', new Variable(0), " \"1 < 2\"\nbye"]),
        );
        $this->assertEquals(["it's"], HtmlPattern::decode('it&#39;s', ["it's"]));
    }

    #[Test]
    public function spansWrittenOtherwiseAreRead(): void
    {
        $this->assertEquals(
            [new Variable(1), ' и ', new Variable(0)],
            HtmlPattern::decode("<SPAN translate='no'> 1 </SPAN> и <span translate=no>0</span>", [new Variable(0), ' and ', new Variable(1)]),
        );
    }

    #[Test]
    public function theSpacesAroundTheSourceAreKept(): void
    {
        $this->assertEquals(['  Привет '], HtmlPattern::decode('Привет', ['  Hello ']));
        $this->assertEquals([' ', new Variable(0), ' '], HtmlPattern::decode('<span translate="no">0</span>', [' ', new Variable(0), ' ']));
        $this->assertEquals(['мир'], HtmlPattern::decode(' мир ', [new Variable(0), 'world']));
        $this->assertEquals(['  '], HtmlPattern::decode('', ['  ']));
        $this->assertSame([], HtmlPattern::decode('', ['x']));
    }

    #[Test]
    public function aTextWithoutLettersNeedsNoTranslation(): void
    {
        $this->assertFalse(HtmlPattern::hasWords([new Variable(0), ' – 42 %']));
        $this->assertTrue(HtmlPattern::hasWords(['день']));
    }
}
