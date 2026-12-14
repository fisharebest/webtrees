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

namespace Fisharebest\Webtrees\Services;

use DateTimeImmutable;
use DateTimeZone;
use Fisharebest\Database\Connection;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Encodings\EncodingInterface;
use Fisharebest\Webtrees\Encodings\UTF8;
use Fisharebest\Webtrees\Enums\Role;
use Fisharebest\Webtrees\Registry;
use PDO;
use RuntimeException;

use function array_key_exists;
use function array_values;
use function count;
use function dirname;
use function file_get_contents;
use function gmdate;
use function in_array;
use function is_array;
use function is_bool;
use function is_dir;
use function is_file;
use function is_int;
use function is_string;
use function mb_check_encoding;
use function preg_replace;
use function preg_replace_callback;
use function sort;
use function str_ends_with;
use function str_replace;
use function str_starts_with;
use function stripcslashes;
use function strlen;
use function substr;
use function token_get_all;
use function trim;
use function unserialize;

final readonly class PhpGedViewImportService
{
    // SQLite defaulted to 999 placeholders before 3.32.0 and 32766 from 3.32.0 onward.
    // We are copying data into rows with two columns.
    private const int BATCH_SIZE = 450;

    private const array BLOCK_MODULES = [
        'print_charts_block'       => 'charts',
        'print_gedcom_block'       => 'gedcom_block',
        'print_gedcom_favorites'   => 'gedcom_favorites',
        'print_gedcom_news'        => 'gedcom_news',
        'print_gedcom_stats'       => 'gedcom_stats',
        'print_html_block'         => 'html',
        'print_htmlplus_block'     => 'html',
        'print_logged_in_users'    => 'logged_in',
        'print_login_block'        => 'login_block',
        'print_random_media'       => 'random_media',
        'print_recent_changes'     => 'recent_changes',
        'review_changes_block'     => 'review_changes',
        'print_todays_events'      => 'todays_events',
        'print_block_givn_top10'    => 'top10_givnnames',
        'print_block_name_top10'   => 'top10_surnames',
        'print_upcoming_events'    => 'upcoming_events',
        'print_user_news'          => 'user_blog',
        'print_user_favorites'     => 'user_favorites',
        'print_user_messages'      => 'user_messages',
        'print_welcome_block'      => 'user_welcome',
    ];

    private const array BLOCK_SETTINGS = [
        'html'             => ['html', 'title'],
        'recent_changes'   => ['days'],
        'review_changes'   => ['days'],
        'top10_givnnames'  => ['num'],
        'top10_surnames'   => ['num'],
        'upcoming_events'  => ['days'],
    ];


    // Import these, if we can
    private const array IMPORTANT_SETTINGS = [
        'GENERATE_UIDS',
        'GEDCOM_MEDIA_PATH',
        'HIDE_LIVE_PEOPLE',
        'MAX_ALIVE_AGE',
        'REQUIRE_AUTHENTICATION',
        'SHOW_DEAD_PEOPLE',
        'SHOW_LIVING_NAMES',
        'SHOW_MEDIA_DOWNLOAD',
        'SHOW_PRIVATE_RELATIONSHIPS',
        'WORD_WRAPPED_NOTES',
    ];

    // We need these
    private const array  REQUIRED_SETTINGS = ['CHARACTER_SET', 'MEDIA_DIRECTORY'];
    private const array  REQUIRED_TREE     = ['gedcom', 'config', 'title', 'path', 'id'];

    private const array TREE_SETTINGS = [
        'GENERATE_UIDS',
        'GEDCOM_MEDIA_PATH',
        'HIDE_LIVE_PEOPLE',
        'MAX_ALIVE_AGE',
        'SHOW_DEAD_PEOPLE',
        'SHOW_LIVING_NAMES',
        'SHOW_MEDIA_DOWNLOAD',
        'SHOW_PRIVATE_RELATIONSHIPS',
        'WORD_WRAPPED_NOTES',
    ];

    /**
     * Import accepted records and account settings into an empty webtrees installation.
     */
    public function import(Connection $pgv, string $index_directory): void
    {
        if (!is_dir($index_directory)) {
            throw new RuntimeException('phpGedView index directory does not exist');
        }

        $version = (int) $pgv->query(table: 'site_setting')
            ->whereEqual('site_setting_name', 'PGV_SCHEMA_VERSION')
            ->value('site_setting_value');

        // PGV version 4.2.3 used PGV_SCHEMA_VERSION 10.
        // At the time webtrees was forked, it was using version 14.
        // These are the only ones we currently support.
        if ($version < 10 || $version > 14) {
            $message = sprintf('PhpGedView schema version %d detected. Only versions 10-14 are supported.', $version);
            throw new RuntimeException($message);
        }

        // Query the target database for existing data.
        if (
            DB::query()->select('gedcom_id')->from('gedcom')->whereGreaterThan('gedcom_id', 0)->exists() ||
            DB::query()->select('user_id')->from('user')->whereGreaterThan('user_id', 0)->exists()
        ) {
            throw new RuntimeException('Import requires a new webtrees installation without trees or users');
        }

        $trees = $this->readTrees($pgv, $index_directory);
        $users = $this->readUsers($pgv, $trees);

        if ($trees === []) {
            throw new RuntimeException('No phpGedView trees were found');
        }

        $tree_names = [];

        foreach ($trees as $tree) {
            if ($tree['name'] === '' || isset($tree_names[$tree['name']])) {
                throw new RuntimeException('phpGedView has an empty or duplicate tree name');
            }

            $tree_names[$tree['name']] = true;
        }

        $default_tree = (string) $pgv->query(table: 'site_setting')
            ->whereEqual('site_setting_name', 'DEFAULT_GEDCOM')
            ->value('site_setting_value');

        DB::transaction(function () use ($pgv, $trees, $users, $default_tree): void {
            $tree_ids = [];

            foreach ($trees as $tree_data) {
                $tree_id = DB::query(table: 'gedcom')->insertGetId([
                    'gedcom_name'     => $tree_data['name'],
                    'gedcom_filename' => $tree_data['name'],
                    'title'           => $tree_data['title'],
                    'private'         => (int) $tree_data['settings']['REQUIRE_AUTHENTICATION'],
                    'media_folder'    => $tree_data['settings']['MEDIA_DIRECTORY'],
                    'imported'        => 0,
                ], 'gedcom_id');

                $tree_ids[$tree_data['source_id']] = $tree_id;

                foreach ($tree_data['settings'] as $setting_name => $setting_value) {
                    if ($setting_name !== 'MEDIA_DIRECTORY' && $setting_name !== 'REQUIRE_AUTHENTICATION') {
                        DB::query(table: 'gedcom_setting')->insert([
                            'gedcom_id'     => $tree_id,
                            'setting_name'  => $setting_name,
                            'setting_value' => $setting_value,
                        ]);
                    }
                }

                $encoding = Registry::encodingFactory()->make($tree_data['encoding']);

                $this->stageRecords($pgv, $tree_data['source_id'], $tree_id, $tree_data['name'], $encoding);
            }

            $user_ids = [];

            foreach ($users as $user_data) {
                $user_id = DB::query(table: 'user')->insertGetId([
                    'user_name' => $user_data['name'],
                    'real_name' => $user_data['real_name'],
                    'email'     => $user_data['email'],
                    'password'  => $user_data['password'],
                ], 'user_id');

                $user_ids[$user_data['name']] = $user_id;

                foreach ($user_data['settings'] as $setting_name => $setting_value) {
                    DB::query(table: 'user_setting')->insert([
                        'user_id'       => $user_id,
                        'setting_name'  => $setting_name,
                        'setting_value' => $setting_value,
                    ]);
                }

                foreach ($user_data['tree_settings'] as $source_tree_id => $settings) {
                    if (!isset($tree_ids[$source_tree_id])) {
                        throw new RuntimeException('User setting references a missing phpGedView tree');
                    }

                    foreach ($settings as $setting_name => $setting_value) {
                        if ($setting_name === UserInterface::PREF_TREE_ROLE && Role::tryFrom($setting_value) === null) {
                            throw new RuntimeException('Unknown phpGedView tree role: ' . $setting_value);
                        }

                        DB::query(table: 'user_gedcom_setting')->insert([
                            'user_id'       => $user_id,
                            'gedcom_id'     => $tree_ids[$source_tree_id],
                            'setting_name'  => $setting_name,
                            'setting_value' => $setting_value,
                        ]);
                    }
                }
            }

            $tree_ids_by_name = [];

            foreach ($trees as $tree) {
                $tree_ids_by_name[$tree['name']] = $tree_ids[$tree['source_id']];
            }

            $this->importFavorites($pgv, $tree_ids_by_name, $user_ids);
            $this->importNews($pgv, $tree_ids_by_name, $user_ids);
            $this->importMessages($pgv, $user_ids);
            $this->importBlocks($pgv, $tree_ids_by_name, $user_ids);

            DB::query(table: 'site_setting')->insertOrUpdate(
                ['setting_name' => 'DEFAULT_GEDCOM'],
                ['setting_value' => $default_tree],
            );
        });
    }

    /**
     * @param array<string, mixed> $variables Known literal values, e.g. INDEX_DIRECTORY.
     *
     * @return array<string, bool|int|float|string|array<mixed>>
     */
    public function parseAssignments(string $source, array $variables = []): array
    {
        $this->parseSource($source, $variables, false);
        foreach (self::REQUIRED_SETTINGS as $field) {
            if (!isset($variables[$field]) || !is_string($variables[$field])) {
                throw new RuntimeException('Missing or unsupported config field: ' . $field);
            }
        }

        return $variables;
    }

    /**
     * @param array<string, mixed> $variables Known literal values, e.g. INDEX_DIRECTORY.
     *
     * @return list<array<string, bool|int|float|string>>
     */
    public function parseGedcoms(string $source, array $variables = []): array
    {
        $this->parseSource($source, $variables, true);
        $trees = $variables['GEDCOMS'] ?? null;
        if (!is_array($trees) || $trees === []) {
            throw new RuntimeException('Unsupported GEDCOMS registry');
        }

        foreach ($trees as $tree) {
            if (!is_array($tree)) {
                throw new RuntimeException('Unsupported GEDCOMS registry entry');
            }
            foreach (self::REQUIRED_TREE as $field) {
                if (!isset($tree[$field]) || (!is_string($tree[$field]) && !is_int($tree[$field]))) {
                    throw new RuntimeException('Missing or unsupported GEDCOMS field: ' . $field);
                }
            }
        }

        /** @var array<int|string, array<string, bool|int|float|string>> $trees */
        return array_values($trees);
    }

    /**
     * @return array{prefix:string,index_directory:string}
     */
    public function phpGedViewConfiguration(string $path): array
    {
        $variables = [];
        $this->parseSource(file_get_contents($path), $variables, false);

        $prefix = $variables['TBLPREFIX'] ?? null;
        $index_directory = $variables['INDEX_DIRECTORY'] ?? null;

        if (!is_string($prefix) || !is_string($index_directory) || $index_directory === '') {
            throw new RuntimeException('Missing or invalid PhpGedView table prefix or index folder in config.php');
        }

        if (!str_starts_with($index_directory, '/')) {
            $index_directory = dirname($path) . '/' . $index_directory;
        }

        return ['prefix' => $prefix, 'index_directory' => $index_directory];
    }

    /**
     * @return list<string>
     */
    public function phpGedViewPrefixes(PDO $source): array
    {
        // Use a connection with no prefix to introspect *all* prefixes.
        $connection_name = 'no-prefix';
        DB::attach(pdo: $source, name: $connection_name);

        $prefixes   = [];

        try {
            $connection = DB::connection($connection_name);

            foreach ($connection->introspect()->getTables() as $table) {
                $table_name = $table->getName();

                if (
                    str_ends_with($table_name, 'site_setting') &&
                    $table->hasColumn('site_setting_name') &&
                    $table->hasColumn('site_setting_value') &&
                    $connection->query(table: $table_name)
                        ->select('site_setting_name')
                        ->whereEqual('site_setting_name', 'PGV_SCHEMA_VERSION')
                        ->exists()
                ) {
                    $prefixes[] = substr($table_name, 0, -strlen('site_setting'));
                }
            }
        } finally {
            DB::disconnect($connection_name);
        }

        sort($prefixes);

        return $prefixes;
    }

    /**
     * @param array<string,int> $tree_ids
     * @param array<string,int> $user_ids
     *
     * @return array{user_id:int|null,gedcom_id:int|null}
     */
    private function contentOwner(string $name, array $tree_ids, array $user_ids): array
    {
        $tree_id = $tree_ids[$name] ?? null;
        $user_id = $user_ids[$name] ?? null;

        if (($tree_id === null) === ($user_id === null)) {
            throw new RuntimeException('Missing or ambiguous phpGedView content owner: ' . $name);
        }

        return ['user_id' => $user_id, 'gedcom_id' => $tree_id];
    }

    private function convertRecord(string $record, EncodingInterface $encoding): string
    {
        if ($encoding instanceof UTF8 && !mb_check_encoding($record, 'UTF-8')) {
            throw new RuntimeException('phpGedView contains invalid UTF-8 GEDCOM data');
        }

        $converted = $encoding->toUtf8($record);

        if (!mb_check_encoding($converted, 'UTF-8')) {
            throw new RuntimeException('Failed to convert a phpGedView GEDCOM record to UTF-8');
        }

        return $converted;
    }

    /**
     * @param list<array{id: int|null, text: string}> $tokens
     * @param array<string, mixed>                    $variables
     */
    private function expression(array $tokens, int &$position, array $variables): mixed
    {
        $value = $this->literal($tokens, $position, $variables);
        while (($tokens[$position]['text'] ?? null) === '.') {
            $position++;
            $next = $this->literal($tokens, $position, $variables);
            if (!is_string($value) && !is_int($value) || !is_string($next) && !is_int($next)) {
                throw new RuntimeException('Unsupported concatenation');
            }
            $value .= $next;
        }

        return $value;
    }

    /**
     * @param array<int|string,int> $tree_ids
     * @param array<int|string,int> $user_ids
     */
    private function importBlocks(Connection $source, array $tree_ids, array $user_ids): void
    {
        if (!$source->hasTable('blocks')) {
            return;
        }

        foreach ($tree_ids as $name => $tree_id) {
            $this->importOwnerBlocks($source, (string) $name, ['gedcom_id' => $tree_id]);
        }

        foreach ($user_ids as $name => $user_id) {
            if ($this->importOwnerBlocks($source, (string) $name, ['user_id' => $user_id]) === 0) {
                $this->importOwnerBlocks($source, 'defaultuser', ['user_id' => $user_id]);
            }
        }
    }

    /**
     * @param array<string,int> $tree_ids
     * @param array<string,int> $user_ids
     */
    private function importFavorites(Connection $source, array $tree_ids, array $user_ids): void
    {
        if (!$source->hasTable('favorites')) {
            return;
        }

        foreach ($source->query(table: 'favorites')->select('*')->cursor() as $row) {
            $owner = $this->contentOwner($row->fv_username, $tree_ids, $user_ids);
            $tree_id = $tree_ids[$row->fv_file] ?? null;

            if ($tree_id === null) {
                throw new RuntimeException('Favorite references a missing phpGedView tree: ' . $row->fv_file);
            }

            DB::query(table: 'favorite')->insert([
                'user_id'       => $owner['user_id'],
                'gedcom_id'     => $tree_id,
                'xref'          => $row->fv_gid,
                'favorite_type' => $row->fv_type,
                'url'           => $row->fv_url,
                'title'         => $row->fv_title,
                'note'          => $row->fv_note,
            ]);
        }
    }

    /**
     * @param array<string,int> $user_ids
     */
    private function importMessages(Connection $source, array $user_ids): void
    {
        if (!$source->hasTable('messages')) {
            return;
        }

        foreach ($source->query(table: 'messages')->select('*')->cursor() as $row) {
            $user_id = $user_ids[$row->m_to] ?? null;

            if ($user_id === null) {
                throw new RuntimeException('Message references a missing phpGedView user: ' . $row->m_to);
            }

            DB::query(table: 'message')->insert([
                'sender'     => $row->m_from,
                'ip_address' => '',
                'user_id'    => $user_id,
                'subject'    => $row->m_subject,
                'body'       => $row->m_body,
                'created'    => $this->messageDate($row->m_created),
            ]);
        }
    }

    /**
     * @param array<string,int> $tree_ids
     * @param array<string,int> $user_ids
     */
    private function importNews(Connection $source, array $tree_ids, array $user_ids): void
    {
        if (!$source->hasTable('news')) {
            return;
        }

        foreach ($source->query(table: 'news')->select('*')->cursor() as $row) {
            $owner = $this->contentOwner($row->n_username, $tree_ids, $user_ids);

            DB::query(table: 'news')->insert($owner + [
                'subject' => $row->n_title,
                'body'    => $row->n_text,
                'updated' => gmdate('Y-m-d H:i:s', (int) $row->n_date),
            ]);
        }
    }

    /**
     * @param array{gedcom_id:int}|array{user_id:int} $owner
     */
    private function importOwnerBlocks(Connection $source, string $name, array $owner): int
    {
        $imported = 0;
        $html_service = new HtmlService();

        $rows = $source->query(table: 'blocks')->select('*')
            ->whereEqual('b_username', $name)
            ->orderBy(DB::ascending('b_order'));

        foreach ($rows->cursor() as $row) {
            $module = self::BLOCK_MODULES[$row->b_name] ?? null;
            $location = match ($row->b_location) {
                'main'  => 'main',
                'right' => 'side',
                default => null,
            };

            if ($module === null || $location === null) {
                continue;
            }

            if (!DB::query()->select('module_name')->from('module')->whereEqual('module_name', $module)->exists()) {
                DB::query(table: 'module')->insert(['module_name' => $module]);
            }

            $block_id = DB::query(table: 'block')->insertGetId($owner + [
                'module_name' => $module,
                'location'    => $location,
                'block_order' => (int) $row->b_order,
            ], 'block_id');

            $keys = self::BLOCK_SETTINGS[$module] ?? [];

            if ($keys !== [] && ($row->b_config ?? '') !== '') {
                $config = unserialize($row->b_config, ['allowed_classes' => false]);

                if ($config === '' || $config === false && $row->b_config === 'b:0;') {
                    $config = [];
                }

                if (!is_array($config)) {
                    throw new RuntimeException('Invalid serialized phpGedView block settings');
                }

                foreach ($keys as $key) {
                    $value = $config[$key] ?? null;

                    if (is_string($value) || is_int($value)) {
                        DB::query(table: 'block_setting')->insert([
                            'block_id'      => $block_id,
                            'setting_name'  => $key,
                            'setting_value' => $key === 'html' ? $html_service->sanitize((string) $value) : (string) $value,
                        ]);
                    }
                }
            }

            $imported++;
        }

        return $imported;
    }

    /**
     * @return array<string,string>
     */
    private function legacyTreeSettings(string $serialized): array
    {
        if ($serialized === '') {
            return [];
        }

        $values = unserialize($serialized, ['allowed_classes' => false]);

        if (!is_array($values)) {
            throw new RuntimeException('Invalid serialized phpGedView user/tree settings');
        }

        foreach ($values as $name => $value) {
            if (!is_string($name) || !is_string($value)) {
                throw new RuntimeException('Invalid phpGedView user/tree setting');
            }
        }

        return $values;
    }

    /**
     * @param list<array{id: int|null, text: string}> $tokens
     * @param array<string, mixed>                    $variables
     */
    private function literal(array $tokens, int &$position, array $variables): mixed
    {
        $token = $tokens[$position] ?? null;
        $text  = $token['text'] ?? '';
        if ($text === '[' || $token['id'] === T_ARRAY) {
            $closing = $text === '[' ? ']' : ')';
            $position++;
            if ($closing === ')' && ($tokens[$position++]['text'] ?? null) !== '(') {
                throw new RuntimeException('Unsupported array');
            }
            $result = [];
            while (($tokens[$position]['text'] ?? null) !== $closing) {
                $item = $this->expression($tokens, $position, $variables);
                if (($tokens[$position]['text'] ?? null) === '=>') {
                    if (!is_string($item) && !is_int($item)) {
                        throw new RuntimeException('Unsupported array key');
                    }
                    $position++;
                    $result[$item] = $this->expression($tokens, $position, $variables);
                } else {
                    $result[] = $item;
                }
                if (($tokens[$position]['text'] ?? null) !== ',') {
                    break;
                }
                $position++;
            }
            if (($tokens[$position++]['text'] ?? null) !== $closing) {
                throw new RuntimeException('Unsupported array');
            }

            return $result;
        }
        if ($token['id'] === T_CONSTANT_ENCAPSED_STRING) {
            $position++;
            if ($text[0] === "'") {
                return preg_replace_callback("/\\\\\\\\|\\\\'/", static fn (array $match): string => substr($match[0], 1), substr($text, 1, -1));
            }

            $content = substr($text, 1, -1);
            return stripcslashes($content);
        }
        if ($text === '"') {
            $position++;
            $value = '';
            while (($tokens[$position]['text'] ?? null) !== '"') {
                $part = $tokens[$position++] ?? null;
                if ($part === null) {
                    throw new RuntimeException('Unterminated string');
                }
                if ($part['id'] === T_ENCAPSED_AND_WHITESPACE) {
                    $value .= stripcslashes($part['text']);
                } elseif ($part['id'] === T_VARIABLE && $part['text'] === '$INDEX_DIRECTORY' && isset($variables['INDEX_DIRECTORY'])) {
                    $value .= $variables['INDEX_DIRECTORY'];
                } elseif ($part['id'] === T_DOLLAR_OPEN_CURLY_BRACES && ($tokens[$position]['text'] ?? null) === 'INDEX_DIRECTORY' && isset($variables['INDEX_DIRECTORY']) && ($tokens[$position + 1]['text'] ?? null) === '}') {
                    $value    .= $variables['INDEX_DIRECTORY'];
                    $position += 2;
                } elseif ($part['id'] === T_CURLY_OPEN && ($tokens[$position]['text'] ?? null) === '$INDEX_DIRECTORY' && isset($variables['INDEX_DIRECTORY']) && ($tokens[$position + 1]['text'] ?? null) === '}') {
                    $value    .= $variables['INDEX_DIRECTORY'];
                    $position += 2;
                } else {
                    throw new RuntimeException('Unsupported string interpolation');
                }
            }
            $position++;

            return $value;
        }
        if ($token['id'] === T_VARIABLE) {
            $name = substr($text, 1);
            if (($name === 'INDEX_DIRECTORY' || $name === 'gedarray') && array_key_exists($name, $variables)) {
                $position++;
                return $variables[$name];
            }
        }
        if ($token['id'] === T_LNUMBER || $token['id'] === T_DNUMBER) {
            $position++;
            return $token['id'] === T_LNUMBER ? (int) $text : (float) $text;
        }
        if ($text === '-' && isset($tokens[$position + 1]) && ($tokens[$position + 1]['id'] === T_LNUMBER || $tokens[$position + 1]['id'] === T_DNUMBER)) {
            $position++;
            return -$this->literal($tokens, $position, $variables);
        }
        if ($token['id'] === T_STRING) {
            $position++;
            return match ($text) {
                'true', 'TRUE'   => true,
                'false', 'FALSE' => false,
                default          => throw new RuntimeException('Unsupported constant'),
            };
        }

        throw new RuntimeException('Unsupported expression');
    }

    private function messageDate(string $value): string
    {
        $timezone = new DateTimeZone('UTC');

        foreach (['!D, d M Y H:i:s T', '!D, d M Y H:i:s', '!M d Y H:i:s'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $value, $timezone);

            if ($date !== false && DateTimeImmutable::getLastErrors() === false) {
                return $date->setTimezone($timezone)->format('Y-m-d H:i:s');
            }
        }

        throw new RuntimeException('Invalid phpGedView message date: ' . $value);
    }

    /**
     * Config files were written in PHP 4/5, and contain {$var} style placeholders
     * that cause errors with modern PHP. Extract the variables without executing PHP.
     *
     * @param array<string, mixed> $variables
     */
    private function parseSource(string $source, array &$variables, bool $registry): void
    {
        $tokens = [];
        foreach (token_get_all($source) as $token) {
            $id   = is_array($token) ? $token[0] : null;
            $text = is_array($token) ? $token[1] : $token;
            if ($id !== T_WHITESPACE && $id !== T_COMMENT && $id !== T_DOC_COMMENT && $id !== T_OPEN_TAG && $id !== T_CLOSE_TAG) {
                $tokens[] = ['id' => $id, 'text' => $text];
            }
        }

        $position        = 0;
        $depth           = 0;
        $statement_start = true;
        while ($position < count($tokens)) {
            $text = $tokens[$position]['text'];
            if ($text === '{') {
                $depth++;
            } elseif ($text === '}') {
                $depth--;
                $statement_start = $depth === 0;
            } elseif ($text === ';' && $depth === 0) {
                $statement_start = true;
            } elseif ($depth === 0 && $statement_start && $tokens[$position]['id'] === T_VARIABLE) {
                $name   = substr($text, 1);
                $cursor = $position + 1;
                $keys   = [];
                while (($tokens[$cursor]['text'] ?? null) === '[') {
                    $cursor++;
                    $key = $this->literal($tokens, $cursor, $variables);
                    if (!is_string($key) && !is_int($key) || ($tokens[$cursor++]['text'] ?? null) !== ']') {
                        throw new RuntimeException('Unsupported assignment key');
                    }
                    $keys[] = $key;
                }
                if (($tokens[$cursor]['text'] ?? null) === '=') {
                    $cursor++;
                    try {
                        $value = $this->expression($tokens, $cursor, $variables);
                        if (($tokens[$cursor]['text'] ?? null) !== ';') {
                            throw new RuntimeException('Unsupported expression');
                        }
                        if ($registry && ($name === 'GEDCOMS' || $name === 'gedarray') || !$registry) {
                            $reference = &$variables[$name];
                            foreach ($keys as $key) {
                                if (!is_array($reference)) {
                                    $reference = [];
                                }
                                $reference = &$reference[$key];
                            }
                            $reference = $value;
                            unset($reference);
                        }
                    } catch (RuntimeException $exception) {
                        // Ignore unrelated PHP, but never silently lose tree registrations
                        // or settings that affect the imported data and privacy.
                        if (
                            $registry && ($name === 'GEDCOMS' || $name === 'gedarray') ||
                            !$registry && (in_array($name, self::REQUIRED_SETTINGS, true) || in_array($name, self::IMPORTANT_SETTINGS, true))
                        ) {
                            throw new RuntimeException('Unsupported assignment to $' . $name, 0, $exception);
                        }
                    }
                    $statement_start = false;
                    $position        = $cursor;
                    continue;
                }
                $statement_start = false;
            } elseif ($depth === 0) {
                $statement_start = false;
            }
            $position++;
        }
    }

    /**
     * @return array<int,array{source_id:int,name:string,title:string,encoding:string,settings:array<string,string>}>
     */
    private function readTrees(Connection $source, string $index_directory): array
    {
        if ($source->hasTable('gedcom')) {
            $rows          = [];
            $registrations = $source->query(table: 'gedcom')
                ->select('gedcom_id', 'gedcom_name')
                ->orderBy(DB::ascending('gedcom_id'))
                ->get();
            foreach ($registrations as $row) {
                $rows[] = [
                    'gedcom_id'   => $row->gedcom_id,
                    'gedcom_name' => $row->gedcom_name,
                ];
            }
        } else {
            $registry = $this->parseGedcoms(
                file_get_contents($index_directory . '/gedcoms.php'),
                ['INDEX_DIRECTORY' => $index_directory . '/'],
            );
            $rows     = [];

            foreach ($registry as $entry) {
                $rows[] = [
                    'gedcom_id'   => $entry['id'] ?? null,
                    'gedcom_name' => $entry['gedcom'] ?? null,
                    'config'      => $entry['config'] ?? null,
                    'title'       => $entry['title'] ?? null,
                ];
            }
        }

        $trees = [];

        foreach ($rows as $row) {
            $source_id = (int) ($row['gedcom_id'] ?? 0);
            $name      = $row['gedcom_name'] ?? null;

            if ($source_id <= 0 || !is_string($name) || $name === '') {
                throw new RuntimeException('Invalid phpGedView tree registration');
            }

            $settings = [];

            if ($source->hasTable('gedcom_setting')) {
                $settings = $source->query(table: 'gedcom_setting')
                    ->whereEqual('gedcom_id', $source_id)
                    ->pluck('setting_value', 'setting_name');
            }

            $config = $settings['config'] ?? $row['config'] ?? null;

            if (!is_string($config) || $config === '') {
                throw new RuntimeException('Missing phpGedView tree config for ' . $name);
            }

            // $INDEX_DIRECTORY defaulted to './index/' but could have been changed to keep
            // private data away from the webserver; it can be absolute or relative, and
            // always ends in a slash
            $config = str_replace(['${INDEX_DIRECTORY}', '{$INDEX_DIRECTORY}', '$INDEX_DIRECTORY'], $index_directory . '/', $config);
            if (str_starts_with($config, '/')) {
                $config_path = $config;
            } elseif (str_starts_with($config, './')) {
                $config_path = dirname($index_directory) . '/' . $config;
            } else {
                $config_path = $index_directory . '/' . $config;
            }

            if (!is_file($config_path)) {
                throw new RuntimeException('phpGedView tree configuration is missing: ' . $config);
            }

            $variables = $this->parseAssignments(
                file_get_contents($config_path),
                ['INDEX_DIRECTORY' => $index_directory . '/'],
            );

            $preferences = [];

            foreach (self::TREE_SETTINGS as $key) {
                $value = $variables[$key] ?? $settings[$key] ?? null;

                if (is_bool($value)) {
                    $preferences[$key] = $value ? '1' : '0';
                } elseif (is_string($value) || is_int($value)) {
                    $preferences[$key] = (string) $value;
                }
            }

            // Convert a bool to '0' or '1'
            $preferences['REQUIRE_AUTHENTICATION'] = (string) (int) (bool) ($variables['REQUIRE_AUTHENTICATION'] ?? $settings['REQUIRE_AUTHENTICATION'] ?? true);

            $preferences['MEDIA_DIRECTORY'] = $variables['MEDIA_DIRECTORY'] ?? $settings['MEDIA_DIRECTORY'] ?? 'media/';

            $encoding = $variables['CHARACTER_SET'];

            if (!is_string($encoding) || $encoding === '') {
                throw new RuntimeException('Missing CHARACTER_SET for ' . $name);
            }

            $title = $settings['title'] ?? $row['title'] ?? $name;

            $trees[] = [
                'source_id' => $source_id,
                'name'      => $name,
                'title'     => is_string($title) && $title !== '' ? $title : $name,
                'encoding'  => $encoding,
                'settings'  => $preferences,
            ];
        }

        return $trees;
    }

    /**
     * @param array<int,array{source_id:int,name:string,title:string,encoding:string,settings:array<string,string>}> $trees
     *
     * @return array<int,array{name:string,real_name:string,email:string,password:string,settings:array<string,string>,tree_settings:array<int,array<string,string>>}>
     */
    private function readUsers(Connection $source, array $trees): array
    {
        // Table users got renamed to user during a PGV migration.
        // The old table was retained in case of failure.
        $pgv_has_new_user_table = $source->hasTable('user');

        $user_rows = [];

        if ($pgv_has_new_user_table) {
            $rows = $source->query(table: 'user')
                ->select('user_id', 'user_name', 'password')
                ->orderBy(DB::ascending('user_id'))
                ->get();

            foreach ($rows as $row) {
                $id            = (int) $row->user_id;
                $settings      = $source->query(table: 'user_setting')
                    ->whereEqual('user_id', $id)
                    ->pluck('setting_value', 'setting_name');
                $tree_settings = [];

                $entries = $source->query(table: 'user_gedcom_setting')
                    ->select('gedcom_id', 'setting_name', 'setting_value')
                    ->whereEqual('user_id', $id)
                    ->whereIn('setting_name', ['canedit', 'rootid', 'gedcomid'])
                    ->get();

                foreach ($entries as $entry) {
                    $tree_settings[(int) $entry->gedcom_id][$entry->setting_name] = $entry->setting_value;
                }

                $user_rows[] = [
                    'name'          => $row->user_name,
                    'password'      => (string) $row->password,
                    'real_name'     => trim(($settings['firstname'] ?? '') . ' ' . ($settings['lastname'] ?? '')),
                    'email'         => $settings['email'] ?? '',
                    'settings'      => $settings,
                    'tree_settings' => $tree_settings,
                ];
            }
        } else {
            $tree_ids_by_name = [];

            foreach ($trees as $tree) {
                $tree_ids_by_name[$tree['name']] = $tree['source_id'];
            }

            $rows = $source->query(table: 'users')
                ->select('*')
                ->orderBy(DB::ascending('u_username'))
                ->get();

            foreach ($rows as $row) {
                $settings      = [
                    'canadmin'          => $row->u_canadmin,
                    'verified'          => $row->u_verified,
                    'verified_by_admin' => $row->u_verified_by_admin,
                    'language'          => $row->u_language,
                ];
                $tree_settings = [];

                foreach (['u_canedit' => 'canedit', 'u_gedcomid' => 'gedcomid', 'u_rootid' => 'rootid'] as $column => $key) {
                    foreach ($this->legacyTreeSettings($row->{$column} ?? '') as $tree_name => $value) {
                        if (!isset($tree_ids_by_name[$tree_name])) {
                            throw new RuntimeException('User setting references a missing phpGedView tree: ' . $tree_name);
                        }

                        $tree_settings[$tree_ids_by_name[$tree_name]][$key] = $value;
                    }
                }

                $user_rows[] = [
                    'name'          => $row->u_username,
                    'password'      => (string) $row->u_password,
                    'real_name'     => trim($row->u_firstname . ' ' . $row->u_lastname),
                    'email'         => $row->u_email,
                    'settings'      => $settings,
                    'tree_settings' => $tree_settings,
                ];
            }
        }

        $users = [];

        foreach ($user_rows as $user_row) {
            if ($user_row['name'] === '' || $user_row['email'] === '' || $user_row['real_name'] === '') {
                throw new RuntimeException('phpGedView user is missing a username, name, or email');
            }

            $preferences = [];

            foreach (['canadmin', 'verified', 'verified_by_admin'] as $key) {
                $preferences[$key] = in_array($user_row['settings'][$key] ?? '', ['1', 'Y', 'yes'], true) ? '1' : '0';
            }

            if (isset($user_row['settings']['language']) && $user_row['settings']['language'] !== '') {
                $preferences['language'] = match ($user_row['settings']['language']) {
                    'english'    => 'en-US',
                    'english-uk' => 'en-GB',
                    default      => $user_row['settings']['language'],
                };
            }

            $users[] = [
                'name'          => $user_row['name'],
                'real_name'     => $user_row['real_name'],
                'email'         => $user_row['email'],
                'password'      => $user_row['password'],
                'settings'      => $preferences,
                'tree_settings' => $user_row['tree_settings'],
            ];
        }

        return $users;
    }

    private function stageRecords(Connection $source, int $source_id, int $tree_id, string $tree_name, EncodingInterface $encoding): void
    {
        // PGV stored data in its original encoding.
        // The staged records must be UTF-8 before webtrees processes them.
        $record = $source->query(table: 'other')
            ->whereEqual('o_file', $source_id)
            ->whereEqual('o_type', 'HEAD')
            ->value('o_gedcom');

        if (!is_string($record) || $record === '') {
            throw new RuntimeException('phpGedView tree ' . $tree_name . ' has no HEAD record');
        }

        $record = $this->convertRecord($record, $encoding);

        if (str_starts_with($record, UTF8::BYTE_ORDER_MARK)) {
            $record = substr($record, 3);
        }

        $record = preg_replace('/^1 CHAR(?:ACTER)? [^\r\n]*/m', '1 CHAR UTF-8', $record);

        DB::query(table: 'gedcom_chunk')->insert(['gedcom_id' => $tree_id, 'chunk_data' => $record]);

        $individuals = $source->query(table: 'individuals')
            ->select(DB::alias('i_gedcom', 'gedcom'))
            ->whereEqual('i_file', $source_id);

        $families = $source->query(table: 'families')
            ->select(DB::alias('f_gedcom', 'gedcom'))
            ->whereEqual('f_file', $source_id);

        $sources = $source->query(table: 'sources')
            ->select(DB::alias('s_gedcom', 'gedcom'))
            ->whereEqual('s_file', $source_id);

        $media = $source->query(table: 'media')
            ->select(DB::alias('m_gedrec', 'gedcom'))
            ->whereEqual('m_gedfile', $source_id);

        $other = $source->query(table: 'other')
            ->select(DB::alias('o_gedcom', 'gedcom'))
            ->whereEqual('o_file', $source_id)
            ->whereNotIn('o_type', ['HEAD', 'TRLR']);

        $queries = [$individuals, $families, $sources, $media, $other];

        foreach ($queries as $query) {
            $batch = [];

            foreach ($query->cursor() as $row) {
                $batch[] = [
                    'gedcom_id'  => $tree_id,
                    'chunk_data' => $this->convertRecord($row->gedcom, $encoding),
                ];

                if (count($batch) >= self::BATCH_SIZE) {
                    DB::query(table: 'gedcom_chunk')->insertBatch($batch);
                    $batch = [];
                }
            }

            if ($batch !== []) {
                DB::query(table: 'gedcom_chunk')->insertBatch($batch);
            }
        }

        DB::query(table: 'gedcom_chunk')->insert(['gedcom_id' => $tree_id, 'chunk_data' => '0 TRLR']);
    }
}
