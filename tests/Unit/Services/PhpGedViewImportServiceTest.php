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

namespace Fisharebest\Webtrees\Tests\Unit\Services;

use Fisharebest\Database\Connection;
use Fisharebest\Webtrees\Clock\SystemClock;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Http\Controllers\GedcomLoad;
use Fisharebest\Webtrees\Module\HtmlBlockModule;
use Fisharebest\Webtrees\Module\ModuleBlockInterface;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\PhpGedViewImportService;
use Fisharebest\Webtrees\Services\PhpService;
use Fisharebest\Webtrees\Services\TimeoutService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use PDO;
use Pdo\Sqlite;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;

use function bin2hex;
use function crypt;
use function file_get_contents;
use function file_put_contents;
use function mkdir;
use function random_bytes;
use function rmdir;
use function serialize;
use function sys_get_temp_dir;
use function unlink;

#[CoversClass(PhpGedViewImportService::class)]
final class PhpGedViewImportServiceTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        self::createDatabase();

        $this->directory = sys_get_temp_dir() . '/webtrees-pgv-' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($this->directory));
        self::assertTrue(mkdir($this->directory . '/index'));
        self::assertNotFalse(file_put_contents(
            $this->directory . '/index/family_conf.php',
            '<?php $LANGUAGE = "english"; $CHARACTER_SET = "UTF-8"; $MEDIA_DIRECTORY = "media/"; $THEME_DIR = "themes/standard/"; $REQUIRE_AUTHENTICATION = 1; $HIDE_LIVE_PEOPLE = 1;',
        ));
    }

    protected function tearDown(): void
    {
        unlink($this->directory . '/index/family_conf.php');
        rmdir($this->directory . '/index');
        rmdir($this->directory);
        parent::tearDown();
    }

    public function testConfigReadsLiteralsWithoutExecutingPhp(): void
    {
        $source = <<<'PHP'
<?php
if (true) { file_put_contents('phpgedview-parser-must-not-run.marker', 'bad'); $LANGUAGE = 'wrong'; }
$LANGUAGE = 'english';
$CHARACTER_SET = "UTF-8";
$MEDIA_DIRECTORY = 'media\'s/';
$THEME_DIR = 'themes/default/';
$HIDE_LIVE_PEOPLE = true;
$MAX_PEDIGREE_GENERATIONS = 5;
$PRIVACY = array('private' => false, 1 => 'public');
$IGNORED = dangerous_call();
PHP;
        $settings = $this->importer()->parseAssignments($source);

        self::assertSame('english', $settings['LANGUAGE']);
        self::assertSame("media's/", $settings['MEDIA_DIRECTORY']);
        self::assertSame(5, $settings['MAX_PEDIGREE_GENERATIONS']);
        self::assertSame(['private' => false, 1 => 'public'], $settings['PRIVACY']);
        self::assertArrayNotHasKey('IGNORED', $settings);
        self::assertFileDoesNotExist('phpgedview-parser-must-not-run.marker');
    }

    public function testInterpolatesOnlyKnownIndexDirectory(): void
    {
        $source = <<<'PHP'
<?php
$MEDIA_DIRECTORY = $INDEX_DIRECTORY . '/media/';
$THEME_DIR = "themes/default/";
$LANGUAGE = 'english';
$CHARACTER_SET = 'UTF-8';
$MEDIA_FIREWALL_ROOTDIR = "$INDEX_DIRECTORY/private/";
$OLD_MEDIA_PATH = "${INDEX_DIRECTORY}/old/";
$BRACED_MEDIA_PATH = "{$INDEX_DIRECTORY}/braced/";
PHP;
        $settings = $this->importer()->parseAssignments($source, ['INDEX_DIRECTORY' => 'index']);

        self::assertSame('index/media/', $settings['MEDIA_DIRECTORY']);
        self::assertSame('index/private/', $settings['MEDIA_FIREWALL_ROOTDIR']);
        self::assertSame('index/old/', $settings['OLD_MEDIA_PATH']);
        self::assertSame('index/braced/', $settings['BRACED_MEDIA_PATH']);
    }

    public function testReadsPhpGedViewConfigurationWithoutExecutingIt(): void
    {
        $path = $this->directory . '/config.php';
        file_put_contents($path, '<?php if (true) { throw new Exception(); } $TBLPREFIX = "family_"; $INDEX_DIRECTORY = "./index/";');

        try {
            self::assertSame(
                ['prefix' => 'family_', 'index_directory' => $this->directory . '/./index/'],
                $this->importer()->phpGedViewConfiguration($path),
            );
        } finally {
            unlink($path);
        }
    }

    public function testRejectsDynamicPrivacyConfiguration(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('HIDE_LIVE_PEOPLE');

        $this->importer()->parseAssignments('<?php $HIDE_LIVE_PEOPLE = run_code();');
    }

    public function testRejectsDynamicRequiredConfiguration(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('MEDIA_DIRECTORY');

        $this->importer()->parseAssignments('<?php $MEDIA_DIRECTORY = run_code();');
    }

    public function testRejectsDynamicTreeFields(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('gedarray');

        $this->importer()->parseGedcoms('<?php $GEDCOMS = array(); $gedarray = array(); $gedarray["path"] = evil();');
    }

    public function testRejectsMissingRequiredConfiguration(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('CHARACTER_SET');

        $this->importer()->parseAssignments("<?php \$LANGUAGE = 'english';");
    }

    public function testRejectsMissingTreeFields(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('config');

        $this->importer()->parseGedcoms("<?php \$GEDCOMS = ['tree.ged' => ['gedcom' => 'tree.ged']];");
    }

    public function testRejectsUnknownInterpolatedConfiguration(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('MEDIA_DIRECTORY');

        $this->importer()->parseAssignments('<?php $MEDIA_DIRECTORY = "$UNKNOWN/media/";');
    }

    public function testTreeRegistryAndOptionalPrivacy(): void
    {
        $source = <<<'PHP'
<?php
$GEDCOMS = array();
$gedarray = array();
$gedarray["gedcom"] = 'first.ged';
$gedarray["config"] = "${INDEX_DIRECTORY}first.ged_conf.php";
$gedarray["title"] = "Example \"Tree\"";
$gedarray["path"] = "$INDEX_DIRECTORY/first.ged";
$gedarray["id"] = 2;
$gedarray["privacy"] = 'first.ged_priv.php';
$GEDCOMS["first.ged"] = $gedarray;
$gedarray = array('gedcom' => 'second.ged', 'config' => 'second.ged_conf.php', 'title' => 'Second', 'path' => 'second.ged', 'id' => 3);
$GEDCOMS['second.ged'] = $gedarray;
PHP;
        $trees = $this->importer()->parseGedcoms($source, ['INDEX_DIRECTORY' => 'index']);

        self::assertCount(2, $trees);
        self::assertSame('index/first.ged', $trees[0]['path']);
        self::assertSame('indexfirst.ged_conf.php', $trees[0]['config']);
        self::assertSame('Example "Tree"', $trees[0]['title']);
        self::assertSame('first.ged_priv.php', $trees[0]['privacy']);
        self::assertArrayNotHasKey('privacy', $trees[1]);
    }

    public function testTreeRegistryAcceptsNumericFilename(): void
    {
        $source = <<<'PHP'
<?php
$GEDCOMS["123"] = ['gedcom' => '123', 'config' => '123_conf.php', 'title' => 'Numeric', 'path' => '123', 'id' => 1];
PHP;
        $trees = $this->importer()->parseGedcoms($source);

        self::assertCount(1, $trees);
        self::assertSame('123', $trees[0]['gedcom']);
    }

    public function testConvertsSourceGedcomEncodingToUtf8(): void
    {
        $source = $this->normalizedSource();
        file_put_contents(
            $this->directory . '/index/family_conf.php',
            '<?php $LANGUAGE = "english"; $CHARACTER_SET = "CP850"; $MEDIA_DIRECTORY = "media/"; $THEME_DIR = "themes/standard/"; $REQUIRE_AUTHENTICATION = true;',
        );
        $source->exec('DELETE FROM pgv_individuals');
        $statement = $source->prepare('INSERT INTO pgv_individuals VALUES (?, ?)');
        $statement->execute([12, "0 @I1@ INDI\n1 NAME Andr\x82 /Person/"]);

        $this->import($source);

        $chunks = DB::query()->from('gedcom_chunk')->orderBy(DB::ascending('gedcom_chunk_id'))->pluck('chunk_data');
        self::assertStringContainsString('1 CHAR UTF-8', $chunks[0]);
        self::assertStringContainsString('André', $chunks[1]);
    }

    public function testImportsConfigurationOutsideInstallation(): void
    {
        $source = $this->normalizedSource();
        $config_path = $this->directory . '-family_conf.php';
        self::assertNotFalse(file_put_contents($config_path, file_get_contents($this->directory . '/index/family_conf.php')));
        $statement = $source->prepare("UPDATE pgv_gedcom_setting SET setting_value = ? WHERE setting_name = 'config'");
        $statement->execute([$config_path]);

        try {
            $this->import($source);
            self::assertSame(1, DB::query()->from('gedcom')->whereEqual('gedcom_name', 'family.ged')->count());
        } finally {
            unlink($config_path);
        }
    }

    public function testFindsPhpGedViewPrefixesWithoutMistakingWebtreesTablesForPhpGedView(): void
    {
        $source = $this->source();
        $source->exec('CREATE TABLE wt_site_setting (site_setting_name TEXT, site_setting_value TEXT)');
        $source->exec("INSERT INTO wt_site_setting VALUES ('WT_SCHEMA_VERSION', '30')");
        $source->exec('CREATE TABLE family_site_setting (site_setting_name TEXT, site_setting_value TEXT)');
        $source->exec("INSERT INTO family_site_setting VALUES ('PGV_SCHEMA_VERSION', '14')");
        $source->exec('CREATE TABLE "family$site_setting" (site_setting_name TEXT, site_setting_value TEXT)');
        $source->exec("INSERT INTO \"family\$site_setting\" VALUES ('PGV_SCHEMA_VERSION', '14')");

        self::assertSame(['family$', 'family_', 'pgv_'], $this->importer()->phpGedViewPrefixes($source));
    }

    public function testPrefixDetectionPreservesDefaultConnectionAndDetachesSource(): void
    {
        $destination = DB::connection();

        self::assertSame(['pgv_'], $this->importer()->phpGedViewPrefixes($this->source()));
        self::assertSame($destination, DB::connection());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Connection "phpgedview-no-prefix" is not attached');

        DB::connection('phpgedview-no-prefix');
    }

    public function testUnsupportedSourceVersionLeavesCallerConnectionAttached(): void
    {
        $source = $this->source();
        $source->exec("UPDATE pgv_site_setting SET site_setting_value = '15'");
        DB::attach(pdo: $source, prefix: 'pgv_', name: 'phpgedview-source');
        $connection = DB::connection('phpgedview-source');

        try {
            try {
                $this->importer()->import($connection, $this->directory . '/index');
                self::fail('Expected import to reject an unsupported phpGedView version');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('Only versions 10-14 are supported', $exception->getMessage());
            }

            self::assertSame($connection, DB::connection('phpgedview-source'));
        } finally {
            DB::disconnect('phpgedview-source');
        }
    }

    public function testFindsPhpGedViewTablesWithoutAPrefix(): void
    {
        $source = $this->source();
        $source->exec('CREATE TABLE site_setting (site_setting_name TEXT, site_setting_value TEXT)');
        $source->exec("INSERT INTO site_setting VALUES ('PGV_SCHEMA_VERSION', '12')");

        self::assertSame(['', 'pgv_'], $this->importer()->phpGedViewPrefixes($source));
    }

    public function testImportsPhpGedViewTablesWithoutAPrefix(): void
    {
        $source = $this->normalizedSource();

        foreach (['site_setting', 'gedcom', 'gedcom_setting', 'user', 'user_setting', 'user_gedcom_setting', 'other', 'individuals', 'families', 'sources', 'media'] as $table) {
            $source->exec("ALTER TABLE pgv_{$table} RENAME TO {$table}");
        }

        self::assertSame([''], $this->importer()->phpGedViewPrefixes($source));
        $this->import($source, '');
        self::assertSame(3, DB::query()->from('gedcom_chunk')->count());
    }

    public function testImportsLegacyPhpGedViewTreeAndUser(): void
    {
        $source = $this->source();
        $source->exec("UPDATE pgv_site_setting SET site_setting_value = '10'");
        self::assertNotFalse(file_put_contents(
            $this->directory . '/index/gedcoms.php',
            <<<'PHP'
<?php
$GEDCOMS['family.ged'] = array(
    'gedcom' => 'family.ged',
    'id' => 12,
    'config' => "${INDEX_DIRECTORY}family_conf.php",
    'privacy' => "${INDEX_DIRECTORY}family_priv.php",
    'path' => 'family.ged',
    'title' => 'Family',
);
PHP,
        ));
        $source->exec('CREATE TABLE pgv_users (u_username TEXT, u_password TEXT, u_firstname TEXT, u_lastname TEXT, u_email TEXT, u_canadmin TEXT, u_verified TEXT, u_verified_by_admin TEXT, u_language TEXT, u_canedit TEXT, u_gedcomid TEXT, u_rootid TEXT)');
        $statement = $source->prepare('INSERT INTO pgv_users VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $statement->execute([
            'admin',
            crypt('secret', '$1$12345678$'),
            'Test',
            'Admin',
            'admin@example.com',
            'Y',
            'Y',
            'Y',
            'english',
            serialize(['family.ged' => 'edit']),
            serialize(['family.ged' => 'I1']),
            serialize(['family.ged' => 'I1']),
        ]);
        $source->exec("INSERT INTO pgv_other VALUES (12, 'HEAD', '0 HEAD\n1 SOUR phpGedView\n1 GEDC\n2 VERS 5.5.1\n2 FORM LINEAGE-LINKED\n1 CHAR UTF-8')");
        $source->exec("INSERT INTO pgv_individuals VALUES (12, '0 @I1@ INDI\n1 NAME Test /Person/')");

        try {
            $this->import($source);
            self::assertSame(1, DB::query()->from('user')->whereEqual('user_name', 'admin')->count());
            self::assertSame(3, DB::query()->from('gedcom_chunk')->whereEqual('imported', 0)->count());
            self::assertSame('edit', DB::query()->from('user_gedcom_setting')->whereEqual('setting_name', 'canedit')->value('setting_value'));
            self::assertSame('I1', DB::query()->from('user_gedcom_setting')->whereEqual('setting_name', 'rootid')->value('setting_value'));
        } finally {
            unlink($this->directory . '/index/gedcoms.php');
        }
    }

    public function testStagesNormalizedPhpGedViewRecordsAndImportsSettings(): void
    {
        $source = $this->normalizedSource();
        $source->exec("INSERT INTO pgv_user_gedcom_setting VALUES (3, 12, 'unrelated', 'leave behind')");
        $password = $source->query("SELECT password FROM pgv_user WHERE user_name = 'admin'")->fetchColumn();

        $this->import($source);

        self::assertSame(0, DB::query()->from('individuals')->count());
        self::assertSame(3, DB::query()->from('gedcom_chunk')->whereEqual('imported', 0)->count());
        self::assertSame(0, (int) DB::query()->from('gedcom')->whereEqual('gedcom_name', 'family.ged')->value('imported'));
        self::assertSame('Family', DB::query()->from('gedcom')->whereEqual('gedcom_name', 'family.ged')->value('title'));
        self::assertSame(1, (int) DB::query()->from('gedcom')->whereEqual('gedcom_name', 'family.ged')->value('private'));
        self::assertSame('1', DB::query()->from('gedcom_setting')->whereEqual('setting_name', 'HIDE_LIVE_PEOPLE')->value('setting_value'));
        self::assertSame('admin', DB::query()->from('user_gedcom_setting')->whereEqual('setting_name', 'canedit')->value('setting_value'));
        self::assertSame(0, DB::query()->from('user_gedcom_setting')->whereEqual('setting_name', 'unrelated')->count());
        self::assertSame($password, DB::query()->from('user')->whereEqual('user_name', 'admin')->value('password'));
        self::assertSame('family.ged', DB::query()->from('site_setting')->whereEqual('setting_name', 'DEFAULT_GEDCOM')->value('setting_value'));
    }

    public function testStagesOtherRecordsWithOneHeaderAndTrailer(): void
    {
        $source = $this->normalizedSource();
        $source->exec("INSERT INTO pgv_other VALUES (12, 'NOTE', '0 @N1@ NOTE Example'), (12, 'TRLR', '0 TRLR')");

        $this->import($source);
        $chunks = DB::query()->from('gedcom_chunk')->orderBy(DB::ascending('gedcom_chunk_id'))->pluck('chunk_data');
        self::assertCount(4, $chunks);
        self::assertStringStartsWith('0 HEAD', $chunks[0]);
        self::assertSame("0 @I1@ INDI\n1 NAME Test /Person/", $chunks[1]);
        self::assertSame('0 @N1@ NOTE Example', $chunks[2]);
        self::assertSame('0 TRLR', $chunks[3]);
        self::assertSame(0, DB::query()->from('other')->count());
    }

    public function testStagedRecordsAreImportedAfterSetup(): void
    {
        $this->import($this->normalizedSource());
        $tree_row = DB::query()->select('*')->from('gedcom')->whereEqual('gedcom_name', 'family.ged')->first();
        $tree = Tree::fromDB($tree_row);

        for ($request = 0; $request < 3 && !$tree->imported(); $request++) {
            $timeout_service = new TimeoutService(new PhpService(), new SystemClock());
            (new GedcomLoad(new GedcomImportService(), $timeout_service))->post($tree);
            $tree_row = DB::query()->select('*')->from('gedcom')->whereEqual('gedcom_id', $tree->id())->first();
            $tree = Tree::fromDB($tree_row);
        }

        self::assertTrue($tree->imported());
        self::assertSame(1, DB::query()->from('individuals')->count());
        self::assertSame(1, DB::query()->from('other')->whereEqual('o_type', 'HEAD')->count());
        self::assertSame(3, DB::query()->from('gedcom_chunk')->whereEqual('imported', 1)->count());
    }

    public function testImportsWithStaleDefaultTree(): void
    {
        $source = $this->normalizedSource();
        $source->exec("UPDATE pgv_site_setting SET site_setting_value = 'deleted.ged' WHERE site_setting_name = 'DEFAULT_GEDCOM'");

        $this->import($source);
        self::assertSame(1, DB::query()->from('gedcom')->whereEqual('gedcom_name', 'family.ged')->count());
        self::assertTrue(DB::query()->from('site_setting')->select('setting_name')->whereEqual('setting_name', 'DEFAULT_GEDCOM')->exists());
    }

    public function testImportsFavoritesNewsAndMessagesWithRemappedOwners(): void
    {
        $source = $this->normalizedSource();
        $source->exec('CREATE TABLE pgv_favorites (fv_id INTEGER, fv_username TEXT, fv_gid TEXT, fv_type TEXT, fv_file TEXT, fv_url TEXT, fv_title TEXT, fv_note TEXT)');
        $source->exec("INSERT INTO pgv_favorites VALUES (7, 'admin', 'I1', 'INDI', 'family.ged', '', 'Person', 'User note'), (8, 'family.ged', '', 'URL', 'family.ged', 'https://example.com', 'Website', 'Tree note')");
        $source->exec('CREATE TABLE pgv_news (n_id INTEGER, n_username TEXT, n_date INTEGER, n_title TEXT, n_text TEXT)');
        $source->exec("INSERT INTO pgv_news VALUES (9, 'admin', 946684800, 'Journal', 'User news'), (10, 'family.ged', 946771200, 'Announcement', 'Tree news')");
        $source->exec('CREATE TABLE pgv_messages (m_id INTEGER, m_from TEXT, m_to TEXT, m_subject TEXT, m_body TEXT, m_created TEXT)');
        $source->exec("INSERT INTO pgv_messages VALUES (11, 'visitor@example.com', 'admin', 'Hello', 'Message body', 'Sat, 01 Jan 2000 00:00:00 GMT'), (12, 'admin', 'admin', 'Legacy', 'Old message', 'Jan 02 2000 01:02:03'), (13, 'admin', 'admin', 'No timezone', 'Another message', 'Mon, 03 Jan 2000 04:05:06')");

        $this->import($source);

        $tree_id = (int) DB::query()->from('gedcom')->whereEqual('gedcom_name', 'family.ged')->value('gedcom_id');
        $user_id = (int) DB::query()->from('user')->whereEqual('user_name', 'admin')->value('user_id');
        self::assertNotSame(12, $tree_id);
        self::assertNotSame(3, $user_id);

        $favorite = DB::query()->select('*')->from('favorite')->whereEqual('title', 'Person')->first();
        self::assertSame($user_id, (int) $favorite->user_id);
        self::assertSame($tree_id, (int) $favorite->gedcom_id);
        self::assertSame('I1', $favorite->xref);
        self::assertSame('User note', $favorite->note);
        $favorite = DB::query()->select('*')->from('favorite')->whereEqual('title', 'Website')->first();
        self::assertNull($favorite->user_id);
        self::assertSame($tree_id, (int) $favorite->gedcom_id);
        self::assertSame('URL', $favorite->favorite_type);
        self::assertSame('https://example.com', $favorite->url);

        $news = DB::query()->select('*')->from('news')->whereEqual('subject', 'Journal')->first();
        self::assertSame($user_id, (int) $news->user_id);
        self::assertNull($news->gedcom_id);
        self::assertSame('2000-01-01 00:00:00', $news->updated);
        self::assertSame('User news', $news->body);
        $news = DB::query()->select('*')->from('news')->whereEqual('subject', 'Announcement')->first();
        self::assertNull($news->user_id);
        self::assertSame($tree_id, (int) $news->gedcom_id);

        $messages = DB::query()->select('*')->from('message')->orderBy(DB::ascending('message_id'))->get();
        self::assertCount(3, $messages);
        self::assertSame($user_id, (int) $messages[0]->user_id);
        self::assertSame('visitor@example.com', $messages[0]->sender);
        self::assertSame('Message body', $messages[0]->body);
        self::assertSame('2000-01-01 00:00:00', $messages[0]->created);
        self::assertSame('2000-01-02 01:02:03', $messages[1]->created);
        self::assertSame('2000-01-03 04:05:06', $messages[2]->created);
        self::assertSame(2, (int) $source->query('SELECT COUNT(*) FROM pgv_favorites')->fetchColumn());
        self::assertSame(2, (int) $source->query('SELECT COUNT(*) FROM pgv_news')->fetchColumn());
        self::assertSame(3, (int) $source->query('SELECT COUNT(*) FROM pgv_messages')->fetchColumn());
    }

    public function testInvalidMessageDateRollsBackImportedContent(): void
    {
        $source = $this->normalizedSource();
        $source->exec('CREATE TABLE pgv_news (n_username TEXT, n_date INTEGER, n_title TEXT, n_text TEXT)');
        $source->exec("INSERT INTO pgv_news VALUES ('family.ged', 946684800, 'News', 'Body')");
        $source->exec('CREATE TABLE pgv_messages (m_from TEXT, m_to TEXT, m_subject TEXT, m_body TEXT, m_created TEXT)');
        $source->exec("INSERT INTO pgv_messages VALUES ('admin', 'admin', 'Subject', 'Body', 'not a date')");

        try {
            $this->import($source);
            self::fail('Expected an invalid message date to fail the import');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('Invalid phpGedView message date', $exception->getMessage());
        }

        self::assertSame(0, DB::query()->from('news')->count());
        self::assertSame(0, DB::query()->from('message')->count());
        self::assertSame(0, DB::query()->from('gedcom')->whereGreaterThan('gedcom_id', 0)->count());
        self::assertSame(0, DB::query()->from('user')->whereGreaterThan('user_id', 0)->count());
        self::assertSame(0, DB::query()->from('gedcom_chunk')->count());
    }

    public function testImportsBlockLayoutHtmlAndSupportedSettings(): void
    {
        $source = $this->normalizedSource();
        $source->exec('CREATE TABLE pgv_blocks (b_id INTEGER, b_username TEXT, b_location TEXT, b_order INTEGER, b_name TEXT, b_config TEXT)');
        $statement = $source->prepare('INSERT INTO pgv_blocks VALUES (?, ?, ?, ?, ?, ?)');
        $statement->execute([50, 'family.ged', 'main', 3, 'print_htmlplus_block', serialize([
            'title'  => 'Our family',
            'html'   => '<p class="welcome" onclick="bad()">Welcome to our family tree</p>',
            'cache'  => 7,
            'gedcom' => '__default__',
        ])]);
        $statement->execute([51, 'family.ged', 'right', 2, 'print_block_name_top10', serialize(['num' => 20, 'cache' => 7])]);
        $statement->execute([52, 'admin', 'main', 4, 'print_html_block', serialize(['html' => '<p>My notes</p>'])]);
        $statement->execute([53, 'family.ged', 'main', 1, 'print_gedcom_news', '']);
        $statement->execute([54, 'admin', 'right', 2, 'print_block_givn_top10', serialize(['num' => 15])]);
        $statement->execute([55, 'family.ged', 'main', 5, 'unsupported_block', 'not serialized']);
        $statement->execute([56, 'family.ged', 'unknown', 6, 'print_html_block', serialize(['html' => 'Wrong location'])]);
        $statement->execute([57, 'defaultuser', 'main', 1, 'print_html_block', serialize(['html' => 'Default notes'])]);

        $this->import($source);

        $tree_row = DB::query()->select('*')->from('gedcom')->whereEqual('gedcom_name', 'family.ged')->first();
        $tree = Tree::fromDB($tree_row);
        $user_id = (int) DB::query()->from('user')->whereEqual('user_name', 'admin')->value('user_id');
        self::assertSame(5, DB::query()->from('block')->count());
        $html_block = DB::query()->select('*')->from('block')->whereEqual('gedcom_id', $tree->id())->whereEqual('module_name', 'html')->first();
        self::assertSame('main', $html_block->location);
        self::assertSame(3, (int) $html_block->block_order);
        self::assertNull($html_block->user_id);
        $settings = DB::query()->from('block_setting')->whereEqual('block_id', $html_block->block_id)->pluck('setting_value', 'setting_name');
        self::assertSame('Our family', $settings['title']);
        self::assertSame('<p class="welcome">Welcome to our family tree</p>', $settings['html']);
        self::assertArrayNotHasKey('cache', $settings);
        self::assertArrayNotHasKey('gedcom', $settings);

        self::createRequest(attributes: ['tree' => $tree]);
        $module = Registry::container()->get(HtmlBlockModule::class);
        self::assertSame($settings['html'], $module->getBlock($tree, (int) $html_block->block_id, ModuleBlockInterface::CONTEXT_EMBED));

        $surnames = DB::query()->select('*')->from('block')->whereEqual('gedcom_id', $tree->id())->whereEqual('module_name', 'top10_surnames')->first();
        self::assertSame('side', $surnames->location);
        self::assertSame(2, (int) $surnames->block_order);
        self::assertSame('20', DB::query()->from('block_setting')->whereEqual('block_id', $surnames->block_id)->whereEqual('setting_name', 'num')->value('setting_value'));
        $user_html = DB::query()->select('*')->from('block')->whereEqual('user_id', $user_id)->whereEqual('module_name', 'html')->first();
        self::assertNull($user_html->gedcom_id);
        self::assertSame('<p>My notes</p>', DB::query()->from('block_setting')->whereEqual('block_id', $user_html->block_id)->whereEqual('setting_name', 'html')->value('setting_value'));
        self::assertSame(8, (int) $source->query('SELECT COUNT(*) FROM pgv_blocks')->fetchColumn());
    }

    public function testImportsDefaultUserBlocksWhenNoPersonalBlocksSurvive(): void
    {
        $source = $this->normalizedSource();
        $source->exec("INSERT INTO pgv_user VALUES (4, 'second', 'hash')");
        $source->exec("INSERT INTO pgv_user_setting VALUES (4, 'firstname', 'Second'), (4, 'lastname', 'User'), (4, 'email', 'second@example.com')");
        $source->exec('CREATE TABLE pgv_blocks (b_username TEXT, b_location TEXT, b_order INTEGER, b_name TEXT, b_config TEXT)');
        $statement = $source->prepare('INSERT INTO pgv_blocks VALUES (?, ?, ?, ?, ?)');
        $statement->execute(['defaultuser', 'main', 2, 'print_html_block', serialize(['html' => '<p>Default welcome</p>'])]);
        $statement->execute(['defaultuser', 'right', 1, 'print_block_name_top10', serialize(false)]);
        $statement->execute(['admin', 'main', 1, 'unsupported_block', '']);
        $statement->execute(['family.ged', 'main', 1, 'unsupported_block', '']);
        $statement->execute(['deleted-user', 'main', 1, 'print_html_block', serialize(['html' => 'Obsolete'])]);

        $this->import($source);

        $user_id = (int) DB::query()->from('user')->whereEqual('user_name', 'admin')->value('user_id');
        $second_user_id = (int) DB::query()->from('user')->whereEqual('user_name', 'second')->value('user_id');
        self::assertSame(2, DB::query()->from('block')->whereEqual('user_id', $user_id)->count());
        self::assertSame(2, DB::query()->from('block')->whereEqual('user_id', $second_user_id)->count());
        self::assertSame(0, DB::query()->from('block')->whereNotNull('gedcom_id')->count());
        self::assertSame('<p>Default welcome</p>', DB::query()->from('block_setting')->whereEqual('setting_name', 'html')->value('setting_value'));
        self::assertSame(0, DB::query()->from('block_setting')->whereEqual('setting_name', 'num')->count());
    }

    public function testImportsUnsupportedPasswordHashForLaterReset(): void
    {
        $source = $this->normalizedSource();
        $source->exec("UPDATE pgv_user SET password = 'legacy-hash'");

        $this->import($source);
        self::assertSame('legacy-hash', DB::query()->from('user')->whereEqual('user_name', 'admin')->value('password'));
    }

    public function testImportsMissingPasswordForLaterReset(): void
    {
        $source = $this->normalizedSource();
        $source->exec('UPDATE pgv_user SET password = NULL');

        $this->import($source);
        self::assertSame('', DB::query()->from('user')->whereEqual('user_name', 'admin')->value('password'));
    }

    public function testImportsWithoutAnAdministratorAccount(): void
    {
        $source = $this->normalizedSource();
        $source->exec("UPDATE pgv_user_setting SET setting_value = 'N' WHERE setting_name = 'canadmin'");

        $this->import($source);
        self::assertSame('0', DB::query()->from('user_setting')->whereEqual('setting_name', 'canadmin')->value('setting_value'));
    }

    public function testImportsFromAnEmptyNormalizedUserTable(): void
    {
        $source = $this->normalizedSource();
        $source->exec('DELETE FROM pgv_user');
        $source->exec('CREATE TABLE pgv_users (obsolete_column TEXT)');
        $source->exec("INSERT INTO pgv_users VALUES ('stale migrated data')");

        $this->import($source);
        self::assertSame(3, DB::query()->from('gedcom_chunk')->count());
        self::assertSame(0, DB::query()->from('user')->whereGreaterThan('user_id', 0)->count());
    }

    public function testImportsFromPhpGedViewTablesAlongsideWebtreesTables(): void
    {
        $source = $this->normalizedSource(DB::connection()->pdo());

        self::assertSame(['pgv_'], $this->importer()->phpGedViewPrefixes($source));
        $this->import($source);
        self::assertSame(1, DB::query()->from('gedcom')->whereGreaterThan('gedcom_id', 0)->count());
        self::assertSame(1, DB::query()->from('user')->whereGreaterThan('user_id', 0)->count());
        self::assertSame(3, DB::query()->from('gedcom_chunk')->count());
        self::assertSame(1, (int) $source->query('SELECT COUNT(*) FROM pgv_gedcom')->fetchColumn());
    }

    public function testImportsPublicSourceTree(): void
    {
        $source = $this->normalizedSource();
        file_put_contents(
            $this->directory . '/index/family_conf.php',
            '<?php $LANGUAGE = "english"; $CHARACTER_SET = "UTF-8"; $MEDIA_DIRECTORY = "media/"; $THEME_DIR = "themes/standard/"; $REQUIRE_AUTHENTICATION = false;',
        );

        $this->import($source);

        self::assertSame(0, (int) DB::query()->from('gedcom')->whereEqual('gedcom_name', 'family.ged')->value('private'));
        self::assertSame(0, DB::query()->from('gedcom_setting')->whereIn('setting_name', ['PGV_REQUIRE_AUTHENTICATION', 'REQUIRE_AUTHENTICATION'])->count());
    }

    public function testMissingPrivacySettingDefaultsToAuthenticationRequired(): void
    {
        $source = $this->normalizedSource();
        file_put_contents(
            $this->directory . '/index/family_conf.php',
            '<?php $CHARACTER_SET = "UTF-8"; $MEDIA_DIRECTORY = "media/";',
        );

        $this->import($source);

        self::assertSame(1, (int) DB::query()->from('gedcom')->whereEqual('gedcom_name', 'family.ged')->value('private'));
    }

    public function testRecordStagingFailureRollsBackTreesUsersAndChunks(): void
    {
        $source = $this->normalizedSource();
        $source->exec("INSERT INTO pgv_gedcom VALUES (13, 'broken.ged')");
        $source->exec("INSERT INTO pgv_gedcom_setting VALUES (13, 'config', './index/family_conf.php'), (13, 'title', 'Broken')");

        try {
            $this->import($source);
            self::fail('Expected import to reject a tree without a HEAD record');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('no HEAD record', $exception->getMessage());
        }

        self::assertSame(0, DB::query()->from('gedcom')->whereGreaterThan('gedcom_id', 0)->count());
        self::assertSame(0, DB::query()->from('user')->whereGreaterThan('user_id', 0)->count());
        self::assertSame(0, DB::query()->from('gedcom_chunk')->count());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Connection "phpgedview-source" is not attached');

        DB::connection('phpgedview-source');
    }

    public function testRefusesImportWhenTreeAlreadyExists(): void
    {
        DB::query(table: 'gedcom')->insert(['gedcom_name' => 'existing']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('without trees or users');

        $this->import($this->source());
    }

    public function testRefusesImportWhenUserAlreadyExists(): void
    {
        DB::query(table: 'user')->insert([
            'user_name' => 'existing',
            'real_name' => 'Existing user',
            'email'     => 'existing@example.com',
            'password'  => 'password',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('without trees or users');

        $this->import($this->source());
    }

    public function testImportsAcceptedRecordsDespitePendingPhpGedViewChanges(): void
    {
        $source = $this->normalizedSource();
        file_put_contents($this->directory . '/index/pgv_changes.php', '<?php $pgv_changes["I1_family.ged"] = array();');

        try {
            $this->import($source);
            self::assertSame(3, DB::query()->from('gedcom_chunk')->count());
        } finally {
            unlink($this->directory . '/index/pgv_changes.php');
        }
    }

    private function import(PDO $source, string $prefix = 'pgv_'): void
    {
        $this->importer()->import(new Connection($source, $prefix), $this->directory . '/index');
    }

    private function importer(): PhpGedViewImportService
    {
        return new PhpGedViewImportService();
    }

    private function normalizedSource(PDO|null $connection = null): PDO
    {
        $source = $this->source($connection);
        $source->exec("CREATE TABLE pgv_gedcom (gedcom_id INTEGER, gedcom_name TEXT)");
        $source->exec("CREATE TABLE pgv_gedcom_setting (gedcom_id INTEGER, setting_name TEXT, setting_value TEXT)");
        $source->exec("CREATE TABLE pgv_user (user_id INTEGER, user_name TEXT, password TEXT)");
        $source->exec("CREATE TABLE pgv_user_setting (user_id INTEGER, setting_name TEXT, setting_value TEXT)");
        $source->exec("CREATE TABLE pgv_user_gedcom_setting (user_id INTEGER, gedcom_id INTEGER, setting_name TEXT, setting_value TEXT)");

        $source->exec("INSERT INTO pgv_gedcom VALUES (12, 'family.ged')");
        $source->exec("INSERT INTO pgv_site_setting VALUES ('DEFAULT_GEDCOM', 'family.ged')");
        $source->exec("INSERT INTO pgv_gedcom_setting VALUES (12, 'config', './index/family_conf.php'), (12, 'title', 'Family')");
        $statement = $source->prepare('INSERT INTO pgv_user VALUES (?, ?, ?)');
        $statement->execute([3, 'admin', crypt('secret', '$1$12345678$')]);
        $source->exec("INSERT INTO pgv_user_setting VALUES (3, 'firstname', 'Test'), (3, 'lastname', 'Admin'), (3, 'email', 'admin@example.com'), (3, 'canadmin', 'Y'), (3, 'verified', 'Y'), (3, 'verified_by_admin', 'Y')");
        $source->exec("INSERT INTO pgv_user_gedcom_setting VALUES (3, 12, 'canedit', 'admin'), (3, 12, 'rootid', 'I1')");
        $source->exec("INSERT INTO pgv_other VALUES (12, 'HEAD', '0 HEAD\n1 SOUR phpGedView\n1 GEDC\n2 VERS 5.5.1\n2 FORM LINEAGE-LINKED\n1 CHAR UTF-8')");
        $source->exec("INSERT INTO pgv_individuals VALUES (12, '0 @I1@ INDI\n1 NAME Test /Person/')");

        return $source;
    }

    private function source(PDO|null $connection = null): PDO
    {
        $source = $connection ?? new Sqlite('sqlite::memory:');
        $source->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $source->exec('PRAGMA foreign_keys = ON');
        $source->exec("CREATE TABLE pgv_site_setting (site_setting_name TEXT, site_setting_value TEXT)");
        $source->exec("INSERT INTO pgv_site_setting VALUES ('PGV_SCHEMA_VERSION', '12')");
        $source->exec("CREATE TABLE pgv_other (o_file INTEGER, o_type TEXT, o_gedcom TEXT)");
        $source->exec("CREATE TABLE pgv_individuals (i_file INTEGER, i_gedcom TEXT)");
        $source->exec("CREATE TABLE pgv_families (f_file INTEGER, f_gedcom TEXT)");
        $source->exec("CREATE TABLE pgv_sources (s_file INTEGER, s_gedcom TEXT)");
        $source->exec("CREATE TABLE pgv_media (m_gedfile INTEGER, m_gedrec TEXT)");

        return $source;
    }
}
