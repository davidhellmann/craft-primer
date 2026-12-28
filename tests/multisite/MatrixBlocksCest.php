<?php

namespace davidhellmann\primer\tests\multisite;

use craft\elements\Entry;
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
}
