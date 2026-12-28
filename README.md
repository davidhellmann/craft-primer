![Primer](resources/banner.png)

# Primer

Set the right defaults for your entries, if needed. Primer holds presets for the relation fields and Matrix fields of new entries in Craft CMS. An editor creates a *News › Article*, and its Topics, Authors and Hero Image fields already hold what the site usually wants there. Primer fills them once, when the entry is created, writes only into empty fields, and never touches the entry again.

![The Primer index: sections, their entry types with a preset, and a switch for each in this site](resources/screenshot-index.png)

## How it works

- **Presets per section and entry type.** A preset belongs to one entry type in one section. You pick which of the entry type's relation fields (Entries, Assets and Users fields) and Matrix fields it holds. Relation fields you fill in Craft's own fields, the way you would on an entry.
- **Across sites, like an entry.** A preset spans the sites a new entry of its section would be saved to: every site with *All* propagation, the site group or language with *Site group* or *Language*, one site with *None*. Its values propagate and translate exactly as the entry's do, because they are the same fields. Each site can switch the preset on or off. A site has one preset per entry type: after a site is added to a section, or its propagation method changes, a new preset spans only the sites no preset holds yet.
- **Once, into empty fields.** When an entry is created, or switches entry type, Primer looks up the preset for its section, entry type and site and copies its elements into the fields that are still empty. A field that already holds something is left alone, and a field with a maximum gets no more than that. After that the entry is the editor's. It works wherever entries are created: the control panel, slideouts, the console, migrations, Feed Me and other imports.
- **Content Blocks.** A Content Block field whose layout holds relation fields can go into a preset as a whole. Inside the preset it shows only those relation fields, and each one fills the entry's block if it's empty there; the block's other values stay.

![A preset in a slideout: four relation fields, and its status in every site of its scope](resources/screenshot-preset.png)

- **Matrix blocks.** For a Matrix field, a preset holds a list of blocks: which of the field's entry types, in which order, the same one more than once if you like. A new entry starts with those blocks, empty, and the author fills them in, adds others in between, moves or removes them.

![A preset for a Landing page: the Builder field holds a Hero, a Customer quote, Questions and a second Customer quote](resources/screenshot-matrix-preset.png)

![A new Landing page, started with those four blocks in the same order, ready to fill in](resources/screenshot-matrix-entry.png)

## Requirements

Craft CMS 5.12.8 or later, PHP 8.2 or later. Several sites need Craft Pro; on a single site Primer works with any edition.

## Installation

From the Plugin Store: search for “Primer” and press *Install*.

With Composer:

```bash
composer require davidhellmann/craft-primer
php craft plugin/install primer
```

## Usage

Primer adds its own section to the control panel, with three screens:

- **Index**: every section of the current site, with its entry types that have a preset. Each line shows the entry type, how many fields its preset holds, a switch that turns the preset on or off for this site, and a × to delete it. *+ Add entry type* starts a preset for another one.
- **Section page**: the section's entry types, each with the fields of its preset, or *+ Add preset*.
- **Preset**: the chosen fields, filled like on an entry. *+ Add field* adds one, the × in its heading removes it. In a Matrix field, *+ Add block* adds a block, and you drag the blocks into order. The sidebar has the preset's status for each site it spans.

A click on a section or entry type opens its page, a double-click opens the same screen in a slideout over the one you're on. Cmd/Ctrl-click opens it in a new tab. Every screen is about one site, picked with Craft's site menu at the top.

Users need the *Access Primer* permission. Saving, switching or deleting a preset in a site also needs permission to edit that site, and only that one. As with Craft's entries, what a preset shares across its scopes reaches sites the user can't edit: the choice of fields, a field taken out of it being emptied, and deleting the preset in every scope.

Presets are content, not project config: set them up in each environment. They work with `allowAdminChanges` off. Uninstalling Primer deletes every preset.

## Good to know

Primer fills a new entry once, and only its empty fields. That has a few consequences:

- A field the editor clears stays clear. Primer doesn't fill it again on the next save.
- When an entry switches entry type, the values Craft carries over stay, and only the fields left empty get the new type's preset. A field the editor emptied before switching gets it too. Switching from A to B, back to A and to B again applies B's preset each time.
- With autosave on (Craft's default), the preset shows as soon as the editor switches the type. With `autosaveDrafts` off, it lands on the next save.
- Existing entries aren't filled. Primer acts when an entry is created or switches type, never afterwards.
- Primer fills the site an entry is saved in. Craft then propagates the entry to its other sites, as always; a site enabled later gets what Craft copies, not a preset.

**Matrix blocks.** They follow the same rule, once and only into an empty field, with a few specifics:

- Blocks are added in Craft's editor, where an author can fill them in: when an entry is created in the control panel, or a draft switches entry type. An entry that an import, a console command or a migration saves directly gets none, because empty blocks with required fields could stop its save. With `autosaveDrafts` off, a switch of entry type adds them only when the draft is saved as a draft.
- Entry types often share one Matrix field. When an entry switches type, the blocks of the previous type's preset make way for the new type's as long as nobody touched them, in any site that shares them. If the new type has no blocks in a preset, the field ends up empty; switching back brings the blocks back. Once a block is filled in, disabled, moved, added or removed, all of them stay.
- The list of blocks is the same in every site a preset spans, whatever the Matrix field's propagation method. If the field keeps separate blocks per site, a switch of entry type swaps them only in the site it's made in.
- The blocks are ordinary blocks: before publishing, the author has to fill in their required fields or remove the ones they don't need. A block left empty without required fields is published empty.
- A preset can't hold more blocks than the field's maximum. An entry type taken out of the Matrix field is skipped.

**Logging.** Each entry Primer fills gets one info line in Craft's log, naming the fields. A preset that can't be applied never stops the entry's save: Primer logs a warning and the entry saves without it.

**No copying between sites.** Unlike an entry's fields, a preset's have no *Copy value from site…* in their ⋯ menu. Switch to the other site and pick the elements there.

**Custom propagation.** In a section with *Custom* propagation, a preset spans only the site it was made in, so every site needs its own. The control panel doesn't say so.

**Not covered.** Categories and Tags fields; the content of Matrix blocks; relation fields of entries nested in Matrix or CKEditor fields; Matrix fields inside Content Blocks or other Matrix fields; Content Blocks inside Content Blocks. A preset holds fields placed directly in the entry type's layout, and Content Blocks one level deep.

## License

Primer is a commercial plugin under the [Craft License](LICENSE.md). It's free to try in development environments; a production site needs a license from the Plugin Store.
