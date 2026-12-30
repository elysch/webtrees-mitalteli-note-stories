<?php

declare(strict_types=1);

namespace Mitalteli\Webtrees\Module\SharedNoteStories;

/**
 * In-memory family tree for the unit tests.
 */
final class FakeGateway implements RecordGateway
{
    /** @var array<string,string> */
    public $notes = [];

    /** @var array<string,array<int,string>> */
    public $links = [];

    /** @var array<int,array> */
    public $legacy = [];

    private $targets = ['I1' => 'INDI', 'I2' => 'INDI', 'F1' => 'FAM'];

    public function addLegacy(int $id, string $xref, string $title, string $body, array $languages = []): void
    {
        $this->legacy[$id] = ['block_id' => $id, 'xref' => $xref, 'title' => $title, 'body' => $body, 'languages' => $languages, 'note_xref' => '', 'family' => ''];
    }

    public function noteGedcom(string $xref): ?string
    {
        return $this->notes[$xref] ?? null;
    }

    public function recordGedcom(string $xref): ?string
    {
        if (!isset($this->targets[$xref])) {
            return null;
        }

        $gedcom = '0 @' . $xref . '@ ' . $this->targets[$xref];

        foreach ($this->linkedNotes($xref) as $note_xref) {
            $gedcom .= "\n1 NOTE @" . $note_xref . '@';
        }

        return $gedcom;
    }

    public function updateRecord(string $xref, string $gedcom): void
    {
        $this->links[$xref] = StoryNote::linkOrder($gedcom);
    }

    public function createNote(string $gedcom): string
    {
        $xref               = 'N' . (count($this->notes) + 1);
        $this->notes[$xref] = str_replace('@@', '@' . $xref . '@', $gedcom);

        return $xref;
    }

    public function updateNote(string $xref, string $gedcom): void
    {
        $this->notes[$xref] = $gedcom;
    }

    public function targetType(string $xref): ?string
    {
        return $this->targets[$xref] ?? null;
    }

    public function linkedNotes(string $xref): array
    {
        return $this->links[$xref] ?? [];
    }

    public function link(string $xref, string $note_xref, string $tag): void
    {
        $this->links[$xref][] = $note_xref;
    }

    public function unlink(string $xref, string $note_xref): void
    {
        $this->links[$xref] = array_values(array_diff($this->linkedNotes($xref), [$note_xref]));
    }

    public function legacyStories(): array
    {
        return array_values($this->legacy);
    }

    public function saveLegacy(int $block_id, string $xref, string $title, string $body, array $languages, string $note_xref, string $family): void
    {
        $block_id = $block_id === 0 ? count($this->legacy) + 1 : $block_id;

        $this->legacy[$block_id] = ['block_id' => $block_id, 'xref' => $xref, 'title' => $title, 'body' => $body, 'languages' => $languages, 'note_xref' => $note_xref, 'family' => $family];
    }

    public function spouses(string $xref): array
    {
        return $xref === 'F1' ? ['I1', 'I2'] : [];
    }

    public function html(string $markdown): string
    {
        return '<p>' . htmlspecialchars($markdown) . '</p>';
    }

    public function markMigrated(int $block_id, string $note_xref): void
    {
        $this->legacy[$block_id]['note_xref'] = $note_xref;
    }
}
