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

namespace Fisharebest\Webtrees\Module;

use Fisharebest\Webtrees\FlashMessages;
use Fisharebest\Webtrees\Http\Parameters\RequestBody;
use Fisharebest\Webtrees\Http\RequestHandlers\ModuleAction;
use Fisharebest\Webtrees\I18N;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use function redirect;
use function route;

/**
 * Trait ModuleConfigTrait - default implementation of ModuleConfigInterface
 */
trait ModuleConfigTrait
{
    /**
     * A unique internal name for this module (based on the installation folder).
     */
    abstract public function name(): string;

    /**
     * The URL to a page where the user can modify the configuration of this module.
     */
    public function getConfigLink(): string
    {
        return route(ModuleAction::class, [
            'module' => $this->name(),
            'action' => 'Admin',
        ]);
    }

    /**
     * @param list<string> $names
     */
    protected function saveConfigPreferences(ServerRequestInterface $request, array $names): ResponseInterface
    {
        $fields      = new RequestBody($request);
        $preferences = [];

        foreach ($names as $name) {
            $preferences[$name] = $fields->string($name);
        }

        foreach ($preferences as $name => $value) {
            $this->setPreference($name, $value);
        }

        FlashMessages::addMessage(I18N::translate('The preferences for the module “%s” have been updated.', $this->title()), 'success');

        return redirect($this->getConfigLink());
    }
}
