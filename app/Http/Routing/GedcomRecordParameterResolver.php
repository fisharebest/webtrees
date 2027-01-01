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

namespace Fisharebest\Webtrees\Http\Routing;

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\Gedcom;
use Fisharebest\Webtrees\GedcomRecord;
use Fisharebest\Webtrees\Header;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Exceptions\HttpNotFoundException;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Location;
use Fisharebest\Webtrees\Media;
use Fisharebest\Webtrees\Note;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Repository;
use Fisharebest\Webtrees\SharedNote;
use Fisharebest\Webtrees\Source;
use Fisharebest\Webtrees\Submission;
use Fisharebest\Webtrees\Submitter;
use Fisharebest\Webtrees\Tree;

use function is_a;
use function preg_match;

/**
 * Resolves GEDCOM record parameters: serializes to XREF, deserializes from XREF.
 * Requires a Tree in the context to look up records.
 */
final readonly class GedcomRecordParameterResolver implements ParameterResolverInterface
{
    public function supports(string $type_name): bool
    {
        return is_a($type_name, GedcomRecord::class, true);
    }

    public function serialize(mixed $value): string|null
    {
        if ($value instanceof GedcomRecord) {
            return $value->xref();
        }

        return null;
    }

    /**
     * @param array<string, mixed> $context Expects 'tree' key containing a Tree instance.
     */
    public function deserialize(string $value, string $type_name, array $context = []): GedcomRecord
    {
        $tree = $context['tree'] ?? null;

        if (!$tree instanceof Tree || preg_match('/^' . Gedcom::REGEX_XREF . '$/D', $value) !== 1) {
            throw new HttpBadRequestException();
        }

        $record = match ($type_name) {
            Individual::class   => Registry::individualFactory()->make($value, $tree),
            Family::class       => Registry::familyFactory()->make($value, $tree),
            Source::class       => Registry::sourceFactory()->make($value, $tree),
            Repository::class   => Registry::repositoryFactory()->make($value, $tree),
            Media::class        => Registry::mediaFactory()->make($value, $tree),
            Note::class         => Registry::noteFactory()->make($value, $tree),
            SharedNote::class   => Registry::sharedNoteFactory()->make($value, $tree),
            Location::class     => Registry::locationFactory()->make($value, $tree),
            Header::class       => Registry::headerFactory()->make($value, $tree),
            Submission::class   => Registry::submissionFactory()->make($value, $tree),
            Submitter::class    => Registry::submitterFactory()->make($value, $tree),
            default             => Registry::gedcomRecordFactory()->make($value, $tree),
        };

        if (!$record instanceof $type_name) {
            throw new HttpNotFoundException();
        }

        Auth::checkRecordAccess($record);

        return $record;
    }
}
