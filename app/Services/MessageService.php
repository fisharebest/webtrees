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

namespace Fisharebest\Webtrees\Services;

use Fisharebest\Collection\Collection;
use Fisharebest\Database\Query\QueryBuilder;
use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Enums\AccessLevel;
use Fisharebest\Webtrees\Enums\ContactMethod;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\SiteUser;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\User;
use stdClass;

use function array_combine;
use function array_filter;
use function array_map;
use function view;

/**
 * Manage messages between users and from visitors to the site.
 */
class MessageService
{
    private const string BROADCAST_ALL   = 'all';
    private const string BROADCAST_NEVER = 'never';
    private const string BROADCAST_GONE  = 'gone';

    public function __construct(
        private readonly EmailService $email_service,
        private readonly UserService $user_service,
    ) {
    }

    /**
     * @return Collection<User>
     */
    public function contactableUsers(Tree $tree, UserInterface $sender): Collection
    {
        return $this->user_service->all()->filter(static function (UserInterface $user) use ($tree, $sender): bool {
            return $user->id() !== $sender->id() &&
                $user->getPreference(UserInterface::PREF_IS_ACCOUNT_APPROVED) === '1' &&
                (!$tree->private() || AccessLevel::Member->allows(Auth::accessLevel($tree, $user))) &&
                ContactMethod::fromUser($user)->isContactable();
        });
    }

    public function deleteMessage(UserInterface $recipient, int $message_id): void
    {
        DB::query(table: 'message')
            ->whereEqual('user_id', $recipient->id())
            ->whereEqual('message_id', $message_id)
            ->delete();
    }

    public function messageCount(UserInterface $recipient): int
    {
        return DB::query(table: 'message')->whereEqual('user_id', $recipient->id())->count();
    }

    public function messagesQuery(UserInterface $recipient): QueryBuilder
    {
        // Older messages may identify the sender by username instead of email.
        return DB::query()
            ->select(
                'message_id',
                'sender',
                'subject',
                'created',
                'body',
                DB::alias(DB::coalesce(DB::column('u.user_id'), DB::column('legacy.user_id')), 'user_id'),
                DB::alias(DB::coalesce(DB::column('u.user_name'), DB::column('legacy.user_name')), 'user_name'),
                DB::alias(DB::coalesce(DB::column('u.real_name'), DB::column('legacy.real_name')), 'real_name'),
                DB::alias(DB::coalesce(DB::column('u.email'), DB::column('legacy.email')), 'email'),
            )
            ->from('message')
            ->leftJoin('user AS u', ['u.email' => 'message.sender'])
            ->leftJoin('user AS legacy', ['legacy.user_name' => 'message.sender'])
            ->whereEqual('message.user_id', $recipient->id());
    }

    /**
     * @return Collection<stdClass>
     */
    public function recentMessages(UserInterface $recipient, int $limit): Collection
    {
        return DB::query()
            ->select('message_id', 'sender', 'subject', 'created')
            ->from('message')
            ->whereEqual('user_id', $recipient->id())
            ->orderBy(DB::descending('message_id'))
            ->limit($limit)
            ->get(in: Collection::class)
            ->map(function (stdClass $row): stdClass {
                $row->created = Registry::timestampFactory()->fromString($row->created);
                $row->user    = $this->user_service->findByIdentifier($row->sender);

                return $row;
            });
    }

    /**
     * Contact messages can only be sent to the designated contacts
     *
     * @return array<UserInterface>
     */
    public function validContacts(Tree $tree): array
    {
        $contacts = [
            $this->user_service->find($tree->contactUserId()),
            $this->user_service->find($tree->supportUserId()),
        ];

        return array_filter($contacts);
    }

    /**
     * Add a message to a user's inbox, send it to them via email, or both.
     */
    public function deliverMessage(UserInterface $sender, UserInterface $recipient, string $subject, string $body, string $url, string $ip): bool
    {
        $success        = true;
        $contact_method = ContactMethod::fromUser($recipient);

        // Temporarily switch to the recipient's language
        $old_language = I18N::languageTag();
        I18N::init($recipient->getPreference(UserInterface::PREF_LANGUAGE, 'en-US'));

        $body_text = view('emails/message-user-text', [
            'sender'    => $sender,
            'recipient' => $recipient,
            'message'   => $body,
            'url'       => $url,
        ]);

        $body_html = view('emails/message-user-html', [
            'sender'    => $sender,
            'recipient' => $recipient,
            'message'   => $body,
            'url'       => $url,
        ]);

        if ($contact_method->sendsInternalMessage()) {
            DB::query(table: 'message')->insert(values: [
                'sender'     => Auth::check() ? Auth::user()->email() : $sender->email(),
                'ip_address' => $ip,
                'user_id'    => $recipient->id(),
                'subject'    => $subject,
                'body'       => $body_text,
                'created'    => DB::now(),
            ]);
        }

        if ($contact_method->sendsEmail()) {
            $success = $this->email_service->send(
                new SiteUser(),
                $recipient,
                $sender,
                I18N::translate('webtrees message') . ' - ' . $subject,
                $body_text,
                $body_html
            );
        }

        I18N::init($old_language);

        return $success;
    }

    /**
     * Convert a username (or mailing list name) into an array of recipients.
     *
     * @return Collection<User>
     */
    public function recipientUsers(string $to): Collection
    {
        switch ($to) {
            default:
            case self::BROADCAST_ALL:
                return $this->user_service->all();
            case self::BROADCAST_NEVER:
                return $this->user_service->all()
                    ->filter(static fn (UserInterface $user): bool => $user->getPreference(UserInterface::PREF_IS_ACCOUNT_APPROVED) === '1' && $user->getPreference(UserInterface::PREF_TIMESTAMP_REGISTERED) > $user->getPreference(UserInterface::PREF_TIMESTAMP_ACTIVE));
            case self::BROADCAST_GONE:
                $six_months_ago = Registry::timestampFactory()->now()->subMonths(6)->getTimestamp();

                return $this->user_service->all()->filter(static function (UserInterface $user) use ($six_months_ago): bool {
                    $session_time = (int) $user->getPreference(UserInterface::PREF_TIMESTAMP_ACTIVE);

                    return $session_time > 0 && $session_time < $six_months_ago;
                });
        }
    }

    /**
     * Recipients for broadcast messages
     *
     * @return array<string,string>
     */
    public function recipientTypes(): array
    {
        return [
            self::BROADCAST_ALL   => I18N::translate('Send a message to all users'),
            self::BROADCAST_NEVER => I18N::translate('Send a message to users who have never signed in'),
            self::BROADCAST_GONE  => I18N::translate('Send a message to users who have not signed in for 6 months'),
        ];
    }

    /**
     * A list of contact methods (e.g. for an edit control).
     *
     * @return array<string,string>
     */
    public function contactMethods(): array
    {
        return array_combine(
            array_map(static fn (ContactMethod $method): string => $method->value, ContactMethod::cases()),
            array_map(static fn (ContactMethod $method): string => $method->label(), ContactMethod::cases()),
        );
    }
}
