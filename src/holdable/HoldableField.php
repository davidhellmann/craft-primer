<?php

namespace davidhellmann\primer\holdable;

use craft\base\ElementInterface;
use craft\fieldlayoutelements\CustomField;
use davidhellmann\primer\elements\Preset;

/**
 * A holdable field: a layout element whose field a preset can hold, a relation field, a Content Block with relation
 * fields or a Matrix field. One adapter per kind; the preset, the Applier and the form ask it what to do instead of
 * telling the kinds apart themselves.
 */
abstract class HoldableField
{
    protected function __construct(
        protected readonly CustomField $element,
    ) {
    }

    /**
     * The layout element as a holdable field, or null when a preset can't hold its field.
     */
    public static function of(CustomField $element): ?self
    {
        return RelationField::tryFrom($element) ?? ContentBlock::tryFrom($element) ?? Matrix::tryFrom($element);
    }

    /**
     * The field's handle in its layout.
     */
    public function handle(): string
    {
        return $this->element->attribute();
    }

    /**
     * Whether the field is part of the preset's own field layout, so Craft stores, renders and propagates its value
     * as an entry's.
     */
    public function isInPresetLayout(): bool
    {
        return true;
    }

    /**
     * The value a preset holds for the field.
     */
    public function valueIn(Preset $preset): mixed
    {
        return $preset->getFieldValue($this->handle());
    }

    /**
     * Empties the field in a preset.
     */
    abstract public function emptyIn(Preset $preset): void;

    /**
     * The field on the preset screen.
     */
    public function formHtml(Preset $preset): string
    {
        return $this->element->formHtml($preset) ?? '';
    }

    /**
     * Adds an error to the preset where the field holds fewer or more than it allows.
     */
    abstract public function validateIn(Preset $preset): void;

    /**
     * Fills the field of an element where it is empty with the preset's value, as much of it as the field allows.
     *
     * @param mixed $presetValue Null when only the previous type's preset holds the field.
     * @param mixed $previousValue When the element switched entry type: what the previous type's preset holds for the
     *     same field.
     * @return bool Whether it changed anything.
     */
    abstract public function fill(ElementInterface $target, mixed $presetValue, mixed $previousValue = null): bool;
}
