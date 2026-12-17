<?php

namespace App\Mail;

use App\Support\GraphToken;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\MessageConverter;

/**
 * Sends mail through Microsoft Graph (POST /users/{from}/sendMail) with the app's own
 * Entra ID credentials (client-credentials flow). The Entra App Registration is the one
 * already used for sign-in; Exchange decides which mailbox it may send from.
 */
class GraphTransport extends AbstractTransport
{
    public function __construct(
        private string $tenant,
        private string $clientId,
        private string $clientSecret,
    ) {
        parent::__construct();
    }

    public function __toString(): string
    {
        return 'graph';
    }

    protected function doSend(SentMessage $message): void
    {
        $email = MessageConverter::toEmail($message->getOriginalMessage());
        $from = $email->getFrom()[0] ?? null;
        if (! $from) {
            throw new TransportException(__('admin.mail.errors.no_from'));
        }

        $response = Http::withToken($this->token())
            ->acceptJson()
            ->timeout(30)
            ->post('https://graph.microsoft.com/v1.0/users/'.rawurlencode($from->getAddress()).'/sendMail', [
                'message' => $this->payload($email),
                'saveToSentItems' => true,
            ]);

        if (! $response->successful()) {
            throw new TransportException($this->explain($response, $from->getAddress()));
        }
    }

    private function token(): string
    {
        try {
            return GraphToken::get($this->tenant, $this->clientId, $this->clientSecret, fn (Response $r) => $this->explain($r, null));
        } catch (RuntimeException $e) {
            throw new TransportException($e->getMessage(), 0, $e);
        }
    }

    private function payload(Email $email): array
    {
        $recipients = fn (array $addresses) => array_map(fn (Address $a) => ['emailAddress' => array_filter([
            'address' => $a->getAddress(), 'name' => $a->getName() ?: null,
        ])], $addresses);

        $message = [
            'subject' => (string) $email->getSubject(),
            'body' => $email->getHtmlBody() !== null
                ? ['contentType' => 'HTML', 'content' => (string) $email->getHtmlBody()]
                : ['contentType' => 'Text', 'content' => (string) $email->getTextBody()],
            'toRecipients' => $recipients($email->getTo()),
        ];
        if ($email->getCc()) {
            $message['ccRecipients'] = $recipients($email->getCc());
        }
        if ($email->getBcc()) {
            $message['bccRecipients'] = $recipients($email->getBcc());
        }
        if ($email->getReplyTo()) {
            $message['replyTo'] = $recipients($email->getReplyTo());
        }
        foreach ($email->getAttachments() as $part) {
            $attachment = [
                '@odata.type' => '#microsoft.graph.fileAttachment',
                'name' => $part->getFilename() ?? 'attachment',
                'contentType' => $part->getMediaType().'/'.$part->getMediaSubtype(),
                'contentBytes' => base64_encode($part->getBody()),
            ];
            // Embedded images (the logo): shown in the body through cid:, not listed as attachments.
            if ($part->getDisposition() === 'inline' && $part->hasContentId()) {
                $attachment['isInline'] = true;
                $attachment['contentId'] = $part->getContentId();
            }
            $message['attachments'][] = $attachment;
        }

        return $message;
    }

    /** Turn a Graph / Entra error into a message an admin can act on. */
    private function explain(Response $response, ?string $from): string
    {
        return __('admin.mail.errors.'.GraphToken::errorKey($response), [
            'from' => $from ?? '—', 'status' => $response->status(), 'detail' => GraphToken::detail($response),
        ]);
    }
}
