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

    public function testDetectsRealCommitPhrasing(): void
    {
        $cases = [
            'Document network.yaml and refuse_hosts' => Intent::Docs,
            'Update libs' => Intent::Chore,
            'upgrade libraries to the latest minor' => Intent::Chore,
            'Standardize php configuration templates' => Intent::Refactor,
            'Appliquer ADR-13 sur LogisticsOnSales' => Intent::Refactor,
            'remove the hardcoded API key' => Intent::Refactor,
            'Incohérence du poids envoyé (poids non arrondi)' => Intent::Bugfix,
            'Barcode Reception - Impossible d\'ouvrir une pré-réception' => Intent::Bugfix,
            'la recherche ne fonctionne pas' => Intent::Bugfix,
            'send correct grade known by the API' => Intent::Bugfix,
            'let API clients mute and unmute guilds' => Intent::Feature,
            'translate binary and Morse code posts' => Intent::Feature,
            'allow admins to export orders' => Intent::Feature,
            'build the export screen' => Intent::Feature,
        ];

        foreach ($cases as $text => $expected) {
            self::assertSame($expected, $this->detector->detect(new Task($text))['intent'], $text);
        }
    }

    public function testCommentsAreNotDocsByThemselves(): void
    {
        self::assertNotSame(Intent::Docs, $this->detector->detect(new Task('fill the note fields with comments from BT header and line'))['intent']);
        self::assertSame(Intent::Docs, $this->detector->detect(new Task('add code comments to the parser'))['intent']);
    }

    public function testStartOnlyKeywordsIgnoreTheMiddleOfTheTask(): void
    {
        self::assertNotSame(Intent::Feature, $this->detector->detect(new Task('pass NPM_TOKEN as a build arg'))['intent']);
        self::assertSame(Intent::Bugfix, $this->detector->detect(new Task('fix the document upload'))['intent']);
        self::assertSame(Intent::Bugfix, $this->detector->detect(new Task('fix the translate button'))['intent']);
    }

    public function testReportsTheKeywordWithoutItsAnchor(): void
    {
        self::assertSame('document', $this->detector->detect(new Task('Document the CLI'))['keyword']);
    }

    public function testUnknownWhenNothingMatches(): void
    {
        $result = $this->detector->detect(new Task('Orders and invoices'));

        self::assertSame(Intent::Unknown, $result['intent']);
        self::assertNull($result['keyword']);
    }

    public function testATypoIsDocsWorkOnlyWhenFixingItIsTheTask(): void
    {
        $cases = [
            'fix typo in TokenGuard' => Intent::Docs,
            'Fixed a small typo in the menu' => Intent::Docs,
            'fix(scripts): typo in install.sh' => Intent::Docs,
            'Typo in the login title' => Intent::Docs,
            'chore(hir): fix typo' => Intent::Docs,
            'a typo in a key of the levels fails loudly at config load' => Intent::Unknown,
            'fix the config loader. A typo is ignored' => Intent::Bugfix,
            'fix the loader so that any key with a typo is refused' => Intent::Bugfix,
            'refactor OrderService and fix the typo' => Intent::Refactor,
        ];

        foreach ($cases as $text => $expected) {
            self::assertSame($expected, $this->detector->detect(new Task($text))['intent'], $text);
        }

        self::assertSame('typo', $this->detector->detect(new Task('fix a small typo'))['keyword']);
    }
}
