<?php

declare(strict_types=1);

namespace Mitalteli\Webtrees\Module\SharedNoteStories;

use Closure;
use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\GedcomRecord;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tree;

final class WebtreesGateway implements RecordGateway
{
    public const CORE_MODULE = 'stories';

    private const BLOCK_SETTING = 'mitalteli_note_xref';

    private const FAMILY_SETTING = 'mitalteli_family';

    /** @var Tree */
    private $tree;

    /** @var Closure fn(int $block_id, string $name): string */
    private $get_setting;

    /** @var Closure fn(int $block_id, string $name, string $value): void */
    private $set_setting;

    public function __construct(Tree $tree, Closure $get_setting, Closure $set_setting)
    {
        $this->tree        = $tree;
        $this->get_setting = $get_setting;
        $this->set_setting = $set_setting;
    }

    public function record(string $xref): ?GedcomRecord
    {
        if (preg_match('/^[A-Za-z0-9:_.-]{1,20}$/D', $xref) !== 1) {
            return null;
        }

        $record = Registry::gedcomRecordFactory()->make($xref, $this->tree);

        return $record === null || $record->isPendingDeletion() ? null : $record;
    }

    public function noteGedcom(string $xref): ?string
    {
        $gedcom = (string) $this->recordGedcom($xref);

        return preg_match('/^0 @[^@]+@ S?NOTE/', $gedcom) === 1 ? $gedcom : null;
    }

    /**
     * Like webtrees: only editors see a change that still waits for approval.
     * Visitors can only be given notes: the order of their records comes from facts().
     */
    public function recordGedcom(string $xref): ?string
    {
        $record = $this->record($xref);

        if ($record === null) {
            return null;
        }

        // Do not trust gedcom() here: webtrees 2.0 returns the pending text to everybody.
        if (!Auth::isEditor($this->tree)) {
            $accepted = Compat::rows('other', ['o_file' => $this->tree->id(), 'o_id' => $record->xref()]);

            return $accepted === [] ? '' : (string) $accepted[0]->o_gedcom;
        }

        $pending = Compat::rows('change', ['gedcom_id' => $this->tree->id(), 'xref' => $record->xref(), 'status' => 'pending'], 'change_id');

        return $pending === [] ? $record->gedcom() : (string) end($pending)->new_gedcom;
    }

    public function createNote(string $gedcom): string
    {
        return $this->tree->createRecord($gedcom)->xref();
    }

    public function updateNote(string $xref, string $gedcom): void
    {
        $this->record($xref)->updateRecord($gedcom, true);
    }

    public function updateRecord(string $xref, string $gedcom): void
    {
        $this->record($xref)->updateRecord($gedcom, true);
    }

    public function targetType(string $xref): ?string
    {
        $record = $this->record($xref);

        if ($record instanceof Individual) {
            return 'INDI';
        }

        return $record instanceof Family ? 'FAM' : null;
    }

    public function linkedNotes(string $xref): array
    {
        $record = $this->record($xref);
        $notes  = [];

        if ($record !== null) {
            foreach ($record->facts(['NOTE', 'SNOTE'], false, null, true) as $fact) {
                $notes[] = trim($fact->value(), '@');
            }
        }

        return $notes;
    }

    public function link(string $xref, string $note_xref, string $tag): void
    {
        $this->record($xref)->createFact('1 ' . ($tag === 'SNOTE' ? 'SNOTE' : 'NOTE') . ' @' . $note_xref . '@', true);
    }

    public function unlink(string $xref, string $note_xref): void
    {
        $record = $this->record($xref);

        foreach ($record->facts(['NOTE', 'SNOTE'], false, null, true) as $fact) {
            if ($fact->value() === '@' . $note_xref . '@') {
                $record->deleteFact($fact->id(), true);
                break;
            }
        }
    }

    public function legacyStories(): array
    {
        $stories = [];
        $where   = ['module_name' => self::CORE_MODULE, 'gedcom_id' => $this->tree->id()];

        foreach (Compat::rows('block', $where, 'block_id') as $row) {
            $id        = (int) $row->block_id;
            $stories[] = [
                'block_id'  => $id,
                'xref'      => (string) $row->xref,
                'title'     => ($this->get_setting)($id, 'title'),
                'body'      => ($this->get_setting)($id, 'story_body'),
                'languages' => StoryNote::languages(explode(',', ($this->get_setting)($id, 'languages'))),
                'note_xref' => ($this->get_setting)($id, self::BLOCK_SETTING),
                'family'    => ($this->get_setting)($id, self::FAMILY_SETTING),
            ];
        }

        return $stories;
    }

    public function markMigrated(int $block_id, string $note_xref): void
    {
        ($this->set_setting)($block_id, self::BLOCK_SETTING, $note_xref);
    }

    public function saveLegacy(int $block_id, string $xref, string $title, string $body, array $languages, string $note_xref, string $family): void
    {
        if ($block_id === 0) {
            $block_id = Compat::insert('block', [
                'gedcom_id'   => $this->tree->id(),
                'xref'        => $xref,
                'module_name' => self::CORE_MODULE,
                'block_order' => 0,
            ], 'block_id');
        }

        ($this->set_setting)($block_id, 'title', $title);
        ($this->set_setting)($block_id, 'story_body', $body);
        ($this->set_setting)($block_id, 'languages', implode(',', $languages));
        ($this->set_setting)($block_id, self::BLOCK_SETTING, $note_xref);

        if ($family !== '') {
            ($this->set_setting)($block_id, self::FAMILY_SETTING, $family);
        }
    }

    public function spouses(string $xref): array
    {
        $record  = $this->record($xref);
        $spouses = [];

        if ($record instanceof Family) {
            foreach ($record->spouses() as $spouse) {
                $spouses[] = $spouse->xref();
            }
        }

        return $spouses;
    }

    public function html(string $markdown): string
    {
        return Compat::markdown($markdown, $this->tree);
    }

    /**
     * Every story of the tree and where it is shown. For the administrator only: no privacy filter.
     *
     * @return array<string,array{story:array,pending:bool,links:array<int,string>}>
     */
    public function allStories(): array
    {
        $gedcoms = [];
        $pending = [];
        $changed = [];

        foreach (['NOTE', 'SNOTE'] as $type) {
            foreach (Compat::rows('other', ['o_file' => $this->tree->id(), 'o_type' => $type], 'o_id') as $row) {
                $gedcoms[(string) $row->o_id] = (string) $row->o_gedcom;
            }
        }

        foreach (Compat::rows('change', ['gedcom_id' => $this->tree->id(), 'status' => 'pending'], 'change_id') as $row) {
            $changed[(string) $row->xref] = (string) $row->new_gedcom;
        }

        foreach ($changed as $xref => $gedcom) {
            if (preg_match('/^0 @[^@]+@ S?NOTE/', $gedcom) === 1) {
                $gedcoms[$xref] = $gedcom;
                $pending[$xref] = true;
            } elseif ($gedcom === '') {
                unset($gedcoms[$xref]);
            }
        }

        $stories = [];

        foreach ($gedcoms as $xref => $gedcom) {
            if (StoryNote::isStory($gedcom)) {
                $stories[(string) $xref] = ['story' => StoryNote::parse($gedcom), 'pending' => isset($pending[$xref]), 'links' => []];
            }
        }

        $candidates = [];

        foreach (['NOTE', 'SNOTE'] as $type) {
            foreach (Compat::rows('link', ['l_file' => $this->tree->id(), 'l_type' => $type]) as $row) {
                if (isset($stories[(string) $row->l_to])) {
                    $candidates[(string) $row->l_from][] = (string) $row->l_to;
                }
            }
        }

        foreach ($changed as $from => $gedcom) {
            if (preg_match_all('/\n1 S?NOTE @([^@]+)@/', $gedcom, $matches) > 0) {
                $candidates[(string) $from] = array_merge($candidates[(string) $from] ?? [], $matches[1]);
            }
        }

        foreach ($candidates as $from => $notes) {
            $from = (string) $from;

            if ($this->targetType($from) !== null) {
                foreach (array_intersect(array_unique($notes), $this->linkedNotes($from)) as $note) {
                    if (isset($stories[$note])) {
                        $stories[$note]['links'][] = $from;
                    }
                }
            }
        }

        return $stories;
    }
}
