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
use Fisharebest\Webtrees\Http\Controllers\AddNewFact;
use Fisharebest\Webtrees\Http\Controllers\EditFact;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Module\ModuleTabInterface;
use Fisharebest\Webtrees\Module\WebtreesTheme;
use Fisharebest\Webtrees\Services\GedcomEditService;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\Site;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use PHPUnit\Framework\Attributes\CoversClass;

use function e;
use function rawurlencode;
use function route;

#[CoversClass(AddNewFact::class)]
class AddNewFactTest extends TestCase
{
    private ModuleService $modules;
    private Tree $tree;
    private UserInterface $user;

    protected function setUp(): void
    {
        parent::setUp();
        self::createDatabase();
        $this->modules = new ModuleService();
        $this->modules->bootModules(new WebtreesTheme());
        $this->user = (new UserService(new SystemClock()))->create('editor', 'Editor', 'editor@example.com', 'secret');
        $this->user->setPreference(UserInterface::PREF_IS_ADMINISTRATOR, '1');
        $this->user->setPreference(UserInterface::PREF_AUTO_ACCEPT_EDITS, '1');
        Auth::login($this->user);
        $this->tree = (new TreeService(new GedcomImportService()))->create('test', 'Test');
    }

    public function testAddNoteReturnsToNotesTab(): void
    {
        $tree       = $this->tree;
        $individual = $tree->createIndividual("0 @@ INDI\n1 NAME Jane /Smith/");
        $attributes = ['tree' => $tree, 'record' => $individual->xref()];
        $url        = $individual->url() . '#tab-notes';
        $request    = self::createRequest(query: ['url' => $url], attributes: $attributes);
        $tab        = $this->modules->findByName('notes');
        self::assertInstanceOf(ModuleTabInterface::class, $tab);
        $link = route(AddNewFact::class, ['tree' => $tree, 'record' => $individual, 'fact' => 'NOTE', 'url' => $url]);
        self::assertStringContainsString(e($link), $tab->getTabContent($individual));

        $service = new GedcomEditService();
        $html    = (string) (new AddNewFact($this->user, $service))->get($request, $tree, $individual, 'NOTE')->getBody();
        self::assertStringContainsString('name="url" value="' . e($url) . '"', $html);
        self::assertStringContainsString('href="' . e($url) . '"', $html);

        $request = self::createRequest('POST', params: [
            'levels' => ['1'],
            'tags'   => ['NOTE'],
            'values' => ['A note'],
            'url'    => $url,
        ], attributes: $attributes);
        $response = (new EditFact($service, $this->modules))->post($request, $tree, $individual, 'new');
        self::assertSame($url, $response->getHeaderLine('Location'));
    }

    public function testEditLinksReturnToTheIndividualsTab(): void
    {
        $tree       = $this->tree;
        $individual = $tree->createIndividual("0 @@ INDI\n1 NAME Jane /Smith/\n1 NOTE Existing note\n1 FAMS @F1@");
        (new GedcomImportService())->importRecord("0 @F1@ FAM\n1 WIFE @" . $individual->xref() . "@\n1 MARR\n2 SOUR Register\n2 OBJE @M1@", $tree, true);
        self::createRequest(attributes: ['tree' => $tree]);

        foreach (['notes', 'sources_tab', 'media'] as $name) {
            $tab = $this->modules->findByName($name);
            self::assertInstanceOf(ModuleTabInterface::class, $tab);
            $html = $tab->getTabContent($individual);
            $url  = $individual->url() . '#tab-' . $name;
            self::assertStringContainsString('url=' . rawurlencode($url) . '" title="Edit"', $html);
        }
    }

    public function testInvalidFactTagIsRejected(): void
    {
        $individual = $this->tree->createIndividual("0 @@ INDI\n1 NAME Jane /Smith/");
        $controller = new AddNewFact($this->user, new GedcomEditService());

        $this->expectException(HttpBadRequestException::class);
        $controller->get(self::createRequest(), $this->tree, $individual, 'NOT A TAG');
    }

    public function testOccupationGroupsOnlyEmptyOptionalFields(): void
    {
        Site::setPreference('HIDE_ADDR_EMAIL', '1');
        $tree       = $this->tree;
        $individual = $tree->createIndividual("0 @@ INDI\n1 NAME Jane /Smith/\n1 OCCU Weaver\n2 ADDR\n3 CITY Leeds\n2 EMAIL jane@example.com");
        $attributes = ['tree' => $tree, 'record' => $individual->xref()];
        $service    = new GedcomEditService();
        $request    = self::createRequest(attributes: $attributes);
        $html       = (string) (new AddNewFact($this->user, $service))->get($request, $tree, $individual, 'OCCU')->getBody();

        self::assertStringNotContainsString('Edit with all GEDCOM tags', $html);
        self::assertStringNotContainsString('name="tags[]" value="EMAIL"', $html);
        self::assertMatchesRegularExpression('/data-wt-optional-fields="[^"]+-OCCU-ADDR"[^>]+title="Address, [^"]*Fax, Cause"/', $html);
        self::assertStringContainsString('-OCCU-ADDR" hidden disabled>', $html);
        self::assertStringContainsString('-OCCU-ADDR-ADR1" hidden disabled>', $html);

        $fact = $individual->facts(['OCCU'])->first();
        self::assertNotNull($fact);
        $html = (string) (new EditFact($service, $this->modules))->get($request, $tree, $individual, $this->user, $fact->id())->getBody();

        self::assertStringNotContainsString('-OCCU-ADDR" hidden disabled>', $html);
        self::assertStringNotContainsString('-OCCU-ADDR-CITY" hidden disabled>', $html);
        self::assertStringContainsString('value="Leeds"', $html);
        self::assertStringContainsString('value="jane@example.com"', $html);
    }

    public function testShowAllExpandsOptionalFieldsButRespectsSitePreferences(): void
    {
        Site::setPreference('HIDE_ADDR_EMAIL', '1');
        $individual = $this->tree->createIndividual("0 @@ INDI\n1 NAME Jane /Smith/");
        $request    = self::createRequest(
            query: ['include_hidden' => '1'],
            attributes: ['tree' => $this->tree, 'record' => $individual->xref()],
        );

        $html = (string) (new AddNewFact($this->user, new GedcomEditService()))->get($request, $this->tree, $individual, 'OCCU')->getBody();

        self::assertStringNotContainsString('data-wt-optional-fields', $html);
        self::assertStringContainsString('name="tags[]" value="ADDR"', $html);
        self::assertStringContainsString('name="tags[]" value="CITY"', $html);
        self::assertStringNotContainsString('name="tags[]" value="EMAIL"', $html);
    }
}
