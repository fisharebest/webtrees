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

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Services\MessageService;
use Fisharebest\Webtrees\Tree;

use function view;

class UserMessagesModule extends AbstractModule implements ModuleBlockInterface
{
    use ModuleBlockTrait;

    public function __construct(
        private readonly MessageService $message_service,
    ) {
    }

    public function description(): string
    {
        /* I18N: Description of the “Messages” module */
        return I18N::translate('Show your most recent private messages.');
    }

    /**
     * Generate the HTML content of this block.
     *
     * @param array<string,string> $config
     */
    public function getBlock(Tree $tree, int $block_id, string $context, array $config = []): string
    {
        $user    = Auth::user();
        $content = view('modules/user-messages/user-messages', [
            'messages' => $this->message_service->recentMessages($user, 5),
            'tree'     => $tree,
        ]);

        if ($context !== self::CONTEXT_EMBED) {
            $count = $this->message_service->messageCount($user);

            return view('modules/block-template', [
                'block'      => $this->blockCssClass(),
                'id'         => $block_id,
                'config_url' => '',
                'title'      => I18N::plural('%s message', '%s messages', $count, I18N::number($count)),
                'content'    => $content,
                'icon'       => 'icons/email',
            ]);
        }

        return $content;
    }

    public function isTreeBlock(): bool
    {
        return false;
    }

    /**
     * Can this block be shown on the user’s home page?
     */
    public function isUserBlock(): bool
    {
        return true;
    }

    public function loadAjax(): bool
    {
        return false;
    }

    public function title(): string
    {
        /* I18N: Name of a module */
        return I18N::translate('Messages');
    }
}
