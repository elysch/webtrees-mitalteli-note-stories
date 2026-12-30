<?php

declare(strict_types=1);

namespace Mitalteli\Webtrees\Module\SharedNoteStories;

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Elements\CustomElement;
use Fisharebest\Webtrees\Fact;
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\FlashMessages;
use Fisharebest\Webtrees\GedcomRecord;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Module\AbstractModule;
use Fisharebest\Webtrees\Module\ModuleConfigInterface;
use Fisharebest\Webtrees\Module\ModuleConfigTrait;
use Fisharebest\Webtrees\Module\ModuleCustomInterface;
use Fisharebest\Webtrees\Module\ModuleCustomTrait;
use Fisharebest\Webtrees\Module\ModuleGlobalInterface;
use Fisharebest\Webtrees\Module\ModuleGlobalTrait;
use Fisharebest\Webtrees\Module\ModuleTabInterface;
use Fisharebest\Webtrees\Module\ModuleTabTrait;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\View;
use Fisharebest\Webtrees\Webtrees;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/*
 * The default access level is inherited on purpose: the property has a different type in 2.0, 2.1/2.2 and 2.3.
 * Privacy of each story is the privacy of its shared note.
 */
class SharedNoteStoriesModule extends AbstractModule implements ModuleConfigInterface, ModuleCustomInterface, ModuleGlobalInterface, ModuleTabInterface
{
    use ModuleConfigTrait;
    use ModuleCustomTrait;
    use ModuleGlobalTrait;
    use ModuleTabTrait;

    public const AUTHOR = 'elysch';
    public const VERSION = '1.0.0';
    public const GITHUB_REPO = 'webtrees-mitalteli-note-stories';
    public const AUTHOR_WEBSITE = 'https://github.com/elysch/webtrees-mitalteli-note-stories/';
    public const CUSTOM_SUPPORT_URL = self::AUTHOR_WEBSITE . 'issues';

    /** English name of the module, the key of its translations. */
    private const TITLE = 'Stories (shared notes)';

    /**
     * Sorts the module next to the author's other modules in the module list.
     *
     * The module title is the name of the module. Every place that translates it (title(), the module
     * list, the control panel...) gets the sorting prefix from customTranslations(), in every language
     * (also when the language has no translation of it and the English text is used).
     * This constant and customTranslations() are the only places that define the title structure.
     */
    private const TITLE_PREFIX = "\u{26EE} "; # ⛮

    public const minimumWebtreesVersion = '2.0.0';
    public const maximumWebtreesVersion = 'undefined'; // no upper limit yet, but we should set one if we start using features that require a minimum version

    /** @var self|null The overridden views need the module. */
    private static $instance;

    public static function instance(): ?self
    {
        return self::$instance;
    }

    public function title(): string
    {
        return I18N::translate(self::TITLE);
    }

    public function description(): string
    {
        return I18N::translate('Add narrative stories to individuals and families, stored as shared notes in the GEDCOM.');
    }

    public function customModuleAuthorName(): string
    {
        return self::AUTHOR;
    }

    public function customModuleVersion(): string
    {
        return self::VERSION;
    }

    public function customModuleLatestVersionUrl(): string
    {
        return 'https://raw.githubusercontent.com/' . self::AUTHOR . '/' . self::GITHUB_REPO . '/main/latest-version.txt';
    }

    public function customModuleSupportUrl(): string
    {
        return self::AUTHOR_WEBSITE;
    }

    public function resourcesFolder(): string
    {
        return dirname(__DIR__) . '/resources/';
    }

    public function customTranslations(string $language): array
    {
        $file = $this->resourcesFolder() . 'lang/' . basename(substr($language, 0, 2)) . '.php';

        $translations = is_file($file) ? require $file : [];

        $translations[self::TITLE] = self::TITLE_PREFIX . ($translations[self::TITLE] ?? self::TITLE);

        return $translations;
    }

    /** Tabs just say "Stories" (translated by webtrees), without the prefix and the storage detail of title(). */
    public function tabTitle(): string
    {
        return I18N::translate('Stories');
    }

    public function defaultTabOrder(): int
    {
        return 9;
    }

    public function boot(): void
    {
        View::registerNamespace($this->name(), $this->resourcesFolder() . 'views/');
        self::$instance = $this;
        $this->overrideViews();

        // Give our custom tags a label on the pages of the notes.
        $factory  = Registry::elementFactory();
        $elements = [];

        foreach (['NOTE', 'SNOTE'] as $type) {
            $elements[$type . ':' . StoryNote::TAG]            = new CustomElement(I18N::translate('Story'));
            $elements[$type . ':' . StoryNote::TAG . ':_LANG'] = new CustomElement(I18N::translate('Story languages'));
        }

        if (method_exists($factory, 'registerTags')) {
            $factory->registerTags($elements);
        } else {
            $factory->register($elements);
        }
    }

    /**
     * Module title for the messages shown BEFORE the module exists (see isWebtreesVersionAcceptable()).
     * customTranslations() is not available yet, so the prefix is added by hand, from the same constant.
     */
    private static function untranslatedDisplayTitle(): string
    {
        return self::TITLE_PREFIX . self::TITLE;
    }

    /**
     * Check if the current Webtrees version is acceptable for this module.
     * returns true if compatible.
     * Die() with an error message if not compatible.
     * 
     * @return bool
     */
    public static function isWebtreesVersionAcceptable(): bool
    {

        //webtrees major version switch
        if (defined("WT_VERSION")) {
            $webtreesVersion = WT_VERSION;
        } else {
            $webtreesVersion = Webtrees::VERSION;
        }

        if (! (version_compare($webtreesVersion, SELF::minimumWebtreesVersion, '>=')
            && ((SELF::maximumWebtreesVersion === 'undefined') ||
                version_compare($webtreesVersion, SELF::maximumWebtreesVersion, '<='))
        )) {
            #return false;
            if (SELF::maximumWebtreesVersion === 'undefined') {
                // Not possible to use I18N::translate because the module is not yet created. 
                // So we hardcode the English message here.
                $message = sprintf('The %1$s version of the “%2$s” module is not compatible with the ' .
                                   'installed Webtrees (see the README.md file). Supported Webtrees ' .
                                   'versions are %3$s and above. ' . 
                                   '&#8680; To disable this module, rename the module directory to ' .
                                   'contain a period (.). &#8678;',
                                   SELF::VERSION, self::untranslatedDisplayTitle(), 
                                   SELF::minimumWebtreesVersion);
                FlashMessages::addMessage($message, 'danger');
                return false;
            } else {
                // The module is not yet created, so its customTranslations() are not loaded;
                // only the core translations (if any) apply to this message.
                $message = I18N::translate('The %1$s version of the “%2$s” module is not compatible ' . 
                                   'with the installed Webtrees (see the README.md file). Supported ' . 
                                   'Webtrees versions are between %3$s and %4$s. ' .
                                   '&#8680; To disable this module, rename the module directory to ' .
                                   'contain a period (.). &#8678;',
                                   SELF::VERSION, self::untranslatedDisplayTitle(), 
                                   SELF::minimumWebtreesVersion, SELF::maximumWebtreesVersion);
                FlashMessages::addMessage($message, 'danger');
                return false;
            }
        }

        return true;
    }

    // ------------------------------------------------------------------------------------------------ Tabs

    /**
     * The stories of one individual or family that the current user may see.
     *
     * @return array<int,array{xref:string,title:string,html:string}>
     */
    private function storiesFor(GedcomRecord $record): array
    {
        $stories = [];

        // facts() and canShow() apply the privacy rules of webtrees.
        foreach ($record->facts(['NOTE', 'SNOTE'], false, null, true) as $fact) {
            $note = Registry::gedcomRecordFactory()->make(trim($fact->value(), '@'), $record->tree());

            if ($note === null || $note->isPendingDeletion() || !$note->canShow()) {
                continue;
            }

            $gedcom = $this->gateway($record->tree())->noteGedcom($note->xref());

            if ($gedcom === null || !StoryNote::isStory($gedcom)) {
                continue;
            }

            $story = StoryNote::parse($gedcom);

            if (StoryNote::matchesLanguage($story['languages'], I18N::languageTag())) {
                $stories[$note->xref()] = [
                    'xref'  => $note->xref(),
                    'title' => $story['title'],
                    'html'  => Compat::markdown($story['text'], $record->tree()),
                ];
            }
        }

        // facts() keeps the accepted order while a change is pending, so editors need the new one.
        if (Auth::isEditor($record->tree())) {
            $order = array_flip(StoryNote::linkOrder((string) $this->gateway($record->tree())->recordGedcom($record->xref())));
            uksort($stories, static function ($x, $y) use ($order): int {
                return ($order[$x] ?? PHP_INT_MAX) <=> ($order[$y] ?? PHP_INT_MAX);
            });
        }

        return array_values($stories);
    }

    /** @return array<int,array{record:GedcomRecord,stories:array}> The person first, then his/her families. */
    private function groupsFor(Individual $individual): array
    {
        $records = [$individual];

        foreach ($individual->spouseFamilies() as $family) {
            $records[] = $family;
        }

        $groups = [];

        foreach ($records as $record) {
            $stories = $this->storiesFor($record);

            if ($stories !== []) {
                $groups[] = [
                    'record'    => $record,
                    'stories'   => $stories,
                    'order_url' => $this->orderUrl($record, $individual->url()),
                ];
            }
        }

        return $groups;
    }

    public function getTabContent(Individual $individual): string
    {
        return view($this->name() . '::tab', [
            'groups'   => $this->groupsFor($individual),
            'record'   => $individual,
            'add_url'  => Auth::isAdmin() ? $this->editUrl($individual->tree(), '', $individual->xref(), $individual->url()) : '',
            'edit_url' => Auth::isAdmin() ? $this->editUrl($individual->tree(), '__NOTE__', '', $individual->url()) : '',
        ]);
    }

    public function hasTabContent(Individual $individual): bool
    {
        return Auth::isAdmin() || $this->groupsFor($individual) !== [];
    }

    public function isGrayedOut(Individual $individual): bool
    {
        return $this->groupsFor($individual) === [];
    }

    public function canLoadAjax(): bool
    {
        return false;
    }

    // ------------------------------------------------------------------------------------------------ Lists of facts
    // There, a story shows only its title, which leads to the stories.

    private function overrideViews(): void
    {
        if (version_compare(Webtrees::VERSION, '2.1.0-dev', '>=')) {
            View::registerCustomView('::fact', $this->name() . '::override/fact');
        } else {
            // webtrees 2.0 prints facts from PHP, so we wrap the views that contain them.
            View::registerCustomView('::modules/personal_facts/tab', $this->name() . '::override/facts-tab-20');
            View::registerCustomView('::modules/notes/tab', $this->name() . '::override/notes-tab-20');
            View::registerCustomView('::family-page', $this->name() . '::override/family-page-20');
        }
    }

    /**
     * The short table row for a story, or null to let webtrees show the fact as usual.
     */
    public function storyRow(Fact $fact, GedcomRecord $page): ?string
    {
        $parent = $fact->record();

        if (!StoryNote::isNoteLinkTag($fact->tag()) || $fact->isPendingDeletion()) {
            return null;
        }

        if (!($parent instanceof Individual || $parent instanceof Family) || !($page instanceof Individual || $page instanceof Family)) {
            return null;
        }

        // Do not send people to a tab that they may not see.
        try {
            Auth::checkComponentAccess($this, ModuleTabInterface::class, $page->tree(), Auth::user());
        } catch (Throwable $exception) {
            return null;
        }

        $note = Registry::gedcomRecordFactory()->make(trim($fact->value(), '@'), $page->tree());

        if ($note === null || $note->isPendingDeletion() || !$note->canShow()) {
            return null;
        }

        $gedcom = (string) $this->gateway($page->tree())->noteGedcom($note->xref());

        if (!StoryNote::isStory($gedcom)) {
            return null;
        }

        $story = StoryNote::parse($gedcom);

        // A story for other languages is not in the tab.
        if (!StoryNote::matchesLanguage($story['languages'], I18N::languageTag())) {
            return null;
        }

        // The tab of an individual only has the families where he/she is a spouse.
        if ($page instanceof Individual && $parent !== $page) {
            $spouse_family = false;

            foreach ($page->spouseFamilies() as $family) {
                $spouse_family = $spouse_family || $family->xref() === $parent->xref();
            }

            if (!$spouse_family) {
                $page = $parent;
            }
        }

        $family = $page instanceof Family;

        return view($this->name() . '::story-fact', [
            'fact'  => $fact,
            'page'  => $page,
            'title' => $story['title'] === '' ? I18N::translate('Story') : $story['title'],
            'url'   => StoryNote::storiesUrl($page->url(), $family, $this->name()),
            'where' => $family ? 'family' : 'tab',
        ]);
    }

    /**
     * webtrees 2.0: take the stories out of the list of facts, and append their short rows to its table.
     *
     * @param array<string,mixed> $data The data of the original view.
     */
    public function wrapLegacyView(string $view, array $data): string
    {
        $page = $data['individual'] ?? $data['record'];
        $rows = '';

        $data['facts'] = $data['facts']->filter(function (Fact $fact) use ($page, &$rows): bool {
            $row = $this->storyRow($fact, $page);
            $rows .= (string) $row;

            return $row === null;
        });

        $html = view($view, $data);

        if ($rows === '') {
            return $html;
        }

        if ($data['facts']->isEmpty()) {
            // Remove the "there are no facts/notes" row.
            foreach (['There are no notes for this individual.', 'There are no facts for this individual.', 'No facts exist for this family.'] as $text) {
                $html = (string) preg_replace('/<tr>\s*<td colspan="2">\s*' . preg_quote(I18N::translate($text), '/') . '\s*<\/td>\s*<\/tr>/u', '', $html);
            }
        }

        $end = strrpos($html, '</table>');

        return $end === false ? $html : substr_replace($html, $rows, $end, 0);
    }

    // ------------------------------------------------------------------------------------------------ Family pages

    public function headContent(): string
    {
        return '';
    }

    /**
     * webtrees has no tabs on the family page, so a script adds one there.
     */
    public function bodyContent(): string
    {
        $url = Compat::route(['module' => $this->name(), 'action' => 'FamilyStories', 'tree' => '__TREE__', 'xref' => '__XREF__']);

        return view($this->name() . '::family-loader', ['url' => $url]) . view($this->name() . '::story-links', ['module' => $this->name()]);
    }

    public function getFamilyStoriesAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree = $this->tree($request);
        $xref = $request->getQueryParams()['xref'] ?? '';
        $user = Auth::user();

        // The same access rule as for the tab of an individual.
        Auth::checkComponentAccess($this, ModuleTabInterface::class, $tree, $user);

        $record = is_string($xref) ? $this->gateway($tree)->record($xref) : null;
        $family = Auth::checkFamilyAccess($record instanceof Family ? $record : null);

        $stories = $this->storiesFor($family);

        if ($stories === [] && !Auth::isAdmin()) {
            return response('');
        }

        return response(view($this->name() . '::family', [
            'stories'   => $stories,
            'order_url' => $this->orderUrl($family, $family->url()),
            'title'    => I18N::translate('Stories'),
            'add_url'  => Auth::isAdmin() ? $this->editUrl($tree, '', $family->xref(), $family->url()) : '',
            'edit_url' => Auth::isAdmin() ? $this->editUrl($tree, '__NOTE__', '', $family->url()) : '',
        ]));
    }

    // ------------------------------------------------------------------------------------------------ Administration
    // webtrees only lets administrators run actions with "Admin" in the name, and checks CSRF tokens on every POST.

    public function getAdminAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->layout = 'layouts/administration';
        $trees        = Compat::make(TreeService::class)->all();
        $name         = $request->getQueryParams()['tree_name'] ?? '';
        $tree         = null;

        foreach ($trees as $candidate) {
            if ($tree === null || $candidate->name() === $name) {
                $tree = $candidate;
            }
        }

        $core = Compat::make(ModuleService::class)->findByName(WebtreesGateway::CORE_MODULE, true);
        $data = [
            'title'       => $this->title(),
            'module'      => $this->name(),
            'trees'       => $trees,
            'tree'        => $tree,
            'stories'     => [],
            'records'     => [],
            'order_urls'  => [],
            'legacy'      => [],
            'copied'      => [],
            'core_found'  => $core !== null,
            'core_on'     => $core !== null && $core->isEnabled(),
            'is_admin'    => Auth::isAdmin(),
        ];

        if ($tree instanceof Tree) {
            $gateway         = $this->gateway($tree);
            $data['stories'] = $gateway->allStories();

            foreach ($data['stories'] as $story) {
                foreach ($story['links'] as $xref) {
                    $data['records'][$xref]    = $gateway->record($xref);
                    $data['order_urls'][$xref] = $this->orderUrl($data['records'][$xref], $this->adminUrl($tree));
                }
            }

            foreach ($gateway->legacyStories() as $legacy) {
                $legacy['record']   = $gateway->record($legacy['xref']);
                $legacy['migrated'] = $legacy['note_xref'] !== '' && $gateway->noteGedcom($legacy['note_xref']) !== null;
                $data['legacy'][]   = $legacy;

                if ($legacy['note_xref'] !== '') {
                    $data['copied'][$legacy['note_xref']] = true;
                }
            }
        }

        $data['breadcrumbs'] = $this->breadcrumbs();

        return $this->viewResponse($this->name() . '::admin/settings', $data);
    }

    public function postAdminCoreAction(ServerRequestInterface $request): ResponseInterface
    {
        $enable = isset($this->body($request)['status-stories']);

        Compat::update('module', ['module_name' => WebtreesGateway::CORE_MODULE], ['status' => $enable ? 'enabled' : 'disabled']);

        $title = I18N::translate('Stories') . ' (webtrees)';
        FlashMessages::addMessage($enable ? I18N::translate('The module “%s” has been enabled.', e($title)) : I18N::translate('The module “%s” has been disabled.', e($title)), 'success');

        return redirect($this->adminUrl());
    }

    public function postAdminMigrateAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree        = $this->tree($request);
        $body        = $this->body($request);
        $ids         = array_map('intval', array_filter((array) ($body['block_id'] ?? []), 'is_numeric'));
        $restriction = (string) ($body['restriction'] ?? 'privacy');
        $restriction = in_array($restriction, StoryNote::RESTRICTIONS, true) ? $restriction : 'privacy';
        $result      = (new StoryService($this->gateway($tree)))->migrate($ids, $restriction, I18N::translate('Story'));

        FlashMessages::addMessage(I18N::translate('Migration: %1$s created, %2$s already migrated, %3$s skipped.', (string) $result['created'], (string) $result['existing'], (string) count($result['skipped'])), 'success');

        return redirect($this->adminUrl($tree));
    }

    public function postAdminExportAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree     = $this->tree($request);
        $body     = $this->body($request);
        $notes    = array_map('strval', (array) ($body['export'] ?? []));
        $gateway  = $this->gateway($tree);
        $selected = [];

        // Only real stories and their real links, whatever was posted.
        foreach ($gateway->allStories() as $note_xref => $item) {
            if (in_array((string) $note_xref, $notes, true)) {
                $selected[(string) $note_xref] = $item['links'];
            }
        }

        $result = (new StoryService($gateway))->export($selected, isset($body['spouses']), isset($body['overwrite']));

        FlashMessages::addMessage(I18N::translate('Migration: %1$s created, %2$s updated, %3$s already there, %4$s skipped.', (string) $result['created'], (string) $result['updated'], (string) $result['existing'], (string) count($result['skipped'])), 'success');

        return redirect($this->adminUrl($tree));
    }

    public function getAdminEditAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->layout = 'layouts/administration';
        $tree         = $this->tree($request);
        $query        = $request->getQueryParams();
        $gateway      = $this->gateway($tree);
        $note_xref    = (string) ($query['note'] ?? '');
        $gedcom       = $note_xref === '' ? null : $gateway->noteGedcom($note_xref);

        if ($note_xref !== '' && $gedcom === null) {
            throw Compat::exception('HttpNotFoundException');
        }

        $story    = $gedcom === null ? StoryNote::parse('') : StoryNote::parse($gedcom);
        $is_story = $gedcom !== null && StoryNote::isStory($gedcom);
        $title    = $is_story ? I18N::translate('Edit the story') : I18N::translate('Add a story');

        if ($gedcom === null) {
            $story['restriction'] = 'privacy';
        }

        $links      = [];
        $order_urls = [];

        if ($note_xref !== '') {
            foreach ($gateway->allStories()[$note_xref]['links'] ?? [] as $xref) {
                $links[$xref]      = $gateway->record($xref);
                $order_urls[$xref] = $this->orderUrl($links[$xref], $this->editUrl($tree, $note_xref, '', $this->adminUrl($tree)));
            }
        }

        $target = $gateway->record((string) ($query['xref'] ?? ''));
        $back   = $this->safeUrl((string) ($query['url'] ?? ''), $tree);
        $note   = $note_xref === '' ? null : $gateway->record($note_xref);

        return $this->viewResponse($this->name() . '::admin/edit', [
            'title'       => $title,
            'breadcrumbs' => $this->breadcrumbs($title),
            'is_story'    => $is_story,
            // Where the form to open an existing shared note goes; it adds the note to the URL.
            'open_url'    => $this->editUrl($tree, '', $target === null ? '' : $target->xref(), $back),
            'module'     => $this->name(),
            'tree'       => $tree,
            'note_xref'  => $note_xref,
            'story'      => $story,
            'links'      => $links,
            'order_urls' => $order_urls,
            'note_url'   => $note === null ? '' : $note->url(),
            'individual' => $target instanceof Individual ? $target : null,
            'family'     => $target instanceof Family ? $target : null,
            'url'        => $back,
        ]);
    }

    public function postAdminEditAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree = $this->tree($request);
        $body = $this->body($request);
        $url  = $this->safeUrl((string) ($body['url'] ?? ''), $tree);
        $add  = array_values(array_filter([(string) ($body['individual'] ?? ''), (string) ($body['family'] ?? '')], 'strlen'));

        try {
            (new StoryService($this->gateway($tree)))->save(
                (string) ($body['note'] ?? ''),
                (string) ($body['story_title'] ?? ''),
                (string) ($body['story_text'] ?? ''),
                (array) ($body['languages'] ?? []),
                (string) ($body['restriction'] ?? 'privacy'),
                $add,
                array_map('strval', (array) ($body['remove'] ?? []))
            );
            FlashMessages::addMessage(I18N::translate('The story has been saved.'), 'success');
        } catch (InvalidArgumentException $exception) {
            FlashMessages::addMessage(e($exception->getMessage()), 'danger');
        }

        return redirect($url);
    }

    public function getAdminOrderAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->layout = 'layouts/administration';
        $tree         = $this->tree($request);
        $query        = $request->getQueryParams();
        $gateway      = $this->gateway($tree);
        $record       = $gateway->record((string) ($query['xref'] ?? ''));

        if (!$record instanceof Individual && !$record instanceof Family) {
            throw Compat::exception('HttpNotFoundException');
        }

        $stories = [];

        foreach ((new StoryService($gateway))->storyLinks($record->xref()) as $note_xref) {
            $stories[$note_xref] = StoryNote::parse((string) $gateway->noteGedcom($note_xref));
        }

        return $this->viewResponse($this->name() . '::admin/order', [
            'title'       => I18N::translate('Order of the stories'),
            'breadcrumbs' => $this->breadcrumbs(I18N::translate('Order of the stories')),
            'module'  => $this->name(),
            'tree'    => $tree,
            'record'  => $record,
            'stories' => $stories,
            'url'     => $this->safeUrl((string) ($query['url'] ?? ''), $tree),
        ]);
    }

    public function postAdminOrderAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree = $this->tree($request);
        $body = $this->body($request);

        try {
            (new StoryService($this->gateway($tree)))->reorder(
                (string) ($body['xref'] ?? ''),
                array_values(array_map('strval', (array) ($body['order'] ?? [])))
            );
            FlashMessages::addMessage(I18N::translate('The order has been saved.'), 'success');
        } catch (InvalidArgumentException $exception) {
            FlashMessages::addMessage(e($exception->getMessage()), 'danger');
        }

        return redirect($this->safeUrl((string) ($body['url'] ?? ''), $tree));
    }

    public function postAdminUnmarkAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree = $this->tree($request);

        if ((new StoryService($this->gateway($tree)))->removeStory((string) ($this->body($request)['note'] ?? ''))) {
            FlashMessages::addMessage(I18N::translate('The note is no longer a story. The note has not been deleted.'), 'success');
        }

        return redirect($this->adminUrl($tree));
    }

    public function getAdminTestsAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->layout = 'layouts/administration';

        return $this->viewResponse($this->name() . '::admin/tests', [
            'title'       => I18N::translate('Unit tests'),
            'breadcrumbs' => $this->breadcrumbs(I18N::translate('Unit tests')),
            'module'      => $this->name(),
            'tests'       => SelfTests::all(),
        ]);
    }

    public function getAdminRunTestAction(ServerRequestInterface $request): ResponseInterface
    {
        $id = (string) ($request->getQueryParams()['case'] ?? '');

        if (!array_key_exists($id, SelfTests::all())) {
            throw Compat::exception('HttpNotFoundException');
        }

        return response(['problems' => SelfTests::run($id)]);
    }

    // ------------------------------------------------------------------------------------------------ Helpers

    private function gateway(Tree $tree): WebtreesGateway
    {
        return new WebtreesGateway(
            $tree,
            function (int $block_id, string $name): string {
                return $this->getBlockSetting($block_id, $name);
            },
            function (int $block_id, string $name, string $value): void {
                $this->setBlockSetting($block_id, $name, $value);
            }
        );
    }

    private function tree(ServerRequestInterface $request): Tree
    {
        $tree = $request->getAttribute('tree');

        if (!$tree instanceof Tree) {
            throw Compat::exception('HttpNotFoundException');
        }

        return $tree;
    }

    private function body(ServerRequestInterface $request): array
    {
        return (array) $request->getParsedBody();
    }

    private function adminUrl(?Tree $tree = null): string
    {
        $parameters = ['module' => $this->name(), 'action' => 'Admin'];

        if ($tree instanceof Tree) {
            $parameters['tree_name'] = $tree->name();
        }

        return Compat::route($parameters);
    }

    private function editUrl(Tree $tree, string $note, string $xref, string $back): string
    {
        return Compat::route(['module' => $this->name(), 'action' => 'AdminEdit', 'tree' => $tree->name(), 'note' => $note, 'xref' => $xref, 'url' => $back]);
    }

    /**
     * Control panel > All modules > this module [> current page]
     *
     * @return array<int|string,string> URL => label; the last entry has no URL.
     */
    private function breadcrumbs(string $page = ''): array
    {
        $links = [
            Compat::coreRoute('ControlPanel', 'ControlPanel') => I18N::translate('Control panel'),
            Compat::coreRoute('ModulesAllPage', 'ModulesAll') => I18N::translate('All modules'),
        ];

        if ($page === '') {
            $links[] = $this->title();
        } else {
            $links[$this->adminUrl()] = $this->title();
            $links[]                  = $page;
        }

        return $links;
    }

    /** Link to the ordering page; empty if there is nothing to order or the user may not. */
    private function orderUrl(GedcomRecord $record, string $back): string
    {
        $tree = $record->tree();

        if (!Auth::isAdmin() || count((new StoryService($this->gateway($tree)))->storyLinks($record->xref())) < 2) {
            return '';
        }

        return Compat::route(['module' => $this->name(), 'action' => 'AdminOrder', 'tree' => $tree->name(), 'xref' => $record->xref(), 'url' => $back]);
    }

    /** Only redirect inside this site (no open redirect). */
    private function safeUrl(string $url, Tree $tree): string
    {
        $request = Compat::make(ServerRequestInterface::class);
        $base    = rtrim((string) $request->getAttribute('base_url'), '/') . '/';

        return $base !== '/' && strncmp($url, $base, strlen($base)) === 0 ? $url : $this->adminUrl($tree);
    }
}
