<?php

declare(strict_types=1);

namespace Mitalteli\Webtrees\Module\SharedNoteStories;

/**
 * Everything the story logic needs from a family tree. The self-tests use an in-memory version.
 */
interface RecordGateway
{
    /** GEDCOM of a shared note (including pending changes), or null if there is no such note. */
    public function noteGedcom(string $xref): ?string;

    /** Current GEDCOM of an individual or family (for editors, including pending changes). */
    public function recordGedcom(string $xref): ?string;

    public function updateRecord(string $xref, string $gedcom): void;

    /** @return string The XREF of the new record. */
    public function createNote(string $gedcom): string;

    public function updateNote(string $xref, string $gedcom): void;

    /** 'INDI', 'FAM' or null. */
    public function targetType(string $xref): ?string;

    /** @return array<int,string> XREFs of the notes linked at level 1 of an individual or family. */
    public function linkedNotes(string $xref): array;

    public function link(string $xref, string $note_xref, string $tag): void;

    public function unlink(string $xref, string $note_xref): void;

    /**
     * Stories of the core module.
     *
     * @return array<int,array{block_id:int,xref:string,title:string,body:string,languages:array<int,string>,note_xref:string}>
     */
    public function legacyStories(): array;

    public function markMigrated(int $block_id, string $note_xref): void;
}
