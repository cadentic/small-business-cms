<?php

namespace App\Support;

use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Message;

/**
 * Reads new mail from the support mailbox over IMAP (CMS_SUPPORT_MAIL_IMAP_*). Each new
 * mail is handed to SupportMail::ingest() and then marked as read, or moved to a folder
 * when CMS_SUPPORT_MAIL_IMAP_DONE_FOLDER is set, so it is filed once.
 */
class SupportMailbox
{
    public function configured(): bool
    {
        return filled(config('cms.support_mail.imap.host')) && filled(config('cms.support_mail.imap.username'));
    }

    /**
     * @param  callable(array): array  $file  files one mail and says what happened
     * @return array<int, array> what happened to each mail
     */
    public function check(callable $file, int $limit = 50): array
    {
        $c = config('cms.support_mail.imap');
        $client = (new ClientManager)->make([
            'host' => $c['host'],
            'port' => (int) ($c['port'] ?? 993),
            'encryption' => $c['encryption'] ?: false,
            'validate_cert' => (bool) ($c['validate_cert'] ?? true),
            'username' => $c['username'],
            'password' => $c['password'],
            'protocol' => 'imap',
        ]);
        $client->connect();

        try {
            $folder = $client->getFolder($c['folder'] ?: 'INBOX');
            $messages = $folder->query()->whereUnseen()->leaveUnread()->setFetchOrder('asc')->limit($limit)->get();
            $done = [];

            foreach ($messages as $message) {
                $done[] = $file(self::toArray($message));

                if ($c['done_folder'] ?? null) {
                    $message->move($c['done_folder']);
                } else {
                    $message->setFlag('Seen');
                }
            }

            return $done;
        } finally {
            $client->disconnect();
        }
    }

    /** A mail from the mailbox in the shape SupportMail::ingest() takes. */
    public static function toArray(Message $message): array
    {
        $from = $message->getFrom()->first();
        $headers = [];
        foreach (['auto-submitted', 'precedence', 'x-autoreply', 'x-autorespond', 'list-id', 'list-unsubscribe', 'x-spam-flag', 'x-spam-status', 'authentication-results'] as $name) {
            $value = (string) $message->getHeader()?->get($name);
            if ($value !== '') {
                $headers[$name] = $value;
            }
        }

        return [
            'from_email' => (string) ($from->mail ?? ''),
            'from_name' => (string) ($from->personal ?? ''),
            'subject' => (string) $message->getSubject(),
            'text' => $message->getTextBody(),
            'html' => $message->getHTMLBody(),
            'message_id' => (string) $message->getMessageId(),
            'in_reply_to' => (string) $message->getInReplyTo(),
            'references' => (string) $message->getReferences(),
            'headers' => $headers,
            'attachments' => $message->getAttachments()->map(fn ($a) => ['name' => (string) $a->getName(), 'type' => (string) $a->getMimeType(), 'content' => (string) $a->getContent()])->all(),
        ];
    }
}
