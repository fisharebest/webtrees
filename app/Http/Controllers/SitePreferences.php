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
use Fisharebest\Webtrees\FlashMessages;
use Fisharebest\Webtrees\Http\ViewResponseTrait;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Module\ModuleThemeInterface;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Site;
use Fisharebest\Webtrees\Validate;
use Psr\Http\Message\ResponseInterface;

use function e;
use function is_dir;
use function is_writable;
use function redirect;
use function route;
use function str_ends_with;

final class SitePreferences
{
    use ViewResponseTrait;

    public function __construct(
        private ModuleService $module_service,
        private Validate $validate,
    ) {
    }

    public function get(): ResponseInterface
    {
        $this->layout = 'layouts/administration';

        return $this->viewResponse('admin/site-preferences', [
            'all_themes'  => $this->themes(),
            'data_folder' => Registry::filesystem()->dataName(),
            'title'       => I18N::translate('Website preferences'),
        ]);
    }

    public function post(
        string $index_directory,
        bool $allow_change_gedcom,
        string $language,
        string $theme_dir,
        string $timezone,
    ): ResponseInterface {
        $this->validate->notEmpty($index_directory, 'index_directory');
        $this->validate->inArrayKeys($language, I18N::allLanguages(), 'language');
        $this->validate->inArrayKeys($theme_dir, $this->themes(), 'theme_dir');
        $this->validate->inArray($timezone, DateTimeZone::listIdentifiers(), 'timezone');

        if (!str_ends_with($index_directory, '/')) {
            $index_directory .= '/';
        }

        if (is_dir($index_directory)) {
            if (is_writable($index_directory)) {
                Site::setPreference('INDEX_DIRECTORY', $index_directory);
            } else {
                FlashMessages::addMessage(I18N::translate('Cannot write to the folder “%s”.', e($index_directory)), 'danger');
            }
        } else {
            FlashMessages::addMessage(I18N::translate('The folder “%s” does not exist.', e($index_directory)), 'danger');
        }

        Site::setPreference('ALLOW_CHANGE_GEDCOM', (string) $allow_change_gedcom);
        Site::setPreference('LANGUAGE', $language);
        Site::setPreference('THEME_DIR', $theme_dir);
        Site::setPreference('TIMEZONE', $timezone);

        FlashMessages::addMessage(I18N::translate('The website preferences have been updated.'), 'success');

        return redirect(route(ControlPanel::class));
    }

    /** @return array<string> */
    private function themes(): array
    {
        return $this->module_service
            ->findByInterface(ModuleThemeInterface::class, true, true)
            ->mapWithKeys(static fn (ModuleThemeInterface $theme): array => [$theme->name() => $theme->title()])
            ->array();
    }
}
