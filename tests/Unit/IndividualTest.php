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

namespace Fisharebest\Webtrees\Tests\Unit;

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Cache;
use Fisharebest\Webtrees\Clock\SystemClock;
use Fisharebest\Webtrees\Contracts\CacheFactoryInterface;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\Enums\Sex;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\MediaCrop;
use Fisharebest\Webtrees\MediaFile;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Cache\Adapter\NullAdapter;

use function array_keys;
use function iterator_to_array;
use function strip_tags;

#[CoversClass(Individual::class)]
#[CoversClass(MediaFile::class)]
#[CoversClass(MediaCrop::class)]
class IndividualTest extends TestCase
{
    public function testClassExists(): void
    {
        self::assertTrue(class_exists(Individual::class));
    }

    public function testDisplayNamesPreserveSelectedCompoundComponent(): void
    {
        self::createDatabase();
        $tree = (new TreeService(new GedcomImportService()))->create('names', 'Names');
        $individual = new Individual('I1', "0 @I1@ INDI\n1 NAME Jo /Smith/\n1 NAME Jo /Smith Williams/\n2 SURN Smith,Williams\n1 DEAT Y", null, $tree);

        self::assertCount(3, $individual->getAllNames());
        self::assertSame([0, 1], array_keys(iterator_to_array($individual->getDisplayNames())));

        $individual->setPrimaryName(2);
        self::assertSame([0, 2], array_keys(iterator_to_array($individual->getDisplayNames())));
    }

    #[TestWith(['zh-Hans', '/张/', '张…', '@P.N. 张'])]
    #[TestWith(['en-US', '/张/', '张…', '@P.N. 张'])]
    #[TestWith(['zh-Hans', '/Zhang/', 'Zhang …', '@P.N. Zhang'])]
    #[TestWith(['en-US', '/Zhang/', '… Zhang', '@P.N. Zhang'])]
    #[TestWith(['hu', '/Nagy/', 'Nagy …', '@P.N. Nagy'])]
    #[TestWith(['zh-Hans', 'San /Zhang/', 'San Zhang', 'San Zhang'])]
    #[TestWith(['en-US', '/张/三', '张三', '张三'])]
    public function testNameDisplayAndIndex(string $language, string $name, string $display, string $indexed): void
    {
        self::createDatabase();
        $tree = (new TreeService(new GedcomImportService()))->create('names', 'Names');
        I18N::init($language);

        $individual = new Individual('I1', "0 @I1@ INDI\n1 NAME " . $name . "\n1 DEAT Y", null, $tree);
        $primary = $individual->getAllNames()[0];

        self::assertSame($display, strip_tags($primary['full']));
        self::assertSame($indexed, $primary['fullNN']);
    }

    #[TestWith(['John "Big Jack" "Jim" /Doe/', 'John <q class="wt-nickname">Big Jack</q> <q class="wt-nickname">Jim</q> <span class="SURN">Doe</span>'])]
    #[TestWith(['John "/Doe/" "Jack"', 'John &quot;<span class="SURN">Doe</span>&quot; <q class="wt-nickname">Jack</q>'])]
    #[TestWith(['John "/Doe/" James "Jack"', 'John &quot;<span class="SURN">Doe</span>&quot; James <q class="wt-nickname">Jack</q>'])]
    #[TestWith(['John "Rock & Roll" "O\'Brien" /Doe/', 'John <q class="wt-nickname">Rock &amp; Roll</q> <q class="wt-nickname">O&#039;Brien</q> <span class="SURN">Doe</span>'])]
    #[TestWith(['John* /Doe/ "Jack"', '<span class="starredname">John</span> <span class="SURN">Doe</span> <q class="wt-nickname">Jack</q>'])]
    #[TestWith(['John /Doe "Jack" Smith/', 'John <span class="SURN">Doe <q class="wt-nickname">Jack</q> Smith</span>'])]
    #[TestWith(['太郎 "タロ" /山田/', '太郎 <q class="wt-nickname">タロ</q> <span class="SURN">山田</span>'])]
    #[TestWith(['John /Doe "Jack/ Smith"', 'John <span class="SURN">Doe &quot;Jack</span> Smith&quot;'])]
    #[TestWith(['John "Jack /Doe" Smith/ Jr.', 'John &quot;Jack <span class="SURN">Doe&quot; Smith</span> Jr.'])]
    #[TestWith(['John "Jack /Doe/ Smith"', 'John &quot;Jack <span class="SURN">Doe</span> Smith&quot;'])]
    #[TestWith(['John " /Doe "Jack"/', 'John &quot; <span class="SURN">Doe <q class="wt-nickname">Jack</q></span>'])]
    public function testNicknameMarkup(string $name, string $markup): void
    {
        self::createDatabase();
        $tree = (new TreeService(new GedcomImportService()))->create('names', 'Names');

        $individual = new Individual('I1', "0 @I1@ INDI\n1 NAME " . $name . "\n1 DEAT Y", null, $tree);

        self::assertSame(
            '<span class="NAME" dir="auto" translate="no">' . $markup . '</span>',
            $individual->getAllNames()[0]['full'],
        );
    }

    #[TestWith(["0 @I1@ INDI\n1 SEX U", Sex::Unknown])]
    #[TestWith(['', Sex::Male])]
    public function testSexPrefersPendingValueAndRetainsOriginalOnDeletion(string $pending, Sex $expected): void
    {
        $individual = new Individual('I1', "0 @I1@ INDI\n1 SEX M", $pending, self::createStub(Tree::class));

        self::assertSame($expected, $individual->sex());
    }

    public function testDisplayImageShowsTheCropOfTheMediaLink(): void
    {
        $individual = $this->individualWithPhoto("\n2 CROP\n3 TOP 10\n3 LEFT 20\n3 HEIGHT 30\n3 WIDTH 40");

        $html = $individual->displayImage(100, 100, 'crop', []);

        self::assertStringContainsString('crop=10%2C20%2C30%2C40', $html);
    }

    public function testDisplayImageWithoutCropShowsTheWholeImage(): void
    {
        $individual = $this->individualWithPhoto('');

        $html = $individual->displayImage(100, 100, 'crop', []);

        self::assertStringContainsString('fit=crop', $html);
        self::assertStringNotContainsString('crop=', $html);
    }

    public function testFindHighlightedMediaFileFindsTheLinkedPhoto(): void
    {
        $individual = $this->individualWithPhoto("\n2 CROP\n3 TOP 10\n3 LEFT 20\n3 HEIGHT 30\n3 WIDTH 40");

        $media_file = $individual->findHighlightedMediaFile();

        self::assertInstanceOf(MediaFile::class, $media_file);
        self::assertSame('photo.jpg', $media_file->filename());
    }

    private function individualWithPhoto(string $crop): Individual
    {
        self::createDatabase();

        $cache_factory = self::createStub(CacheFactoryInterface::class);
        $cache_factory->method('array')->willReturn(new Cache(new NullAdapter()));
        Registry::cache($cache_factory);

        $tree = (new TreeService(new GedcomImportService()))->create('tree', 'Tree');
        $user = (new UserService(new SystemClock()))->create('user', 'User', 'user@example.com', 'secret');
        $user->setPreference(UserInterface::PREF_IS_ADMINISTRATOR, '1');
        $user->setPreference(UserInterface::PREF_AUTO_ACCEPT_EDITS, '1');
        Auth::login($user);

        $media = $tree->createMediaObject("0 @@ OBJE\n1 FILE photo.jpg\n2 FORM jpg\n3 TYPE photo");

        return $tree->createIndividual("0 @@ INDI\n1 NAME Anna /Muster/\n1 OBJE @" . $media->xref() . '@' . $crop);
    }
}
