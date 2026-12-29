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

A custom [webtrees](https://webtrees.net) 2.x module that permits the use of GEDCOM's shared notes 
like the webtrees built-in module called "Stories". The selected (markdown formatted) shared notes are shown in a tab on Individuals and Families interfaces. The benefit of using this module instead of the webtrees built-in one is that when you export your GEDCOM, the stories are not lost, since they are regular shared notes with a custom level 1 tag named _STORY.

Compatible with Webtrees 2.0.19 to 2.3-dev, PHP 7.4 or later.

## Installation
Copy the `mitalteli-note-stories` folder into `modules_v4/`.

## Format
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
- Configuration: A list of stories, options to add or edit, a way to mark an existing note, migration tools, and a checkbox to disable the built-in Webtrees "Stories" module.

The order of stories for a given individual or family is determined by the sequence of their `1 NOTE` links
(via the "Change order" link). For an individual, their personal stories appear before those associated with their families.

## Migration
Copies selected stories; the original notes are neither modified nor deleted. Running the migration again will not create duplicates.
Converts HTML to Markdown (styles, colors, and font sizes are lost). Default visibility: "Members only."

## Testing
Accessible via the configuration page (under the "Unit tests" link) or via the console:

    php tests/run.php            # run all tests
    php tests/run.php --list     # list tests
    php tests/run.php migrate    # run a specific test

## Notes
- The note will also appear under "Facts and events." The language filter applies only to the stories tab.
- If the user does not have automatic acceptance enabled, changes remain pending approval.
