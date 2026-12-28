<?php

namespace davidhellmann\primer\tests\multisite;

use Codeception\Attribute\Examples;
use Codeception\Example;
use Craft;
use craft\base\Element;
use craft\base\Field;
use craft\elements\Entry;
use craft\enums\PropagationMethod;
use craft\fields\Matrix;
use davidhellmann\primer\elements\Preset;
use davidhellmann\primer\tests\Support\IntegrationTester;

/**
 * A preset's Matrix blocks are the same in every site of its scope, and Craft propagates a new entry's as always.
 */
class MatrixBlocksCest
{
    public function theBlocksReachEverySiteOnce(IntegrationTester $I): void
    {
        $preset = $I->blocksPreset('landing', ['faqs', 'hero']);
        $sites = ['corporateEn', 'corporateDe', 'shopEn', 'shopFr'];
        foreach ($sites as $handle) {
            $inSite = Preset::find()->id($preset->id)->siteId($I->site($handle)->id)->one();
            $I->assertSame($preset->getMatrixBlocks(), $inSite->getMatrixBlocks(), $handle);
        }

        $I->amLoggedInAs($I->admin());
        $I->amOnPage('/admin/entries/landings/new?site=corporateDe');

        foreach ($sites as $handle) {
            $draft = Entry::find()->drafts()->section('landings')->siteId($I->site($handle)->id)->status(null)->one();
            $I->assertNotNull($draft, $handle);
            $types = array_map(
                fn(Entry $block) => $block->getTypeId(),
                Entry::find()->ownerId($draft->id)->siteId($draft->siteId)->drafts(null)->status(null)->all(),
            );
            $I->assertSame([$I->entryType('faqs')->id, $I->entryType('hero')->id], $types, $handle);
        }
    }

    /**
     * Whatever the Matrix field's propagation method, each site gets the blocks once.
     */
    #[Examples('all')]
    #[Examples('none')]
    #[Examples('language')]
    #[Examples('siteGroup')]
    public function everyPropagationMethodGivesEachSiteTheBlocksOnce(IntegrationTester $I, Example $example): void
    {
        $this->propagate($I, $example[0]);
        $I->blocksPreset('landing', ['faqs', 'hero']);
        $I->amLoggedInAs($I->admin());

        $I->amOnPage('/admin/entries/landings/new?site=corporateDe');

        foreach (['corporateEn', 'corporateDe', 'shopEn', 'shopFr'] as $handle) {
            $I->assertSame(['faqs', 'hero'], $this->blockTypes($I, $handle), $handle);
        }
    }

    /**
     * Primer fills the site an entry is saved in, also after a switch: with blocks per site, the others keep theirs.
     */
    public function withBlocksPerSiteASwitchSwapsThemInItsOwnSite(IntegrationTester $I): void
    {
        $this->propagate($I, 'none');
        $I->blocksPreset('landing', ['faqs', 'hero']);
        $I->blocksPreset('campaign', ['quote']);
        $I->amLoggedInAs($I->admin());
        $I->amOnPage('/admin/entries/landings/new?site=corporateDe');
        $draft = Entry::find()->drafts()->section('landings')->siteId($I->site('corporateDe')->id)->status(null)->one();

        $I->postAction('elements/save-draft', [
            'elementId' => $draft->getCanonicalId(),
            'draftId' => $draft->draftId,
            'siteId' => $draft->siteId,
            'typeId' => $I->entryType('campaign')->id,
        ]);

        $I->seeResponseCodeIs(200);
        $I->assertSame(['quote'], $this->blockTypes($I, 'corporateDe'));
        $I->assertSame(['faqs', 'hero'], $this->blockTypes($I, 'corporateEn'));
    }

    /**
     * After the entry is created the blocks are Craft's alone: a block removed in one site goes in the sites that share
     * it, and Primer brings none back.
     */
    #[Examples('all', [])]
    #[Examples('none', ['faqs', 'quote'])]
    public function removingABlockInOneSiteFollowsThePropagationMethod(IntegrationTester $I, Example $example): void
    {
        $this->propagate($I, $example[0]);
        $I->blocksPreset('landing', ['faqs', 'quote']);
        $I->amLoggedInAs($I->admin());
        $I->amOnPage('/admin/entries/landings/new?site=corporateEn');
        $this->write($I, 'corporateEn', 'Hello');

        $german = $this->draft($I, 'corporateDe');
        $faqs = $this->blocks($I, 'corporateDe')[0];
        $I->postAction('elements/save-draft', [
            'elementId' => $german->getCanonicalId(),
            'draftId' => $german->draftId,
            'siteId' => $german->siteId,
            'typeId' => $german->getTypeId(),
            'fields' => ['builder' => ['sortOrder' => [$faqs->id], 'entries' => [$faqs->id => ['type' => 'questions']]]],
        ]);

        $I->seeResponseCodeIs(200);
        $I->assertSame(['faqs'], $this->blockTypes($I, 'corporateDe'));
        $I->assertSame($example[1] ?: ['faqs'], $this->blockTypes($I, 'corporateEn'));
        if ($example[1]) {
            $I->assertSame('Hello', $this->blocks($I, 'corporateEn')[1]->getFieldValue('quoteText'));
        }
    }

    /**
     * Sites that share blocks can still translate what's in them, so a switch looks at the blocks in every site.
     */
    #[Examples('campaign with blocks')]
    #[Examples('campaign without blocks')]
    public function aSwitchKeepsBlocksFilledInAnotherSite(IntegrationTester $I, Example $example): void
    {
        $text = Craft::$app->getFields()->getFieldByHandle('quoteText');
        $text->translationMethod = Field::TRANSLATION_METHOD_SITE;
        $I->assertTrue(Craft::$app->getFields()->saveField($text));
        $I->blocksPreset('landing', ['quote', 'faqs']);
        if ($example[0] === 'campaign with blocks') {
            $I->blocksPreset('campaign', ['hero']);
        }
        $I->amLoggedInAs($I->admin());
        $I->amOnPage('/admin/entries/landings/new?site=corporateEn');
        $this->write($I, 'corporateEn', 'Hello', 0);
        $I->assertNull($this->blocks($I, 'corporateDe')[0]->getFieldValue('quoteText'));

        $german = $this->draft($I, 'corporateDe');
        $I->postAction('elements/save-draft', [
            'elementId' => $german->getCanonicalId(),
            'draftId' => $german->draftId,
            'siteId' => $german->siteId,
            'typeId' => $I->entryType('campaign')->id,
        ]);

        $I->seeResponseCodeIs(200);
        $I->assertSame(['quote', 'faqs'], $this->blockTypes($I, 'corporateEn'));
        $I->assertSame('Hello', $this->blocks($I, 'corporateEn')[0]->getFieldValue('quoteText'));
    }

    private function write(IntegrationTester $I, string $siteHandle, string $text, int $index = 1): void
    {
        $block = $this->blocks($I, $siteHandle)[$index];
        $block->setFieldValue('quoteText', $text);
        $block->setScenario(Element::SCENARIO_ESSENTIALS);
        $I->saveElement($block);
    }

    private function draft(IntegrationTester $I, string $siteHandle): Entry
    {
        $draft = Entry::find()->drafts()->section('landings')->siteId($I->site($siteHandle)->id)->status(null)->one();
        $I->assertInstanceOf(Entry::class, $draft);

        return $draft;
    }

    /**
     * @return Entry[]
     */
    private function blocks(IntegrationTester $I, string $siteHandle): array
    {
        $draft = $this->draft($I, $siteHandle);

        return Entry::find()->ownerId($draft->id)->siteId($draft->siteId)->drafts(null)->status(null)->all();
    }

    private function propagate(IntegrationTester $I, string $method): void
    {
        foreach (['landing', 'campaign'] as $type) {
            $field = $I->entryType($type)->getFieldLayout()->getFieldByHandle('builder');
            $I->assertInstanceOf(Matrix::class, $field);
            $field->propagationMethod = PropagationMethod::from($method);
        }
        $field = Craft::$app->getFields()->getFieldByHandle('builder');
        $I->assertInstanceOf(Matrix::class, $field);
        $field->propagationMethod = PropagationMethod::from($method);
    }

    /**
     * @return string[]
     */
    private function blockTypes(IntegrationTester $I, string $siteHandle): array
    {
        $siteId = $I->site($siteHandle)->id;
        $draft = Entry::find()->drafts()->section('landings')->siteId($siteId)->status(null)->one();
        $I->assertNotNull($draft, $siteHandle);

        return array_map(
            fn(Entry $block) => Craft::$app->getEntries()->getEntryTypeById($block->getTypeId())->handle,
            Entry::find()->ownerId($draft->id)->siteId($siteId)->drafts(null)->status(null)->all(),
        );
    }
}
