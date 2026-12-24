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

namespace Fisharebest\Webtrees\Services\Composer;

use Composer\Autoload\ClassLoader;
use Composer\InstalledVersions;
use Fisharebest\Collection\Collection;
use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\FlashMessages;
use Fisharebest\Webtrees\Module\ModuleCustomInterface;
use Fisharebest\Webtrees\Services\ModuleService;

use function array_map;
use function array_unique;
use function basename;
use function in_array;
use function is_file;
use function realpath;
use function strtolower;

/**
 * Loads webtrees modules and themes that Composer installed in the vendor directory.
 */
class VendorModuleService
{
    // The package types that the webtrees-module-installer-plugin handles.
    private const array MODULE_TYPES = ['webtrees-module', 'webtrees-theme'];

    /**
     * Find and load the modules and themes in the vendor directory.
     *
     * A package that cannot be loaded is left out. So is a package whose name is already taken,
     * because the name identifies the settings of a module.
     *
     * @param array<string> $taken_names The names of the modules in modules_v4/
     *
     * @return Collection<ModuleCustomInterface> Keyed by module name
     */
    public function getVendorModules(array $taken_names = []): Collection
    {
        // Names that differ only in case are treated as the same module. Composer reports lower case names.
        $taken_names      = array_map(strtolower(...), $taken_names);
        $vendor_directory = $this->mainVendorDirectory();
        $modules          = [];

        // Composer reports a package once for each vendor directory that contains it.
        foreach (array_unique($this->getInstalledWebtreesModules()) as $package_name) {
            $module_name = basename($package_name);
            $module_file = $vendor_directory . '/' . $package_name . '/module.php';

            // Composer also reports packages that are installed elsewhere, such as in modules_v4/.
            if (!is_file($module_file) || !ModuleService::isSupportedModuleName($module_name)) {
                continue;
            }

            if (in_array($module_name, $taken_names, true)) {
                if (Auth::isAdmin()) {
                    FlashMessages::addMessage(
                        'The package ' . $package_name . ' was not loaded, because another module has the same name.',
                        'danger'
                    );
                }

                continue;
            }

            // Reserve the name before loading. A package that fails may already have declared its classes,
            // and a second copy of them would end the request.
            $taken_names[] = $module_name;

            $module = ModuleService::load($module_file);

            if ($module instanceof ModuleCustomInterface) {
                $module->setName('_' . $module_name . '_');

                $modules[$module->name()] = $module;
            }
        }

        return new Collection($modules);
    }

    /**
     * The names of all installed packages that contain a webtrees module or theme.
     *
     * @return array<string>
     */
    private function getInstalledWebtreesModules(): array
    {
        $packages = [];

        foreach (self::MODULE_TYPES as $type) {
            $packages = [...$packages, ...InstalledVersions::getInstalledPackagesByType($type)];
        }

        return $packages;
    }

    /**
     * The vendor directory whose class loader finds this file, or an empty string if there is none.
     *
     * Asking the class loaders supports a renamed vendor directory. Comparing the file ignores the
     * vendor directories that modules bring along, also when they contain a copy of webtrees.
     */
    private function mainVendorDirectory(): string
    {
        foreach (ClassLoader::getRegisteredLoaders() as $vendor_directory => $loader) {
            $file = $loader->findFile(self::class);

            if ($file !== false && realpath($file) === __FILE__) {
                return $vendor_directory;
            }
        }

        return '';
    }
}
