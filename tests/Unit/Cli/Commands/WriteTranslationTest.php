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

namespace Fisharebest\Webtrees\Tests\Unit\Cli\Commands;

use Fisharebest\Webtrees\Cli\Commands\WriteTranslation;
use Fisharebest\Webtrees\Enums\PluralRule;
use Fisharebest\Webtrees\I18N\Translation;
use Fisharebest\Webtrees\I18N\Translator;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Console\Tester\CommandTester;

use function fclose;
use function file_put_contents;
use function fopen;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

#[CoversClass(WriteTranslation::class)]
class WriteTranslationTest extends TestCase
{
    public function testWritesPluralTranslationsIndependentlyByContext(): void
    {
        $file = sys_get_temp_dir() . '/webtrees-po-' . uniqid('', true) . '.po';
        file_put_contents($file, <<<'PO'
msgid ""
msgstr ""
"Plural-Forms: nplurals=2; plural=(n > 1);\n"

msgid "%s year"
msgid_plural "%s years"
msgstr[0] ""
msgstr[1] ""

msgctxt "duration"
msgid "%s year"
msgid_plural "%s years"
msgstr[0] ""
msgstr[1] ""
PO);

        try {
            $tester = new CommandTester(new WriteTranslation());
            self::assertSame(0, $tester->execute([
                'po-file'      => $file,
                'msgid'        => '%s year',
                'translations' => ['%s an', '%s ans'],
            ]));
            self::assertSame(0, $tester->execute([
                'po-file'      => $file,
                'msgid'        => '%s year',
                '--context'    => 'duration',
                'translations' => ['%s année', '%s années'],
            ]));

            $stream = fopen($file, 'rb');
            $translation = Translation::fromPoStream($stream);
            fclose($stream);

            $translator = new Translator($translation->toArray(), PluralRule::TwoFormsPluralForMoreThanOne);
            self::assertSame('%s ans', $translator->translatePlural('%s year', '%s years', 2));
            self::assertSame('%s année', $translator->translatePluralContext('duration', '%s year', '%s years', 0));
            self::assertSame('%s années', $translator->translatePluralContext('duration', '%s year', '%s years', 2));
        } finally {
            unlink($file);
        }
    }
}
