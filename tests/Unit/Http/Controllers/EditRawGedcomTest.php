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
use Fisharebest\Webtrees\Enums\HttpRequestMethod;
use Fisharebest\Webtrees\Enums\Role;
use Fisharebest\Webtrees\GedcomRecord;
use Fisharebest\Webtrees\Http\Controllers\EditRawFact;
use Fisharebest\Webtrees\Http\Controllers\EditRawRecord;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Exceptions\HttpForbiddenException;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Validate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;

#[CoversClass(EditRawFact::class)]
#[CoversClass(EditRawRecord::class)]
class EditRawGedcomTest extends TestCase
{
    #[TestWith([EditRawFact::class, HttpRequestMethod::GET])]
    #[TestWith([EditRawFact::class, HttpRequestMethod::POST])]
    #[TestWith([EditRawRecord::class, HttpRequestMethod::GET])]
    #[TestWith([EditRawRecord::class, HttpRequestMethod::POST])]
    public function testManagerOnlySettingRejectsEditor(string $controller, HttpRequestMethod $method): void
    {
        self::createDatabase();

        $tree = (new TreeService(new GedcomImportService()))->create('test', 'Test');
        $user = (new UserService(new SystemClock()))->create('editor', 'Editor', 'editor@example.com', 'secret');
        $tree->setUserPreference($user, UserInterface::PREF_TREE_ROLE, Role::Editor->value);
        $tree->setPreference('SHOW_GEDCOM_RECORD', '0');
        Auth::login($user);

        $handler = $controller === EditRawFact::class ? new EditRawFact() : new EditRawRecord(new Validate());
        $record  = self::createStub(GedcomRecord::class);

        $this->expectException(HttpForbiddenException::class);

        if ($method === HttpRequestMethod::GET && $handler instanceof EditRawRecord) {
            $handler->get($tree, $record, $user);
        } elseif ($method === HttpRequestMethod::GET) {
            $handler->get($tree, $record, $user, 'fact-id');
        } elseif ($handler instanceof EditRawFact) {
            $handler->post($tree, $record, $user, 'fact-id', '1 NOTE test');
        } else {
            $handler->post($tree, $record, $user, '0 @I1@ INDI', [''], ['']);
        }
    }

    public function testMismatchedFactsAndIdsAreRejected(): void
    {
        self::createDatabase();
        $tree = (new TreeService(new GedcomImportService()))->create('test', 'Test');
        $user = (new UserService(new SystemClock()))->create('admin', 'Admin', 'admin@example.com', 'secret');
        $user->setPreference(UserInterface::PREF_IS_ADMINISTRATOR, '1');
        Auth::login($user);
        $record = $tree->significantIndividual($user);

        $this->expectException(HttpBadRequestException::class);
        (new EditRawRecord(new Validate()))->post($tree, $record, $user, '', ['1 NOTE test'], ['', '']);
    }
}
