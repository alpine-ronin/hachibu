<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Tests\Domain;

use AlpineRonin\Hachibu\Domain\Intent;
use AlpineRonin\Hachibu\Domain\IntentDetector;
use AlpineRonin\Hachibu\Domain\Policy;
use AlpineRonin\Hachibu\Domain\Task;
use PHPUnit\Framework\TestCase;

final class IntentDetectorTest extends TestCase
{
    private IntentDetector $detector;

    protected function setUp(): void
    {
        $this->detector = new IntentDetector(Policy::defaults());
    }

    public function testDetectsCommonIntents(): void
    {
        $cases = [
            'fix typo in README' => Intent::Docs,
            'rename User to Customer everywhere' => Intent::Rename,
            'fixed the crash on checkout' => Intent::Bugfix,
            'implement the export endpoint' => Intent::Feature,
            'refactoring OrderService' => Intent::Refactor,
            'migrate the session storage to Redis' => Intent::Migrate,
            'add tests for the parser' => Intent::Test,
            'corrige le bug de calcul des frais' => Intent::Bugfix,
            'renommer la classe Order' => Intent::Rename,
        ];

        foreach ($cases as $text => $expected) {
            self::assertSame($expected, $this->detector->detect(new Task($text))['intent'], $text);
        }
    }

    public function testQuestionsAreInvestigations(): void
    {
        self::assertSame(Intent::Investigate, $this->detector->detect(new Task('why does the import fail at night'))['intent']);
        self::assertSame(Intent::Investigate, $this->detector->detect(new Task('the import fails, any idea?'))['intent']);
        self::assertSame(Intent::Investigate, $this->detector->detect(new Task('pourquoi le stock est faux'))['intent']);
    }

    public function testKeywordsNeedWordBoundaries(): void
    {
        self::assertSame(Intent::Unknown, $this->detector->detect(new Task('the address fixture'))['intent']);
    }

    public function testUnknownWhenNothingMatches(): void
    {
        $result = $this->detector->detect(new Task('Orders and invoices'));

        self::assertSame(Intent::Unknown, $result['intent']);
        self::assertNull($result['keyword']);
    }
}
