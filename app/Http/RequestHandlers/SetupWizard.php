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

namespace Fisharebest\Webtrees\Http\RequestHandlers;

use Exception;
use Fisharebest\Database\Driver;
use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Factories\CacheFactory;
use Fisharebest\Webtrees\Factories\LanguageFactory;
use Fisharebest\Webtrees\Http\BaseUrlFactory;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Parameters\RequestBody;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Schema\WebtreesSchema;
use Fisharebest\Webtrees\Services\PhpGedViewImportService;
use Fisharebest\Webtrees\Services\PhpService;
use Fisharebest\Webtrees\Services\ServerCheckService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Session;
use Fisharebest\Webtrees\Validate;
use Fisharebest\Webtrees\Webtrees;
use LogicException;
use PDOException;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;
use Throwable;

use function array_column;
use function array_intersect_key;
use function count;
use function e;
use function file_exists;
use function file_get_contents;
use function file_put_contents;
use function in_array;
use function is_dir;
use function is_file;
use function is_string;
use function random_bytes;
use function realpath;
use function redirect;
use function response;
use function touch;
use function unlink;
use function view;

final class SetupWizard implements RequestHandlerInterface
{
    private const string DEFAULT_DBTYPE = Driver::MySQL->value;
    private const string DEFAULT_PREFIX = 'wt_';
    private const array  DEFAULT_DATA   = [
        'baseurl'  => '',
        'lang'     => '',
        'dbtype'   => self::DEFAULT_DBTYPE,
        'dbhost'   => '',
        'dbport'   => '',
        'dbuser'   => '',
        'dbpass'   => '',
        'dbname'   => '',
        'tblpfx'   => self::DEFAULT_PREFIX,
        'dbkey'    => '',
        'dbcert'   => '',
        'dbca'     => '',
        'dbverify' => '',
        'wtname'   => '',
        'wtuser'   => '',
        'wtpass'   => '',
        'wtemail'  => '',
        'pgvpfx'   => '',
        'pgvindex' => '',
    ];

    public function __construct(
        private readonly WebtreesSchema $webtrees_schema,
        private readonly LanguageFactory $language_factory,
        private readonly PhpService $php_service,
        private readonly ServerCheckService $server_check_service,
        private readonly UserService $user_service,
        private readonly ClockInterface $clock,
        private readonly PhpGedViewImportService $phpgedview_import_service,
        private readonly Validate $validate,
        private readonly BaseUrlFactory $base_url_factory,
    ) {
    }

    /** @param array<string,mixed> $data */
    private function databaseConnectionForm(array $data): ResponseInterface
    {
        $data['mysql_local'] = 'localhost:' . $this->php_service->pdoMysqlDefaultSocket();
        $driver = $data['dbtype'] === Driver::MariaDB->value ? Driver::MySQL->value : $data['dbtype'];

        return response(view('layouts/setup', ['content' => view('setup/step-4-database-' . $driver, $data)]));
    }

    /**
     * Installation wizard - check user input and proceed to the next step.
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        // Some functions need a cache, but we don't have one yet.
        Registry::cache(new CacheFactory());

        // We will need an IP address for the logs.
        $ip_address = $request->getServerParams()['REMOTE_ADDR'] ?? null;
        $request    = $request->withAttribute('client-ip', is_string($ip_address) ? $ip_address : '127.0.0.1');

        Registry::container()->set(ServerRequestInterface::class, $request);

        // Installation runs before the router and accepts only the wizard's form fields.
        $fields = (new RequestBody($request))->all();
        $this->validate->stringArray($fields, 'setup');
        $step = $fields['step'] ?? '1';
        $data = array_intersect_key($fields, self::DEFAULT_DATA) + self::DEFAULT_DATA;

        if (!in_array($step, ['1', '2', '3', '4', '5', '6'], true)) {
            throw new HttpBadRequestException('Invalid setup step.');
        }

        $this->validate->inArray($data['dbtype'], array_column(Driver::cases(), 'value'), 'dbtype');
        $this->validate->inArray($data['dbverify'], ['', '0', '1'], 'dbverify');

        if ($data['lang'] === '') {
            $data['lang'] = $this->language_factory->fromRequest($request)->languageTag();
        }

        I18N::init($data['lang']);

        $data['cpu_limit']    = $this->php_service->maxExecutionTime();
        $data['memory_limit'] = $this->php_service->memoryLimit();

        // Only show database errors after the user has chosen a driver.
        $data['errors']   = $this->server_check_service->serverErrors((int) $step >= 4 ? $data['dbtype'] : '');
        $data['warnings'] = $this->server_check_service->serverWarnings();

        if (!$this->checkFolderIsWritable(Webtrees::DATA_DIR)) {
            $data['errors']->push(
                '<code>' . e(realpath(Webtrees::DATA_DIR)) . '</code><br>' .
                I18N::translate('Oops! webtrees was unable to create files in this folder.') . ' ' .
                I18N::translate('This usually means that you need to change the folder permissions to 777.'),
            );
        }

        return match ($step) {
            '1' => $this->step1Language($data),
            '2' => $this->step2CheckServer($data),
            '3' => $this->step3DatabaseType($data),
            '4' => $this->step4DatabaseConnection($data),
            '5' => $this->step5Administrator($data),
            '6' => $this->step6Install($data),
        };
    }

    /**
     * Check we can write to the data folder.
     */
    private function checkFolderIsWritable(string $data_dir): bool
    {
        $text1 = random_bytes(32);

        try {
            file_put_contents($data_dir . 'test.txt', $text1);
            $text2 = file_get_contents(Webtrees::DATA_DIR . 'test.txt');
            unlink(Webtrees::DATA_DIR . 'test.txt');
        } catch (Exception) {
            return false;
        }

        return $text1 === $text2;
    }

    /**
     * @param array<string,mixed> $data
     */
    private function step1Language(array $data): ResponseInterface
    {
        return response(view('layouts/setup', ['content' => view('setup/step-1-language', $data)]));
    }

    /**
     * @param array<string,mixed> $data
     */
    private function step2CheckServer(array $data): ResponseInterface
    {
        return response(view('layouts/setup', ['content' => view('setup/step-2-server-checks', $data)]));
    }

    /**
     * @param array<string,mixed> $data
     */
    private function step3DatabaseType(array $data): ResponseInterface
    {
        if ($data['errors']->isNotEmpty()) {
            return response(view('layouts/setup', ['content' => view('setup/step-2-server-checks', $data)]));
        }

        return response(view('layouts/setup', ['content' => view('setup/step-3-database-type', $data)]));
    }

    /**
     * @param array<string,mixed> $data
     */
    private function step4DatabaseConnection(array $data): ResponseInterface
    {
        if ($data['errors']->isNotEmpty()) {
            return $this->step3DatabaseType($data);
        }

        return $this->databaseConnectionForm($data);
    }

    /**
     * @param array<string,mixed> $data
     */
    private function step5Administrator(array $data): ResponseInterface
    {
        $default_port = match (Driver::from($data['dbtype'])) {
            Driver::MariaDB,
            Driver::MySQL      => '3306',
            Driver::PostgreSQL => '5432',
            Driver::SQLite,
            Driver::SqlServer,
            Driver::Firebird   => '',
        };

        // Use default port, if none specified.
        $data['dbport'] = $data['dbport'] !== '' ? $data['dbport'] : $default_port;

        // Validate SSL certificate files exist when specified.
        foreach (['dbkey', 'dbcert', 'dbca'] as $key) {
            if ($data[$key] !== '' && !file_exists(Webtrees::ROOT_DIR . 'data/' . $data[$key])) {
                $data['errors']->push(I18N::translate('The file “%s” does not exist.', $data[$key]));
            }
        }

        if ($data['errors']->isNotEmpty()) {
            return $this->databaseConnectionForm($data);
        }

        try {
            $this->connectToDatabase($data);
            $pgv_prefixes = $this->phpgedview_import_service->phpGedViewPrefixes(DB::connection()->pdo());

            // If we already have a webtrees database, then recover it.
            if (!in_array($data['tblpfx'], $pgv_prefixes, true) && $this->hasWebtreesInstallation()) {
                $data['schema_version'] = (int) DB::query(table: 'site_setting')
                    ->whereEqual('setting_name', 'WT_SCHEMA_VERSION')
                    ->value('setting_value');

                return response(view('layouts/setup', ['content' => view('setup/step-5-webtrees', $data)]));
            }

            $config = $this->phpGedViewConfiguration($pgv_prefixes);
        } catch (Throwable $ex) {
            $data['errors']->push($ex->getMessage());

            // Don't jump to step 4, as the error will make it jump to step 3.
            return $this->databaseConnectionForm($data);
        }

        // If we found any PhpGedView databases, we need to install with a different prefix.
        if ($pgv_prefixes !== []) {
            $data['pgv_prefixes'] = [];

            // If there's no config.php file, and multiple PhpGedView databases, we'll need to ask the
            // user which one to use.  If there's just one, we'll use it without asking.
            if ($config === null && count($pgv_prefixes) > 1) {
                $data['pgv_prefixes'] = $pgv_prefixes;
            }

            // The config will tell us which prefix to use.
            if ($config !== null) {
                $data['pgvpfx'] = $config['prefix'];
            } elseif (!in_array($data['pgvpfx'], $pgv_prefixes, true)) {
                $data['pgvpfx'] = $pgv_prefixes[0];
            }

            // Locate the PhpGedView index (data) folder.
            if ($data['pgvindex'] === '') {
                if ($config !== null) {
                    $data['pgvindex'] = $config['index_directory'];
                } elseif (is_dir(Webtrees::ROOT_DIR . 'index')) {
                    $data['pgvindex'] = Webtrees::ROOT_DIR . 'index';
                } else {
                    $data['pgvindex'] = Webtrees::DATA_DIR;
                }
            }

            if (in_array($data['tblpfx'], $pgv_prefixes, true)) {
                $data['errors']->push(I18N::translate('webtrees and PhpGedView must use different table prefixes'));

                return $this->databaseConnectionForm($data);
            }

            return response(view('layouts/setup', ['content' => view('setup/step-5-phpgedview', $data)]));
        }

        return response(view('layouts/setup', ['content' => view('setup/step-5-administrator', $data)]));
    }

    /**
     * @param array<string,mixed> $data
     */
    private function step6Install(array $data): ResponseInterface
    {
        try {
            $this->connectToDatabase($data);
            $prefixes = $this->phpgedview_import_service->phpGedViewPrefixes(DB::connection()->pdo());
            $recover_webtrees = !in_array($data['tblpfx'], $prefixes, true) && $this->hasWebtreesInstallation();

            $config = null;

            if ($recover_webtrees) {
                $prefixes = [];
            } else {
                $config = $this->phpGedViewConfiguration($prefixes);
            }

            if ($prefixes !== []) {
                if ($config !== null) {
                    $data['pgvpfx'] = $config['prefix'];
                } elseif (count($prefixes) === 1) {
                    $data['pgvpfx'] = $prefixes[0];
                }

                if ($data['pgvindex'] === '') {
                    $data['pgvindex'] = $config['index_directory'] ?? (is_dir(Webtrees::ROOT_DIR . 'index') ? Webtrees::ROOT_DIR . 'index' : Webtrees::DATA_DIR);
                }
            }

            $pgv_import = $prefixes !== [];

            if (!$pgv_import) {
                if (!$recover_webtrees) {
                    $error = $this->checkAdminUser($data['wtname'], $data['wtuser'], $data['wtpass'], $data['wtemail']);

                    if ($error !== '') {
                        $data['errors']->push($error);

                        return $this->step5Administrator($data);
                    }
                }
            } elseif (
                !in_array($data['pgvpfx'], $prefixes, true)
                || in_array($data['tblpfx'], $prefixes, true)
                || !is_dir($data['pgvindex'])
            ) {
                $data['errors']->push(I18N::translate('Choose a valid PhpGedView table prefix and index folder'));

                $data['pgv_prefixes'] = $prefixes;

                return $this->step5Administrator($data);
            }

            $this->createConfigFile($data, $recover_webtrees, $pgv_import);
        } catch (Throwable $ex) {
            return response(view('layouts/setup', ['content' => view('setup/step-6-failed', ['exception' => $ex])]));
        }

        // Done - start using webtrees!
        return redirect($data['baseurl']);
    }

    private function checkAdminUser(string $wtname, string $wtuser, string $wtpass, string $wtemail): string
    {
        if ($wtname === '' || $wtuser === '' || $wtpass === '' || $wtemail === '') {
            return I18N::translate('You must enter all the administrator account fields.');
        }

        if (mb_strlen($wtpass) < 6) {
            return I18N::translate('The password needs to be at least six characters long.');
        }

        return '';
    }

    private function hasWebtreesInstallation(): bool
    {
        return
            DB::hasTable(table: 'site_setting') &&
            DB::query()->select('setting_name')->from('site_setting')->whereEqual('setting_name', 'WT_SCHEMA_VERSION')->exists() &&
            DB::query()->select('user_id')->from('user')->whereGreaterThan('user_id', 0)->exists();
    }

    /**
     * @param list<string> $prefixes
     *
     * @return array{prefix:string,index_directory:string}|null
     */
    private function phpGedViewConfiguration(array $prefixes): array|null
    {
        $path = Webtrees::ROOT_DIR . 'config.php';

        if (!is_file($path)) {
            return null;
        }

        $config = $this->phpgedview_import_service->phpGedViewConfiguration($path);

        if (!in_array($config['prefix'], $prefixes, true)) {
            throw new RuntimeException('The PhpGedView table prefix in config.php does not match this database');
        }

        return $config;
    }

    /**
     * @param array<string,mixed> $data
     */
    private function createConfigFile(array $data, bool $recover_webtrees, bool $pgv_import): void
    {
        $base_url = $this->base_url_factory->create($data['baseurl']);

        // Create/update the database tables.
        $this->connectToDatabase($data);
        $this->webtrees_schema->updateSchema();

        // Add some default/necessary configuration data.
        $this->webtrees_schema->seedDatabase();

        $admin = null;

        if ($pgv_import) {
            $connection_name = 'phpgedview';
            DB::attach(pdo: DB::connection()->pdo(), prefix: $data['pgvpfx'], name: $connection_name);

            try {
                $this->phpgedview_import_service->import(DB::connection($connection_name), $data['pgvindex']);
            } finally {
                DB::disconnect($connection_name);
            }
        } elseif (!$recover_webtrees) {
            $admin = $this->user_service->create($data['wtuser'], $data['wtname'], $data['wtemail'], $data['wtpass']);

            $admin->setPreference(UserInterface::PREF_LANGUAGE, $data['lang']);
            $admin->setPreference(UserInterface::PREF_IS_VISIBLE_ONLINE, '1');
            $admin->setPreference(UserInterface::PREF_IS_ADMINISTRATOR, '1');
            $admin->setPreference(UserInterface::PREF_IS_EMAIL_VERIFIED, '1');
            $admin->setPreference(UserInterface::PREF_IS_ACCOUNT_APPROVED, '1');
        }

        // Write the config file. We already checked that this would work.
        file_put_contents(Webtrees::CONFIG_FILE, view('setup/config.ini', $data));

        if ($admin !== null) {
            // Login as the new user
            $request = Registry::container()->get(ServerRequestInterface::class)
                ->withAttribute('base_url', $base_url);

            Session::start($request, $this->clock);
            Auth::login($admin);
            Session::put('language', $data['lang']);
        }
    }

    /**
     * @param array<string,mixed> $data
     */
    private function connectToDatabase(array $data): void
    {
        // Try to create the database, if it does not already exist.
        switch ($data['dbtype']) {
            case Driver::SQLite->value:
                touch(Webtrees::ROOT_DIR . 'data/' . $data['dbname'] . '.sqlite');
                break;

            case Driver::MariaDB->value:
            case Driver::MySQL->value:
                try {
                    DB::connect(
                        driver: $data['dbtype'],
                        host: $data['dbhost'],
                        port: $data['dbport'],
                        database: $data['dbname'],
                        username: $data['dbuser'],
                        password: $data['dbpass'],
                        prefix: $data['tblpfx'],
                        key: $data['dbkey'],
                        certificate: $data['dbcert'],
                        ca: $data['dbca'],
                        verify_certificate: (bool) $data['dbverify'],
                    );

                    return;
                } catch (PDOException $exception) {
                    // Error 1049: Unknown Database
                    if (($exception->errorInfo[1] ?? null) !== 1049) {
                        throw $exception;
                    }
                }

                DB::connect(
                    driver: $data['dbtype'],
                    host: $data['dbhost'],
                    port: $data['dbport'],
                    database: '',
                    username: $data['dbuser'],
                    password: $data['dbpass'],
                    prefix: $data['tblpfx'],
                    key: $data['dbkey'],
                    certificate: $data['dbcert'],
                    ca: $data['dbca'],
                    verify_certificate: (bool) $data['dbverify'],
                );
                DB::exec('CREATE DATABASE IF NOT EXISTS `' . $data['dbname'] . '` COLLATE utf8mb4_unicode_ci');
                break;
        }

        DB::connect(
            driver: $data['dbtype'],
            host: $data['dbhost'],
            port: $data['dbport'],
            database: $data['dbname'],
            username: $data['dbuser'],
            password: $data['dbpass'],
            prefix: $data['tblpfx'],
            key: $data['dbkey'],
            certificate: $data['dbcert'],
            ca: $data['dbca'],
            verify_certificate: (bool) $data['dbverify'],
        );
    }
}
