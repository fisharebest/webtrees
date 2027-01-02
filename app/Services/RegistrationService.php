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

namespace Fisharebest\Webtrees\Services;

use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Enums\ContactMethod;
use Fisharebest\Webtrees\Http\Controllers\VerifyEmail;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\NoReplyUser;
use Fisharebest\Webtrees\Site;
use Fisharebest\Webtrees\SiteUser;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\User;

use function date;
use function e;
use function preg_match;
use function preg_quote;
use function random_string;
use function route;
use function view;

/**
 * Self-registration of user accounts, for the registration page and for modules.
 */
class RegistrationService
{
    public function __construct(
        private EmailService $email_service,
        private UserService $user_service,
    ) {
    }

    /**
     * Is self-registration enabled on this site?
     */
    public function isRegistrationAllowed(): bool
    {
        return Site::getPreference('USE_REGISTRATION_MODULE') === '1';
    }

    /**
     * Check the registration details.
     *
     * @return string|null An error message, or null if the details are valid.
     */
    public function checkRegistrationDetails(
        string $username,
        string $email,
        string $realname,
        string $comments,
        #[\SensitiveParameter] string $password,
        string $base_url,
    ): string|null {
        // All fields are required
        if ($username === '' || $email === '' || $realname === '' || $comments === '' || $password === '') {
            return I18N::translate('All fields must be completed.');
        }

        if (preg_match('/[<>\x00-\x1F\x7F]/', $email) || !$this->email_service->isValidEmail($email)) {
            return I18N::translate('Please enter a valid email address.');
        }

        // Username already exists
        if ($this->user_service->findByUserName($username) !== null) {
            return I18N::translate('Duplicate username. A user with that username already exists. Please choose another username.');
        }

        // Email already exists
        if ($this->user_service->findByEmail($email) !== null) {
            return I18N::translate('Duplicate email address. A user with that email already exists.');
        }

        // No external links
        if (preg_match('/(?!' . preg_quote($base_url, '/') . ')(((?:http|https):\/\/)[a-zA-Z0-9.-]+)/', $comments, $match)) {
            return I18N::translate('You are not allowed to send messages that contain external links.') . ' ' . I18N::translate('You should delete the “%1$s” from “%2$s” and try again.', e($match[2]), e($match[1]));
        }

        return null;
    }

    /**
     * Create an account that needs email verification and approval, and notify the user and the administrators.
     * The caller must check the details first.
     */
    public function register(
        string $username,
        string $email,
        string $realname,
        #[\SensitiveParameter] string $password,
        string $comments,
        string $base_url,
        Tree|null $tree,
        string $ip_address,
    ): User {
        $user  = $this->user_service->create($username, $realname, $email, $password);
        $token = random_string(32);

        $user->setPreference(UserInterface::PREF_LANGUAGE, I18N::languageTag());
        $user->setPreference(UserInterface::PREF_TIME_ZONE, Site::getPreference('TIMEZONE'));
        $user->setPreference(UserInterface::PREF_IS_EMAIL_VERIFIED, '');
        $user->setPreference(UserInterface::PREF_IS_ACCOUNT_APPROVED, '');
        $user->setPreference(UserInterface::PREF_TIMESTAMP_REGISTERED, date('U'));
        $user->setPreference(UserInterface::PREF_VERIFICATION_TOKEN, $token);
        $user->setPreference(UserInterface::PREF_CONTACT_METHOD, ContactMethod::InternalAndEmail->value);
        $user->setPreference(UserInterface::PREF_NEW_ACCOUNT_COMMENT, $comments);
        $user->setPreference(UserInterface::PREF_IS_VISIBLE_ONLINE, '1');
        $user->setPreference(UserInterface::PREF_AUTO_ACCEPT_EDITS, '');
        $user->setPreference(UserInterface::PREF_IS_ADMINISTRATOR, '');
        $user->setPreference(UserInterface::PREF_TIMESTAMP_ACTIVE, '0');

        $verify_url = route(VerifyEmail::class, [
            'username' => $user->userName(),
            'token'    => $token,
            'tree'     => $tree,
        ]);

        // Send a verification message to the user.
        /* I18N: %s is a server name/URL */
        $this->email_service->send(
            new SiteUser(),
            $user,
            new SiteUser(),
            I18N::translate('Your registration at %s', $base_url),
            view('emails/register-user-text', ['user' => $user, 'base_url' => $base_url, 'verify_url' => $verify_url]),
            view('emails/register-user-html', ['user' => $user, 'base_url' => $base_url, 'verify_url' => $verify_url])
        );

        // Tell the administrators about the registration.
        foreach ($this->user_service->administrators() as $administrator) {
            I18N::init($administrator->getPreference(UserInterface::PREF_LANGUAGE, 'en-US'));

            /* I18N: %s is a server name/URL */
            $subject = I18N::translate('New registration at %s', $base_url);

            $body_text = view('emails/register-notify-text', [
                'user'     => $user,
                'comments' => $comments,
                'base_url' => $base_url,
                'tree'     => $tree,
            ]);

            $body_html = view('emails/register-notify-html', [
                'user'     => $user,
                'comments' => $comments,
                'base_url' => $base_url,
                'tree'     => $tree,
            ]);

            $this->email_service->send(
                new SiteUser(),
                $administrator,
                new NoReplyUser(),
                $subject,
                $body_text,
                $body_html
            );

            DB::query(table: 'message')->insert(values: [
                'sender'     => $user->email(),
                'ip_address' => $ip_address,
                'user_id'    => $administrator->id(),
                'subject'    => $subject,
                'body'       => $body_text,
                'created'    => DB::now(),
            ]);
        }

        return $user;
    }
}
