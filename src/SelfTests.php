<?php

declare(strict_types=1);

namespace Mitalteli\Webtrees\Module\SharedNoteStories;

use InvalidArgumentException;
use Throwable;

/**
 * Unit tests. They do not need webtrees nor a database, and never touch the data of a tree.
 * Run them from the settings page of the module or with: php tests/run.php [id]
 */
final class SelfTests
{
    /** @return array<string,string> id => description */
    public static function all(): array
    {
        return [
            'detect'        => 'Only notes with a level 1 _STORY tag are stories',
            'parse'         => 'Title, text, languages and restriction are read',
            'multiline'     => 'Multi-line UTF-8 text with blank lines survives a round trip',
            'inject_title'  => 'A title cannot inject GEDCOM lines',
            'inject_text'   => 'The text cannot inject GEDCOM lines',
            'inject_lang'   => 'Invalid languages and restrictions are rejected',
            'preserve'      => 'Editing keeps the other lines of the note',
            'unmark'        => 'Removing the mark keeps the text of the note',
            'language'      => 'Language filter',
            'md_format'     => 'HTML formatting becomes Markdown',
            'md_dangerous'  => 'Scripts, event handlers and javascript: links are dropped',
            'md_blocks'     => 'Lists and tables become Markdown',
            'md_plain'      => 'Plain text stories are not altered',
            'save_new'      => 'A new story is created and linked to individuals and families',
            'save_invalid'  => 'Nothing is written when a link target or the note is unknown',
            'unlink'        => 'A story can be unlinked from one record only',
            'migrate'       => 'Migration copies the selected stories and keeps the originals',
            'migrate_twice' => 'Migrating twice does not duplicate',
            'migrate_skip'  => 'Stories without a person or content are skipped',
            'export'        => 'Stories are copied to the webtrees module, in order and as safe HTML',
            'export_twice'  => 'Exporting again does not duplicate, and only overwrites if asked',
            'export_family' => 'Family stories go to each spouse only if asked',
            'story_link'    => 'Lists of facts link to the place where the story is read',
            'title_line'    => 'The title is the first line of the note',
            'order'         => 'Reordering only moves the story links',
            'order_invalid' => 'A stale or forged order is rejected',
            'translations'  => 'Every language file has the same texts and placeholders',
            'existing_note' => 'An existing note becomes a story: its first line is the title',
        ];
    }

    /** @return array<int,string> Problems found; empty when the test passes. */
    public static function run(string $id): array
    {
        if (!array_key_exists($id, self::all())) {
            return ['Unknown test: ' . $id];
        }

        $problems = [];
        $check    = static function (bool $ok, string $message) use (&$problems): void {
            if (!$ok) {
                $problems[] = $message;
            }
        };

        try {
            self::execute($id, $check);
        } catch (Throwable $exception) {
            $problems[] = get_class($exception) . ': ' . $exception->getMessage();
        }

        return $problems;
    }

    private static function throws(callable $callback): bool
    {
        try {
            $callback();
        } catch (InvalidArgumentException $exception) {
            return true;
        }

        return false;
    }

    private static function execute(string $id, callable $check): void
    {
        $note = static function (string $title = 'T', string $text = 'Body', array $languages = [], string $restriction = ''): string {
            return str_replace('@@', '@N1@', StoryNote::build('', $title, $text, $languages, $restriction));
        };
        $fake = new FakeGateway();
        $service = new StoryService($fake);

        switch ($id) {
            case 'detect':
                $check(StoryNote::isStory("0 @N1@ NOTE a\n1 _STORY"), 'tag without title');
                $check(!StoryNote::isStory("0 @N1@ NOTE _STORY a"), 'word in the text');
                $check(!StoryNote::isStory("0 @N1@ NOTE a\n1 _STORYX b"), 'similar tag');
                $check(!StoryNote::isStory("0 @N1@ NOTE a\n1 SOUR @S1@\n2 _STORY"), 'level 2 tag');
                break;
            case 'parse':
                $data = StoryNote::parse($note('My title', 'Body', ['es', 'en-US'], 'privacy'));
                $check($data['xref'] === 'N1' && $data['title'] === 'My title' && $data['text'] === 'Body', 'basic fields');
                $check($data['languages'] === ['es', 'en-US'], 'languages');
                $check($data['restriction'] === 'privacy', 'restriction');
                $check(StoryNote::parse("0 @N2@ SNOTE x\n1 _STORY y")['type'] === 'SNOTE', 'GEDCOM 7 shared note');
                $check(StoryNote::parse('garbage')['xref'] === '', 'invalid record');
                break;
            case 'multiline':
                $text = "Línea 1 — ñ\n\n- uno\n  - dos\n$1 \\1";
                $check(StoryNote::parse($note('T', str_replace("\n", "\r\n", $text)))['text'] === $text, 'text changed');
                break;
            case 'inject_title':
                $gedcom = $note("A\n1 RESN none\r\n0 @I1@ INDI");
                $check(preg_match('/\n(0 |1 RESN)/', $gedcom) === 0, 'injected line');
                break;
            case 'inject_text':
                $gedcom = $note('T', "a\n0 @I1@ INDI\r1 RESN none\n1 _STORY x");
                $check(preg_match('/\n(0 |1 RESN)/', $gedcom) === 0, 'injected line');
                $check(substr_count($gedcom, "\n1 _STORY") === 1, 'second mark injected');
                break;
            case 'inject_lang':
                $check(StoryNote::languages(["es\n1 RESN none", 'en', ['x'], '../..', "fr\n"]) === ['en', 'fr'], 'invalid tags accepted');
                $check(self::throws(static function () use ($note): void {
                    $note('T', 'x', [], "none\n1 X");
                }), 'invalid restriction accepted');
                break;
            case 'preserve':
                $old = "0 @N1@ NOTE Old\n1 CONT\n1 CONT old2\n1 SOUR @S1@\n2 PAGE 3\n1 _STORY\n2 _LANG es\n1 UID abc\n1 CHAN\n2 DATE 1 JAN 2026";
                $new = StoryNote::build($old, 'New', 'text', [], '');
                $check(strpos($new, "1 SOUR @S1@\n2 PAGE 3") !== false && strpos($new, '1 UID abc') !== false && strpos($new, '2 DATE 1 JAN 2026') !== false, 'lines lost');
                $check(strpos($new, 'old') === false && strpos($new, 'Old') === false && strpos($new, '_LANG') === false, 'old data kept');
                break;
            case 'unmark':
                $new = StoryNote::unmark($note('T', "a\nb", ['es']) . "\n1 SOUR @S1@");
                $check($new === "0 @N1@ NOTE T\n1 CONT \n1 CONT a\n1 CONT b\n1 SOUR @S1@", 'unexpected result: ' . $new);
                break;
            case 'language':
                $check(StoryNote::matchesLanguage([], 'es'), 'no restriction');
                $check(StoryNote::matchesLanguage(['es'], 'es'), 'same language');
                $check(!StoryNote::matchesLanguage(['es'], 'en-US'), 'other language');
                break;
            case 'md_format':
                $md = HtmlToMarkdown::convert("<h2>Título</h2>\n<p>Uno <strong>dos </strong><em>tres</em><br>\n <a href=\"https://example.com/a(1)\">liga</a></p>");
                $check($md === "## Título\n\nUno **dos** *tres*\n[liga](https://example.com/a%281%29)", 'unexpected result: ' . $md);
                break;
            case 'md_dangerous':
                $md = HtmlToMarkdown::convert('<p onclick="x()">ok <a href="java&#10;script:alert(1)">l</a><img src="data:text/html,x"></p><script>alert(2)</script><iframe src="https://x"></iframe>&lt;script&gt;');
                $check(stripos($md, 'javascript') === false && strpos($md, 'alert') === false && strpos($md, 'data:') === false, 'dangerous content: ' . $md);
                $check(strpos($md, '\\<script') !== false, 'escaped markup became markup: ' . $md);
                break;
            case 'md_blocks':
                $check(HtmlToMarkdown::convert("<ul>\n <li>a</li>\n <li>b<ol><li>c</li></ol></li>\n</ul>") === "- a\n- b\n  1. c", 'list');
                $check(HtmlToMarkdown::convert('<table><tr><th>a</th><th>b</th></tr><tr><td>1|</td><td>2</td></tr></table>') === "| a | b |\n| --- | --- |\n| 1\\| | 2 |", 'table');
                break;
            case 'md_plain':
                $check(HtmlToMarkdown::convert("Hola\n\n* lista &amp; más") === "Hola\n\n* lista & más", 'plain text changed');
                $check(HtmlToMarkdown::convert("  ") === '', 'empty');
                break;
            case 'save_new':
                $xref = $service->save('', 'T', 'x', [], 'privacy', ['I1', 'F1']);
                $check(StoryNote::isStory((string) $fake->noteGedcom($xref)), 'note not created');
                $check($fake->linkedNotes('I1') === [$xref] && $fake->linkedNotes('F1') === [$xref], 'links');
                $service->save($xref, 'T2', 'y', [], '', ['I1']);
                $check($fake->linkedNotes('I1') === [$xref] && count($fake->notes) === 1, 'duplicated');
                $check($service->removeStory($xref) && !StoryNote::isStory((string) $fake->noteGedcom($xref)), 'not removed');
                break;
            case 'save_invalid':
                $check(self::throws(static function () use ($service): void {
                    $service->save('', 'T', 'x', [], '', ['I1', 'I999']);
                }), 'unknown target accepted');
                $check(self::throws(static function () use ($service): void {
                    $service->save('N999', 'T', 'x', [], '', []);
                }), 'unknown note accepted');
                $check(self::throws(static function () use ($service): void {
                    $service->save('', ' ', 'text without title', [], '', []);
                }), 'story without title accepted');
                $check($fake->notes === [] && $fake->links === [], 'something was written');
                break;
            case 'unlink':
                $xref = $service->save('', 'T', 'x', [], '', ['I1', 'F1']);
                $service->save($xref, 'T', 'x', [], '', [], ['I1']);
                $check($fake->linkedNotes('I1') === [] && $fake->linkedNotes('F1') === [$xref], 'wrong links');
                break;
            case 'translations':
                $folder = __DIR__ . '/../resources/lang/';
                $base   = require $folder . 'es.php';
                foreach (['ca', 'de', 'nl'] as $language) {
                    $texts = require $folder . $language . '.php';
                    $check(array_diff_key($base, $texts) === [] && array_diff_key($texts, $base) === [], $language . ': different texts');
                    foreach ($texts as $source => $translation) {
                        preg_match_all('/%(?:\d\$)?s/', $source, $wanted);
                        preg_match_all('/%(?:\d\$)?s/', $translation, $found);
                        sort($wanted[0]);
                        sort($found[0]);
                        $check($translation !== '' && $wanted[0] === $found[0], $language . ': ' . $source);
                    }
                }
                break;
            case 'existing_note':
                $xref = $fake->createNote("0 @@ NOTE Old title\n1 CONT Some text\n1 SOUR @S1@");
                $data = StoryNote::parse((string) $fake->noteGedcom($xref));
                $check($data['title'] === 'Old title' && $data['text'] === 'Some text', 'not split');
                $service->save($xref, $data['title'], $data['text'], [], $data['restriction'], ['I1']);
                $gedcom = (string) $fake->noteGedcom($xref);
                $check(StoryNote::isStory($gedcom) && strpos($gedcom, '1 SOUR @S1@') !== false && $fake->linkedNotes('I1') === [$xref], 'not converted');
                break;
            case 'export':
                $a = $service->save('', 'A', '<b>', ['es'], '', ['I1']);
                $b = $service->save('', 'B', '', [], '', ['I1']);
                $service->reorder('I1', [$b, $a]);
                $result = $service->export([$a => ['I1'], $b => ['I1']], false, false);
                $copies = $fake->legacyStories();
                $check($result['created'] === 2 && array_column($copies, 'title') === ['B', 'A'], 'order');
                $check($copies[1]['body'] === '<p>&lt;b&gt;</p>' && $copies[1]['languages'] === ['es'] && $copies[0]['body'] === '', 'content');
                $check(StoryNote::isRestricted('privacy') && StoryNote::isRestricted('confidential, locked') && !StoryNote::isRestricted('none'), 'restrictions');
                break;
            case 'export_twice':
                $a = $service->save('', 'A', 'x', [], '', ['I1']);
                $service->export([$a => ['I1']], false, false);
                $service->save($a, 'A2', 'y', [], '', []);
                $check($service->export([$a => ['I1']], false, false)['existing'] === 1 && $fake->legacy[1]['title'] === 'A', 'overwritten without asking');
                $check($service->export([$a => ['I1']], false, true)['updated'] === 1 && $fake->legacy[1]['title'] === 'A2', 'not overwritten');
                $check(count($fake->legacy) === 1 && $service->migrate([1], '')['created'] === 0, 'duplicated');
                break;
            case 'export_family':
                $a = $service->save('', 'A', 'x', [], '', ['F1']);
                $check($service->export([$a => ['F1']], false, false)['skipped'] === [$a] && $fake->legacy === [], 'not skipped');
                $check($service->export([$a => ['F1']], true, false)['created'] === 2, 'spouses');
                $service->migrate([1, 2], '');
                $check($fake->linkedNotes('I1') === [] && $fake->linkedNotes('I2') === [], 'family note linked to a spouse');
                break;
            case 'story_link':
                $check(StoryNote::isNoteLinkTag('INDI:NOTE') && StoryNote::isNoteLinkTag('FAM:SNOTE'), 'note links');
                $check(!StoryNote::isNoteLinkTag('INDI:BIRT') && !StoryNote::isNoteLinkTag('INDI:BIRT:NOTE') && !StoryNote::isNoteLinkTag('NOTE:CONC'), 'other tags');
                $check(StoryNote::storiesUrl('https://x/i?a=1', false, '_m_') === 'https://x/i?a=1#tab-_m_', 'individual');
                $check(StoryNote::storiesUrl('https://x/f', true, '_m_') === 'https://x/f#mitalteli-stories', 'family');
                break;
            case 'title_line':
                $gedcom = $note('My title', "Body\nmore");
                $check($gedcom === "0 @N1@ NOTE My title\n1 CONT \n1 CONT Body\n1 CONT more\n1 _STORY", 'unexpected result: ' . $gedcom);
                $data = StoryNote::parse("0 @N1@ NOTE ## Edited\n1 CONT no blank line\n1 _STORY");
                $check($data['title'] === 'Edited' && $data['text'] === 'no blank line', 'note edited in webtrees');
                $fake->addLegacy(1, 'I1', ' ', 'a');
                $service->migrate([1], '', 'Default');
                $check(StoryNote::parse((string) reset($fake->notes))['title'] === 'Default', 'default title');
                break;
            case 'order':
                $record = "0 @I1@ INDI\n1 NOTE @A@\n2 SOUR @S1@\n1 SEX M\n1 NOTE @X@\n1 NOTE @B@\n1 CHAN";
                $new    = StoryNote::reorder($record, ['B', 'A']);
                $check($new === "0 @I1@ INDI\n1 NOTE @B@\n1 SEX M\n1 NOTE @X@\n1 NOTE @A@\n2 SOUR @S1@\n1 CHAN", 'unexpected result: ' . $new);
                $a = $service->save('', 'A', '', [], '', ['I1']);
                $b = $service->save('', 'B', '', [], '', ['I1']);
                $service->reorder('I1', [$b, $a]);
                $check($service->storyLinks('I1') === [$b, $a], 'not reordered');
                break;
            case 'order_invalid':
                $a = $service->save('', 'A', '', [], '', ['I1']);
                $b = $service->save('', 'B', '', [], '', ['I1']);
                foreach ([[$a], [$a, $a], [$a, 'N999'], [$a, $b, 'N999']] as $order) {
                    $check(self::throws(static function () use ($service, $order): void {
                        $service->reorder('I1', $order);
                    }), 'accepted: ' . implode(',', $order));
                }
                $check($fake->linkedNotes('I1') === [$a, $b], 'record changed');
                break;
            case 'migrate':
                $fake->addLegacy(1, 'I1', 'Uno', '<p>texto</p>', ['es']);
                $fake->addLegacy(2, 'I1', 'Dos', 'otro');
                $result = $service->migrate([1], 'privacy');
                $check($result['created'] === 1 && count($fake->notes) === 1, 'wrong count');
                $data = StoryNote::parse((string) reset($fake->notes));
                $check($data['title'] === 'Uno' && $data['text'] === 'texto' && $data['languages'] === ['es'] && $data['restriction'] === 'privacy', 'data lost');
                $check($fake->legacy[1]['body'] === '<p>texto</p>', 'original changed');
                break;
            case 'migrate_twice':
                $fake->addLegacy(1, 'I1', 'Uno', 'a');
                $fake->addLegacy(2, 'I1', 'Dos', 'b');
                $service->migrate([1, 2], '');
                $fake->links = [];
                $result = $service->migrate([1, 2], '');
                $check($result['existing'] === 2 && $result['created'] === 0 && count($fake->notes) === 2, 'duplicated');
                $check(count($fake->linkedNotes('I1')) === 2, 'links not repaired');
                break;
            case 'migrate_skip':
                $fake->addLegacy(1, 'I999', 'Uno', 'a');
                $fake->addLegacy(2, 'I1', '', '<p> </p>');
                $check($service->migrate([1, 2], '')['skipped'] === [1, 2] && $fake->notes === [], 'not skipped');
                break;
        }
    }
}
