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

use Fisharebest\Collection\Collection;
use Fisharebest\Graph\Graph;
use Fisharebest\Graph\Yen;
use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\FlashMessages;
use Fisharebest\Webtrees\GedcomRecord;
use Fisharebest\Webtrees\Http\Middleware\AuthNotRobot;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Menu;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\RelationshipService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validator;
use Generator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use function array_fill_keys;
use function count;
use function ksort;
use function max;
use function min;
use function ob_get_clean;
use function ob_start;
use function redirect;
use function response;
use function route;
use function view;

use const SORT_STRING;

class RelationshipsChartModule extends AbstractModule implements ModuleChartInterface, ModuleConfigInterface
{
    use ModuleChartTrait;
    use ModuleConfigTrait;

    private const int PAGE_SIZE = 10;

    // Keep the recursion placeholder so bookmarked chart URLs still work.
    protected const string ROUTE_URL = '/tree/{tree}/relationships-{ancestors}-{recursion}/{xref}{/xref2}';

    /** By default, new trees search for all relationships (not via ancestors) */
    public const string DEFAULT_ANCESTORS  = '0';
    public const array  DEFAULT_PARAMETERS = [
        'ancestors' => self::DEFAULT_ANCESTORS,
        'recursion' => '99',
    ];

    private TreeService $tree_service;

    private RelationshipService $relationship_service;

    public function __construct(RelationshipService $relationship_service, TreeService $tree_service)
    {
        $this->relationship_service = $relationship_service;
        $this->tree_service         = $tree_service;
    }

    /**
     * Initialization.
     */
    public function boot(): void
    {
        Registry::routeFactory()->routeMap()->add(static::ROUTE_URL, static::class, [AuthNotRobot::class]);
    }

    public function description(): string
    {
        /* I18N: Description of the “RelationshipsChart” module */
        return I18N::translate('A chart displaying relationships between two individuals.');
    }

    /**
     * Return a menu item for this chart - for use in individual boxes.
     */
    public function chartBoxMenu(Individual $individual): Menu|null
    {
        return $this->chartMenu($individual);
    }

    /**
     * A main menu item for this chart.
     */
    public function chartMenu(Individual $individual): Menu
    {
        $my_xref = $individual->tree()->getUserPreference(Auth::user(), UserInterface::PREF_TREE_ACCOUNT_XREF);

        if ($my_xref !== '' && $my_xref !== $individual->xref()) {
            $my_record = Registry::individualFactory()->make($my_xref, $individual->tree());

            if ($my_record instanceof Individual) {
                return new Menu(
                    I18N::translate('Relationship to me'),
                    $this->chartUrl($my_record, ['xref2' => $individual->xref()]),
                    $this->chartMenuClass(),
                    $this->chartUrlAttributes(),
                );
            }
        }

        return new Menu(
            $this->title(),
            $this->chartUrl($individual),
            $this->chartMenuClass(),
            $this->chartUrlAttributes(),
        );
    }

    /**
     * CSS class for the URL.
     */
    public function chartMenuClass(): string
    {
        return 'menu-chart-relationship';
    }

    public function title(): string
    {
        /* I18N: Name of a module/chart */
        return I18N::translate('Relationships');
    }

    /**
     * The URL for a page showing chart options.
     *
     * @param array<bool|int|string|array<string>|null> $parameters
     */
    public function chartUrl(Individual $individual, array $parameters = []): string
    {
        $tree = $individual->tree();

        $default_parameters = [
            'ancestors' => (int) $tree->getPreference('RELATIONSHIP_ANCESTORS', static::DEFAULT_ANCESTORS),
            'recursion' => self::DEFAULT_PARAMETERS['recursion'],
        ];

        return route(static::class, [
                'xref' => $individual->xref(),
                'tree' => $tree->name(),
            ] + $parameters + $default_parameters);
    }

    public function get(ServerRequestInterface $request): ResponseInterface
    {
        $tree      = Validator::attributes($request)->tree();
        $xref      = Validator::attributes($request)->isXref()->string('xref');
        $xref2     = Validator::attributes($request)->isXref()->string('xref2', '');
        $ajax      = Validator::queryParams($request)->boolean('ajax', false);
        $ancestors = Validator::attributes($request)->integer('ancestors');
        $user      = Validator::attributes($request)->user();

        $individual1 = Registry::individualFactory()->make($xref, $tree);
        $individual2 = Registry::individualFactory()->make($xref2, $tree);

        $ancestors_only = (int) $tree->getPreference('RELATIONSHIP_ANCESTORS', static::DEFAULT_ANCESTORS);
        $ancestors      = max($ancestors, $ancestors_only);

        Auth::checkComponentAccess($this, ModuleChartInterface::class, $tree, $user);

        if ($individual1 instanceof Individual) {
            $individual1 = Auth::checkIndividualAccess($individual1, false, true);
        }

        if ($individual2 instanceof Individual) {
            $individual2 = Auth::checkIndividualAccess($individual2, false, true);
        }

        if ($individual1 instanceof Individual && $individual2 instanceof Individual) {
            if ($ajax) {
                $page = max(1, Validator::queryParams($request)->integer('page', 1));

                return $this->chart($individual1, $individual2, $ancestors, $page);
            }

            /* I18N: %s are individual’s names */
            $title    = I18N::translate('Relationships between %1$s and %2$s', $individual1->fullName(), $individual2->fullName());
            $ajax_url = $this->chartUrl($individual1, [
                'ajax'      => true,
                'ancestors' => $ancestors,
                'xref2'     => $individual2->xref(),
            ]);
        } else {
            $title    = I18N::translate('Relationships');
            $ajax_url = '';
        }

        return $this->viewResponse('modules/relationships-chart/page', [
            'ajax_url'          => $ajax_url,
            'ancestors'         => $ancestors,
            'ancestors_only'    => $ancestors_only,
            'ancestors_options' => $this->ancestorsOptions(),
            'individual1'       => $individual1,
            'individual2'       => $individual2,
            'module'            => $this->name(),
            'title'             => $title,
            'tree'              => $tree,
        ]);
    }

    public function chart(Individual $individual1, Individual $individual2, int $ancestors, int $page = 1): ResponseInterface
    {
        $tree   = $individual1->tree();
        $paths  = $this->calculateRelationships($individual1, $individual2, (bool) $ancestors);
        $offset = ($page - 1) * self::PAGE_SIZE;

        ob_start();
        $num_paths = 0;
        foreach ($paths as $index => $path) {
            if ($index < $offset) {
                continue;
            }

            if ($num_paths === self::PAGE_SIZE) {
                echo view('modules/relationships-chart/more', [
                    'url' => $this->chartUrl($individual1, [
                        'ajax'      => true,
                        'ancestors' => $ancestors,
                        'xref2'     => $individual2->xref(),
                        'page'      => $page + 1,
                    ]),
                ]);
                break;
            }

            $nodes = (new Collection($path))
                ->map(static function (int|string $xref, int $key) use ($tree): GedcomRecord {
                    $xref = (string) $xref;
                    if ($key % 2 === 0) {
                        return Registry::individualFactory()->make($xref, $tree);
                    }

                    return Registry::familyFactory()->make($xref, $tree);
                })
                ->array();

            $relationship = $this->relationship_service->nameFromPath($nodes, I18N::language());

            echo '<h3>', I18N::translate('Relationship: %s', $relationship), '</h3>';

            $num_paths++;

            // Use a table/grid for layout.
            $table = [];
            // Current position in the grid.
            $x = 0;
            $y = 0;
            // Extent of the grid.
            $min_y = 0;
            $max_y = 0;
            $max_x = 0;
            // For each node in the path.
            foreach ($nodes as $n => $record) {
                if ($record instanceof Family) {
                    $prev = $nodes[$n - 1];
                    $next = $nodes[$n + 1];
                    // Need to draw a line between the two individuals and label it with the relationship.
                    if (
                        $record->children()->contains($prev) && $record->children()->contains($next) ||
                        $record->spouses()->contains($prev) && $record->spouses()->contains($next)
                    ) {
                        // Spouses or siblings.  Move right.
                        $table[$x + 1][$y] = view('modules/relationships-chart/connector', [
                            'direction' => 'right',
                            'label'     => $this->relationship_service->nameFromPath([$prev, $record, $next], I18N::language()),
                        ]);
                        $x                 += 2;
                    } elseif (
                        $record->spouses()->contains($prev) && $record->children()->contains($next) ||
                        $record->spouses()->contains($prev) && $record->children()->contains($next)
                    ) {
                        // Parent to child.  Move down (or diagonally if it's a change in vertical direction).
                        if ($n > 2 && $nodes[$n - 2] instanceof Family && $nodes[$n - 2]->children()->contains($nodes[$n - 3]) && $nodes[$n - 2]->spouses()->contains($prev)) {
                            $table[$x + 1][$y - 1] = view('modules/relationships-chart/connector', [
                                'direction' => 'diagonal-down',
                                'label'     => $this->relationship_service->nameFromPath([$prev, $record, $next], I18N::language()),
                            ]);
                            $x                     += 2;
                        } else {
                            $table[$x][$y - 1] = view('modules/relationships-chart/connector', [
                                'direction' => 'down',
                                'label'     => $this->relationship_service->nameFromPath([$prev, $record, $next], I18N::language()),
                            ]);
                        }
                        $y -= 2;
                    } else {
                        // Child to parent. Move up (or diagonally if it's a change in vertical direction).
                        if ($n > 2 && $nodes[$n - 2] instanceof Family && $nodes[$n - 2]->spouses()->contains($nodes[$n - 3]) && $nodes[$n - 2]->children()->contains($prev)) {
                            $table[$x + 1][$y + 1] = view('modules/relationships-chart/connector', [
                                'direction' => 'diagonal-up',
                                'label'     => $this->relationship_service->nameFromPath([$prev, $record, $next], I18N::language()),
                            ]);
                            $x                     += 2;
                        } else {
                            $table[$x][$y + 1] = view('modules/relationships-chart/connector', [
                                'direction' => 'up',
                                'label'     => $this->relationship_service->nameFromPath([$prev, $record, $next], I18N::language()),
                            ]);
                        }
                        $y += 2;
                    }

                    $max_x = max($max_x, $x);
                    $min_y = min($min_y, $y);
                    $max_y = max($max_y, $y);
                } else {
                    $table[$x][$y] = view('chart-box', ['individual' => $record]);
                }
            }
            echo '<div class="wt-chart wt-chart-relationships">';
            echo '<table>';
            for ($row = $max_y; $row >= $min_y; --$row) {
                echo '<tr>';
                for ($col = 0; $col <= $max_x; ++$col) {
                    echo '<td style="padding: 0;">';
                    if (isset($table[$col][$row])) {
                        echo $table[$col][$row];
                    }
                    echo '</td>';
                }
                echo '</tr>';
            }
            echo '</table>';
            echo '</div>';
        }

        if ($num_paths === 0 && $page === 1) {
            echo '<p>', I18N::translate('No link between the two individuals could be found.'), '</p>';
        }

        $html = ob_get_clean();

        return response($html);
    }

    public function getAdminAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->layout = 'layouts/administration';

        return $this->viewResponse('modules/relationships-chart/config', [
            'all_trees'         => $this->tree_service->all(),
            'ancestors_options' => $this->ancestorsOptions(),
            'default_ancestors' => self::DEFAULT_ANCESTORS,
            'title'             => I18N::translate('Chart preferences') . ' — ' . $this->title(),
        ]);
    }

    public function postAdminAction(ServerRequestInterface $request): ResponseInterface
    {
        foreach ($this->tree_service->all() as $tree) {
            $ancestors = Validator::parsedBody($request)->string('relationship-ancestors-' . $tree->id());

            $tree->setPreference('RELATIONSHIP_ANCESTORS', $ancestors);
        }

        FlashMessages::addMessage(I18N::translate('The preferences for the module “%s” have been updated.', $this->title()), 'success');

        return redirect($this->getConfigLink());
    }

    /**
     * Possible options for the 'ancestors' option
     * @return array<int,string>
     */
    private function ancestorsOptions(): array
    {
        return [
            0 => I18N::translate('Find any relationship'),
            1 => I18N::translate('Find relationships via ancestors'),
        ];
    }

    /**
     * @return Generator<int, list<int|string>>
     */
    private function calculateRelationships(
        Individual $individual1,
        Individual $individual2,
        bool $ancestor,
    ): Generator {
        $tree = $individual1->tree();

        $rows = DB::query()
            ->select('l_from', 'l_to')
            ->from('link')
            ->whereEqual('l_file', $tree->id())
            ->whereIn('l_type', ['FAMS', 'FAMC'])
            ->get();

        // Optionally restrict the graph to the ancestors of the individuals.
        if ($ancestor) {
            $ancestors = $this->allAncestors($individual1->xref(), $individual2->xref(), $tree->id());
            $exclude   = array_fill_keys($this->excludeFamilies($individual1->xref(), $individual2->xref(), $tree->id()), true);
        } else {
            $ancestors = [];
            $exclude   = [];
        }

        $graph = [];

        foreach ($rows as $row) {
            if (!$ancestor || isset($ancestors[$row->l_from]) && !isset($exclude[$row->l_to])) {
                $graph[$row->l_from][$row->l_to] = 1;
                $graph[$row->l_to][$row->l_from] = 1;
            }
        }

        // Break ties consistently when each page repeats the search.
        foreach ($graph as &$neighbours) {
            ksort($neighbours, SORT_STRING);
        }
        unset($neighbours);

        return (new Yen())->paths(Graph::fromArray($graph), $individual1->xref(), $individual2->xref());
    }

    /**
     * Find all ancestors of a list of individuals
     * @return array<true>
     */
    private function allAncestors(string $xref1, string $xref2, int $tree_id): array
    {
        $queue = [
            $xref1,
            $xref2,
        ];
        $ancestors = array_fill_keys($queue, true);
        while ($queue !== []) {
            $parents = DB::query()
                ->from('link AS l1')
                ->join('link AS l2', ['l1.l_to' => 'l2.l_to', 'l1.l_file' => 'l2.l_file'])
                ->whereEqual('l1.l_file', $tree_id)
                ->whereEqual('l1.l_type', 'FAMC')
                ->whereEqual('l2.l_type', 'FAMS')
                ->whereIn('l1.l_from', $queue)
                ->pluck('l2.l_from');

            $queue = [];
            foreach ($parents as $parent) {
                if (!isset($ancestors[$parent])) {
                    $ancestors[$parent] = true;
                    $queue[]            = $parent;
                }
            }
        }

        return $ancestors;
    }

    /**
     * Find all families of two individuals
     * @return array<string>
     */
    private function excludeFamilies(string $xref1, string $xref2, int $tree_id): array
    {
        return DB::query()
            ->from('link AS l1')
            ->join('link AS l2', [
                'l1.l_to'   => 'l2.l_to',
                'l1.l_type' => 'l2.l_type',
                'l1.l_file' => 'l2.l_file',
            ])
            ->whereEqual('l1.l_file', $tree_id)
            ->whereEqual('l1.l_type', 'FAMS')
            ->whereEqual('l1.l_from', $xref1)
            ->whereEqual('l2.l_from', $xref2)
            ->pluck('l1.l_to');
    }

    public function post(
        Tree $tree,
        int $ancestors,
        Individual $xref,
        Individual $xref2,
    ): ResponseInterface {
        return redirect(route(static::class, [
            'tree'      => $tree->name(),
            'ancestors' => $ancestors,
            'recursion' => self::DEFAULT_PARAMETERS['recursion'],
            'xref'      => $xref->xref(),
            'xref2'     => $xref2->xref(),
        ]));
    }
}
