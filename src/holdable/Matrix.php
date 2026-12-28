<?php

namespace davidhellmann\primer\holdable;

use Craft;
use craft\base\Element;
use craft\base\ElementInterface;
use craft\elements\ContentBlock as ContentBlockElement;
use craft\elements\db\ElementQuery;
use craft\elements\db\EntryQuery;
use craft\elements\ElementCollection;
use craft\elements\Entry;
use craft\fieldlayoutelements\CustomField;
use craft\fields\Matrix as MatrixFieldType;
use craft\models\EntryType;
use davidhellmann\primer\decisions\Truncation;
use davidhellmann\primer\elements\Preset;

/**
 * A Matrix field, held as its Matrix blocks: which of the field's entry types, in which order, without content. The
 * preset keeps them as a list of entry type UIDs (`Preset::getMatrixBlocks()`), not as nested entries of its own.
 */
final class Matrix extends HoldableField
{
    private function __construct(
        CustomField $element,
        private readonly MatrixFieldType $field,
    ) {
        parent::__construct($element);
    }

    public static function tryFrom(CustomField $element): ?self
    {
        $field = $element->getField();

        return $field instanceof MatrixFieldType && $field->getEntryTypes() ? new self($element, $field) : null;
    }

    /**
     * No: Craft would give the preset nested entries.
     */
    public function isInPresetLayout(): bool
    {
        return false;
    }

    /**
     * @return string[] Entry type UIDs, in order.
     */
    public function valueIn(Preset $preset): array
    {
        return $preset->getMatrixBlocks()[(string)$this->element->uid] ?? [];
    }

    public function emptyIn(Preset $preset): void
    {
        $blocks = $preset->getMatrixBlocks();
        unset($blocks[(string)$this->element->uid]);
        $preset->setMatrixBlocks($blocks);
    }

    /**
     * Only the maximum: the author can still add the blocks a minimum asks for.
     */
    public function validateIn(Preset $preset): void
    {
        $maximum = $this->field->maxEntries;

        if ($maximum && count($this->entryTypes($this->valueIn($preset))) > $maximum) {
            $preset->addError($this->handle(), Craft::t('app', '{attribute} should contain at most {max, number} {max, plural, one{entry} other{entries}}.', [
                'attribute' => Craft::t('site', $this->field->name),
                'max' => $maximum,
            ]));
        }
    }

    public function formHtml(Preset $preset): string
    {
        return Craft::$app->getView()->renderTemplate('primer/_preset/matrix-blocks', [
            'uid' => $this->element->uid,
            'label' => $this->element->label() ?? Craft::t('site', $this->field->name),
            'blocks' => $this->entryTypes($this->valueIn($preset)),
            'entryTypes' => $this->field->getEntryTypes(),
            'maximum' => $this->field->maxEntries ?: null,
            'errors' => $preset->getErrors($this->handle()),
        ]);
    }

    /**
     * Fills the field with new, empty blocks, as if the author had added them.
     *
     * Only in a save that accepts unfinished content, as Craft's editor makes them: it creates an entry, and switches
     * its entry type, in a draft. Anywhere else (an import, a console command) nobody is there to fill the blocks in,
     * and their required fields could stop the save.
     *
     * @param mixed $previousValue Two entry types often share one Matrix field, so after a switch it still holds the
     *     blocks of the previous type's preset. As long as nobody has touched them, they make way, also
     *     when the new type's preset holds no blocks.
     */
    public function fill(ElementInterface $target, mixed $presetValue, mixed $previousValue = null): bool
    {
        if (!$target instanceof Element || $target->getScenario() !== Element::SCENARIO_ESSENTIALS) {
            return false;
        }

        $types = Truncation::toMaximum($this->entryTypes($presetValue), $this->field->maxEntries);
        $current = $this->currentBlocks($target);
        if ($current ? !$this->areUntouched($current, $this->entryTypes($previousValue), $target) : !$types) {
            return false;
        }

        $entries = [];
        foreach ($types as $i => $type) {
            // `fresh`, as Craft's own form posts for a new block: its fields start with their default values.
            $entries['new' . ($i + 1)] = ['type' => $type->handle, 'fresh' => true];
        }
        $target->setFieldValue($this->handle(), ['sortOrder' => array_keys($entries), 'entries' => $entries]);

        return true;
    }

    /**
     * The entry types of a preset's value, with the names and handles this field gives them. One the field no longer
     * allows is left out.
     *
     * @return EntryType[]
     */
    private function entryTypes(mixed $presetValue): array
    {
        $allowed = [];
        foreach ($this->field->getEntryTypes() as $type) {
            $allowed[$type->uid] = $type;
        }

        return array_values(array_filter(array_map(
            fn($uid) => $allowed[$uid] ?? null,
            is_array($presetValue) ? $presetValue : [],
        )));
    }

    /**
     * The target's blocks, also disabled ones, which `isFieldEmpty()` overlooks.
     *
     * @return list<Entry>
     */
    private function currentBlocks(ElementInterface $target): array
    {
        $value = $target->getFieldValue($this->handle());

        if ($value instanceof EntryQuery) {
            $blocks = $value->getCachedResult()
                ?? (clone $value)->drafts(null)->savedDraftsOnly()->status(null)->limit(null)->all();
        } else {
            $blocks = $value instanceof ElementCollection ? $value->all() : [];
        }

        return array_values(array_filter($blocks, fn($block) => $block instanceof Entry));
    }

    /**
     * Whether the blocks are just what a preset with these entry types put there: the same types in the same order,
     * enabled, and each with the values of a new block. In every site: sites that share a block can translate its
     * fields, and replacing it here replaces it there.
     *
     * @param list<Entry> $blocks
     * @param EntryType[] $types
     */
    private function areUntouched(array $blocks, array $types, ElementInterface $target): bool
    {
        $types = Truncation::toMaximum($types, $this->field->maxEntries);
        if (count($blocks) !== count($types)) {
            return false;
        }

        foreach ($blocks as $i => $block) {
            foreach ([$block, ...$this->inOtherSites($block)] as $localized) {
                if (!$this->isUntouched($localized, $types[$i], $target)) {
                    return false;
                }
            }
        }

        return true;
    }

    private function isUntouched(Entry $block, EntryType $type, ElementInterface $target): bool
    {
        if (
            $block->getTypeId() !== $type->id
            || !$block->enabled
            || !$block->getEnabledForSite()
            || ($type->hasTitleField && (string)$block->title !== '')
        ) {
            return false;
        }

        $new = new Entry(['siteId' => $block->siteId, 'fieldId' => $this->field->id, 'typeId' => $type->id]);
        $new->setOwner($target);

        return $this->fieldValues($block) === $this->fieldValues($new);
    }

    /**
     * @return Entry[] The block as the other sites that share it have it stored.
     */
    private function inOtherSites(Entry $block): array
    {
        if (!$block->id || !Craft::$app->getIsMultiSite()) {
            return [];
        }

        return Entry::find()
            ->id($block->id)
            ->siteId(['not', $block->siteId])
            ->drafts(null)
            ->status(null)
            ->all();
    }

    /**
     * An element's field values, to compare. Serialized by Craft, except where that hides something: a Content Block
     * that was never saved is null, and disabled nested entries and related elements can be left out.
     *
     * @return array<string, mixed>
     */
    private function fieldValues(ElementInterface $element): array
    {
        $values = [];
        foreach ($element->getFieldLayout()?->getCustomFields() ?? [] as $field) {
            $value = $element->getFieldValue($field->handle);
            $values[$field->handle] = match (true) {
                $value instanceof ContentBlockElement => $this->fieldValues($value),
                $value instanceof ElementQuery => array_map(
                    fn(ElementInterface $related) => $related->getId(),
                    $value->getCachedResult() ?? (clone $value)->status(null)->limit(null)->all(),
                ),
                default => $field->serializeValue($value, $element),
            };
        }

        return $values;
    }
}
