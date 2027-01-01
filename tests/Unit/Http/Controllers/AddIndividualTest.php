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

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Clock\SystemClock;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Http\Controllers\AbstractGedcomEdit;
use Fisharebest\Webtrees\Http\Controllers\AddSpouseToIndividual;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Server\RequestHandlerInterface;

#[CoversClass(AbstractGedcomEdit::class)]
#[CoversClass(AddSpouseToIndividual::class)]
class AddIndividualTest extends TestCase
{
    /** @param array<string,mixed> $fields */
    private function addSpouse(array $fields): string
    {
        self::createDatabase();
        $user = (new UserService(new SystemClock()))->create('editor', 'Editor', 'editor@example.com', 'secret');
        $user->setPreference(UserInterface::PREF_IS_ADMINISTRATOR, '1');
        $user->setPreference(UserInterface::PREF_AUTO_ACCEPT_EDITS, '1');
        Auth::login($user);
        $tree    = (new TreeService(new GedcomImportService()))->create('test', 'Test');
        $request = self::createRequest('POST', params: $fields + [
            'ilevels' => ['1', '1'],
            'itags'   => ['NAME', 'SEX'],
            'ivalues' => ['Jane /Smith/', 'F'],
        ], attributes: [
            'tree'       => $tree,
            'individual' => $tree->significantIndividual($user)->xref(),
        ])->withAttribute('route', new Route('/', AddSpouseToIndividual::class));

        $response = Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));

        return $response->getHeaderLine('Location');
    }

    /** @param array<string,mixed> $fields */
    #[TestWith([['itags' => ['NAME']]])]
    #[TestWith([['ivalues' => [['John'], 'M']]])]
    #[TestWith([['flevels' => ['1'], 'ftags' => ['MARR']]])]
    #[TestWith([['url' => 'https://other.example/']])]
    public function testInvalidFormDoesNotCreateSpouse(array $fields): void
    {
        $this->expectException(HttpBadRequestException::class);
        try {
            $this->addSpouse($fields);
        } finally {
            self::assertSame(1, DB::query()->from('individuals')->count());
            self::assertSame(0, DB::query()->from('families')->count());
        }
    }

    public function testSaveAndReturnWithFamilyFacts(): void
    {
        $url = 'https://webtrees.test/previous';
        self::assertSame($url, $this->addSpouse([
            'flevels' => ['1'],
            'ftags'   => ['MARR'],
            'fvalues' => ['Y'],
            'url'     => $url,
        ]));
        self::assertStringContainsString("\n1 MARR Y\n", DB::query()->from('families')->value('f_gedcom'));
    }

    public function testSaveAndViewWithoutFamilyFacts(): void
    {
        $url  = $this->addSpouse([]);
        $xref = DB::query()->from('individuals')->whereLike('i_gedcom', '%Jane /Smith/%')->value('i_id');
        self::assertStringContainsString($xref, $url);
        self::assertSame(1, DB::query()->from('families')->count());
    }
}
