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

use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\GuestUser;
use Fisharebest\Webtrees\Http\Controllers\ControlPanel;
use Fisharebest\Webtrees\Http\Controllers\EmailPreferences;
use Fisharebest\Webtrees\Http\Controllers\SitePreferences;
use Fisharebest\Webtrees\Http\Controllers\SiteRegistration;
use Fisharebest\Webtrees\Http\Controllers\SiteTags;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\EmailService;
use Fisharebest\Webtrees\Site;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Server\RequestHandlerInterface;

use function route;

#[CoversClass(EmailPreferences::class)]
#[CoversClass(SitePreferences::class)]
#[CoversClass(SiteRegistration::class)]
#[CoversClass(SiteTags::class)]
class SitePreferencesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::createDatabase();
        Registry::container()->set(UserInterface::class, new GuestUser());
    }

    /**
     * @param class-string $controller
     * @param array<string,mixed> $fields
     */
    private function post(string $controller, array $fields): string
    {
        $request  = self::createRequest('POST', params: $fields)->withAttribute('route', new Route('/', $controller));
        $response = Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));

        return $response->getHeaderLine('Location');
    }

    public function testEmailSettingsKeepPasswordAndSendTestOnlyWhenRequested(): void
    {
        $service = $this->createPartialMock(EmailService::class, ['send']);
        $service->expects(self::once())->method('send')->willReturn(true);
        Registry::container()->set(EmailService::class, $service);
        $fields = [
            'smtp_active'    => 'external',
            'smtp_disp_name' => 'Family',
            'smtp_from_name' => 'family@example.org',
            'smtp_host'      => 'smtp.example.org',
            'smtp_port'      => '587',
            'smtp_ssl'       => 'tls',
            'smtp_auth'      => '1',
            'smtp_auth_user' => 'family',
            'smtp_auth_pass' => '',
            'smtp_helo'      => 'example.org',
            'dkim_domain'    => '',
            'dkim_key'       => '',
            'dkim_selector'  => '',
        ];

        self::assertSame(route(ControlPanel::class), $this->post(EmailPreferences::class, ['smtp_auth_pass' => 'original'] + $fields));
        self::assertSame(route(EmailPreferences::class), $this->post(EmailPreferences::class, ['test' => 'on'] + $fields));
        self::assertSame('original', Site::getPreference('SMTP_AUTH_PASS'));
        self::assertSame('587', Site::getPreference('SMTP_PORT'));
        self::assertSame('tls', Site::getPreference('SMTP_SSL'));
    }

    public function testInvalidRegistrationModeIsRejected(): void
    {
        $this->expectException(HttpBadRequestException::class);
        Registry::container()->get(SiteRegistration::class)->post(5, '', false, false);
    }

    /** @param list<mixed> $values */
    #[TestWith(['hidden_tags', ['unknown']])]
    #[TestWith(['custom_family_tags', ['_DNA']])]
    #[TestWith(['custom_individual_tags', [['_DNA']]])]
    public function testInvalidTagsLeavePreferencesIntact(string $field, array $values): void
    {
        Site::setPreference('HIDE_NAME_NICK', '1');
        $this->expectException(HttpBadRequestException::class);
        try {
            $this->post(SiteTags::class, [$field => $values]);
        } finally {
            self::assertSame('1', Site::getPreference('HIDE_NAME_NICK'));
        }
    }

    #[TestWith(['unknown', 'minimal', 'UTC'])]
    #[TestWith(['en-US', '0', 'UTC'])]
    #[TestWith(['en-US', 'minimal', 'unknown'])]
    public function testInvalidWebsiteOptionsAreRejected(string $language, string $theme, string $timezone): void
    {
        $this->expectException(HttpBadRequestException::class);
        Registry::container()->get(SitePreferences::class)->post(__DIR__, true, $language, $theme, $timezone);
    }

    public function testRegistrationTextUsesCurrentLanguage(): void
    {
        $this->post(SiteRegistration::class, [
            'mode' => '4', 'text' => 'Welcome', 'allow_registration' => '1', 'show_caution' => '0',
        ]);
        self::assertSame('Welcome', Site::getPreference('WELCOME_TEXT_AUTH_MODE_' . I18N::languageTag()));
        self::assertSame('4', Site::getPreference('WELCOME_TEXT_AUTH_MODE'));
        self::assertSame('', Site::getPreference('SHOW_REGISTER_CAUTION'));
    }

    public function testTagsCanBeSelectedAndCleared(): void
    {
        $html = (string) Registry::container()->get(SiteTags::class)->get()->getBody();
        self::assertStringContainsString('name="hidden_tags[]"', $html);
        self::assertStringContainsString('value="NAME_NICK"', $html);
        $this->post(SiteTags::class, [
            'hidden_tags'            => ['NAME_NICK'],
            'custom_family_tags'     => ['FACT', '_COML'],
            'custom_individual_tags' => ['_DNA'],
            'custom_time_tags'       => '1',
        ]);
        self::assertSame('1', Site::getPreference('HIDE_NAME_NICK'));
        self::assertSame('FACT,_COML', Site::getPreference('CUSTOM_FAMILY_TAGS'));
        self::assertSame('_DNA', Site::getPreference('CUSTOM_INDIVIDUAL_TAGS'));

        $this->post(SiteTags::class, []);
        self::assertSame('', Site::getPreference('HIDE_NAME_NICK'));
        self::assertSame('', Site::getPreference('CUSTOM_TIME_TAGS'));
        self::assertSame('', Site::getPreference('CUSTOM_FAMILY_TAGS'));
    }

    public function testWebsitePreferencesUseThemeNames(): void
    {
        $html = (string) Registry::container()->get(SitePreferences::class)->get()->getBody();
        self::assertStringContainsString('value="webtrees" selected="selected"', $html);
        $this->post(SitePreferences::class, [
            'index_directory'     => __DIR__,
            'allow_change_gedcom' => '0',
            'language'            => 'en-US',
            'theme_dir'           => 'minimal',
            'timezone'            => 'Europe/London',
        ]);

        self::assertSame(__DIR__ . '/', Site::getPreference('INDEX_DIRECTORY'));
        self::assertSame('minimal', Site::getPreference('THEME_DIR'));
        self::assertSame('Europe/London', Site::getPreference('TIMEZONE'));
    }
}
