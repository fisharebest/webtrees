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

namespace Fisharebest\Webtrees\Tests\Feature;

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_pop;
use function htmlspecialchars_decode;
use function preg_match_all;
use function strip_tags;

use const ENT_QUOTES;
use const PREG_SET_ORDER;

#[CoversClass(Individual::class)]
class IndividualNameMarkupTest extends TestCase
{
    private Tree $tree;

    protected function setUp(): void
    {
        parent::setUp();
        self::createDatabase();

        $user_service = new UserService(new \Fisharebest\Webtrees\Clock\SystemClock());
        $tree_service = new TreeService(new GedcomImportService());
        $this->tree   = $tree_service->create('name', 'title');
        $user         = $user_service->create('user', 'User', 'user@example.com', 'secret');
        $user->setPreference(UserInterface::PREF_IS_ADMINISTRATOR, '1');
        $user->setPreference(UserInterface::PREF_AUTO_ACCEPT_EDITS, '1');
        Auth::login($user);
        I18N::init('en-US');
    }

    /**
     * Names whose surname slashes and nickname quotes nest properly keep their markup.
     *
     * @return array<string, array{string, string}>
     */
    public static function wellFormedNames(): array
    {
        $name = static fn (string $html): string => '<span class="NAME" dir="auto" translate="no">' . $html . '</span>';

        return [
            'nickname and surname' => [
                'John "Jack" /Doe/',
                $name('John <q class="wt-nickname">Jack</q> <span class="SURN">Doe</span>'),
            ],
            'nickname inside the surname' => [
                'John /Doe "Jack" Smith/',
                $name('John <span class="SURN">Doe <q class="wt-nickname">Jack</q> Smith</span>'),
            ],
            'surname inside the nickname' => [
                'John "Jack /Doe/ Smith"',
                $name('John <q class="wt-nickname">Jack <span class="SURN">Doe</span> Smith</q>'),
            ],
            'preferred name' => [
                'John* "Jack" /Doe/',
                $name('<span class="starredname">John</span> <q class="wt-nickname">Jack</q> <span class="SURN">Doe</span>'),
            ],
            'nickname after the surname' => [
                'John /Doe/ "Jack"',
                $name('John <span class="SURN">Doe</span> <q class="wt-nickname">Jack</q>'),
            ],
            'Japanese name' => [
                '太郎 "タロ" /山田/',
                $name('太郎 <q class="wt-nickname">タロ</q> <span class="SURN">山田</span>'),
            ],
            'Chinese name without spaces' => [
                '/王/小明',
                $name('<span class="SURN">王</span>小明'),
            ],
            'Arabic name' => [
                'محمد "ود" /الأحمد/',
                $name('محمد <q class="wt-nickname">ود</q> <span class="SURN">الأحمد</span>'),
            ],
            'Hebrew name with a Latin nickname' => [
                'דוד "Dave" /כהן/',
                $name('דוד <q class="wt-nickname">Dave</q> <span class="SURN">כהן</span>'),
            ],
        ];
    }

    /**
     * Names whose nickname quotes and surname slashes overlap cannot be nested, so the quotes stay as text.
     *
     * @return array<string, array{string, string, string}>
     */
    public static function overlappingNames(): array
    {
        $name = static fn (string $html): string => '<span class="NAME" dir="auto" translate="no">' . $html . '</span>';

        return [
            'nickname starts inside the surname' => [
                'John /Doe "Jack/ Smith"',
                $name('John <span class="SURN">Doe &quot;Jack</span> Smith&quot;'),
                'John Doe "Jack Smith"',
            ],
            'nickname ends inside the surname' => [
                'John "Jack /Doe" Smith/ Jr.',
                $name('John &quot;Jack <span class="SURN">Doe&quot; Smith</span> Jr.'),
                'John "Jack Doe" Smith Jr.',
            ],
            'nickname spans the end of one surname and the start of another' => [
                'John /Do"e/ Smith /Ro"e/',
                $name('John <span class="SURN">Do&quot;e</span> Smith <span class="SURN">Ro&quot;e</span>'),
                'John Do"e Smith Ro"e',
            ],
            'Japanese name with overlapping nickname' => [
                '太郎 "タロ /山田" 一/ 二',
                $name('太郎 &quot;タロ <span class="SURN">山田&quot; 一</span> 二'),
                '太郎 "タロ 山田" 一 二',
            ],
            'Arabic name with overlapping nickname' => [
                'محمد "ود /الأحمد" علي/ الثاني',
                $name('محمد &quot;ود <span class="SURN">الأحمد&quot; علي</span> الثاني'),
                'محمد "ود الأحمد" علي الثاني',
            ],
            'Hebrew name with overlapping nickname' => [
                'דוד /כהן "דבי/ לוי"',
                $name('דוד <span class="SURN">כהן &quot;דבי</span> לוי&quot;'),
                'דוד כהן "דבי לוי"',
            ],
        ];
    }

    #[DataProvider('wellFormedNames')]
    public function testWellFormedNamesKeepTheirMarkup(string $name, string $expected): void
    {
        $individual = $this->tree->createIndividual("0 @@ INDI\n1 NAME " . $name);

        self::assertSame($expected, $individual->getAllNames()[0]['full']);
    }

    #[DataProvider('overlappingNames')]
    public function testOverlappingNamesAreNestedCorrectly(string $name, string $expected, string $text): void
    {
        $individual = $this->tree->createIndividual("0 @@ INDI\n1 NAME " . $name);
        $names      = $individual->getAllNames()[0];

        self::assertSame($expected, $names['full']);
        self::assertTrue(self::isNestedCorrectly($names['full']), 'The markup of the name is not nested correctly');
        self::assertSame($text, htmlspecialchars_decode(strip_tags($names['full']), ENT_QUOTES));
        self::assertSame($text, $names['fullNN']);
    }

    /**
     * Check that every start tag of an element is closed by the end tag of the same element, in order.
     */
    private static function isNestedCorrectly(string $html): bool
    {
        preg_match_all('/<(\/?)(span|q)\b/', $html, $matches, PREG_SET_ORDER);

        $open = [];

        foreach ($matches as $match) {
            if ($match[1] === '') {
                $open[] = $match[2];
            } elseif (array_pop($open) !== $match[2]) {
                return false;
            }
        }

        return $open === [];
    }
}
