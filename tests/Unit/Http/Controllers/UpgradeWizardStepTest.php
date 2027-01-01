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

namespace Fisharebest\Webtrees\Tests\Unit\Http\Controllers;

use Exception;
use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Clock\SystemClock;
use Fisharebest\Webtrees\Contracts\FilesystemFactoryInterface;
use Fisharebest\Webtrees\Enums\HttpStatusCode;
use Fisharebest\Webtrees\Http\Controllers\UpgradeWizardStep;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Exceptions\HttpInternalServerErrorException;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\GedcomExportService;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\MaintenanceModeService;
use Fisharebest\Webtrees\Services\PendingChangesService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UpgradeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Collection\Collection;
use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(UpgradeWizardStep::class)]
class UpgradeWizardStepTest extends TestCase
{
    private FilesystemFactoryInterface $original_filesystem;
    private Filesystem $storage;

    protected function setUp(): void
    {
        parent::setUp();
        self::createDatabase();

        $this->original_filesystem = Registry::filesystem();
        $this->storage             = new Filesystem(new InMemoryFilesystemAdapter());
        $factory                   = self::createStub(FilesystemFactoryInterface::class);
        $factory->method('root')->willReturn($this->storage);
        $factory->method('data')->willReturn($this->storage);
        Registry::filesystem($factory);
    }

    protected function tearDown(): void
    {
        Registry::filesystem($this->original_filesystem);
        parent::tearDown();
    }

    private function controller(UpgradeService|null $upgrade_service = null): UpgradeWizardStep
    {
        return new UpgradeWizardStep(
            new GedcomExportService(new Psr17Factory(), new Psr17Factory()),
            new MaintenanceModeService(__DIR__ . '/../../../data/'),
            new PendingChangesService(new GedcomImportService()),
            $upgrade_service ?? self::createStub(UpgradeService::class),
            new SystemClock(),
        );
    }

    public function testIgnoreStepInvalid(): void
    {
        $response = $this->controller()->get('Invalid');

        self::assertSame(HttpStatusCode::NoContent->value, $response->getStatusCode());
    }

    public function testStepCheckOK(): void
    {
        $mock_upgrade_service = self::createStub(UpgradeService::class);
        $mock_upgrade_service->method('latestVersion')->willReturn('999.999.999');
        $response = $this->controller($mock_upgrade_service)->get();

        self::assertSame(HttpStatusCode::OK->value, $response->getStatusCode());
    }

    public function testStepCheckUnavailable(): void
    {
        $this->expectException(HttpInternalServerErrorException::class);

        $mock_upgrade_service = self::createStub(UpgradeService::class);
        $mock_upgrade_service->method('latestVersion')->willReturn('');
        $this->controller($mock_upgrade_service)->get('Check');
    }

    public function testStepCheckFail(): void
    {
        $this->expectException(HttpInternalServerErrorException::class);

        $mock_upgrade_service = self::createStub(UpgradeService::class);
        $mock_upgrade_service->method('latestVersion')->willReturn('0.0.0');
        $this->controller($mock_upgrade_service)->get('Check');
    }

    public function testStepPrepare(): void
    {
        $this->storage->write('data/tmp/upgrade/old.txt', 'old');
        $response = $this->controller()->get('Prepare');

        self::assertSame(HttpStatusCode::OK->value, $response->getStatusCode());
        self::assertTrue($this->storage->directoryExists('data/tmp/upgrade'));
        self::assertFalse($this->storage->fileExists('data/tmp/upgrade/old.txt'));
    }

    public function testStepPending(): void
    {
        $response = $this->controller()->get('Pending');

        self::assertSame(HttpStatusCode::OK->value, $response->getStatusCode());
    }

    public function testStepPendingExist(): void
    {
        $tree_service = new TreeService(new GedcomImportService());
        $tree         = $tree_service->create('name', 'title');
        $user         = (new UserService(new SystemClock()))->create('user', 'name', 'email', 'password');

        Auth::login($user);
        $tree->createIndividual("0 @@ INDI\n1 NAME Joe Bloggs");

        $response = $this->controller()->get('Pending');

        self::assertSame(HttpStatusCode::InternalServerError->value, $response->getStatusCode());
    }

    public function testStepExport(): void
    {
        $tree       = $this->importTree('demo.ged');
        $controller = $this->controller();
        $response   = $controller->get('Export', $tree);

        self::assertSame(HttpStatusCode::OK->value, $response->getStatusCode());

        // Now overwrite the file we just created
        $response = $controller->get('Export', $tree);

        self::assertSame(HttpStatusCode::OK->value, $response->getStatusCode());
        $files = $this->storage->listContents('')->toArray();
        self::assertCount(1, $files);
        self::assertStringContainsString('0 HEAD', $this->storage->read($files[0]->path()));
    }

    public function testStepExportRequiresTree(): void
    {
        $this->expectException(HttpBadRequestException::class);
        $this->controller()->get('Export');
    }

    public function testStepDownloadFails(): void
    {
        $this->expectException(HttpInternalServerErrorException::class);

        $mock_upgrade_service = self::createStub(UpgradeService::class);
        $mock_upgrade_service->method('downloadFile')->will($this->throwException(new Exception()));
        $this->controller($mock_upgrade_service)->get('Download');
    }

    public function testStepDownload(): void
    {
        $mock_upgrade_service = self::createStub(UpgradeService::class);
        $mock_upgrade_service->method('downloadFile')->willReturn(123456);
        $response = $this->controller($mock_upgrade_service)->get('Download');

        self::assertSame(HttpStatusCode::OK->value, $response->getStatusCode());
    }

    public function testStepUnzip(): void
    {
        $mock_upgrade_service = self::createStub(UpgradeService::class);
        $mock_upgrade_service->method('webtreesZipContents')->willReturn(new Collection());
        $response = $this->controller($mock_upgrade_service)->get('Unzip');

        self::assertSame(HttpStatusCode::OK->value, $response->getStatusCode());
    }
}
