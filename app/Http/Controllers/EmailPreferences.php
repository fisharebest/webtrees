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

use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\FlashMessages;
use Fisharebest\Webtrees\Http\ViewResponseTrait;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Services\EmailService;
use Fisharebest\Webtrees\Site;
use Fisharebest\Webtrees\SiteUser;
use Fisharebest\Webtrees\Validate;
use Fisharebest\Webtrees\Webtrees;
use Psr\Http\Message\ResponseInterface;

use function e;
use function filter_var;
use function gethostbyaddr;
use function gethostbyname;
use function gethostname;
use function redirect;
use function route;

use const FILTER_VALIDATE_DOMAIN;

final class EmailPreferences
{
    use ViewResponseTrait;

    public function __construct(
        private UserInterface $user,
        private EmailService $email_service,
        private Validate $validate,
    ) {
    }

    public function get(): ResponseInterface
    {
        $mail_ssl_options       = $this->email_service->mailSslOptions();
        $mail_transport_options = $this->email_service->mailTransportOptions();

        $title = I18N::translate('Sending email');

        $smtp_active    = Site::getPreference('SMTP_ACTIVE');
        $smtp_auth      = Site::getPreference('SMTP_AUTH');
        $smtp_auth_user = Site::getPreference('SMTP_AUTH_USER');
        $smtp_disp_name = Site::getPreference('SMTP_DISP_NAME');
        $smtp_from_name = Site::getPreference('SMTP_FROM_NAME');
        $smtp_helo      = Site::getPreference('SMTP_HELO');
        $smtp_host      = Site::getPreference('SMTP_HOST');
        $smtp_port      = Site::getPreference('SMTP_PORT');
        $smtp_ssl       = Site::getPreference('SMTP_SSL');
        $dkim_domain    = Site::getPreference('DKIM_DOMAIN');
        $dkim_selector  = Site::getPreference('DKIM_SELECTOR');
        $dkim_key       = Site::getPreference('DKIM_KEY');

        $hostname = gethostname() !== false ? gethostname() : 'localhost';
        $ip       = gethostbyname($hostname);

        if ($ip !== $hostname) {
            $hostname = gethostbyaddr($ip);
        }

        // Defaults
        $smtp_port      = $smtp_port !== '' ? $smtp_port : '25';
        $smtp_helo      = $smtp_helo !== '' ? $smtp_helo : $hostname;
        $smtp_from_name = $smtp_from_name !== '' ? $smtp_from_name : ('no-reply@' . $smtp_helo);
        $smtp_disp_name = $smtp_disp_name !== '' ? $smtp_disp_name : Webtrees::NAME;

        $smtp_from_name_valid = $this->email_service->isValidEmail($smtp_from_name);
        $smtp_helo_valid      = filter_var($smtp_helo, FILTER_VALIDATE_DOMAIN);

        $this->layout = 'layouts/administration';

        return $this->viewResponse('admin/site-mail', [
            'mail_ssl_options'       => $mail_ssl_options,
            'mail_transport_options' => $mail_transport_options,
            'title'                  => $title,
            'smtp_helo_valid'        => $smtp_helo_valid,
            'smtp_from_name_valid'   => $smtp_from_name_valid,
            'smtp_active'            => $smtp_active,
            'smtp_auth'              => $smtp_auth,
            'smtp_auth_user'         => $smtp_auth_user,
            'smtp_disp_name'         => $smtp_disp_name,
            'smtp_from_name'         => $smtp_from_name,
            'smtp_helo'              => $smtp_helo,
            'smtp_host'              => $smtp_host,
            'smtp_port'              => $smtp_port,
            'smtp_ssl'               => $smtp_ssl,
            'dkim_domain'            => $dkim_domain,
            'dkim_selector'          => $dkim_selector,
            'dkim_key'               => $dkim_key,
        ]);
    }

    public function post(
        string $smtp_active,
        string $smtp_disp_name,
        string $smtp_from_name,
        string $smtp_host,
        int|null $smtp_port,
        bool $smtp_auth,
        string $smtp_auth_user,
        string $smtp_auth_pass,
        string $smtp_ssl,
        string $smtp_helo,
        string $dkim_domain,
        string $dkim_selector,
        string $dkim_key,
        bool $test = false,
    ): ResponseInterface {
        $this->validate->inArrayKeys($smtp_active, $this->email_service->mailTransportOptions(), 'smtp_active');
        $this->validate->inArrayKeys($smtp_ssl, $this->email_service->mailSslOptions(), 'smtp_ssl');
        $this->validate->notEmpty($smtp_disp_name, 'smtp_disp_name');
        $this->validate->notEmpty($smtp_from_name, 'smtp_from_name');
        if ($smtp_port !== null) {
            $this->validate->between($smtp_port, 1, 65535, 'smtp_port');
        }

        Site::setPreference('SMTP_ACTIVE', $smtp_active);
        Site::setPreference('SMTP_DISP_NAME', $smtp_disp_name);
        Site::setPreference('SMTP_FROM_NAME', $smtp_from_name);
        Site::setPreference('SMTP_HOST', $smtp_host);
        Site::setPreference('SMTP_PORT', (string) $smtp_port);
        Site::setPreference('SMTP_AUTH', (string) (int) $smtp_auth);
        Site::setPreference('SMTP_AUTH_USER', $smtp_auth_user);
        Site::setPreference('SMTP_SSL', $smtp_ssl);
        Site::setPreference('SMTP_HELO', $smtp_helo);
        Site::setPreference('DKIM_DOMAIN', $dkim_domain);
        Site::setPreference('DKIM_SELECTOR', $dkim_selector);
        Site::setPreference('DKIM_KEY', $dkim_key);

        if ($smtp_auth_pass !== '') {
            Site::setPreference('SMTP_AUTH_PASS', $smtp_auth_pass);
        }

        FlashMessages::addMessage(I18N::translate('The website preferences have been updated.'), 'success');

        if ($test) {
            $success = $this->email_service->send(new SiteUser(), $this->user, $this->user, 'test', 'test', 'test');

            if ($success) {
                FlashMessages::addMessage(I18N::translate('The message was successfully sent to %s.', e($this->user->email())), 'success');
            } else {
                FlashMessages::addMessage(I18N::translate('The message was not sent.'), 'danger');
            }

            return redirect(route(self::class));
        }

        return redirect(route(ControlPanel::class));
    }
}
