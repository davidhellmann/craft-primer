<?php

namespace davidhellmann\primer\tests\integration;

use Craft;
use craft\base\Element;
use craft\elements\Entry;
use davidhellmann\primer\elements\Preset;
use davidhellmann\primer\tests\Support\IntegrationTester;

/**
 * A preset holds a Matrix field's blocks: which entry types, in which order. A new entry starts with them, empty.
 * The Landing pages section has two entry types, Landing page and Campaign, that share the Builder field.
 */
class MatrixBlocksCest
{
    public function _before(IntegrationTester $I): void
    {
        $I->amLoggedInAs($I->admin());
    }

    public function theBlocksAreSavedInOrderAndReadBack(IntegrationTester $I): void
    {
        $preset = $I->blocksPreset('landing', ['hero', 'quote', 'faqs', 'quote']);

        $read = Preset::find()->id($preset->id)->one();

        $uid = $I->layoutElementUid('landing', 'builder');
        $I->assertSame([$uid], $read->getFieldUids());
        $I->assertSame([$uid => $I->typeUids(['hero', 'quote', 'faqs', 'quote'])], $read->getMatrixBlocks());
        // The preset has no nested entries of its own.
        $I->assertFalse(Entry::find()->ownerId($preset->id)->status(null)->drafts(null)->exists());
    }

    public function aNewEntryInTheControlPanelStartsWithTheBlocks(IntegrationTester $I): void
    {
        $I->blocksPreset('landing', ['hero', 'quote', 'faqs', 'quote']);

        $I->amOnPage('/admin/entries/landings/new');

        $I->seeResponseCodeIs(200);
        $I->seeNumberOfElements('.matrixblock', 4);
        $blocks = $this->blocksOf($this->newDraft($I));
        $I->assertSame(['hero', 'quote', 'faqs', 'quote'], $this->types($blocks));
        // Empty, but with the default values of their fields, as when the author adds a block.
        $I->assertNull($blocks[0]->title);
        $I->assertNull($blocks[1]->getFieldValue('quoteText'));
        $I->assertSame('quiet', $blocks[1]->getFieldValue('quoteTone')->value);
    }

    public function blocksTheAuthorRemovedDontComeBack(IntegrationTester $I): void
    {
        $I->blocksPreset('landing', ['hero', 'faqs']);
        $I->amOnPage('/admin/entries/landings/new');
        $draft = $this->newDraft($I);

        $draft->setTypeId($draft->getTypeId());
        $draft->title = 'Hello';
        $draft->setFieldValue('builder', []);
        $this->saveAsEditor($I, $draft);
        $entry = Craft::$app->getDrafts()->applyDraft($draft);

        $I->assertFalse($entry->getIsDraft());
        $I->assertSame([], $this->blocksOf($entry));
    }

    public function anEntrySavedOutsideTheEditorGetsNoEmptyBlocks(IntegrationTester $I): void
    {
        $I->blocksPreset('landing', ['hero', 'quote']);

        // Hero's title and the quote are required: with empty blocks this save would fail.
        $entry = new Entry([
            'sectionId' => $I->section('landings')->id,
            'typeId' => $I->entryType('landing')->id,
            'title' => 'Imported',
        ]);
        $entry->setScenario(Element::SCENARIO_LIVE);
        $I->saveElement($entry);

        $I->assertSame([], $this->blocksOf($entry));
    }

    public function switchingToAnEntryTypeWithBlocksAddsThem(IntegrationTester $I): void
    {
        $I->blocksPreset('campaign', ['quote', 'hero']);
        $I->amOnPage('/admin/entries/landings/new');
        $draft = $this->newDraft($I);
        $I->assertSame([], $this->blocksOf($draft));

        $this->switchTo($I, $draft, 'campaign');

        $I->assertSame(['quote', 'hero'], $this->types($this->blocksOf($draft)));
    }

    public function switchingReplacesThePreviousTypesUntouchedBlocks(IntegrationTester $I): void
    {
        $I->blocksPreset('landing', ['hero', 'quote', 'faqs']);
        $I->blocksPreset('campaign', ['quote', 'hero']);
        $I->amOnPage('/admin/entries/landings/new');
        $draft = $this->newDraft($I);

        $this->switchTo($I, $draft, 'campaign');
        $I->assertSame(['quote', 'hero'], $this->types($this->blocksOf($draft)));

        $this->switchTo($I, $draft, 'landing');
        $I->assertSame(['hero', 'quote', 'faqs'], $this->types($this->blocksOf($draft)));
    }

    public function switchingKeepsBlocksTheAuthorFilled(IntegrationTester $I): void
    {
        $I->blocksPreset('landing', ['hero', 'quote']);
        $I->blocksPreset('campaign', ['faqs']);
        $I->amOnPage('/admin/entries/landings/new');
        $draft = $this->newDraft($I);
        $quote = $this->blocksOf($draft)[1];
        $quote->setFieldValue('quoteText', 'Great plugin.');
        $this->saveAsEditor($I, $quote);

        $this->switchTo($I, $draft, 'campaign');

        $blocks = $this->blocksOf($draft);
        $I->assertSame(['hero', 'quote'], $this->types($blocks));
        $I->assertSame('Great plugin.', $blocks[1]->getFieldValue('quoteText'));
    }

    public function switchingKeepsBlocksTheAuthorDisabled(IntegrationTester $I): void
    {
        $I->blocksPreset('landing', ['faqs']);
        $I->blocksPreset('campaign', ['hero']);
        $I->amOnPage('/admin/entries/landings/new');
        $draft = $this->newDraft($I);
        $block = $this->blocksOf($draft)[0];
        $block->enabled = false;
        $this->saveAsEditor($I, $block);

        $this->switchTo($I, $draft, 'campaign');

        $I->assertSame(['faqs'], $this->types($this->blocksOf($draft)));
    }

    public function switchingKeepsBlocksTheAuthorReordered(IntegrationTester $I): void
    {
        $I->blocksPreset('landing', ['hero', 'faqs']);
        $I->blocksPreset('campaign', ['quote']);
        $I->amOnPage('/admin/entries/landings/new');
        $draft = $this->newDraft($I);
        [$hero, $faqs] = $this->blocksOf($draft);
        $draft->setFieldValue('builder', ['sortOrder' => [$faqs->id, $hero->id]]);
        $this->saveAsEditor($I, $draft);

        $this->switchTo($I, $draft, 'campaign');

        $I->assertSame(['faqs', 'hero'], $this->types($this->blocksOf($draft)));
    }

    public function anEntryTypeTheFieldDoesntAllowIsLeftOut(IntegrationTester $I): void
    {
        $I->blocksPreset('landing', ['hero', 'topic', 'faqs']);

        $I->amOnPage('/admin/entries/landings/new');

        $I->assertSame(['hero', 'faqs'], $this->types($this->blocksOf($this->newDraft($I))));
    }

    public function aPresetHoldsNoMoreBlocksThanTheFieldAllows(IntegrationTester $I): void
    {
        $preset = $I->blocksPreset('landing', ['hero']);
        $preset->setMatrixBlocks([$I->layoutElementUid('landing', 'builder') => $I->typeUids(array_fill(0, 6, 'faqs'))]);

        $I->assertFalse(Craft::$app->getElements()->saveElement($preset));
        $I->assertSame(['Builder should contain at most 5 entries.'], $preset->getErrors('builder'));
    }

    public function takingTheFieldOutOfThePresetForgetsItsBlocks(IntegrationTester $I): void
    {
        $preset = $I->blocksPreset('landing', ['hero']);

        $preset->setFieldUids([]);
        $I->saveElement($preset);

        $I->assertSame([], Preset::find()->id($preset->id)->one()->getMatrixBlocks());
    }

    public function thePresetScreenShowsTheBlocksAndSavesTheForm(IntegrationTester $I): void
    {
        $uid = $I->layoutElementUid('landing', 'builder');
        $preset = $I->blocksPreset('landing', ['faqs', 'hero']);

        $I->amOnPage("/admin/primer/presets/$preset->id");

        $I->seeResponseCodeIs(200);
        // With the name the field gives the entry type.
        $list = "[data-primer-field=\"$uid\"]:not(.hidden) .componentselect > ul";
        $I->assertSame(['Questions', 'Hero'], $I->grabMultiple("$list .chip-label"));

        $I->submitForm('#main-form', ['matrixBlocks' => [$uid => $I->typeUids(['hero', 'hero', 'quote'])]]);

        $I->assertSame([$uid => $I->typeUids(['hero', 'hero', 'quote'])], Preset::find()->id($preset->id)->one()->getMatrixBlocks());
    }

    public function anEntryTypeWithOnlyAMatrixFieldIsOfferedAPreset(IntegrationTester $I): void
    {
        $I->amOnPage('/admin/primer/sections/landings');

        $I->seeResponseCodeIs(200);
        $I->see('Add preset', '[data-primer-type="landing"]');
    }

    private function newDraft(IntegrationTester $I): Entry
    {
        $draft = Entry::find()->drafts()->section('landings')->status(null)->one();
        $I->assertInstanceOf(Entry::class, $draft);

        return $draft;
    }

    /**
     * Switches the draft's entry type as the editor's autosave does, and reads it back.
     */
    private function switchTo(IntegrationTester $I, Entry &$draft, string $typeHandle): void
    {
        $I->postAction('elements/save-draft', [
            'elementId' => $draft->getCanonicalId(),
            'draftId' => $draft->draftId,
            'siteId' => $draft->siteId,
            'typeId' => $I->entryType($typeHandle)->id,
        ]);
        $I->seeResponseCodeIs(200);

        $draft = $this->newDraft($I);
        $I->assertSame($typeHandle, $draft->getType()->handle);
    }

    private function saveAsEditor(IntegrationTester $I, Entry $entry): void
    {
        $entry->setScenario(Element::SCENARIO_ESSENTIALS);
        $I->saveElement($entry);
    }

    /**
     * @return Entry[]
     */
    private function blocksOf(Entry $entry): array
    {
        return Entry::find()->fieldId(Craft::$app->getFields()->getFieldByHandle('builder')->id)
            ->ownerId($entry->id)->drafts(null)->status(null)->all();
    }

    /**
     * @param Entry[] $blocks
     * @return string[] Entry type handles, without the ones the field gives them.
     */
    private function types(array $blocks): array
    {
        return array_map(fn(Entry $block) => Craft::$app->getEntries()->getEntryTypeById($block->getTypeId())->handle, $blocks);
    }
}
