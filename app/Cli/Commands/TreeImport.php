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

namespace Fisharebest\Webtrees\Cli\Commands;

use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\GedcomFilters\GedcomEncodingFilter;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Session;
use Symfony\Component\Console\Completion\CompletionInput;
use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

use function addcslashes;
use function file_exists;
use function filesize;
use function fopen;
use function preg_split;

final class TreeImport extends AbstractCommand
{
    public function __construct(
        private readonly GedcomImportService $gedcom_import_service,
        private readonly TreeService $tree_service,
        private readonly UserService $user_service,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setName(name: 'tree-import')
            ->addArgument(name: 'tree-name', mode: InputArgument::REQUIRED, description: 'The name of the tree', suggestedValues: self::autoCompleteTreeName(...))
            ->addArgument(name: 'gedcom-file', mode: InputArgument::REQUIRED, description: 'Path to the GEDCOM file')
            ->addOption(name: 'encoding', mode: InputOption::VALUE_REQUIRED, description: 'Encoding of the GEDCOM file')
            ->addOption(name: 'keep-media', mode: InputOption::VALUE_OPTIONAL, description: 'Merge existing media with the new file')
            ->addOption(name: 'gedcom-media-path', mode: InputOption::VALUE_OPTIONAL, description: 'Strip media path from OBJE records')
            ->setDescription(description: 'Import a tree from a GEDCOM file');
    }

    /**
     * @return array<string>
     */
    private function autoCompleteTreeName(CompletionInput $input): array
    {
        return DB::query()
            ->from('tree')
            ->whereLike('tree_name', addcslashes($input->getCompletionValue(), '%_\\') . '%')
            ->pluck('name');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle(input: $input, output: $output);

        $tree_name         = $this->stringArgument(input: $input, name: 'tree-name');
        $gedcom_file       = $this->stringArgument(input: $input, name: 'gedcom-file');
        $keep_media        = $this->boolOption(input: $input, name: 'keep-media');
        $gedcom_media_path = $this->stringOption(input: $input, name: 'gedcom-media-path');
        $encoding          = $this->stringOption(input: $input, name: 'encoding');

        $tree = $this->tree_service->all()->get($tree_name);

        if ($tree === null) {
            $io->error(message: 'Tree "' . $tree_name . '" not found.');

            return self::FAILURE;
        }

        if (!file_exists($gedcom_file)) {
            $io->error(message: 'File "' . $gedcom_file . '" does not exist.');

            return self::FAILURE;
        }

        // The name index is built with the privacy rules of the current user.  A command-line import has
        // no user, so every living person would be indexed with the placeholder name "Private" (the web import runs as
        // the signed-in administrator and indexes the real names).  Run the import as an administrator.
        $administrator = $this->user_service->administrators()->first();

        if ($administrator === null) {
            $io->error(message: 'There is no administrator account to run the import as.');

            return self::FAILURE;
        }

        Session::put('wt_user', $administrator->id());

        try {
            DB::transaction(function () use ($tree, $encoding, $keep_media, $gedcom_file, $gedcom_media_path, $io, $output) {
                DB::query(table: 'gedcom')->whereEqual('gedcom_id', $tree->id())->update(['imported' => 0]);
                $tree->setPreference('keep_media', $keep_media ? '1' : '0');
                $tree->setPreference('GEDCOM_MEDIA_PATH', $gedcom_media_path);

                $queries = [
                    'individuals' => DB::query(table: 'individuals')->whereEqual('i_file', $tree->id()),
                    'families'    => DB::query(table: 'families')->whereEqual('f_file', $tree->id()),
                    'sources'     => DB::query(table: 'sources')->whereEqual('s_file', $tree->id()),
                    'other'       => DB::query(table: 'other')->whereEqual('o_file', $tree->id()),
                    'places'      => DB::query(table: 'places')->whereEqual('p_file', $tree->id()),
                    'placelinks'  => DB::query(table: 'placelinks')->whereEqual('pl_file', $tree->id()),
                    'name'        => DB::query(table: 'name')->whereEqual('n_file', $tree->id()),
                    'dates'       => DB::query(table: 'dates')->whereEqual('d_file', $tree->id()),
                    'change'      => DB::query(table: 'change')->whereEqual('gedcom_id', $tree->id()),
                ];

                if ($keep_media) {
                    $queries['link'] = DB::query(table: 'link')
                        ->whereEqual('l_file', $tree->id())
                        ->whereNotEqual('l_type', 'OBJE');
                } else {
                    $queries += [
                        'link'       => DB::query(table: 'link')->whereEqual('l_file', $tree->id()),
                        'media_file' => DB::query(table: 'media_file')->whereEqual('m_file', $tree->id()),
                        'media'      => DB::query(table: 'media')->whereEqual('m_file', $tree->id()),
                    ];
                }

                $io->info('Deleting old genealogy data.');

                $progress_bar = new ProgressBar($output, count($queries));
                $progress_bar->setFormat(' %current%/%max% [%bar%] %percent%% %memory%, %elapsed% elapsed');
                $progress_bar->setRedrawFrequency(1);
                $progress_bar->start();

                foreach ($queries as $query) {
                    $query->delete();
                    $progress_bar->advance();
                }

                $progress_bar->finish();
                $output->writeln('');

                $io->info('Importing new genealogy data.');

                $fp = fopen($gedcom_file, 'rb');

                // Convert to UTF-8.
                stream_filter_append($fp, GedcomEncodingFilter::class, STREAM_FILTER_READ, ['src_encoding' => $encoding]);

                $records = preg_split('/[\r\n]+(?=0)/', stream_get_contents($fp));

                $progress_bar = new ProgressBar($output, count($records));
                $progress_bar->setFormat(' %current%/%max% [%bar%] %percent%%, %memory%, %elapsed% elapsed, %remaining% remaining');
                $progress_bar->setRedrawFrequency(1);
                $progress_bar->minSecondsBetweenRedraws(0.1);

                foreach ($records as $n => $record) {
                    $this->gedcom_import_service->importRecord($record, $tree, false);
                    $progress_bar->setProgress($n);
                }

                $progress_bar->finish();

                $output->writeln('');

                DB::query(table: 'gedcom')->whereEqual('gedcom_id', $tree->id())->update(['imported' => 1]);
            });
        } catch (Throwable $ex) {
            $io->error(message: $ex->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
