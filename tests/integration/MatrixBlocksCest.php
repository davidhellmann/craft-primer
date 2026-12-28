<?php

namespace davidhellmann\primer\tests\integration;

use Codeception\Attribute\Examples;
use Codeception\Example;
use Craft;
use craft\base\Element;
use craft\elements\Entry;
use craft\fieldlayoutelements\CustomField;
use craft\fields\Checkboxes;
use craft\fields\Color;
use craft\fields\ContentBlock;
use craft\fields\Date;
use craft\fields\Email;
use craft\fields\Entries;
use craft\fields\Icon;
use craft\fields\Lightswitch;
use craft\fields\Link;
use craft\fields\Matrix;
use craft\fields\Money;
use craft\fields\Number;
use craft\fields\Range;
use craft\fields\Table;
use craft\models\FieldLayout;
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

    #[Examples('cards')]
    #[Examples('cards-grid')]
    #[Examples('index')]
    public function theOtherViewModesStartWithTheBlocksToo(IntegrationTester $I, Example $example): void
    {
        $field = $this->builder($I, 'landing');
        $field->viewMode = $example[0];
        $I->blocksPreset('landing', ['hero', 'quote', 'faqs']);

        $I->amOnPage('/admin/entries/landings/new');

        $I->seeResponseCodeIs(200);
        $I->dontSeeElement('.matrixblock');
        $I->assertSame(['hero', 'quote', 'faqs'], $this->types($this->blocksOf($this->newDraft($I))));
    }

    public function anEntryCreatedWithBlocksKeepsThem(IntegrationTester $I): void
    {
        $I->blocksPreset('landing', ['hero', 'quote']);
        $entry = new Entry([
            'sectionId' => $I->section('landings')->id,
            'typeId' => $I->entryType('landing')->id,
        ]);
        // Also when they are all disabled, which Craft takes for an empty field.
        $entry->setFieldValue('builder', ['new1' => ['type' => 'questions', 'enabled' => false]]);
        $this->saveAsEditor($I, $entry);

        $I->assertSame(['faqs'], $this->types($this->blocksOf($entry)));
    }

    public function aDuplicateGetsNoSecondSetOfBlocks(IntegrationTester $I): void
    {
        $I->blocksPreset('landing', ['faqs', 'faqs']);
        $entry = $this->publishedEntry($I);

        $duplicate = Craft::$app->getElements()->duplicateElement($entry);
        $draft = Craft::$app->getElements()->duplicateElement($entry, asUnpublishedDraft: true);

        $I->assertSame(['faqs', 'faqs'], $this->types($this->blocksOf($duplicate)));
        $I->assertSame(['faqs', 'faqs'], $this->types($this->blocksOf($draft)));
    }

    public function switchingAPublishedEntryChangesItOnlyOnceTheDraftIsApplied(IntegrationTester $I): void
    {
        $I->blocksPreset('landing', ['faqs', 'faqs']);
        $I->blocksPreset('campaign', ['quote', 'faqs']);
        $entry = $this->publishedEntry($I);
        $before = array_map(fn(Entry $block) => $block->id, $this->blocksOf($entry));

        $I->postAction('elements/save-draft', [
            'elementId' => $entry->id,
            'siteId' => $entry->siteId,
            'provisional' => 1,
            'typeId' => $I->entryType('campaign')->id,
        ]);
        $I->seeResponseCodeIs(200);
        $draft = Entry::find()->provisionalDrafts()->draftOf($entry)->status(null)->one();

        $I->assertSame(['quote', 'faqs'], $this->types($this->blocksOf($draft)));
        $I->assertSame($before, array_map(fn(Entry $block) => $block->id, $this->blocksOf($entry)));

        $applied = Craft::$app->getDrafts()->applyDraft($draft);
        $I->assertSame(['quote', 'faqs'], $this->types($this->blocksOf($applied)));
    }

    public function switchingToATypeWithoutBlocksTakesUntouchedOnesAway(IntegrationTester $I): void
    {
        $I->blocksPreset('landing', ['hero', 'faqs']);
        $I->amOnPage('/admin/entries/landings/new');
        $draft = $this->newDraft($I);

        // Without a preset for the new type.
        $this->switchTo($I, $draft, 'campaign');
        $I->assertSame([], $this->blocksOf($draft));

        // And back: they return.
        $this->switchTo($I, $draft, 'landing');
        $I->assertSame(['hero', 'faqs'], $this->types($this->blocksOf($draft)));

        // With a preset that holds the field without blocks.
        $I->blocksPreset('campaign', []);
        $this->switchTo($I, $draft, 'campaign');
        $I->assertSame([], $this->blocksOf($draft));
    }

    public function switchingToATypeWithoutBlocksKeepsTouchedOnes(IntegrationTester $I): void
    {
        $I->blocksPreset('landing', ['quote', 'faqs']);
        $I->amOnPage('/admin/entries/landings/new');
        $draft = $this->newDraft($I);
        // Only a dropdown changed.
        $block = $this->blocksOf($draft)[0];
        $block->setFieldValue('quoteTone', 'loud');
        $this->saveAsEditor($I, $block);

        $this->switchTo($I, $draft, 'campaign');

        $I->assertSame(['quote', 'faqs'], $this->types($this->blocksOf($draft)));
    }

    /**
     * A saved new block has to read the same as a new one for every kind of field, or it would pass as touched.
     */
    public function untouchedBlocksMakeWayWhateverFieldsTheyHave(IntegrationTester $I): void
    {
        $fields = [
            new Lightswitch(['handle' => 'fLightOn', 'default' => true]),
            new Lightswitch(['handle' => 'fLightOff']),
            new Number(['handle' => 'fNumber', 'defaultValue' => 3]),
            new Date(['handle' => 'fDate']),
            new Color(['handle' => 'fColor', 'allowCustomColors' => true, 'defaultColor' => '#ff0000']),
            new Money(['handle' => 'fMoney', 'defaultValue' => 100]),
            new Email(['handle' => 'fEmail']),
            new Link(['handle' => 'fLink']),
            new Icon(['handle' => 'fIcon']),
            new Range(['handle' => 'fRange', 'defaultValue' => 5]),
            new Table(['handle' => 'fTable', 'minRows' => 1, 'defaults' => [['col1' => 'x']]]),
            new Checkboxes(['handle' => 'fChecks', 'options' => [['label' => 'A', 'value' => 'a', 'default' => true], ['label' => 'B', 'value' => 'b', 'default' => false]]]),
            new Entries(['handle' => 'fEntries', 'sources' => '*']),
            new Matrix(['handle' => 'fNested', 'entryTypes' => [$I->entryType('faqs')]]),
            new ContentBlock(['handle' => 'fBlock', 'fieldLayout' => FieldLayout::createFromConfig([
                'type' => \craft\elements\ContentBlock::class,
                'tabs' => [['name' => 'Content', 'elements' => [
                    ['type' => CustomField::class, 'fieldUid' => Craft::$app->getFields()->getFieldByHandle('quoteText')->uid],
                    ['type' => CustomField::class, 'fieldUid' => Craft::$app->getFields()->getFieldByHandle('quoteTone')->uid],
                ]]],
            ])]),
        ];
        $quote = $I->entryType('quote');
        foreach ($fields as $field) {
            $field->name = $field->handle;
            $I->assertTrue(Craft::$app->getFields()->saveField($field), $field->handle . json_encode($field->getErrors()));
        }
        $landing = $I->blocksPreset('landing', ['quote', 'faqs']);
        $I->blocksPreset('campaign', ['hero']);
        $I->assertNotNull($landing->id);

        $kept = [];
        foreach ($fields as $field) {
            $tab = $quote->getFieldLayout()->getTabs()[0];
            $tab->setElements([new CustomField($field)]);
            $I->saveEntryType($quote);

            $I->amOnPage('/admin/entries/landings/new');
            $draft = $this->newDraft($I);
            $I->assertSame(['quote', 'faqs'], $this->types($this->blocksOf($draft)), $field->handle);
            $this->switchTo($I, $draft, 'campaign');
            if ($this->types($this->blocksOf($draft)) !== ['hero']) {
                $kept[] = $field->handle;
            }
            Craft::$app->getElements()->deleteElement($draft, true);
        }

        $I->assertSame([], $kept);
    }

    /**
     * What the author put inside a block's own nested fields counts as touched, also a disabled nested entry, which
     * Craft leaves out of the field's value.
     */
    public function switchingKeepsBlocksWithNestedContent(IntegrationTester $I): void
    {
        $nested = new Matrix(['name' => 'Nested', 'handle' => 'nested', 'entryTypes' => [$I->entryType('faqs')]]);
        $teaser = new ContentBlock(['name' => 'Teaser', 'handle' => 'teaser', 'fieldLayout' => FieldLayout::createFromConfig([
            'type' => \craft\elements\ContentBlock::class,
            'tabs' => [['name' => 'Content', 'elements' => [
                ['type' => CustomField::class, 'fieldUid' => Craft::$app->getFields()->getFieldByHandle('quoteText')->uid],
            ]]],
        ])]);
        $I->assertTrue(Craft::$app->getFields()->saveField($nested));
        $I->assertTrue(Craft::$app->getFields()->saveField($teaser));
        $quote = $I->entryType('quote');
        $quote->getFieldLayout()->getTabs()[0]->setElements([new CustomField($nested), new CustomField($teaser)]);
        $I->saveEntryType($quote);
        $I->blocksPreset('landing', ['quote']);
        $I->blocksPreset('campaign', ['hero']);

        $contents = [
            'nested' => ['new1' => ['type' => 'faqs', 'enabled' => false]],
            'teaser' => ['fields' => ['quoteText' => 'Great plugin.']],
        ];
        foreach ($contents as $handle => $content) {
            $I->amOnPage('/admin/entries/landings/new');
            $draft = $this->newDraft($I);
            $block = $this->blocksOf($draft)[0];
            $block->setFieldValue($handle, $content);
            $this->saveAsEditor($I, $block);

            $this->switchTo($I, $draft, 'campaign');

            $I->assertSame(['quote'], $this->types($this->blocksOf($draft)), $handle);
            Craft::$app->getElements()->deleteElement($draft, true);
        }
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

    private function builder(IntegrationTester $I, string $typeHandle): Matrix
    {
        $field = $I->entryType($typeHandle)->getFieldLayout()->getFieldByHandle('builder');
        $I->assertInstanceOf(Matrix::class, $field);

        return $field;
    }

    /**
     * An entry created in the editor and published, with the blocks it started with.
     */
    private function publishedEntry(IntegrationTester $I): Entry
    {
        $I->amOnPage('/admin/entries/landings/new');
        $draft = $this->newDraft($I);
        $draft->title = 'Hello';
        $this->saveAsEditor($I, $draft);
        $entry = Craft::$app->getDrafts()->applyDraft($draft);
        $I->assertInstanceOf(Entry::class, $entry);

        return $entry;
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
