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
use Fisharebest\Webtrees\FlashMessages;
use Fisharebest\Webtrees\Http\ViewResponseTrait;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\MessageService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Session;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\User;
use Fisharebest\Webtrees\Validate;
use Psr\Http\Message\ResponseInterface;
use SensitiveParameter;

use function array_combine;
use function assert;
use function e;
use function redirect;
use function route;
use function session_id;

final class Account
{
    use ViewResponseTrait;

    public function __construct(
        private UserInterface $user,
        private MessageService $message_service,
        private UserService $user_service,
        private Validate $validate,
    ) {
    }

    public function get(Tree|null $tree): ResponseInterface
    {
        if ($tree instanceof Tree) {
            $my_individual_record = Registry::individualFactory()->make($tree->getUserPreference($this->user, UserInterface::PREF_TREE_ACCOUNT_XREF), $tree);
            $default_individual   = Registry::individualFactory()->make($tree->getUserPreference($this->user, UserInterface::PREF_TREE_DEFAULT_XREF), $tree);
        } else {
            $my_individual_record = null;
            $default_individual   = null;
        }

        $show_delete_option = $this->user->getPreference(UserInterface::PREF_IS_ADMINISTRATOR) !== '1';
        $timezone_ids       = DateTimeZone::listIdentifiers();
        $timezones          = array_combine($timezone_ids, $timezone_ids);
        $title              = I18N::translate('My account');

        return $this->viewResponse('edit-account-page', [
            'contact_methods'      => $this->message_service->contactMethods(),
            'default_individual'   => $default_individual,
            'languages'            => I18N::allLanguages(),
            'my_individual_record' => $my_individual_record,
            'show_delete_option'   => $show_delete_option,
            'timezones'            => $timezones,
            'title'                => $title,
            'tree'                 => $tree,
            'user'                 => $this->user,
        ]);
    }

    public function post(
        Tree|null $tree,
        ContactMethod $contact_method,
        string $email,
        string $language,
        string $real_name,
        #[SensitiveParameter] string $password,
        string $timezone,
        #[SensitiveParameter] string $user_name,
        Individual|null $default_individual = null,
        bool $visible_online = false,
    ): ResponseInterface {
        assert($this->user instanceof User);

        $this->validate->notEmpty($user_name, 'user_name');
        $this->validate->notEmpty($real_name, 'real_name');
        $this->validate->inArrayKeys($language, I18N::allLanguages(), 'language');
        $this->validate->inArray($timezone, DateTimeZone::listIdentifiers(), 'timezone');

        // Changing the email address - make sure it isn't used by another user.
        if ($this->user->email() !== $email) {
            $existing = $this->user_service->findByEmail($email);

            if ($existing instanceof User && $existing->id() !== $this->user->id()) {
                $message = I18N::translate('Duplicate email address. A user with that email already exists.');
                FlashMessages::addMessage($message, 'danger');
                return redirect(route(self::class, ['tree' => $tree]));
            }
        }

        // Changing the username - make sure it isn't used by another user
        if ($this->user->userName() !== $user_name) {
            $existing = $this->user_service->findByUserName($user_name);

            if ($existing instanceof User && $existing->id() !== $this->user->id()) {
                $message = I18N::translate('Duplicate username. A user with that username already exists. Please choose another username.');
                FlashMessages::addMessage($message, 'danger');
                return redirect(route(self::class, ['tree' => $tree]));
            }
        }

        if ($password !== '') {
            $this->user_service->changePassword($this->user, $password, session_id());
        }

        $this->user->setEmail($email);
        $this->user->setUserName($user_name);
        $this->user->setRealName($real_name);
        $this->user->setPreference(UserInterface::PREF_CONTACT_METHOD, $contact_method->value);
        $this->user->setPreference(UserInterface::PREF_LANGUAGE, $language);
        $this->user->setPreference(UserInterface::PREF_TIME_ZONE, $timezone);
        $this->user->setPreference(UserInterface::PREF_IS_VISIBLE_ONLINE, (string) $visible_online);

        if ($tree instanceof Tree) {
            $tree->setUserPreference($this->user, UserInterface::PREF_TREE_DEFAULT_XREF, $default_individual?->xref() ?? '');
        }

        // Switch to the new language now
        Session::put('language', $language);

        FlashMessages::addMessage(I18N::translate('The details for “%s” have been updated.', e($this->user->userName())), 'success');

        return redirect(route(HomePage::class, ['tree' => $tree]));
    }
}
