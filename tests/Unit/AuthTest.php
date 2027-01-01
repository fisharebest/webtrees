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

use Closure;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\Enums\AccessLevel;
use Fisharebest\Webtrees\Enums\Role;
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\GedcomRecord;
use Fisharebest\Webtrees\Header;
use Fisharebest\Webtrees\Http\Exceptions\HttpForbiddenException;
use Fisharebest\Webtrees\Http\Exceptions\HttpNotFoundException;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Location;
use Fisharebest\Webtrees\Media;
use Fisharebest\Webtrees\Note;
use Fisharebest\Webtrees\Repository;
use Fisharebest\Webtrees\Session;
use Fisharebest\Webtrees\SharedNote;
use Fisharebest\Webtrees\Source;
use Fisharebest\Webtrees\Submission;
use Fisharebest\Webtrees\Submitter;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;

#[CoversClass(Auth::class)]
class AuthTest extends TestCase
{
    /**
     * @return iterable<string,array{Closure}>
     */
    public static function missingRecordChecks(): iterable
    {
        yield 'view' => [Auth::checkRecordAccess(...)];
        yield 'edit' => [Auth::checkEditAccess(...)];
    }

    /**
     * @return iterable<string,array{class-string<GedcomRecord>,string}>
     */
    public static function recordAccessChecks(): iterable
    {
        yield 'family' => [Family::class, 'family'];
        yield 'header' => [Header::class, 'record'];
        yield 'individual' => [Individual::class, 'individual'];
        yield 'location' => [Location::class, 'record'];
        yield 'media' => [Media::class, 'media object'];
        yield 'note' => [Note::class, 'note'];
        yield 'shared note' => [SharedNote::class, 'note'];
        yield 'record' => [GedcomRecord::class, 'record'];
        yield 'repository' => [Repository::class, 'repository'];
        yield 'source' => [Source::class, 'source'];
        yield 'submitter' => [Submitter::class, 'record'];
        yield 'submission' => [Submission::class, 'record'];
    }

    #[TestWith([Role::Visitor, false, AccessLevel::Member, false])]
    #[TestWith([Role::Member, false, AccessLevel::Member, false])]
    #[TestWith([Role::Editor, false, AccessLevel::Member, true])]
    #[TestWith([Role::Moderator, false, AccessLevel::Member, true])]
    #[TestWith([Role::Editor, false, AccessLevel::Manager, false])]
    #[TestWith([Role::Moderator, false, AccessLevel::Manager, false])]
    #[TestWith([Role::Manager, false, AccessLevel::Manager, true])]
    #[TestWith([Role::Visitor, true, AccessLevel::Manager, true])]
    #[TestWith([Role::Manager, false, AccessLevel::Hidden, false])]
    #[TestWith([Role::Visitor, true, AccessLevel::Hidden, false])]
    public function testCanEditRawGedcom(Role $role, bool $administrator, AccessLevel $level, bool $expected): void
    {
        $user = self::createStub(UserInterface::class);
        $user->method('getPreference')->willReturn($administrator ? '1' : '0');

        $tree = self::createStub(Tree::class);
        $tree->method('getUserPreference')->willReturn($role->value);
        $tree->method('getPreference')->willReturn((string) $level->value);

        self::assertSame($expected, Auth::canEditRawGedcom($tree, $user));
    }

    public function testCheckEditAccessLocksEditableRecords(): void
    {
        $record = $this->createMock(GedcomRecord::class);
        $record->method('canShow')->willReturn(true);
        $record->method('canEdit')->willReturn(true);
        $record->expects(self::once())->method('lock');

        Auth::checkEditAccess($record);
    }

    public function testCheckEditAccessRejectsLockedRecords(): void
    {
        $record = $this->createMock(GedcomRecord::class);
        $record->method('canShow')->willReturn(true);
        $record->method('canEdit')->willReturn(false);
        $record->expects(self::never())->method('lock');

        $this->expectException(HttpForbiddenException::class);
        $this->expectExceptionMessage('This record is locked.');
        Auth::checkEditAccess($record);
    }

    public function testCheckEditAccessRejectsPrivateRecordsBeforeCheckingEditability(): void
    {
        $record = $this->createMock(Individual::class);
        $record->method('canShow')->willReturn(false);
        $record->expects(self::never())->method('canEdit');
        $record->expects(self::never())->method('lock');

        $this->expectException(HttpForbiddenException::class);
        $this->expectExceptionMessage('This individual is private.');
        Auth::checkEditAccess($record);
    }

    public function testClass(): void
    {
        self::assertTrue(class_exists(Auth::class));
    }

    #[DataProvider('missingRecordChecks')]
    public function testMissingRecordMessage(Closure $check): void
    {
        $this->expectException(HttpNotFoundException::class);
        $this->expectExceptionMessage('This record does not exist.');
        $check(null);
    }

    /**
     * @param class-string<GedcomRecord> $record_class
     */
    #[DataProvider('recordAccessChecks')]
    public function testPrivateRecordMessage(string $record_class, string $noun): void
    {
        $record = self::createStub($record_class);
        $record->method('canShow')->willReturn(false);

        try {
            Auth::checkRecordAccess($record);
            self::fail('Expected a forbidden exception.');
        } catch (HttpForbiddenException $exception) {
            self::assertSame(
                'This ' . $noun . ' is private. You may need to sign in to see it.',
                $exception->getMessage()
            );
        }
    }

    /**
     * @param class-string<GedcomRecord> $record_class
     */
    #[DataProvider('recordAccessChecks')]
    public function testPrivateRecordMessageForSignedInUser(string $record_class, string $noun): void
    {
        Session::put('wt_user', 1);
        $record = self::createStub($record_class);
        $record->method('canShow')->willReturn(false);

        try {
            Auth::checkRecordAccess($record);
            self::fail('Expected a forbidden exception.');
        } catch (HttpForbiddenException $exception) {
            self::assertSame('This ' . $noun . ' is private.', $exception->getMessage());
        }
    }
}
