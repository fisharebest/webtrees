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

namespace Fisharebest\Webtrees\Tests\Unit\Factories;

use Closure;
use Fisharebest\Database\Exceptions\QueryException;
use Fisharebest\Database\StatementLoggerInterface;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Factories\CacheFactory;
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\Webtrees\Factories\FamilyFactory;

use function str_contains;

#[CoversClass(FamilyFactory::class)]
class FamilyFactoryTest extends TestCase
{
    public function testClass(): void
    {
        self::assertTrue(class_exists(FamilyFactory::class));
    }

    /**
     * The members of a family that are already loaded are not read from the database again.
     */
    public function testMembersThatAreAlreadyLoadedAreNotQueriedAgain(): void
    {
        self::createDatabase();

        $tree    = $this->createTree();
        $husband = Registry::individualFactory()->make('H1', $tree, "0 @H1@ INDI\n1 SEX M");
        $wife    = Registry::individualFactory()->make('W1', $tree, "0 @W1@ INDI\n1 SEX F");

        $statements = $this->individualStatements(static fn (): Family|null => Registry::familyFactory()->make('F1', $tree, "0 @F1@ FAM\n1 HUSB @H1@\n1 WIFE @W1@"));

        self::assertSame([], $statements);
        self::assertSame($husband, Registry::familyFactory()->make('F1', $tree)?->husband());
        self::assertSame($wife, Registry::familyFactory()->make('F1', $tree)?->wife());
    }

    /**
     * The members of a family that are not loaded yet are read with one query, without the loaded ones.
     */
    public function testOnlyMembersThatAreNotLoadedAreQueried(): void
    {
        self::createDatabase();

        $tree = $this->createTree();

        (new GedcomImportService())->importRecord("0 @W1@ INDI\n1 SEX F", $tree, false);
        (new GedcomImportService())->importRecord("0 @C1@ INDI\n1 SEX U", $tree, false);
        Registry::cache(new CacheFactory());

        $husband = Registry::individualFactory()->make('H1', $tree, "0 @H1@ INDI\n1 SEX M");

        $statements = $this->individualStatements(static fn (): Family|null => Registry::familyFactory()->make('F1', $tree, "0 @F1@ FAM\n1 HUSB @H1@\n1 WIFE @W1@\n1 CHIL @C1@"));

        self::assertCount(1, $statements);
        self::assertContains('W1', $statements[0]);
        self::assertContains('C1', $statements[0]);
        self::assertNotContains('H1', $statements[0]);

        $family = Registry::familyFactory()->make('F1', $tree);

        self::assertInstanceOf(Family::class, $family);
        self::assertSame($husband, $family->husband());
        self::assertSame('W1', $family->wife()?->xref());

        $children = [];

        foreach ($family->children() as $child) {
            $children[] = $child->xref();
        }

        self::assertSame(['C1'], $children);
    }

    private function createTree(): Tree
    {
        $tree = (new TreeService(new GedcomImportService()))->create('tree', 'tree');

        // Creating a tree can create cache entries.
        Registry::cache(new CacheFactory());

        return $tree;
    }

    /**
     * Run some code and return the bindings of each statement that it ran on the table of the individuals.
     *
     * @param Closure(): mixed $closure
     *
     * @return list<list<float|int|string|null>>
     */
    private function individualStatements(Closure $closure): array
    {
        $logger = new class implements StatementLoggerInterface {
            /** @var list<list<float|int|string|null>> */
            public array $statements = [];

            public function log(string $sql, array $bindings, float $duration, QueryException|null $error): void
            {
                if (str_contains($sql, DB::prefix('individuals'))) {
                    $this->statements[] = $bindings;
                }
            }
        };

        $connection      = DB::connection();
        $previous_logger = $connection->statementLogger();
        $connection->setStatementLogger($logger);

        try {
            $closure();
        } finally {
            $connection->setStatementLogger($previous_logger);
        }

        return $logger->statements;
    }
}
