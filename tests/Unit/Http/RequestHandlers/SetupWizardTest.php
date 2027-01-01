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

namespace Fisharebest\Webtrees\Tests\Unit\Http\RequestHandlers;

use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Enums\HttpRequestMethod;
use Fisharebest\Webtrees\Enums\HttpStatusCode;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\RequestHandlers\SetupWizard;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Schema\WebtreesSchema;
use Fisharebest\Webtrees\Site;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Webtrees;
use Fisharebest\Collection\Collection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

use function bin2hex;
use function file_exists;
use function file_put_contents;
use function random_bytes;
use function unlink;
use function view;

#[CoversClass(SetupWizard::class)]
class SetupWizardTest extends TestCase
{
    public function testFirstStepIgnoresQueryParameters(): void
    {
        $request = self::createRequest(query: ['step' => '3', 'dbtype' => 'sqlite']);
        $html    = (string) Registry::container()->get(SetupWizard::class)->handle($request)->getBody();

        self::assertStringContainsString('id="lang"', $html);
        self::assertStringContainsString('name="dbtype" type="hidden" value="mysql"', $html);
    }

    /** @param array<string,mixed> $fields */
    #[TestWith([['step' => '7']])]
    #[TestWith([['step' => '4', 'dbtype' => 'unknown']])]
    #[TestWith([['step' => '5', 'dbpass' => ['unexpected']]])]
    #[TestWith([['step' => '5', 'dbverify' => 'invalid']])]
    #[TestWith([['dbname' => "\xff"]])]
    public function testInvalidWizardFieldsAreRejected(array $fields): void
    {
        $request = self::createRequest('POST')->withParsedBody($fields);
        $wizard  = Registry::container()->get(SetupWizard::class);

        $this->expectException(HttpBadRequestException::class);
        $wizard->handle($request);
    }

    public function testMariaDbConnectionErrorsPreserveTheSelectedDriver(): void
    {
        $request = self::createRequest('POST', params: [
            'step'   => '5',
            'dbtype' => 'mariadb',
            'dbkey'  => 'missing-' . bin2hex(random_bytes(8)),
        ]);
        $html = (string) Registry::container()->get(SetupWizard::class)->handle($request)->getBody();

        self::assertStringContainsString('data-wt-setup-mysql-connection', $html);
        self::assertStringContainsString('name="dbtype" type="hidden" value="mariadb"', $html);
    }

    public function testFirebirdConnectionView(): void
    {
        $html = view('setup/step-4-database-firebird', [
            'dbca'     => '',
            'dbcert'   => '',
            'dbhost'   => 'localhost',
            'dbkey'    => '',
            'dbname'   => '/var/db/family & friends.fdb',
            'dbpass'   => 'secret',
            'dbport'   => '3050',
            'dbtype'   => 'firebird',
            'dbuser'   => 'SYSDBA',
            'dbverify' => '',
            'errors'   => new Collection(),
            'lang'     => 'en-US',
            'tblpfx'   => 'wt_',
            'warnings' => new Collection(),
            'wtemail'  => '',
            'wtname'   => '',
            'wtpass'   => '',
            'wtuser'   => '',
        ]);

        self::assertStringContainsString('Database connection', $html);
        self::assertStringContainsString('Firebird', $html);
        self::assertStringContainsString('name="dbtype" type="hidden" value="firebird"', $html);
        self::assertStringContainsString('name="dbport" pattern="\d+" type="text" value="3050"', $html);
        self::assertStringContainsString('name="dbname" type="text" value="/var/db/family &amp; friends.fdb"', $html);
        self::assertStringContainsString('name="step" type="submit" value="5"', $html);
        self::assertStringContainsString('name="step" type="submit" value="3"', $html);
    }

    /**
     * @return list<array{int,bool}>
     */
    public static function recoverySchemaVersions(): array
    {
        return [[22, true], [23, false], [46, false]];
    }

    #[DataProvider('recoverySchemaVersions')]
    public function testExistingDatabaseShowsRecoveryInsteadOfAdministratorForm(int $schema_version, bool $show_media_instructions): void
    {
        $database = 'setup-recovery-' . bin2hex(random_bytes(8));
        $filename = Webtrees::DATA_DIR . $database . '.sqlite';

        try {
            DB::connect(
                driver: 'sqlite',
                host: '',
                port: '',
                database: $database,
                username: '',
                password: '',
                prefix: 'wt_',
                key: '',
                certificate: '',
                ca: '',
                verify_certificate: false,
            );
            $schema = new WebtreesSchema();
            $schema->updateSchema();
            $schema->seedDatabase();
            DB::query(table: 'site_setting')->whereEqual('setting_name', 'WT_SCHEMA_VERSION')
                ->update(['setting_value' => (string) $schema_version]);
            DB::query(table: 'user')->insert([
                'user_name' => 'existing-admin',
                'real_name' => 'Existing Administrator',
                'email'     => 'existing@example.com',
                'password'  => 'original-password',
            ]);

            $wizard = Registry::container()->get(SetupWizard::class);
            $request = self::createRequest(HttpRequestMethod::POST->value, params: [
                'step'   => '5',
                'dbtype' => 'sqlite',
                'dbname' => $database,
                'tblpfx' => 'wt_',
            ]);

            $html = (string) $wizard->handle($request)->getBody();

            self::assertStringContainsString('An existing webtrees installation was found', $html);
            self::assertStringNotContainsString('name="wtpass"', $html);
            if ($show_media_instructions) {
                self::assertStringContainsString('move your media folder from media/ to data/media/', $html);
                self::assertStringContainsString('already stored in the webtrees data folder do not need to be moved', $html);
                self::assertStringContainsString('After the upgrade, you may need to move', $html);
            } else {
                self::assertStringNotContainsString('media firewall', $html);
            }
        } finally {
            self::createDatabase();
            foreach ([$filename, $filename . '-wal', $filename . '-shm'] as $path) {
                if (file_exists($path)) {
                    unlink($path);
                }
            }
        }
    }

    public function testRecoveryFinishesWithoutCreatingAnAdministrator(): void
    {
        if (file_exists(Webtrees::CONFIG_FILE)) {
            self::markTestSkipped('This test would overwrite data/config.ini.php');
        }

        $database = 'setup-recovery-' . bin2hex(random_bytes(8));
        $filename = Webtrees::DATA_DIR . $database . '.sqlite';

        // The wizard reads the schema version, which would stay cached for the next database.
        $preferences       = Site::$preferences;
        Site::$preferences = [];

        try {
            DB::connect(
                driver: 'sqlite',
                host: '',
                port: '',
                database: $database,
                username: '',
                password: '',
                prefix: 'wt_',
                key: '',
                certificate: '',
                ca: '',
                verify_certificate: false,
            );
            $schema = new WebtreesSchema();
            $schema->updateSchema();
            $schema->seedDatabase();
            DB::query(table: 'user')->insert([
                'user_name' => 'existing-admin',
                'real_name' => 'Existing Administrator',
                'email'     => 'existing@example.com',
                'password'  => 'original-password',
            ]);

            $wizard = Registry::container()->get(SetupWizard::class);
            $request = self::createRequest(HttpRequestMethod::POST->value, params: [
                'step'    => '6',
                'baseurl' => 'https://example.com',
                'dbtype'  => 'sqlite',
                'dbname'  => $database,
                'tblpfx'  => 'wt_',
            ]);

            $response = $wizard->handle($request);

            self::assertSame(HttpStatusCode::Found->value, $response->getStatusCode());
            self::assertSame('https://example.com', $response->getHeaderLine('location'));
            self::assertFileExists(Webtrees::CONFIG_FILE);
            self::assertSame(1, DB::query(table: 'user')->whereGreaterThan('user_id', 0)->count());
        } finally {
            Site::$preferences = $preferences;
            self::createDatabase();
            foreach ([$filename, $filename . '-wal', $filename . '-shm', Webtrees::CONFIG_FILE] as $path) {
                if (file_exists($path)) {
                    unlink($path);
                }
            }
        }
    }

    public function testSinglePhpGedViewPrefixIsSelectedAutomatically(): void
    {
        $database = 'setup-pgv-' . bin2hex(random_bytes(8));
        $filename = Webtrees::DATA_DIR . $database . '.sqlite';

        try {
            DB::connect(
                driver: 'sqlite',
                host: '',
                port: '',
                database: $database,
                username: '',
                password: '',
                prefix: 'wt_',
                key: '',
                certificate: '',
                ca: '',
                verify_certificate: false,
            );
            DB::connection()->pdo()->exec('CREATE TABLE pgv_site_setting (site_setting_name TEXT, site_setting_value TEXT)');
            DB::connection()->pdo()->exec("INSERT INTO pgv_site_setting VALUES ('PGV_SCHEMA_VERSION', '14')");

            $wizard = Registry::container()->get(SetupWizard::class);
            $request = self::createRequest(HttpRequestMethod::POST->value, params: [
                'step'   => '5',
                'dbtype' => 'sqlite',
                'dbname' => $database,
                'tblpfx' => 'wt_',
            ]);
            $html = (string) $wizard->handle($request)->getBody();

            self::assertStringContainsString('name="pgvpfx" type="hidden" value="pgv_"', $html);
            self::assertStringNotContainsString('id="pgvpfx"', $html);

            $request = self::createRequest(HttpRequestMethod::POST->value, params: [
                'step'   => '5',
                'dbtype' => 'sqlite',
                'dbname' => $database,
                'tblpfx' => 'pgv_',
            ]);
            $html = (string) $wizard->handle($request)->getBody();
            self::assertStringContainsString('webtrees and PhpGedView must use different table prefixes', $html);
        } finally {
            self::createDatabase();
            foreach ([$filename, $filename . '-wal', $filename . '-shm'] as $path) {
                if (file_exists($path)) {
                    unlink($path);
                }
            }
        }
    }

    public function testPhpGedViewConfigSelectsFromMultiplePrefixes(): void
    {
        $database = 'setup-pgv-' . bin2hex(random_bytes(8));
        $filename = Webtrees::DATA_DIR . $database . '.sqlite';
        $config_path = Webtrees::ROOT_DIR . 'config.php';
        self::assertFileDoesNotExist($config_path);

        try {
            DB::connect(
                driver: 'sqlite',
                host: '',
                port: '',
                database: $database,
                username: '',
                password: '',
                prefix: 'wt_',
                key: '',
                certificate: '',
                ca: '',
                verify_certificate: false,
            );
            DB::connection()->pdo()->exec('CREATE TABLE pgv_site_setting (site_setting_name TEXT, site_setting_value TEXT)');
            DB::connection()->pdo()->exec("INSERT INTO pgv_site_setting VALUES ('PGV_SCHEMA_VERSION', '14')");
            DB::connection()->pdo()->exec('CREATE TABLE family_site_setting (site_setting_name TEXT, site_setting_value TEXT)');
            DB::connection()->pdo()->exec("INSERT INTO family_site_setting VALUES ('PGV_SCHEMA_VERSION', '14')");

            $wizard = Registry::container()->get(SetupWizard::class);
            $request = self::createRequest(HttpRequestMethod::POST->value, params: [
                'step'   => '5',
                'dbtype' => 'sqlite',
                'dbname' => $database,
                'tblpfx' => 'wt_',
            ]);

            $html = (string) $wizard->handle($request)->getBody();
            self::assertStringContainsString('<select class="form-select" id="pgvpfx" name="pgvpfx">', $html);
            self::assertStringContainsString('value="family_"', $html);
            self::assertStringContainsString('value="pgv_"', $html);

            $request = self::createRequest(HttpRequestMethod::POST->value, params: [
                'step'     => '5',
                'dbtype'   => 'sqlite',
                'dbname'   => $database,
                'tblpfx'   => 'wt_',
                'pgvpfx'   => 'family_',
                'pgvindex' => '/srv/index',
            ]);
            $html = (string) $wizard->handle($request)->getBody();
            self::assertStringContainsString('value="family_" selected', $html);
            self::assertStringContainsString('name="pgvindex" type="text" value="/srv/index"', $html);

            $request = self::createRequest(HttpRequestMethod::POST->value, params: [
                'step'   => '5',
                'dbtype' => 'sqlite',
                'dbname' => $database,
                'tblpfx' => 'wt_',
            ]);
            self::assertNotFalse(file_put_contents($config_path, '<?php $TBLPREFIX = "pgv_"; $INDEX_DIRECTORY = "./index/";'));
            $html = (string) $wizard->handle($request)->getBody();
            self::assertStringContainsString('name="pgvpfx" type="hidden" value="pgv_"', $html);
            self::assertStringNotContainsString('id="pgvpfx"', $html);
            self::assertStringContainsString('name="pgvindex" type="text" value="' . Webtrees::ROOT_DIR . './index/"', $html);

            self::assertNotFalse(file_put_contents($config_path, '<?php $TBLPREFIX = "missing_"; $INDEX_DIRECTORY = "./index/";'));
            $html = (string) $wizard->handle($request)->getBody();
            self::assertStringContainsString('does not match this database', $html);
        } finally {
            if (file_exists($config_path)) {
                unlink($config_path);
            }
            self::createDatabase();
            foreach ([$filename, $filename . '-wal', $filename . '-shm'] as $path) {
                if (file_exists($path)) {
                    unlink($path);
                }
            }
        }
    }

    public function testPhpGedViewImportViewDoesNotAskForAdministratorCredentials(): void
    {
        $html = view('setup/step-5-phpgedview', [
            'dbca'         => '',
            'dbcert'       => '',
            'dbhost'       => 'localhost',
            'dbkey'        => '',
            'dbname'       => 'family',
            'dbpass'       => 'secret',
            'dbport'       => '3306',
            'dbtype'       => 'mysql',
            'dbuser'       => 'user',
            'dbverify'     => '',
            'errors'       => new Collection(),
            'lang'         => 'en-US',
            'pgvindex'     => '/srv/index',
            'pgvpfx'       => 'pgv_',
            'pgv_prefixes' => [],
            'tblpfx'       => 'wt_',
            'warnings'     => new Collection(),
        ]);

        self::assertStringContainsString('name="pgvpfx" type="hidden"', $html);
        self::assertStringContainsString('value="pgv_"', $html);
        self::assertStringContainsString('name="pgvindex"', $html);
        self::assertStringContainsString('move your media folder from media/ to data/media/', $html);
        self::assertStringContainsString('Media files are not moved automatically.', $html);
        self::assertStringContainsString('PhpGedView media firewall', $html);
        self::assertStringContainsString('value="/srv/index"', $html);
        self::assertStringNotContainsString('name="wtpass"', $html);
        self::assertStringContainsString('name="step" type="submit" value="6"', $html);
    }

    public function testWebtreesRecoveryViewPreservesConnectionWithoutAskingForAdministratorCredentials(): void
    {
        $html = view('setup/step-5-webtrees', [
            'dbca'     => '',
            'dbcert'   => '',
            'dbhost'   => 'localhost',
            'dbkey'    => '',
            'dbname'   => 'family',
            'dbpass'   => 'secret',
            'dbport'   => '3306',
            'dbtype'   => 'mysql',
            'dbuser'   => 'user',
            'dbverify' => '',
            'errors'   => new Collection(),
            'lang'     => 'en-US',
            'schema_version' => 46,
            'tblpfx'   => 'wt_',
            'warnings' => new Collection(),
        ]);

        self::assertStringContainsString('existing webtrees installation was found', $html);
        self::assertStringContainsString('name="dbname" type="hidden" value="family"', $html);
        self::assertStringContainsString('name="tblpfx" type="hidden" value="wt_"', $html);
        self::assertStringNotContainsString('name="wtpass"', $html);
        self::assertStringNotContainsString('name="pgvpfx"', $html);
        self::assertStringContainsString('name="step" type="submit" value="6"', $html);
    }
}
