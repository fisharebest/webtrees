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

namespace Fisharebest\Webtrees\Http\Controllers;

use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Enums\AccessLevel;
use Fisharebest\Webtrees\FlashMessages;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\ViewResponseTrait;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Module\ModuleInterface;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validate;
use Psr\Http\Message\ResponseInterface;

use function array_column;
use function array_diff;
use function array_flip;
use function count;
use function in_array;
use function redirect;
use function route;

abstract class AbstractModuleComponent
{
    use ViewResponseTrait;

    /** @var class-string<ModuleInterface> */
    protected const string COMPONENT = ModuleInterface::class;

    public function __construct(
        protected ModuleService $module_service,
        private TreeService $tree_service,
        private Validate $validate,
    ) {
    }

    protected function listComponents(string $title, string $description): ResponseInterface
    {
        $this->layout = 'layouts/administration';

        $interface    = static::COMPONENT;
        $modules      = $this->module_service->findByInterface($interface, true, true);
        $uses_access  = $this->module_service->componentsWithAccess()->contains($interface);
        $uses_sorting = $this->module_service->componentOrderColumn($interface) !== null;

        $access_summary = $modules
            ->mapWithKeys(function (ModuleInterface $module) use ($interface): array {
                $access_levels = $this->tree_service->all()
                    ->map(static fn (Tree $tree): AccessLevel => $module->accessLevel($tree, $interface))
                    ->unique()
                    ->values()
                    ->map(static fn (AccessLevel $level): string => $level->label())
                    ->array();

                return [$module->name() => $access_levels];
            })
            ->array();

        return $this->viewResponse('admin/components', [
            'description'    => $description,
            'interface'      => $interface,
            'modules'        => $modules,
            'title'          => $title,
            'trees'          => $this->tree_service->all(),
            'uses_access'    => $uses_access,
            'uses_sorting'   => $uses_sorting,
            'access_summary' => $access_summary,
        ]);
    }

    /**
     * @param array<mixed> $modules
     * @param array<mixed> $enabled
     * @param array<mixed> $access
     */
    public function post(array $modules = [], array $enabled = [], array $access = []): ResponseInterface
    {
        $this->validate->stringList($modules, 'modules');
        $this->validate->stringList($enabled, 'enabled');
        $this->validate->nestedStringArray($access, 'access');

        $components = $this->module_service->findByInterface(static::COMPONENT, true);
        $order      = array_flip($modules);
        $column     = $this->module_service->componentOrderColumn(static::COMPONENT);

        // Only an unchecked box may be omitted, never an entire module.
        if (count($modules) !== $components->count() || array_diff($enabled, $modules) !== []) {
            throw new HttpBadRequestException('Invalid module selection.');
        }

        $uses_access = $this->module_service->componentsWithAccess()->contains(static::COMPONENT);
        $trees       = $uses_access ? $this->tree_service->all() : [];
        $levels      = array_column(AccessLevel::cases(), null, 'value');

        foreach ($components as $module) {
            $name = $module->name();
            if (!isset($order[$name])) {
                throw new HttpBadRequestException('Missing module.');
            }

            foreach ($trees as $tree) {
                $value = $access[$name][$tree->id()] ?? '';
                if (!isset($levels[$value])) {
                    throw new HttpBadRequestException('Invalid module access level.');
                }
            }
        }

        foreach ($components as $module) {
            $name = $module->name();
            $this->updateStatus($module, in_array($name, $enabled, true));

            if ($column !== null) {
                DB::query(table: 'module')
                    ->whereEqual('module_name', $name)
                    ->update([$column => $order[$name]]);
            }

            foreach ($trees as $tree) {
                $access_level = $levels[$access[$name][$tree->id()]];

                if ($access_level !== $module->accessLevel($tree, static::COMPONENT)) {
                    DB::query(table: 'module_privacy')->insertOrUpdate([
                        'module_name' => $name,
                        'gedcom_id'   => $tree->id(),
                        'interface'   => static::COMPONENT,
                    ], [
                        'access_level' => $access_level->value,
                    ]);
                }
            }
        }

        if (static::COMPONENT !== ModuleInterface::class) {
            FlashMessages::addMessage(I18N::translate('The website preferences have been updated.'), 'success');
        }

        return redirect(route(static::class));
    }

    private function updateStatus(ModuleInterface $module, bool $enabled): void
    {
        if ($enabled === $module->isEnabled()) {
            return;
        }

        DB::query(table: 'module')
            ->whereEqual('module_name', $module->name())
            ->update(['status' => $enabled ? 'enabled' : 'disabled']);

        if ($enabled) {
            $message = I18N::translate('The module "%s" has been enabled.', $module->title());
        } else {
            $message = I18N::translate('The module "%s" has been disabled.', $module->title());
        }

        FlashMessages::addMessage($message, 'success');
    }
}
