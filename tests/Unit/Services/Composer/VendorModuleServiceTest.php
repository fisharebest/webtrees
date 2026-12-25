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

namespace Fisharebest\Webtrees\Tests\Unit\Services\Composer;

use Composer\Autoload\ClassLoader;
use Fisharebest\Collection\Collection;
use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Clock\SystemClock;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\FlashMessages;
use Fisharebest\Webtrees\Module\ModuleCustomInterface;
use Fisharebest\Webtrees\Services\Composer\VendorModuleService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;

use function array_map;
use function basename;
use function dirname;
use function file_put_contents;
use function is_dir;
use function mkdir;
use function rmdir;
use function scandir;
use function str_repeat;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;
use function var_export;

#[CoversClass(VendorModuleService::class)]
class VendorModuleServiceTest extends TestCase
{
    private string $main_vendor;

    // The vendor directory that a module brings along.
    private string $nested_vendor;

    /** @var array<string, array<string, array{dev_requirement: bool, type: string, install_path: string}>> */
    private array $packages = [];

    protected function setUp(): void
    {
        parent::setUp();

        self::createDatabase();

        $this->main_vendor   = sys_get_temp_dir() . '/wt-vms-main-' . uniqid();
        $this->nested_vendor = sys_get_temp_dir() . '/wt-vms-nested-' . uniqid();
    }

    protected function tearDown(): void
    {
        $this->removeRecursively($this->main_vendor);
        $this->removeRecursively($this->nested_vendor);

        parent::tearDown();
    }

    public function testLoadsModulesAndThemes(): void
    {
        $this->install($this->main_vendor, 'acme/foo', $this->moduleSource('Module'));
        $this->install($this->main_vendor, 'acme/bar', $this->moduleSource('Theme'), 'webtrees-theme');
        $this->install($this->main_vendor, 'acme/baz', $this->moduleSource('Library'), 'library');

        $modules = $this->loadVendorModules();

        self::assertCount(2, $modules);
        self::assertSame('Module', $modules->get('_foo_')->title());
        self::assertSame('Theme', $modules->get('_bar_')->title());
    }

    public function testIgnoresAModuleWithoutTheCustomModuleInterface(): void
    {
        $this->install(
            $this->main_vendor,
            'acme/foo',
            '<?php return new class extends Fisharebest\Webtrees\Module\MinimalTheme {};',
            'webtrees-theme'
        );

        self::assertCount(0, $this->loadVendorModules());
    }

    public function testIgnoresAPackageInTheVendorDirectoryOfAModule(): void
    {
        $this->install($this->main_vendor, 'acme/library', null, 'library');
        $this->install($this->nested_vendor, 'acme/foo', $this->moduleSource('Nested'));

        self::assertCount(0, $this->loadVendorModules());
    }

    public function testLoadsAPackageOnceWhenAModuleBringsACopyOfIt(): void
    {
        $this->loginAsAdministrator();

        $this->install($this->main_vendor, 'acme/foo', $this->moduleSource('Main'));
        $this->install($this->nested_vendor, 'acme/foo', $this->moduleSource('Nested'));

        $modules = $this->loadVendorModules();

        self::assertCount(1, $modules);
        self::assertSame('Main', $modules->get('_foo_')->title());
        self::assertSame([], $this->messages());
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function packageNames(): array
    {
        return [
            'longest supported name' => ['acme/' . str_repeat('a', 30), true],
            'name too long'          => ['acme/' . str_repeat('a', 31), false],
            'name with a dot'        => ['acme/foo.example', false],
        ];
    }

    #[DataProvider('packageNames')]
    public function testLoadsOnlyModulesWithASupportedName(string $package, bool $is_loaded): void
    {
        $this->install($this->main_vendor, $package, $this->moduleSource('Module'));

        self::assertSame($is_loaded, $this->loadVendorModules()->has('_' . basename($package) . '_'));
    }

    public function testKeepsTheFirstOfTwoPackagesWithTheSameName(): void
    {
        $this->loginAsAdministrator();

        $this->install($this->main_vendor, 'acme/foo', $this->moduleSource('First'));
        $this->install($this->main_vendor, 'other/foo', $this->moduleSource('Second'));

        $modules = $this->loadVendorModules();

        self::assertCount(1, $modules);
        self::assertSame('First', $modules->get('_foo_')->title());
        self::assertSame(
            ['The package other/foo was not loaded, because another module has the same name.'],
            $this->messages()
        );
    }

    public function testABrokenModuleReservesItsName(): void
    {
        $this->loginAsAdministrator();

        $this->install($this->main_vendor, 'acme/foo', '<?php throw new RuntimeException("defect");');
        $this->install($this->main_vendor, 'other/foo', $this->moduleSource('Second'));

        self::assertCount(0, $this->loadVendorModules());
        self::assertContains(
            'The package other/foo was not loaded, because another module has the same name.',
            $this->messages()
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function takenNames(): array
    {
        return [
            'same case'  => ['foo'],
            'upper case' => ['Foo'],
        ];
    }

    #[DataProvider('takenNames')]
    public function testSkipsAPackageWithTheNameOfACustomModule(string $taken_name): void
    {
        $this->loginAsAdministrator();

        $this->install($this->main_vendor, 'acme/foo', '<?php throw new RuntimeException("included");');

        self::assertCount(0, $this->loadVendorModules([$taken_name]));
        self::assertSame(
            ['The package acme/foo was not loaded, because another module has the same name.'],
            $this->messages()
        );
    }

    public function testShowsASkippedPackageOnlyToAdministrators(): void
    {
        $this->install($this->main_vendor, 'acme/foo', $this->moduleSource('Module'));

        self::assertCount(0, $this->loadVendorModules(['foo']));
        self::assertSame([], $this->messages());
    }

    public function testIgnoresAPackageThatIsInstalledInModulesV4(): void
    {
        $this->loginAsAdministrator();

        // An installer plugin puts the package into modules_v4/, so its name is taken by the package itself.
        $this->install($this->main_vendor, 'acme/foo', null);

        self::assertCount(0, $this->loadVendorModules(['foo']));
        self::assertSame([], $this->messages());
    }

    public function testABrokenModuleDoesNotAffectTheOthers(): void
    {
        $this->install($this->main_vendor, 'acme/broken', '<?php throw new RuntimeException("defect");');
        $this->install($this->main_vendor, 'acme/empty', null);
        $this->install($this->main_vendor, 'acme/foo', $this->moduleSource('Module'));

        $modules  = $this->loadVendorModules();
        $messages = $this->messages();

        self::assertCount(1, $modules);
        self::assertTrue($modules->has('_foo_'));
        self::assertCount(1, $messages);
        self::assertStringContainsString('defect', $messages[0]);
    }

    /**
     * Create a package and register it like Composer does.
     *
     * @param string|null $source The content of module.php, or null for a package without this file
     */
    private function install(string $vendor, string $package, string|null $source, string $type = 'webtrees-module'): void
    {
        mkdir($vendor . '/' . $package, 0o777, true);

        if ($source !== null) {
            file_put_contents($vendor . '/' . $package . '/module.php', $source);
        }

        $this->packages[$vendor][$package] = [
            'dev_requirement' => false,
            'type'            => $type,
            'install_path'    => $vendor . '/composer/../' . $package,
        ];
    }

    /**
     * Run the service with a class loader for each vendor directory that contains a package.
     *
     * @param array<string> $taken_names
     *
     * @return Collection<ModuleCustomInterface>
     */
    private function loadVendorModules(array $taken_names = []): Collection
    {
        // This also loads the class, so that the class loaders of the test are never used to load it.
        $service_file = (string) (new ReflectionClass(VendorModuleService::class))->getFileName();

        // Composer builds the path of a class file from the directory of the class loader.
        $class_files = [
            $this->main_vendor   => dirname($service_file) . '/../Composer/VendorModuleService.php',
            $this->nested_vendor => $this->nested_vendor . '/fisharebest/webtrees/VendorModuleService.php',
        ];

        $loaders = [];

        // The class loader that is registered last is asked first.
        foreach ($class_files as $vendor => $class_file) {
            if (!isset($this->packages[$vendor])) {
                continue;
            }

            $installed = ['root' => [], 'versions' => $this->packages[$vendor]];

            mkdir($vendor . '/composer');
            file_put_contents($vendor . '/composer/installed.php', '<?php return ' . var_export($installed, true) . ';');

            $loader = new ClassLoader($vendor);
            $loader->addClassMap([VendorModuleService::class => $class_file]);
            $loader->register(true);

            $loaders[] = $loader;
        }

        try {
            return (new VendorModuleService())->getVendorModules($taken_names);
        } finally {
            foreach ($loaders as $loader) {
                $loader->unregister();
            }
        }
    }

    private function loginAsAdministrator(): void
    {
        $user = (new UserService(new SystemClock()))->create('admin', 'Admin', 'admin@example.com', 'secret');
        $user->setPreference(UserInterface::PREF_IS_ADMINISTRATOR, '1');

        Auth::login($user);
    }

    /**
     * @return array<string>
     */
    private function messages(): array
    {
        return array_map(static fn (object $message): string => $message->text, FlashMessages::getMessages());
    }

    private function moduleSource(string $title): string
    {
        return <<<PHP
            <?php

            use Fisharebest\Webtrees\Module\AbstractModule;
            use Fisharebest\Webtrees\Module\ModuleCustomInterface;
            use Fisharebest\Webtrees\Module\ModuleCustomTrait;

            return new class extends AbstractModule implements ModuleCustomInterface {
                use ModuleCustomTrait;

                public function title(): string
                {
                    return '$title';
                }
            };
            PHP;
    }

    private function removeRecursively(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $entries = scandir($directory);

        if ($entries === false) {
            return;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $directory . '/' . $entry;

            if (is_dir($path)) {
                $this->removeRecursively($path);
            } else {
                unlink($path);
            }
        }

        rmdir($directory);
    }
}
