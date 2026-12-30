<?php

/**
 * webtrees: online genealogy
 * Copyright (C) 2026 webtrees development team
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

declare(strict_types=1);

namespace Fisharebest\Webtrees\Module;

use Fisharebest\Database\Query\QueryBuilder;
use Fisharebest\Database\Query\Value;
use Fisharebest\Webtrees\Enums\HttpStatusCode;
use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\FlashMessages;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\SurnameService;
use Fisharebest\Webtrees\Session;
use Fisharebest\Webtrees\Surname;
use Fisharebest\Webtrees\SurnameIndexEntry;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validator;
use Fisharebest\Collection\Collection;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use function array_column;
use function array_filter;
use function array_key_exists;
use function array_keys;
use function array_map;
use function array_merge;
use function array_sum;
use function array_values;
use function assert;
use function e;
use function ob_get_clean;
use function ob_start;
use function route;
use function uksort;
use function view;

use const ARRAY_FILTER_USE_KEY;

/**
 * Common logic for individual and family lists.
 */
abstract class AbstractIndividualListModule extends AbstractModule implements ModuleListInterface
{
    use ModuleListTrait;

    public function __construct(
        private SurnameService $surname_service = new SurnameService(),
    ) {
    }

    // The individual list and family list use the same code/logic.
    // They just display different lists.
    abstract protected function showFamilies(): bool;

    abstract protected function routeUrl(): string;

    /**
     * Initialization.
     */
    public function boot(): void
    {
        Registry::routeFactory()->routeMap()->add($this->routeUrl(), static::class);
    }

    /**
     * @param array<bool|int|string|array<string>|null> $parameters
     */
    public function listUrl(Tree $tree, array $parameters = []): string
    {
        $request = Registry::container()->get(ServerRequestInterface::class);
        $xref    = Validator::attributes($request)->isXref()->string('xref', '');

        if ($xref !== '') {
            $individual = Registry::individualFactory()->make($xref, $tree);

            if ($individual instanceof Individual && $individual->canShow()) {
                $primary_name = $individual->getPrimaryName();

                $parameters['surname'] ??= $individual->getAllNames()[$primary_name]['surn'] ?? null;
            }
        }

        $parameters['tree'] = $tree->name();

        return route(static::class, $parameters);
    }

    /**
     * @return array<string>
     */
    public function listUrlAttributes(): array
    {
        return [];
    }

    public function get(ServerRequestInterface $request): ResponseInterface
    {
        $tree = Validator::attributes($request)->tree();
        $user = Validator::attributes($request)->user();

        Auth::checkComponentAccess($this, ModuleListInterface::class, $tree, $user);

        // All individuals with this surname
        $surname_param = Validator::queryParams($request)->string('surname', '');
        $surname       = Surname::indexKey($surname_param);

        // All surnames beginning with this letter, where "@" is unknown and "," is none
        $alpha = Validator::queryParams($request)->string('alpha', '');

        // All first names beginning with this letter where "@" is unknown
        $falpha = Validator::queryParams($request)->string('falpha', '');

        // What type of list to display, if any
        $show = Validator::queryParams($request)->string('show', 'surn');

        // All individuals
        $show_all = Validator::queryParams($request)->string('show_all', '');

        // Include/exclude married names
        $show_marnm = Validator::queryParams($request)->string('show_marnm', '');

        // Break long lists down by given name
        $show_all_firstnames = Validator::queryParams($request)->string('show_all_firstnames', '');

        $params = [
            'alpha'               => $alpha,
            'falpha'              => $falpha,
            'show'                => $show,
            'show_all'            => $show_all,
            'show_all_firstnames' => $show_all_firstnames,
            'show_marnm'          => $show_marnm,
            'surname'             => $surname,
        ];

        if ($surname_param !== $surname) {
            return Registry::responseFactory()
                ->redirectUrl($this->listUrl($tree, $params), HttpStatusCode::MovedPermanently);
        }

        // Make sure parameters are consistent with each other.
        if ($show_all_firstnames === 'yes') {
            $falpha = '';
        }

        if ($show_all === 'yes') {
            $alpha   = '';
            $surname = '';
        }

        if ($surname !== '') {
            $alpha = I18N::language()->initialLetter($surname);
        }

        $index = $this->surname_service->surnameIndex($tree, $show_marnm === 'yes', $this->showFamilies());
        uksort($index, I18N::compare(...));
        $surname_initials = $this->surnameInitials($index);

        // We've requested a surname that doesn't currently exist.
        if ($surname !== '' && !array_key_exists($surname, $index)) {
            $message = I18N::translate('There are no individuals with the surname “%s”', e($surname));
            FlashMessages::addMessage($message);

            return Registry::responseFactory()
                ->redirectUrl($this->listUrl($tree));
        }

        // Make sure selections are consistent.
        // i.e. can’t specify show_all and surname at the same time.
        if ($show_all === 'yes') {
            if ($show_all_firstnames === 'yes') {
                $legend = I18N::translate('All');
                $params = ['tree' => $tree->name(), 'show_all' => 'yes', 'show_marnm' => $show_marnm];
                $show   = 'indi';
            } elseif ($falpha !== '') {
                $legend = I18N::translate('All') . ', ' . e($falpha) . '…';
                $params = ['tree' => $tree->name(), 'show_all' => 'yes', 'show_marnm' => $show_marnm];
                $show   = 'indi';
            } else {
                $legend = I18N::translate('All');
                $params = ['tree' => $tree->name(), 'show_all' => 'yes', 'show_marnm' => $show_marnm];
            }
        } elseif ($surname !== '') {
            $show_all = 'no';
            $show   = 'indi'; // The surname list makes no sense with only one surname.
            $params = ['tree' => $tree->name(), 'surname' => $surname, 'falpha' => $falpha, 'show_marnm' => $show_marnm];

            if ($surname === Individual::NOMEN_NESCIO) {
                $legend = I18N::translateContext('Unknown surname', '…');
            } else {
                $legend = e($index[$surname]->label());
            }

            switch ($falpha) {
                case '':
                    break;
                case '@':
                    $legend .= ', ' . I18N::translateContext('Unknown given name', '…');
                    break;
                default:
                    $legend .= ', ' . e($falpha) . '…';
                    break;
            }
        } elseif ($alpha === '@') {
            $show_all = 'no';
            $legend   = I18N::translateContext('Unknown surname', '…');
            $params   = ['alpha' => $alpha, 'tree' => $tree->name(), 'show_marnm' => $show_marnm];
            $surname  = Individual::NOMEN_NESCIO;
            $show     = 'indi'; // SURN list makes no sense here
        } elseif ($alpha === ',') {
            $show_all = 'no';
            $legend   = I18N::translate('No surname');
            $params   = ['alpha' => $alpha, 'tree' => $tree->name(), 'show_marnm' => $show_marnm];
            $show     = 'indi'; // SURN list makes no sense here
        } elseif ($alpha !== '') {
            $show_all = 'no';
            $legend   = e($alpha) . '…';
            $params   = ['alpha' => $alpha, 'tree' => $tree->name(), 'show_marnm' => $show_marnm];
        } else {
            $show_all = 'no';
            $legend   = '…';
            $params   = ['tree' => $tree->name(), 'show_marnm' => $show_marnm];
            $show     = 'none'; // Don't show lists until something is chosen
        }
        $legend = '<bdi>' . $legend . '</bdi>';

        if ($this->showFamilies()) {
            $title = I18N::translate('Families') . ' — ' . $legend;
        } else {
            $title = I18N::translate('Individuals') . ' — ' . $legend;
        }

        ob_start(); ?>
        <div class="d-flex flex-column wt-page-options wt-page-options-individual-list d-print-none">
            <ul class="d-flex flex-wrap list-unstyled justify-content-center wt-initials-list wt-initials-list-surname">

                <?php foreach ($surname_initials as $letter => $count) : ?>
                    <li class="wt-initials-list-item d-flex">
                        <?php if ($count > 0) : ?>
                            <a href="<?= e($this->listUrl($tree, ['alpha' => $letter, 'show_marnm' => $show_marnm, 'tree' => $tree->name()])) ?>" class="wt-initial px-1<?= $letter === $alpha ? ' active' : '' ?> '" title="<?= I18N::number($count) ?>"><?= $this->displaySurnameInitial((string) $letter) ?></a>
                        <?php else : ?>
                            <span class="wt-initial px-1 text-muted"><?= $this->displaySurnameInitial((string) $letter) ?></span>

                        <?php endif ?>
                    </li>
                <?php endforeach ?>

                <?php if (Session::has('initiated')) : ?>
                    <!-- Search spiders don't get the "show all" option as the other links give them everything. -->
                    <li class="wt-initials-list-item d-flex">
                        <a class="wt-initial px-1<?= $show_all === 'yes' ? ' active' : '' ?>" href="<?= e($this->listUrl($tree, ['show_all' => 'yes'] + $params)) ?>"><?= I18N::translate('All') ?></a>
                    </li>
                <?php endif ?>
            </ul>

            <!-- Search spiders don't get an option to show/hide the surname sublists, nor does it make sense on the all/unknown/surname views -->
            <?php if ($show !== 'none' && Session::has('initiated')) : ?>
                <?php if ($show_marnm === 'yes') : ?>
                    <p>
                        <a href="<?= e($this->listUrl($tree, ['show' => $show, 'show_marnm' => 'no'] + $params)) ?>">
                            <?= I18N::translate('Exclude individuals with “%s” as a married name', $legend) ?>
                        </a>
                    </p>
                <?php else : ?>
                    <p>
                        <a href="<?= e($this->listUrl($tree, ['show' => $show, 'show_marnm' => 'yes'] + $params)) ?>">
                            <?= I18N::translate('Include individuals with “%s” as a married name', $legend) ?>
                        </a>
                    </p>
                <?php endif ?>

                <?php if ($alpha !== '@' && $alpha !== ',' && $surname === '') : ?>
                    <?php if ($show === 'surn') : ?>
                        <p>
                            <a href="<?= e($this->listUrl($tree, ['show' => 'indi'] + $params)) ?>">
                                <?= I18N::translate('Show the list of individuals') ?>
                            </a>
                        </p>
                    <?php else : ?>
                        <p>
                            <a href="<?= e($this->listUrl($tree, ['show' => 'surn'] + $params)) ?>">
                                <?= I18N::translate('Show the list of surnames') ?>
                            </a>
                        </p>
                    <?php endif ?>
                <?php endif ?>
            <?php endif ?>
        </div>

        <div class="wt-page-content">
            <?php if ($show === 'indi' || $show === 'surn') {
                switch ($alpha) {
                    case '@':
                        $filter = static fn (string $x): bool => $x === Individual::NOMEN_NESCIO;
                        break;
                    case ',':
                        $filter = static fn (string $x): bool => $x === '';
                        break;
                    case '':
                        if ($show_all === 'yes') {
                            $filter = static fn (string $x): bool => $x !== '' && $x !== Individual::NOMEN_NESCIO;
                        } else {
                            $filter = static fn (string $x): bool => $x === $surname;
                        }
                        break;
                    default:
                        if ($surname === '') {
                            $filter = static fn (string $x): bool => I18N::language()->initialLetter($x) === $alpha;
                        } else {
                            $filter = static fn (string $x): bool => $x === $surname;
                        }
                        break;
                }

                $index = array_filter($index, $filter, ARRAY_FILTER_USE_KEY);

                if ($show === 'surn') {
                    $all_surnames = array_map(static fn (SurnameIndexEntry $entry): array => [
                        $entry->baseLabel() => $entry->individuals,
                    ], $index);
                    switch ($tree->getPreference('SURNAME_LIST_STYLE')) {
                        case 'style1':
                            echo view('lists/surnames-column-list', [
                                'module'   => $this,
                                'params'   => ['show' => 'indi', 'show_all' => null] + $params,
                                'surnames' => $all_surnames,
                                'totals'   => true,
                                'tree'     => $tree,
                            ]);
                            break;
                        case 'style3':
                            echo view('lists/surnames-tag-cloud', [
                                'module'   => $this,
                                'params'   => ['show' => 'indi', 'show_all' => null] + $params,
                                'surnames' => $all_surnames,
                                'totals'   => true,
                                'tree'     => $tree,
                            ]);
                            break;
                        case 'style2':
                        default:
                            echo view('lists/surnames-table', [
                                'families' => $this->showFamilies(),
                                'module'   => $this,
                                'order'    => [[0, 'asc']],
                                'params'   => ['show' => 'indi', 'show_all' => null] + $params,
                                'surnames' => $all_surnames,
                                'tree'     => $tree,
                            ]);
                            break;
                    }
                } else {
                    // Show the list
                    $count = array_sum(array_column($index, 'individuals'));
                    $surns_to_show = $show_all === 'yes' ? [] : array_merge(...array_column($index, 'base_names'));

                    // Don't sublist short lists.
                    $sublist_threshold = (int) $tree->getPreference('SUBLIST_TRIGGER_I');
                    if ($sublist_threshold === 0 || $count < $sublist_threshold) {
                        $falpha = '';
                    } else {
                        // Break long lists by initial letter of given name
                        $givn_initials = $this->givenNameInitials($tree, $surns_to_show, $show_marnm === 'yes', $this->showFamilies());

                        if ($surname !== '' || $show_all === 'yes') {
                            echo '<h2 class="wt-page-title">', I18N::translate('Given names'), '</h2>';
                            // Don't show the list until we have some filter criteria
                            $show = $falpha !== '' || $show_all_firstnames === 'yes' ? 'indi' : 'none';
                            echo '<ul class="d-flex flex-wrap list-unstyled justify-content-center wt-initials-list wt-initials-list-given-names">';
                            foreach ($givn_initials as $givn_initial => $given_count) {
                                echo '<li class="wt-initials-list-item d-flex">';
                                if ($given_count > 0) {
                                    if ($show === 'indi' && $givn_initial === $falpha && $show_all_firstnames !== 'yes') {
                                        echo '<a class="wt-initial px-1 active" href="' . e($this->listUrl($tree, ['falpha' => $givn_initial] + $params)) . '" title="' . I18N::number($given_count) . '">' . $this->displayGivenNameInitial((string) $givn_initial) . '</a>'; // @phpstan-ignore cast.useless (PHP converts numeric string keys to int)
                                    } else {
                                        echo '<a class="wt-initial px-1" href="' . e($this->listUrl($tree, ['falpha' => $givn_initial] + $params)) . '" title="' . I18N::number($given_count) . '">' . $this->displayGivenNameInitial((string) $givn_initial) . '</a>';
                                    }
                                } else {
                                    echo '<span class="wt-initial px-1 text-muted">' . $this->displayGivenNameInitial((string) $givn_initial) . '</span>';
                                }
                                echo '</li>';
                            }
                            // Search spiders don't get the "show all" option as the other links give them everything.
                            if (Session::has('initiated')) {
                                echo '<li class="wt-initials-list-item d-flex">';
                                if ($show_all_firstnames === 'yes') {
                                    echo '<span class="wt-initial px-1 active">' . I18N::translate('All') . '</span>';
                                } else {
                                    echo '<a class="wt-initial px-1" href="' . e($this->listUrl($tree, ['show_all_firstnames' => 'yes'] + $params)) . '" title="' . I18N::number($count) . '">' . I18N::translate('All') . '</a>';
                                }
                                echo '</li>';
                            }
                            echo '</ul>';
                        }
                    }
                    if ($show === 'indi' && $index !== []) {
                        if ($this->showFamilies()) {
                            echo view('lists/families-table', [
                                'families' => $this->families($tree, $surns_to_show, $falpha, $show_marnm === 'yes'),
                                'tree'     => $tree,
                            ]);
                        } else {
                            echo view('lists/individuals-table', [
                                'individuals' => $this->individuals($tree, $surns_to_show, $falpha, $show_marnm === 'yes', false),
                                'sosa'        => false,
                                'tree'        => $tree,
                            ]);
                        }
                    }
                }
            } ?>
        </div>
        <?php

        $html = ob_get_clean();

        return $this->viewResponse('modules/individual-list/page', [
            'content' => $html,
            'title'   => $title,
            'tree'    => $tree,
        ]);
    }

    /**
     * Some initial letters have a special meaning
     */
    protected function displayGivenNameInitial(string $initial): string
    {
        if ($initial === '@') {
            return I18N::translateContext('Unknown given name', '…');
        }

        return e($initial);
    }

    /**
     * Some initial letters have a special meaning
     */
    protected function displaySurnameInitial(string $initial): string
    {
        if ($initial === '@') {
            return I18N::translateContext('Unknown surname', '…');
        }

        if ($initial === ',') {
            return I18N::translate('No surname');
        }

        return e($initial);
    }

    /**
     * Restrict a query to individuals that are a spouse in a family record.
     */
    protected function whereFamily(bool $fams, QueryBuilder $query): QueryBuilder
    {
        if ($fams) {
            return $query->join('link', [
                'l_from' => 'n_id',
                'l_file' => 'n_file',
                'l_type' => new Value('FAMS'),
            ]);
        }

        return $query;
    }

    /**
     * Restrict a query to include/exclude married names.
     */
    protected function whereMarriedName(bool $marnm, QueryBuilder $query): QueryBuilder
    {
        if (!$marnm) {
            return $query->whereNotEqual('n_type', '_MARNM');
        }

        return $query;
    }

    /**
     * Get a count of individuals with each initial letter
     *
     * @param array<string> $surns if set, only consider people with this surname
     * @param bool          $marnm if set, include married names
     * @param bool          $fams  if set, only consider individuals with FAMS records
     *
     * @return array<int>
     */
    public function givenNameInitials(Tree $tree, array $surns, bool $marnm, bool $fams): array
    {
        $initials = [];

        // Ensure our own language comes before others.
        foreach (I18N::language()->alphabet() as $initial) {
            $initials[$initial] = 0;
        }

        $query = DB::query()
            ->select('n_id', 'n_givn')
            ->from('name')
            ->whereEqual('n_file', $tree->id());

        $query = $this->whereFamily($fams, $query);
        $query = $this->whereMarriedName($marnm, $query);

        if ($surns !== []) {
            $query = $query->whereIn('n_surn', $surns);
        } else {
            $query = $query->whereNotIn('n_surn', ['', Individual::NOMEN_NESCIO]);
        }

        $last_xref = [];
        foreach ($query->orderBy(DB::ascending('n_id'))->cursor() as $row) {
            $initial = I18N::language()->initialLetter(I18N::language()->normalize(I18N::strtoupper($row->n_givn)));

            if (($last_xref[$initial] ?? null) !== $row->n_id) {
                $initials[$initial] ??= 0;
                ++$initials[$initial];
                $last_xref[$initial] = $row->n_id;
            }
        }

        $count_unknown = $initials['@'] ?? 0;

        if ($count_unknown > 0) {
            unset($initials['@']);
            $initials['@'] = $count_unknown;
        }

        return $initials;
    }

    /**
     * Extract initial letters and counts for all surnames.
     *
     * @param array<SurnameIndexEntry> $index
     *
     * @return array<int>
     */
    protected function surnameInitials(array $index): array
    {
        $initials = [];

        // Ensure our own language comes before others.
        foreach (I18N::language()->alphabet() as $initial) {
            $initials[$initial] = 0;
        }

        foreach ($index as $entry) {
            $initial = I18N::language()->initialLetter($entry->surname);

            $initials[$initial] ??= 0;
            $initials[$initial] += $entry->individuals;
        }

        // Move specials to the end
        $count_none = $initials[''] ?? 0;

        if ($count_none > 0) {
            unset($initials['']);
            $initials[','] = $count_none;
        }

        $count_unknown = $initials['@'] ?? 0;

        if ($count_unknown > 0) {
            unset($initials['@']);
            $initials['@'] = $count_unknown;
        }

        return $initials;
    }

    /**
     * Fetch a list of individuals with specified names
     * To search for unknown names, use $surn="@N.N.", $salpha="@" or $galpha="@"
     * To search for names with no surnames, use $salpha=","
     *
     * @param array<string> $surns_to_show if set, only fetch people with this n_surn
     * @param string        $galpha        if set, only fetch given names starting with this letter
     * @param bool          $marnm         if set, include married names
     * @param bool          $fams          if set, only fetch individuals with FAMS records
     *
     * @return Collection<Individual>
     */
    protected function individuals(Tree $tree, array $surns_to_show, string $galpha, bool $marnm, bool $fams): Collection
    {
        $query = DB::query()
            ->select('i_id AS xref', 'i_gedcom AS gedcom', 'n_givn', 'n_surn')
            ->from('individuals')
            ->join('name', ['n_id' => 'i_id', 'n_file' => 'i_file'])
            ->whereEqual('i_file', $tree->id());

        $query = $this->whereFamily($fams, $query);
        $query = $this->whereMarriedName($marnm, $query);

        if ($surns_to_show === []) {
            $query = $query->whereNotIn('n_surn', ['', Individual::NOMEN_NESCIO]);
        } else {
            $query = $query->whereIn('n_surn', $surns_to_show);
        }

        $individuals = [];

        foreach ($query->get() as $row) {
            if (isset($individuals[$row->xref])) {
                continue;
            }

            $individual = Registry::individualFactory()->make($row->xref, $tree, $row->gedcom);
            assert($individual instanceof Individual);

            // The name from the database may be private - check the filtered list...
            foreach ($individual->getAllNames() as $n => $name) {
                if ($name['givn'] === $row->n_givn && $name['surn'] === $row->n_surn) {
                    if ($galpha === '' || I18N::language()->initialLetter(I18N::language()->normalize(I18N::strtoupper($row->n_givn))) === $galpha) {
                        $individuals[$row->xref] = clone $individual;
                        $individuals[$row->xref]->setPrimaryName($n);
                        break;
                    }
                }
            }
        }

        return new Collection(array_values($individuals));
    }

    /**
     * Fetch a list of families with specified names
     * To search for unknown names, use $surn="@N.N.", $salpha="@" or $galpha="@"
     * To search for names with no surnames, use $salpha=","
     *
     * @param array<string> $surnames if set, only fetch people with this n_surname
     * @param string        $galpha   if set, only fetch given names starting with this letter
     * @param bool          $marnm    if set, include married names
     *
     * @return Collection<Family>
     */
    protected function families(Tree $tree, array $surnames, string $galpha, bool $marnm): Collection
    {
        $families = new Collection();

        foreach ($this->individuals($tree, $surnames, $galpha, $marnm, true) as $indi) {
            foreach ($indi->spouseFamilies() as $family) {
                $families->push($family);
            }
        }

        return $families->uniqueBy(static fn (Family $family): string => $family->xref());
    }
}
