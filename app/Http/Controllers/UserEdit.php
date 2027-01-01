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

namespace Fisharebest\Webtrees\Http\Controllers;

use DateTimeZone;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\Enums\ContactMethod;
use Fisharebest\Webtrees\Enums\Role;
use Fisharebest\Webtrees\FlashMessages;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Exceptions\HttpNotFoundException;
use Fisharebest\Webtrees\Http\ViewResponseTrait;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Module\ModuleThemeInterface;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\EmailService;
use Fisharebest\Webtrees\Services\MessageService;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\SiteUser;
use Fisharebest\Webtrees\User;
use Fisharebest\Webtrees\Validate;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;
use SensitiveParameter;

use function array_column;
use function array_map;
use function count;
use function e;
use function range;
use function redirect;
use function route;
use function session_id;
use function strval;
use function view;

final class UserEdit
{
    use ViewResponseTrait;

    public function __construct(
        private UserInterface $user,
        private MessageService $message_service,
        private ModuleService $module_service,
        private TreeService $tree_service,
        private UserService $user_service,
        private EmailService $email_service,
        private Validate $validate,
    ) {
    }

    public function get(int $user_id): ResponseInterface
    {
        $this->layout = 'layouts/administration';

        $user = $this->user_service->find($user_id);

        if ($user === null) {
            throw new HttpNotFoundException(I18N::translate('%s does not exist.', 'user_id:' . $user_id));
        }

        $roles = array_column(Role::cases(), null, 'value');
        $roles = array_map(static fn (Role $role): string => $role->label(), $roles);

        return $this->viewResponse('admin/users-edit', [
            'contact_methods' => $this->message_service->contactMethods(),
            'languages'       => I18N::allLanguages(),
            'roles'           => $roles,
            'trees'           => $this->tree_service->all(),
            'theme_options'   => $this->themes(),
            'title'           => I18N::translate('Edit the user'),
            'user'            => $user,
        ]);
    }

    /** @param array<mixed> $tree_settings */
    public function post(
        int $user_id,
        #[SensitiveParameter] string $username,
        string $real_name,
        string $email,
        #[SensitiveParameter] string $password,
        string $theme_name,
        string $language,
        string $timezone,
        ContactMethod $contact_method,
        string $comment,
        UriInterface $base_url,
        bool $auto_accept = false,
        bool $canadmin = false,
        bool $visible_online = false,
        bool $verified = false,
        bool $approved = false,
        array $tree_settings = [],
    ): ResponseInterface {
        $edit_user = $this->user_service->find($user_id);

        if ($edit_user === null) {
            throw new HttpNotFoundException(I18N::translate('%s does not exist.', 'user_id:' . $user_id));
        }

        $this->validate->notEmpty($username, 'username');
        $this->validate->notEmpty($real_name, 'real_name');
        $this->validate->notEmpty($email, 'email');
        $this->validate->inArrayKeys($theme_name, $this->themes(), 'theme_name');
        $this->validate->inArrayKeys($language, I18N::allLanguages(), 'language');
        $this->validate->inArray($timezone, DateTimeZone::listIdentifiers(), 'timezone');
        $this->validate->nestedStringArray($tree_settings, 'tree_settings');

        $trees = $this->tree_service->all();
        if (count($tree_settings) !== $trees->count()) {
            throw new HttpBadRequestException();
        }

        $roles   = array_column(Role::cases(), 'value');
        $lengths = array_map(strval(...), range(0, 10));
        foreach ($trees as $tree) {
            $settings = $tree_settings[$tree->id()] ?? [];
            $this->validate->inArray($settings['role'] ?? '', $roles, 'role');
            $this->validate->inArray($settings['path_length'] ?? '', $lengths, 'path_length');

            $xref = $settings['individual'] ?? '';
            if ($xref !== '') {
                $this->validate->xref($xref, 'individual');
                if (Registry::individualFactory()->make($xref, $tree) === null) {
                    throw new HttpNotFoundException();
                }
            }
        }

        if ($edit_user->email() !== $email) {
            $existing = $this->user_service->findByEmail($email);
            if ($existing instanceof User && $existing->id() !== $user_id) {
                FlashMessages::addMessage(I18N::translate('Duplicate email address. A user with that email already exists.') . ' ' . e($existing->email()), 'danger');

                return redirect(route(self::class, ['user_id' => $user_id]));
            }
        }

        if ($edit_user->userName() !== $username) {
            $existing = $this->user_service->findByUserName($username);
            if ($existing instanceof User && $existing->id() !== $user_id) {
                FlashMessages::addMessage(I18N::translate('Duplicate username. A user with that username already exists. Please choose another username.') . ' ' . e($existing->userName()), 'danger');

                return redirect(route(self::class, ['user_id' => $user_id]));
            }
        }

        // We have just approved a user.  Tell them
        if ($approved && $edit_user->getPreference(UserInterface::PREF_IS_ACCOUNT_APPROVED) !== '1') {
            $old_language = I18N::languageTag();
            I18N::init($edit_user->getPreference(UserInterface::PREF_LANGUAGE, 'en-US'));

            $this->email_service->send(
                new SiteUser(),
                $edit_user,
                new SiteUser(),
                /* I18N: %s is a server name/URL */
                I18N::translate('New user at %s', (string) $base_url),
                view('emails/approve-user-text', ['user' => $edit_user, 'base_url' => (string) $base_url]),
                view('emails/approve-user-html', ['user' => $edit_user, 'base_url' => (string) $base_url])
            );
            I18N::init($old_language);
        }

        $edit_user->setEmail($email);
        $edit_user->setUserName($username);
        $edit_user->setRealName($real_name);
        $edit_user->setPreference(UserInterface::PREF_THEME, $theme_name);
        $edit_user->setPreference(UserInterface::PREF_LANGUAGE, $language);
        $edit_user->setPreference(UserInterface::PREF_TIME_ZONE, $timezone);
        $edit_user->setPreference(UserInterface::PREF_CONTACT_METHOD, $contact_method->value);
        $edit_user->setPreference(UserInterface::PREF_NEW_ACCOUNT_COMMENT, $comment);
        $edit_user->setPreference(UserInterface::PREF_AUTO_ACCEPT_EDITS, (string) $auto_accept);
        $edit_user->setPreference(UserInterface::PREF_IS_VISIBLE_ONLINE, (string) $visible_online);
        $edit_user->setPreference(UserInterface::PREF_IS_EMAIL_VERIFIED, (string) $verified);
        $edit_user->setPreference(UserInterface::PREF_IS_ACCOUNT_APPROVED, (string) $approved);

        if ($password !== '') {
            $this->user_service->changePassword($edit_user, $password, session_id());
        }

        // We cannot change our own admin status. Another admin will need to do it.
        if ($edit_user->id() !== $this->user->id()) {
            $edit_user->setPreference(UserInterface::PREF_IS_ADMINISTRATOR, $canadmin ? '1' : '');
        }

        foreach ($trees as $tree) {
            $settings = $tree_settings[$tree->id()];
            $xref     = $settings['individual'] ?? '';

            $tree->setUserPreference($edit_user, UserInterface::PREF_TREE_ACCOUNT_XREF, $xref);
            $tree->setUserPreference($edit_user, UserInterface::PREF_TREE_ROLE, $settings['role']);
            $tree->setUserPreference($edit_user, UserInterface::PREF_TREE_PATH_LENGTH, $xref === '' ? '0' : $settings['path_length']);
        }

        return redirect(route(UserListPage::class));
    }

    /** @return array<string> */
    private function themes(): array
    {
        return $this->module_service
            ->findByInterface(ModuleThemeInterface::class)
            ->mapWithKeys(static fn (ModuleThemeInterface $module): array => [$module->name() => $module->title()])
            ->prepend(I18N::translate('<default theme>'), '')
            ->array();
    }
}
