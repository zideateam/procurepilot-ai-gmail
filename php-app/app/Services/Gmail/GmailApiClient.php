<?php

namespace App\Services\Gmail;

interface GmailApiClient
{
    /** @return array<int, array{id:string,name:string}> */
    public function labels(string $accessToken): array;

    /** @return array{messages:array<int, array{id:string,threadId?:string}>,nextPageToken:?string} */
    public function listMessages(string $accessToken, string $labelId, ?string $pageToken, int $maxResults, ?string $after): array;

    /** @return array<string, mixed> */
    public function message(string $accessToken, string $messageId): array;

    /** @return array<string, mixed> */
    public function rawMessage(string $accessToken, string $messageId): array;

    /** @return array<string, mixed> */
    public function attachment(string $accessToken, string $messageId, string $attachmentId): array;
}
