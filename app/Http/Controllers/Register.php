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

use Exception;
use Fisharebest\Webtrees\FlashMessages;
use Fisharebest\Webtrees\Http\Exceptions\HttpNotFoundException;
use Fisharebest\Webtrees\Http\ViewResponseTrait;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Log;
use Fisharebest\Webtrees\Services\CaptchaService;
use Fisharebest\Webtrees\Services\RateLimitService;
use Fisharebest\Webtrees\Services\RegistrationService;
use Fisharebest\Webtrees\Session;
use Fisharebest\Webtrees\Site;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use function is_string;
use function redirect;
use function route;
use function view;

final class Register
{
    use ViewResponseTrait;

    public function __construct(
        private CaptchaService $captcha_service,
        private RateLimitService $rate_limit_service,
        private RegistrationService $registration_service,
    ) {
    }

    public function get(Tree|null $tree): ResponseInterface
    {
        $this->checkRegistrationAllowed();

        $comments = Session::get('register_comments');
        $comments = is_string($comments) ? $comments : '';

        $email    = Session::get('register_email');
        $email    = is_string($email) ? $email : '';

        $realname = Session::get('register_realname');
        $realname = is_string($realname) ? $realname : '';

        $username = Session::get('register_username');
        $username = is_string($username) ? $username : '';

        $show_caution = Site::getPreference('SHOW_REGISTER_CAUTION') === '1';

        $title = I18N::translate('Request a new user account');

        return $this->viewResponse('register-page', [
            'captcha'      => $this->captcha_service->createCaptcha(),
            'comments'     => $comments,
            'email'        => $email,
            'realname'     => $realname,
            'show_caution' => $show_caution,
            'title'        => $title,
            'tree'         => $tree,
            'username'     => $username,
        ]);
    }

    public function post(ServerRequestInterface $request, Tree|null $tree): ResponseInterface
    {
        $this->checkRegistrationAllowed();

        $comments = Validator::parsedBody($request)->string('comments');
        $email    = Validator::parsedBody($request)->string('email');
        $password = Validator::parsedBody($request)->string('password');
        $realname = Validator::parsedBody($request)->string('realname');
        $username = Validator::parsedBody($request)->string('username');
        $base_url = Validator::attributes($request)->string('base_url');

        try {
            if ($this->captcha_service->isRobot($request)) {
                throw new Exception(I18N::translate('Please try again.'));
            }

            $error = $this->registration_service->checkRegistrationDetails($username, $email, $realname, $comments, $password, $base_url);

            if ($error !== null) {
                throw new Exception($error);
            }

            Session::forget('register_comments');
            Session::forget('register_email');
            Session::forget('register_realname');
            Session::forget('register_username');
        } catch (Exception $ex) {
            FlashMessages::addMessage($ex->getMessage(), 'danger');

            Session::put('register_comments', $comments);
            Session::put('register_email', $email);
            Session::put('register_realname', $realname);
            Session::put('register_username', $username);

            return redirect(route(self::class));
        }

        $this->rate_limit_service->limitRateForSite(5, 300, 'rate-limit-registration');

        Log::addAuthenticationLog('User registration requested for: ' . $username);

        $user = $this->registration_service->register(
            $username,
            $email,
            $realname,
            $password,
            $comments,
            $base_url,
            $tree,
            Validator::attributes($request)->string('client-ip'),
        );

        $title = I18N::translate('Request a new user account');

        return $this->viewResponse('register-success-page', [
            'title' => $title,
            'tree'  => $tree,
            'user'  => $user,
        ]);
    }

    /**
     * Check that visitors are allowed to register on this site.
     */
    private function checkRegistrationAllowed(): void
    {
        if (!$this->registration_service->isRegistrationAllowed()) {
            throw new HttpNotFoundException();
        }
    }
}
