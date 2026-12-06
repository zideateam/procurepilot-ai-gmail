<?php

namespace App\Services\Ingestion;

use App\Services\Gmail\GmailApiClient;

class GmailAttachmentDownloader
{
    private const MAX_ATTACHMENT_BYTES = 10_000_000;

    public function __construct(private GmailApiClient $gmail)
    {
    }

    /** @return array{content:string,source:array{gmail_message_id:string,mime_part:string,attachment_id:string,sha256:string}} */
    public function download(string $accessToken, string $gmailMessageId, string $mimePart, string $attachmentId): array
    {
        $response = $this->gmail->attachment($accessToken, $gmailMessageId, $attachmentId);
        $encoded = (string) ($response['data'] ?? '');
        if ($encoded === '' || strlen($encoded) > 14_000_000) {
            throw new ParseRejected('attachment_download_limit');
        }
        $content = base64_decode(strtr($encoded, '-_', '+/'), true);
        if ($content === false || strlen($content) === 0 || strlen($content) > self::MAX_ATTACHMENT_BYTES) {
            throw new ParseRejected('attachment_download_invalid');
        }

        return ['content' => $content, 'source' => ['gmail_message_id' => $gmailMessageId, 'mime_part' => $mimePart, 'attachment_id' => $attachmentId, 'sha256' => hash('sha256', $content)]];
    }
}
