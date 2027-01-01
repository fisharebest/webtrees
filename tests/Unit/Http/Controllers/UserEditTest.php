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

use Fisharebest\Collection\Collection;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\Http\Controllers\Account;
use Fisharebest\Webtrees\Http\Controllers\UserAdd;
use Fisharebest\Webtrees\Http\Controllers\UserEdit;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Module\ModuleThemeInterface;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\EmailService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\SiteUser;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\User;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Server\RequestHandlerInterface;

use function route;

#[CoversClass(Account::class)]
#[CoversClass(UserAdd::class)]
#[CoversClass(UserEdit::class)]
class UserEditTest extends TestCase
{
    private User $administrator;
    private UserService $users;

    protected function setUp(): void
    {
        parent::setUp();
        self::createDatabase();
        $this->users         = Registry::container()->get(UserService::class);
        $this->administrator = $this->users->create('admin', 'Administrator', 'admin@example.com', 'secret');
        $this->administrator->setPreference(UserInterface::PREF_IS_ADMINISTRATOR, '1');
        Registry::container()->set(UserInterface::class, $this->administrator);
    }

    /** @return array<string,string> */
    private function fields(User $user): array
    {
        return [
            'user_id'        => (string) $user->id(),
            'username'       => $user->userName(),
            'real_name'      => $user->realName(),
            'email'          => $user->email(),
            'password'       => '',
            'theme_name'     => '',
            'language'       => 'en-US',
            'timezone'       => 'UTC',
            'contact_method' => 'messaging2',
            'comment'        => '',
        ];
    }

    /**
     * @param class-string $controller
     * @param array<string,mixed> $fields
     */
    private function post(string $controller, array $fields, Tree|null $tree = null): string
    {
        $request = self::createRequest('POST', attributes: $tree === null ? [] : ['tree' => $tree])
            ->withParsedBody($fields)
            ->withAttribute('theme', self::createStub(ModuleThemeInterface::class))
            ->withAttribute('route', new Route('/', $controller));
        $response = Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));

        return $response->getHeaderLine('Location');
    }

    public function testAccountUpdatesDefaultIndividualAndKeepsBlankPassword(): void
    {
        $tree = Registry::container()->get(TreeService::class)->create('family', 'Family');
        $this->post(Account::class, [
            'user_name'          => 'admin',
            'default_individual' => 'X1',
            'visible_online'     => '1',
        ] + $this->fields($this->administrator), $tree);

        self::assertSame('X1', $tree->getUserPreference($this->administrator, UserInterface::PREF_TREE_DEFAULT_XREF));
        self::assertSame('1', $this->administrator->getPreference(UserInterface::PREF_IS_VISIBLE_ONLINE));
        self::assertTrue($this->administrator->checkPassword('secret'));
    }

    public function testAddUserRedirectsToNewAccount(): void
    {
        $location = $this->post(UserAdd::class, [
            'username'  => 'new-user',
            'real_name' => 'New User',
            'email'     => 'new@example.com',
            'password'  => 'new-password',
        ]);
        $user = $this->users->findByUserName('new-user');
        self::assertNotNull($user);
        self::assertSame(route(UserEdit::class, ['user_id' => $user->id()]), $location);
        self::assertSame('1', $user->getPreference(UserInterface::PREF_IS_ACCOUNT_APPROVED));
    }

    public function testApprovalEmailDoesNotUseAdministratorForReplyTo(): void
    {
        $new_user = $this->users->create('new-user', 'New User', 'new@example.com', 'secret');
        $email_service = self::createMock(EmailService::class);
        $email_service->expects(self::once())
            ->method('send')
            ->with(
                self::isInstanceOf(SiteUser::class),
                self::callback(static fn ($user): bool => $user->id() === $new_user->id()),
                self::isInstanceOf(SiteUser::class),
                self::anything(),
                self::anything(),
                self::anything(),
            )
            ->willReturn(true);

        Registry::container()->set(EmailService::class, $email_service);
        $this->post(UserEdit::class, ['approved' => '1'] + $this->fields($new_user));
    }

    public function testDuplicateEmailPreventsApprovalAndPasswordChange(): void
    {
        $user = $this->users->create('new-user', 'New User', 'new@example.com', 'secret');
        $email = $this->createMock(EmailService::class);
        $email->expects(self::never())->method('send');
        Registry::container()->set(EmailService::class, $email);

        $location = $this->post(UserEdit::class, [
            'email'    => $this->administrator->email(),
            'approved' => '1',
            'password' => 'new-password',
        ] + $this->fields($user));

        self::assertSame(route(UserEdit::class, ['user_id' => $user->id()]), $location);
        self::assertTrue($user->checkPassword('secret'));
        self::assertSame('', $this->users->find($user->id())?->getPreference(UserInterface::PREF_IS_ACCOUNT_APPROVED));
    }

    #[TestWith(['unknown', '1'])]
    #[TestWith(['edit', '11'])]
    #[TestWith(['edit', '1.5'])]
    public function testInvalidTreeSettingsPreventAllChanges(string $role, string $length): void
    {
        $first  = Registry::container()->get(TreeService::class)->create('first', 'First');
        $second = Registry::container()->get(TreeService::class)->create('second', 'Second');
        $trees  = self::createStub(TreeService::class);
        $trees->method('all')->willReturn(new Collection([$first, $second]));
        Registry::container()->set(TreeService::class, $trees);

        $this->expectException(HttpBadRequestException::class);
        try {
            $this->post(UserEdit::class, [
                'real_name' => 'Changed',
                'tree_settings' => [
                    $first->id()  => ['role' => 'edit', 'individual' => 'X1', 'path_length' => '2'],
                    $second->id() => ['role' => $role, 'individual' => '', 'path_length' => $length],
                ],
            ] + $this->fields($this->administrator));
        } finally {
            self::assertSame('Administrator', $this->users->find($this->administrator->id())?->realName());
            self::assertSame('', $first->getUserPreference($this->administrator, UserInterface::PREF_TREE_ROLE));
        }
    }

    public function testTreeSettingsPreserveAdministratorAndRequireIndividualForRestriction(): void
    {
        $tree  = Registry::container()->get(TreeService::class)->create('family', 'Family');
        $trees = self::createStub(TreeService::class);
        $trees->method('all')->willReturn(new Collection([$tree]));
        Registry::container()->set(TreeService::class, $trees);

        $this->post(UserEdit::class, [
            'tree_settings' => [$tree->id() => ['role' => 'edit', 'individual' => '', 'path_length' => '5']],
        ] + $this->fields($this->administrator));

        self::assertSame('edit', $tree->getUserPreference($this->administrator, UserInterface::PREF_TREE_ROLE));
        self::assertSame('0', $tree->getUserPreference($this->administrator, UserInterface::PREF_TREE_PATH_LENGTH));
        self::assertSame('1', $this->users->find($this->administrator->id())?->getPreference(UserInterface::PREF_IS_ADMINISTRATOR));
    }
}
