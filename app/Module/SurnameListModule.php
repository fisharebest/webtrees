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
 */

declare(strict_types=1);

namespace Fisharebest\Webtrees\Module;

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Http\Exceptions\HttpNotFoundException;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\LeafletJsService;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Services\SurnameMapService;
use Fisharebest\Webtrees\Services\SurnameService;
use Fisharebest\Webtrees\Services\SurnameStatisticsService;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use function e;
use function response;
use function route;
use function view;

class SurnameListModule extends AbstractModule implements ModuleListInterface
{
    use ModuleListTrait;

    private const string SURNAME_ROUTE = self::class . ':surname';

    public function __construct(
        private LeafletJsService $leaflet_js_service,
        private SurnameMapService $map_service,
        private ModuleService $module_service,
        private SurnameService $surname_service,
        private SurnameStatisticsService $statistics_service,
    ) {
    }

    public function boot(): void
    {
        $routes = Registry::routeFactory()->routeMap();
        $routes->add('/tree/{tree}/surnames', static::class);

        Registry::container()->set(self::SURNAME_ROUTE, $this);
        $routes->add('/tree/{tree}/surname{/surname}', self::SURNAME_ROUTE);
    }

    public function description(): string
    {
        return I18N::translate('Explore surnames and their recorded forms.');
    }

    public function get(ServerRequestInterface $request): ResponseInterface
    {
        $tree = Validator::attributes($request)->tree();
        $user = Validator::attributes($request)->user();
        Auth::checkComponentAccess($this, ModuleListInterface::class, $tree, $user);

        $married = Validator::queryParams($request)->boolean('married', false);

        if (Validator::attributes($request)->route()->controller === self::SURNAME_ROUTE) {
            // The singular route without a name selects individuals without a surname.
            $surname     = Validator::attributes($request)->string('surname', '');
            $details     = $this->surname_service->surname($tree, $surname) ?? throw new HttpNotFoundException();

            $partners = $this->surname_service->partnerSurnames($details['individuals'], $surname);
            if (isset($request->getQueryParams()['partner'])) {
                $partner = Validator::queryParams($request)->string('partner');
                $entry   = $partners[$partner] ?? throw new HttpNotFoundException();

                return $this->viewResponse('modules/surname-list/families', [
                    'families' => $this->surname_service->partnerFamilies($details['individuals'], $partner),
                    'label'    => $details['entry']->label(),
                    'title'    => I18N::translate('Families connecting %1$s and %2$s', e($details['entry']->label()), e($entry->label())),
                    'tree'     => $tree,
                    'url'      => $this->listUrl($tree, ['surname' => $surname]),
                ]);
            }

            $families    = $this->surname_service->families($details['individuals']);
            $map_enabled = $this->module_service->findByInterface(ModuleMapProviderInterface::class)->isNotEmpty();
            $places      = $this->map_service->allEventsByPlace($details['individuals'], $families, $map_enabled);
            $has_map     = $places['features'] !== [] || $places['periods'] !== [];

            return $this->viewResponse('modules/surname-list/surname', [
                'branches'       => $this->statistics_service->branches($details['individuals']),
                'can_edit_places' => $map_enabled && Auth::isAdmin(),
                'chart_data'     => $this->statistics_service->eventsByDecade($details['individuals'], $families),
                'compounds'      => $this->surname_service->compoundSurnames($details['individuals'], $surname),
                'families'       => $families,
                'forms'          => $details['forms'],
                'given_names'    => $details['given_names'],
                'individuals'    => $details['individuals'],
                'leaflet_config' => $has_map ? $this->leaflet_js_service->config() : null,
                'list_title'     => $this->title(),
                'married'        => $married,
                'married_only'   => $details['married_only'],
                'module'         => $this,
                'partners'       => $partners,
                'places'         => $places,
                'summary'        => $this->statistics_service->summary($details['individuals'], $families),
                'surname'        => $surname,
                'title'          => e($details['entry']->label()),
                'tree'           => $tree,
            ]);
        }

        $data = [
            'index'   => $this->surname_service->surnameIndex($tree, $married),
            'married' => $married,
            'module'  => $this,
            'title'   => $this->title(),
            'tree'    => $tree,
        ];

        if (Validator::queryParams($request)->boolean('fragment', false)) {
            return response(view('modules/surname-list/table', $data));
        }

        return $this->viewResponse('modules/surname-list/page', $data);
    }

    public function isEnabledByDefault(): bool
    {
        return true;
    }

    public function listMenuClass(): string
    {
        return 'menu-list-surnames';
    }

    /** @param array<bool|int|string|array<string>|null> $parameters */
    public function listUrl(Tree $tree, array $parameters = []): string
    {
        if (($parameters['married'] ?? null) === false) {
            unset($parameters['married']);
        }

        $route = isset($parameters['surname']) ? self::SURNAME_ROUTE : static::class;

        return route($route, ['tree' => $tree->name()] + $parameters);
    }

    public function title(): string
    {
        return I18N::translate('Surname explorer');
    }
}
