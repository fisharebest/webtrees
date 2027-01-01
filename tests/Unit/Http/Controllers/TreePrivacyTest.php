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

use DateTimeImmutable;
use DateTimeZone;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Http\Controllers\TreePrivacy;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Module\ModuleThemeInterface;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Server\RequestHandlerInterface;

use function date;

#[CoversClass(TreePrivacy::class)]
class TreePrivacyTest extends TestCase
{
    /** @param array<string,mixed> $fields */
    private function post(Tree $tree, array $fields): void
    {
        $request = self::createRequest('POST', attributes: ['tree' => $tree])
            ->withParsedBody($fields + [
                'hide_live_people'           => '0',
                'keep_alive_years_birth'     => '',
                'keep_alive_years_death'     => '',
                'max_alive_age'              => '100',
                'require_authentication'     => '0',
                'show_dead_people'           => '2',
                'show_living_names'          => '0',
                'show_private_relationships' => '0',
            ])
            ->withAttribute('theme', self::createStub(ModuleThemeInterface::class))
            ->withAttribute('route', new Route('/', TreePrivacy::class));
        Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));
    }

    public function testListsOnlyPrivacyRulesForTheCurrentTree(): void
    {
        self::createDatabase();

        $tree_service = new TreeService(new GedcomImportService());
        $tree         = $tree_service->create('first', 'First');
        $other_tree   = $tree_service->create('second', 'Second');
        self::createRequest(attributes: ['tree' => $tree]);

        DB::query(table: 'default_resn')->whereIn('gedcom_id', [$tree->id(), $other_tree->id()])->delete();
        $rule_id = DB::query(table: 'default_resn')->insertGetId([
            'gedcom_id' => $tree->id(),
            'xref'      => 'Z7',
            'tag_type'  => null,
            'resn'      => 'privacy',
            'updated'   => date('Y-m-d H:i:s'),
        ], 'default_resn_id');
        $other_rule_id = DB::query(table: 'default_resn')->insertGetId([
            'gedcom_id' => $other_tree->id(),
            'xref'      => 'Z8',
            'tag_type'  => null,
            'resn'      => 'privacy',
            'updated'   => date('Y-m-d H:i:s'),
        ], 'default_resn_id');

        $html = (string) Registry::container()->get(TreePrivacy::class)->get($tree)->getBody();

        self::assertStringContainsString('Z7', $html);
        self::assertStringContainsString('id="delete-' . $rule_id . '"', $html);
        self::assertStringNotContainsString('Z8', $html);
        self::assertStringNotContainsString('id="delete-' . $other_rule_id . '"', $html);

        $this->post($tree, ['delete' => [(string) $rule_id, (string) $other_rule_id]]);
        self::assertSame(0, DB::query(table: 'default_resn')->whereEqual('default_resn_id', $rule_id)->count());
        self::assertSame(1, DB::query(table: 'default_resn')->whereEqual('default_resn_id', $other_rule_id)->count());
    }

    public function testPostSetsCurrentTimestampOnPrivacyRules(): void
    {
        self::createDatabase();

        $tree_service = new TreeService(new GedcomImportService());
        $created_tree = $tree_service->create('first', 'First');
        $tree = self::createStub(Tree::class);
        $tree->method('id')->willReturn($created_tree->id());
        $tree->method('name')->willReturn($created_tree->name());
        $tree->method('title')->willReturn($created_tree->title());
        $tree->method('setPreference')->willReturnSelf();

        $fields = [
            'xref'     => ['I1'],
            'tag_type' => ['NAME'],
            'resn'     => ['privacy'],
        ];

        $before = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
        $this->post($tree, $fields);
        $after = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');

        $updated = DB::query()
            ->from('default_resn')
            ->whereEqual('gedcom_id', $tree->id())
            ->whereEqual('xref', 'I1')
            ->whereEqual('tag_type', 'NAME')
            ->value('updated');
        self::assertGreaterThanOrEqual($before, $updated);
        self::assertLessThanOrEqual($after, $updated);
    }

    /** @param array<string,mixed> $invalid */
    #[TestWith([['resn' => ['privacy']]])]
    #[TestWith([['resn' => ['privacy', 'invalid']]])]
    #[TestWith([['tag_type' => ['NAME', 'SEX']]])]
    #[TestWith([['show_dead_people' => '0']])]
    public function testRejectsInvalidSettingsBeforeDeletingRules(array $invalid): void
    {
        self::createDatabase();
        $tree = Registry::container()->get(TreeService::class)->create('first', 'First');
        $this->post($tree, ['xref' => ['I1'], 'tag_type' => [''], 'resn' => ['hidden']]);
        $rules = DB::query(table: 'default_resn')->whereEqual('gedcom_id', $tree->id())->whereEqual('xref', 'I1');

        $this->expectException(HttpBadRequestException::class);
        try {
            $this->post($tree, $invalid + [
                'delete'   => [(string) $rules->value('default_resn_id')],
                'xref'     => ['I1', 'I2'],
                'tag_type' => ['NAME', 'BIRT'],
                'resn'     => ['privacy', 'privacy'],
            ]);
        } finally {
            self::assertSame('hidden', $rules->value('resn'));
            self::assertSame(1, $rules->count());
        }
    }
}
