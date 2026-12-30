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
     * "family" is set on the copies of a family story that were given to a spouse.
     *
     * @return array<int,array{block_id:int,xref:string,title:string,body:string,languages:array<int,string>,note_xref:string,family:string}>
     */
    public function legacyStories(): array;

    public function markMigrated(int $block_id, string $note_xref): void;

    /**
     * Create (block_id 0) or overwrite a story of the core module.
     *
     * @param array<int,string> $languages
     */
    public function saveLegacy(int $block_id, string $xref, string $title, string $body, array $languages, string $note_xref, string $family): void;

    /** @return array<int,string> XREFs of the spouses of a family. */
    public function spouses(string $xref): array;

    /** Markdown to the safe HTML that the core module stores. */
    public function html(string $markdown): string;
}
