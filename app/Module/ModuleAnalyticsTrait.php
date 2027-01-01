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

use Fisharebest\Webtrees\Http\Controllers\ModulesAnalytics;
use Fisharebest\Webtrees\Http\Parameters\RequestBody;
use Fisharebest\Webtrees\Http\RequestHandlers\ModuleAction;
use Fisharebest\Webtrees\Http\ViewResponseTrait;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Registry;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use function array_keys;
use function in_array;
use function redirect;
use function route;

/**
 * Trait ModuleAnalyticsTrait - default implementation of ModuleAnalyticsInterface
 */
trait ModuleAnalyticsTrait
{
    use ViewResponseTrait;

    /**
     * A unique internal name for this module (based on the installation folder).
     */
    abstract public function name(): string;

    abstract public function title(): string;

    /**
     * Set a module setting.
     *
     * Since module settings are NOT NULL, setting a value to NULL will cause
     * it to be deleted.
     */
    abstract public function setPreference(string $setting_name, string $setting_value): void;

    /**
     * Should we add this tracker?
     */
    public function analyticsCanShow(): bool
    {
        $request = Registry::container()->get(ServerRequestInterface::class);

        // If the browser sets the DNT header, then we won't use analytics.
        if ($this->doNotTrack($request)) {
            return false;
        }

        // Do not activate tracker until we have explicit consent.
        $cookies = $request->getCookieParams();
        $consent_cookie = $cookies['analytics_consent_' . $this->name()] ?? null;

        if ($consent_cookie !== '1') {
            return false;
        }

        foreach ($this->analyticsParameters() as $parameter) {
            if ($parameter === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * The parameters that need to be embedded in the snippet.
     *
     * @return array<string>
     */
    public function analyticsParameters(): array
    {
        return [];
    }

    public function description(): string
    {
        return I18N::translate('Tracking and analytics');
    }

    private function doNotTrack(ServerRequestInterface $request): bool
    {
        $value = $request->getServerParams()['HTTP_DNT'] ?? $request->getHeaderLine('DNT');

        return in_array($value, ['1', 'on', true], true);
    }

    public function getAdminAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->layout = 'layouts/administration';

        return $this->viewResponse('admin/analytics-edit', [
            'action'      => route(ModuleAction::class, ['module' => $this->name(), 'action' => 'Admin']),
            'form_fields' => $this->analyticsFormFields(),
            'preview'     => $this->analyticsSnippet($this->analyticsParameters()),
            'title'       => $this->title(),
        ]);
    }

    /**
     * Form fields to edit the parameters.
     */
    public function analyticsFormFields(): string
    {
        return '';
    }

    /**
     * Embed placeholders in the snippet.
     *
     * @param array<string> $parameters
     */
    public function analyticsSnippet(array $parameters): string
    {
        return '';
    }

    /**
     * Is this a tracker, as opposed to just a site-verification.
     */
    public function isTracker(): bool
    {
        return true;
    }

    /**
     * Do we need to ask the user for consent?
     */
    public function analyticsNeedsConsent(): bool
    {
        $request = Registry::container()->get(ServerRequestInterface::class);

        // DNT header set?  We disable analytics, so don't need to ask.
        if ($this->doNotTrack($request)) {
            return false;
        }

        // Module not configured yet, so don't need to ask.
        foreach ($this->analyticsParameters() as $parameter) {
            if ($parameter === '') {
                return false;
            }
        }

        // Consent cookie already exists (accepted or declined), so don't need to ask.
        $cookies = $request->getCookieParams();
        $consent_cookie = $cookies['analytics_consent_' . $this->name()] ?? null;

        return $consent_cookie === null;
    }

    public function postAdminAction(ServerRequestInterface $request): ResponseInterface
    {
        $fields     = new RequestBody($request);
        $parameters = $this->analyticsParameters();

        foreach (array_keys($parameters) as $name) {
            $parameters[$name] = $fields->string($name);
        }

        foreach ($parameters as $name => $value) {
            $this->setPreference($name, $value);
        }

        return redirect(route(ModulesAnalytics::class));
    }
}
