Module for webtrees genealogy software: Note Stories.
===============================================================

[![Latest Release](https://img.shields.io/github/release/elysch/webtrees-mitalteli-note-stories.svg)][1]
[![webtrees major version](https://img.shields.io/badge/webtrees-v2.0.x-green)][2]
[![webtrees major version](https://img.shields.io/badge/webtrees-v2.1.x-green)][2]
[![webtrees major version](https://img.shields.io/badge/webtrees-v2.2.x-green)][2]
[![webtrees major version](https://img.shields.io/badge/webtrees-v2.3.x-yellow)][2]
[![Downloads](https://img.shields.io/github/downloads/elysch/webtrees-mitalteli-note-stories/total.svg)]()
[![image](https://img.shields.io/github/downloads/elysch/webtrees-mitalteli-note-stories/latest/total)][1]

[![paypal](https://www.paypalobjects.com/en_US/i/btn/btn_donateCC_LG.gif)](https://www.paypal.com/donate/?business=EU37HN97QD9EU&no_recurring=0&currency_code=MXN)

Description
------------

A custom [webtrees](https://webtrees.net) 2.x module that adds narrative stories to individuals and families in the family tree using GEDCOM shared notes. It serves as a replacement for the built-in "Stories" module, displaying selected Markdown-formatted shared notes in a dedicated tab on Individual and Family pages.

Key differences from the built-in module:
• Family page support: Unlike the built-in module, which only displays stories on Individual pages, this module also adds a Stories tab to Family pages.
• GEDCOM export compatibility: Stories are preserved when exporting your GEDCOM, as they are stored as standard shared notes with a custom level 1 tag (_STORY).
• Formatting trade-off: It uses Markdown instead of HTML for formatting.

Compatible with Webtrees 2.0.19 to 2.3-dev, PHP 7.4 or later.
- Languages: English, Catalan, Dutch, German, Spanish

## Installation
Copy the `mitalteli-note-stories` folder into `modules_v4/`.

## Format
The first line of the note is the title of the story. `_STORY` marks the note as a story.

    0 @N1@ NOTE Story Title
    1 CONT
    1 CONT Text
    1 _STORY
    2 _LANG es,en-US
    1 RESN privacy
    0 @I1@ INDI
    1 NOTE @N1@

## Usage
- Individuals: "Stories (shared notes)" tab, displaying their own stories as well as those of the families to which they belong as a spouse.
- Families: Webtrees does not have tabs here; this module adds one using JavaScript.
- "Add a story": write a new one, or open an existing shared note (search by title or XREF).
  Its first line is used as the title. The note changes only when you save.
- Configuration: A list of stories, options to add or edit, a way to mark an existing note, migration tools, and a checkbox to disable the built-in Webtrees "Stories" module.

The order of stories for a given individual or family is determined by the sequence of their `1 NOTE` links
(via the "Change order" link). For an individual, their personal stories appear before those associated with their families.

## Lists of facts
In "Facts and events", "Notes" and on family pages, a story shows only its title, which leads to the
stories. The module does this by overriding webtrees views (`fact` in 2.1+; the facts tab, the notes
tab and the family page in 2.0). If another module or theme overrides the same view, only one of the
two takes effect. The full note is shown as usual when the story is not in the stories tab for that
user (other language, no access to the tab, or pending deletion).

## Migration
Copies the selected stories of the webtrees module; the originals are not changed or deleted.
Running it again does not create duplicates. HTML becomes Markdown, so colors, sizes and styles
are lost. Default visibility: members only. Back up first.

## Migration back to the webtrees module
"Settings" also copies stories to the webtrees "Stories" module; the notes are not changed.

- That module only has stories of individuals. Family stories can optionally be copied to each spouse.
- It does not apply the privacy of each note. Restricted stories are not ticked by default, and you
  should check the access level of its tab (hidden by default).
- Markdown becomes HTML. Existing copies are kept unless you choose to overwrite them.

## Testing
Accessible via the configuration page (under the "Unit tests" link) or via the console:

    php tests/run.php            # run all tests
    php tests/run.php --list     # list tests
    php tests/run.php migrate    # run a specific test

## Notes
- The note will also appear under "Facts and events." The language filter applies only to the stories tab.
- If the user does not have automatic acceptance enabled, changes remain pending approval.


Licence
-------

GPL-3.0-or-later, matching webtrees.

[1]: https://github.com/elysch/webtrees-mitalteli-note-stories/releases/latest
[2]: https://webtrees.net
