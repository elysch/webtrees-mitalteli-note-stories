<?php

declare(strict_types=1);

namespace Mitalteli\Webtrees\Module\SharedNoteStories;

use InvalidArgumentException;

final class StoryService
{
    /** @var RecordGateway */
    private $gateway;

    public function __construct(RecordGateway $gateway)
    {
        $this->gateway = $gateway;
    }

    /**
     * Create or update a story and link it.
     *
     * @param array<int,mixed>  $languages
     * @param array<int,string> $add    XREFs of individuals/families to link
     * @param array<int,string> $remove XREFs to unlink
     */
    public function save(string $note_xref, string $title, string $text, array $languages, string $restriction, array $add, array $remove = []): string
    {
        // Validate everything before writing anything.
        foreach ($add as $xref) {
            if ($this->gateway->targetType($xref) === null) {
                throw new InvalidArgumentException('Unknown individual or family: ' . $xref);
            }
        }

        if (StoryNote::cleanTitle($title) === '') {
            throw new InvalidArgumentException('A story needs a title');
        }

        if ($note_xref === '') {
            $note_xref = $this->gateway->createNote(StoryNote::build('', $title, $text, $languages, $restriction));
            $tag       = 'NOTE';
        } else {
            $old = $this->gateway->noteGedcom($note_xref);

            if ($old === null) {
                throw new InvalidArgumentException('Unknown note: ' . $note_xref);
            }

            $this->gateway->updateNote($note_xref, StoryNote::build($old, $title, $text, $languages, $restriction));
            $tag = StoryNote::parse($old)['type'];
        }

        foreach ($add as $xref) {
            $this->linkOnce($xref, $note_xref, $tag);
        }

        foreach ($remove as $xref) {
            if ($this->gateway->targetType($xref) !== null) {
                $this->gateway->unlink($xref, $note_xref);
            }
        }

        return $note_xref;
    }

    /**
     * The stories of an individual or family, in the order in which they are shown.
     *
     * @return array<int,string>
     */
    public function storyLinks(string $xref): array
    {
        $stories = [];

        foreach (StoryNote::linkOrder((string) $this->gateway->recordGedcom($xref)) as $note_xref) {
            if (StoryNote::isStory((string) $this->gateway->noteGedcom($note_xref))) {
                $stories[] = $note_xref;
            }
        }

        return $stories;
    }

    /**
     * The new order must hold exactly the stories that the record has now.
     *
     * @param array<int,string> $order
     */
    public function reorder(string $xref, array $order): void
    {
        $current  = $this->storyLinks($xref);
        $expected = $current;
        $given    = $order;
        sort($expected, SORT_STRING);
        sort($given, SORT_STRING);

        if ($this->gateway->targetType($xref) === null || $given !== $expected) {
            throw new InvalidArgumentException('The stories of this record have changed. Reload the page.');
        }

        if ($order !== $current) {
            $this->gateway->updateRecord($xref, StoryNote::reorder((string) $this->gateway->recordGedcom($xref), $order));
        }
    }

    public function removeStory(string $note_xref): bool
    {
        $old = $this->gateway->noteGedcom($note_xref);

        if ($old === null || !StoryNote::isStory($old)) {
            return false;
        }

        $this->gateway->updateNote($note_xref, StoryNote::unmark($old));

        return true;
    }

    /**
     * Copy stories of the core module to shared notes. The originals are never changed or deleted.
     * Running it twice does not create duplicates.
     *
     * @param array<int,int> $block_ids
     *
     * @return array{created:int,existing:int,skipped:array<int,int>}
     */
    public function migrate(array $block_ids, string $restriction, string $default_title = 'Story'): array
    {
        $result = ['created' => 0, 'existing' => 0, 'skipped' => []];

        foreach ($this->gateway->legacyStories() as $story) {
            if (!in_array($story['block_id'], $block_ids, true)) {
                continue;
            }

            $note_xref = $story['note_xref'];
            $gedcom    = $note_xref === '' ? null : $this->gateway->noteGedcom($note_xref);
            $type      = $this->gateway->targetType($story['xref']);

            if ($gedcom !== null) {
                // Already migrated: only repair a missing link.
                if ($type !== null && StoryNote::isStory($gedcom)) {
                    $this->linkOnce($story['xref'], $note_xref, StoryNote::parse($gedcom)['type']);
                }
                $result['existing']++;
                continue;
            }

            $text = HtmlToMarkdown::convert($story['body']);

            if ($type === null || (StoryNote::cleanTitle($story['title']) === '' && $text === '')) {
                $result['skipped'][] = $story['block_id'];
                continue;
            }

            $title     = StoryNote::cleanTitle($story['title']) === '' ? $default_title : $story['title'];
            $note_xref = $this->gateway->createNote(StoryNote::build('', $title, $text, $story['languages'], $restriction));
            // Remember it before linking, so a failure cannot produce a second copy.
            $this->gateway->markMigrated($story['block_id'], $note_xref);
            $this->linkOnce($story['xref'], $note_xref, 'NOTE');
            $result['created']++;
        }

        return $result;
    }

    private function linkOnce(string $xref, string $note_xref, string $tag): void
    {
        if (!in_array($note_xref, $this->gateway->linkedNotes($xref), true)) {
            $this->gateway->link($xref, $note_xref, $tag);
        }
    }
}
