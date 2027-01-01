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
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Enums\Role;
use Fisharebest\Webtrees\Http\Controllers\TreePreferences;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Module\ModuleThemeInterface;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Server\RequestHandlerInterface;

use function array_fill_keys;

#[CoversClass(TreePreferences::class)]
class TreePreferencesTest extends TestCase
{
    /** @param array<string,mixed> $fields */
    private function post(Tree $tree, array $fields): void
    {
        $request = self::createRequest('POST', attributes: ['tree' => $tree])
            ->withParsedBody($fields)
            ->withAttribute('theme', self::createStub(ModuleThemeInterface::class))
            ->withAttribute('route', new Route('/', TreePreferences::class));
        Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));
    }

    /** @return array<string,string> */
    private function preferences(): array
    {
        return array_fill_keys([
            'expand_notes', 'expand_sources', 'generate_uids', 'hide_gedcom_errors',
            'no_update_chan', 'show_counter', 'show_est_list_dates', 'show_fact_icons',
            'show_highlight_images', 'show_last_change', 'show_parents_age', 'use_silhouette',
            'media_upload', 'show_media_download', 'show_no_watermark',
            'show_pedigree_places_suffix', 'sublist_trigger_i',
        ], '0') + [
            'calendar_format_0'    => 'gregorian',
            'calendar_format_1'    => 'gregorian',
            'format_text'          => '',
            'meta_description'     => '',
            'meta_title'           => '',
            'pedigree_root_id'     => '',
            'show_pedigree_places' => '9',
            'show_gedcom_record'   => '-1',
            'surname_list_style'   => 'style1',
            'surname_tradition'    => 'paternal',
            'title'                => 'Updated',
        ];
    }

    public function testManagerCanSaveFactsForNewIndividualsWithoutAdminFields(): void
    {
        self::createDatabase();

        $tree_service = new TreeService(new GedcomImportService());
        $user_service = new UserService(new SystemClock());
        $tree         = $tree_service->create('first', 'First');
        $user         = $user_service->create('manager', 'Manager', 'manager@example.com', 'secret');
        $tree->setUserPreference($user, UserInterface::PREF_TREE_ROLE, Role::Manager->value);
        Auth::login($user);

        $html = (string) Registry::container()->get(TreePreferences::class)->get($tree)->getBody();
        self::assertStringContainsString('name="quick_required_facts[]"', $html);
        $parameters = $this->preferences() + ['quick_required_facts' => ['BIRT', 'DEAT', 'OCCU'], 'contact_user_id' => (string) $user->id()];
        $this->post($tree, $parameters);

        self::assertSame('BIRT,DEAT,OCCU', $tree->getPreference('QUICK_REQUIRED_FACTS'));
        $saved = DB::query(table: 'gedcom')->whereEqual('gedcom_id', $tree->id());
        self::assertSame($user->id(), $saved->value('contact_user_id'));
        self::assertSame($tree->name(), $saved->value('gedcom_name'));
        self::assertSame($tree->mediaFolder(), $saved->value('media_folder'));
    }

    public function testRejectsDuplicateTreeNameButAllowsUniqueName(): void
    {
        self::createDatabase();

        $tree_service = new TreeService(new GedcomImportService());
        $user_service = new UserService(new SystemClock());
        $tree         = $tree_service->create('first', 'First');
        $tree_service->create('second', 'Second');
        $user = $user_service->create('user', 'User', 'user@example.com', 'secret');
        $user->setPreference(UserInterface::PREF_IS_ADMINISTRATOR, '1');
        Auth::login($user);

        $parameters = $this->preferences() + ['media_directory' => 'media/'];
        $this->post($tree, $parameters + ['gedcom' => 'second']);

        self::assertSame('first', DB::query(table: 'gedcom')->whereEqual('gedcom_id', $tree->id())->value('gedcom_name'));

        $this->post($tree, $parameters + ['gedcom' => 'renamed']);

        self::assertSame('renamed', DB::query(table: 'gedcom')->whereEqual('gedcom_id', $tree->id())->value('gedcom_name'));
        self::assertSame('-1', $tree->getPreference('SHOW_GEDCOM_RECORD'));
    }

    /** @param array<string,mixed> $invalid */
    #[TestWith([['quick_required_facts' => ['BIRT', 'HUSB']]])]
    #[TestWith([['show_pedigree_places' => '0']])]
    #[TestWith([['media_upload' => '2']])]
    #[TestWith([['calendar_format_1' => 'unknown']])]
    #[TestWith([['webmaster_user_id' => '999']])]
    public function testRejectsInvalidSettingsBeforeSaving(array $invalid): void
    {
        self::createDatabase();
        $tree = Registry::container()->get(TreeService::class)->create('first', 'First');

        $this->expectException(HttpBadRequestException::class);
        try {
            $this->post($tree, $invalid + ['calendar_format_0' => 'julian'] + $this->preferences());
        } finally {
            self::assertSame('gregorian', $tree->getPreference('CALENDAR_FORMAT'));
            self::assertSame('First', DB::query(table: 'gedcom')->whereEqual('gedcom_id', $tree->id())->value('title'));
        }
    }
}
