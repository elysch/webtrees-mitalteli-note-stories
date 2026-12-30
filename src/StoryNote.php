<?php

declare(strict_types=1);

namespace Mitalteli\Webtrees\Module\SharedNoteStories;

use InvalidArgumentException;

/**
 * Pure GEDCOM handling of a shared note that is a story. No webtrees dependencies.
 *
 *   0 @N1@ NOTE Title of the story
 *   1 CONT
 *   1 CONT First line of the text
 *   1 _STORY
 *   2 _LANG es,en-US
 *   1 RESN privacy
 */
final class StoryNote
{
    public const TAG = '_STORY';

    public const RESTRICTIONS = ['', 'privacy', 'confidential', 'none', 'locked'];

    public static function isStory(string $gedcom): bool
    {
        return preg_match('/\n1 ' . self::TAG . '(?: |\n|$)/', $gedcom) === 1;
    }

    /**
     * @return array{xref:string,type:string,text:string,title:string,languages:array<int,string>,restriction:string}
     */
    public static function parse(string $gedcom): array
    {
        $data  = ['xref' => '', 'type' => 'NOTE', 'text' => '', 'title' => '', 'languages' => [], 'restriction' => ''];
        $lines = explode("\n", str_replace("\r", '', $gedcom));

        if (preg_match('/^0 @([^@]+)@ (S?NOTE)(?: (.*))?$/', $lines[0], $match) !== 1) {
            return $data;
        }

        $data['xref'] = $match[1];
        $data['type'] = $match[2];
        $text         = $match[3] ?? '';
        $level1       = '';

        foreach (array_slice($lines, 1) as $line) {
            if (preg_match('/^1 (\S+)(?: (.*))?$/', $line, $match) === 1) {
                $level1 = $match[1];
                $value  = $match[2] ?? '';

                if ($level1 === 'CONT') {
                    $text .= "\n" . $value;
                } elseif ($level1 === 'CONC') {
                    $text .= $value;
                } elseif ($level1 === 'RESN') {
                    $data['restriction'] = trim($value);
                }
            } elseif ($level1 === self::TAG && preg_match('/^2 _LANG (.*)$/', $line, $match) === 1) {
                $data['languages'] = self::languages(explode(',', $match[1]));
            }
        }

        // The first line is the title (webtrees also uses it as the name of the note).
        $parts         = explode("\n", $text, 2);
        $data['title'] = trim((string) preg_replace('/^#{1,6} +/', '', $parts[0]));
        $data['text']  = ltrim($parts[1] ?? '', "\n");

        return $data;
    }

    /** Is the story to be shown to somebody using this language? */
    public static function matchesLanguage(array $languages, string $tag): bool
    {
        return $languages === [] || in_array($tag, $languages, true);
    }

    /**
     * Only well-formed language tags survive.
     *
     * @param array<int,mixed> $languages
     *
     * @return array<int,string>
     */
    public static function languages(array $languages): array
    {
        $clean = [];

        foreach ($languages as $language) {
            $language = is_string($language) ? trim($language) : '';

            if (preg_match('/^[A-Za-z]{2,3}(?:-[A-Za-z0-9]{2,8})*(?:@[A-Za-z]+)?$/D', $language) === 1) {
                $clean[$language] = $language;
            }
        }

        return array_values($clean);
    }

    /** A title is a single line: a line break would let the user inject GEDCOM lines. */
    public static function cleanTitle(string $title): string
    {
        return trim((string) preg_replace('/[\x00-\x20\x7F]+/', ' ', $title));
    }

    public static function cleanText(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        return trim((string) preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/', '', $text), "\n");
    }

    /**
     * Create the GEDCOM of a new record, or rewrite an existing one keeping every other line of it.
     *
     * @param array<int,mixed> $languages
     */
    public static function build(string $old, string $title, string $text, array $languages, string $restriction): string
    {
        if (!in_array($restriction, self::RESTRICTIONS, true)) {
            throw new InvalidArgumentException('Invalid restriction');
        }

        $title = self::cleanTitle($title);
        $text  = self::cleanText($text);
        $text  = $text === '' ? $title : $title . "\n\n" . $text;
        $head  = '0 @@ NOTE';
        $keep  = [];

        if ($old !== '') {
            $lines = explode("\n", str_replace("\r", '', $old));

            if (preg_match('/^0 @[^@]+@ S?NOTE/', $lines[0], $match) !== 1) {
                throw new InvalidArgumentException('Not a note record');
            }

            $head = $match[0];
            $skip = true; // the CONT/CONC lines of the old text

            foreach (array_slice($lines, 1) as $line) {
                if (strncmp($line, '1 ', 2) === 0) {
                    $skip = preg_match('/^1 (?:CONT|CONC|RESN|' . self::TAG . ')(?: |$)/', $line) === 1;
                }

                if (!$skip) {
                    $keep[] = $line;
                }
            }
        }

        $text_lines = explode("\n", $text);
        $gedcom     = $head . ($text_lines[0] === '' ? '' : ' ' . $text_lines[0]);

        foreach (array_slice($text_lines, 1) as $line) {
            $gedcom .= "\n1 CONT " . $line;
        }

        $gedcom .= "\n1 " . self::TAG;
        $languages = self::languages($languages);

        if ($languages !== []) {
            $gedcom .= "\n2 _LANG " . implode(',', $languages);
        }

        if ($restriction !== '') {
            $gedcom .= "\n1 RESN " . $restriction;
        }

        return $keep === [] ? $gedcom : $gedcom . "\n" . implode("\n", $keep);
    }

    /** Is the note hidden from some people by its own RESN? */
    public static function isRestricted(string $restriction): bool
    {
        return preg_match('/privacy|confidential/', $restriction) === 1;
    }

    /** Is this the tag of a note linked at level 1 of an individual or family? */
    public static function isNoteLinkTag(string $tag): bool
    {
        return in_array($tag, ['INDI:NOTE', 'FAM:NOTE', 'INDI:SNOTE', 'FAM:SNOTE'], true);
    }

    /** Where the story can be read: the stories tab of an individual, or the block on a family page. */
    public static function storiesUrl(string $record_url, bool $family, string $module): string
    {
        return $record_url . ($family ? '#mitalteli-stories' : '#tab-' . $module);
    }

    /**
     * XREFs of the notes linked at level 1 of an individual or family, in the order of the record.
     *
     * @return array<int,string>
     */
    public static function linkOrder(string $gedcom): array
    {
        preg_match_all('/\n1 S?NOTE @([^@\n]+)@/', $gedcom, $matches);

        return array_values(array_unique($matches[1]));
    }

    /**
     * Put the given note links in the given order. They only swap places among themselves,
     * so every other line of the record stays where it was.
     *
     * @param array<int,string> $order
     */
    public static function reorder(string $gedcom, array $order): string
    {
        $blocks = preg_split('/\n(?=1 )/', $gedcom);
        $moving = [];
        $slots  = [];

        foreach ($blocks as $index => $block) {
            if (preg_match('/^1 S?NOTE @([^@\n]+)@/', $block, $match) === 1 && in_array($match[1], $order, true)) {
                $moving[$match[1]][] = $block;
                $slots[]             = $index;
            }
        }

        $sorted = [];

        foreach (array_unique($order) as $xref) {
            if (!isset($moving[$xref])) {
                throw new InvalidArgumentException('Note not linked: ' . $xref);
            }

            $sorted = array_merge($sorted, $moving[$xref]);
        }

        foreach ($slots as $position => $index) {
            $blocks[$index] = $sorted[$position];
        }

        return implode("\n", $blocks);
    }

    /** Stop showing a note as a story. The note, its text and its links are kept. */
    public static function unmark(string $gedcom): string
    {
        return (string) preg_replace('/\n1 ' . self::TAG . '(?: [^\n]*)?(?:\n[2-9] [^\n]*)*/', '', $gedcom);
    }
}
