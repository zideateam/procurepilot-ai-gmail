<?php

namespace App\Services\Gmail;

use Google\Client;
use Google\Service\Exception as GoogleServiceException;
use Google\Service\Gmail;

class GoogleGmailApiClient implements GmailApiClient
{
    public function labels(string $accessToken): array
    {
        try {
            return array_map(fn ($label) => ['id' => $label->getId(), 'name' => $label->getName()], $this->service($accessToken)->users_labels->listUsersLabels('me')->getLabels() ?? []);
        } catch (GoogleServiceException $exception) {
            throw new GmailApiException('Gmail label request failed.', $exception->getCode());
        }
    }

    public function listMessages(string $accessToken, string $labelId, ?string $pageToken, int $maxResults, ?string $after): array
    {
        $parameters = array_filter(['labelIds' => [$labelId], 'pageToken' => $pageToken, 'maxResults' => $maxResults, 'q' => $after ? "after:$after" : null]);
        try {
            $result = $this->service($accessToken)->users_messages->listUsersMessages('me', $parameters);

            return ['messages' => array_map(fn ($message) => ['id' => $message->getId(), 'threadId' => $message->getThreadId()], $result->getMessages() ?? []), 'nextPageToken' => $result->getNextPageToken()];
        } catch (GoogleServiceException $exception) {
            throw new GmailApiException('Gmail message list request failed.', $exception->getCode());
        }
    }

    public function message(string $accessToken, string $messageId): array
    {
        try {
            return json_decode(json_encode($this->service($accessToken)->users_messages->get('me', $messageId, ['format' => 'full'])), true, 512, JSON_THROW_ON_ERROR);
        } catch (GoogleServiceException $exception) {
            throw new GmailApiException('Gmail message request failed.', $exception->getCode());
        }
    }

    public function rawMessage(string $accessToken, string $messageId): array
    {
        try {
            return json_decode(json_encode($this->service($accessToken)->users_messages->get('me', $messageId, ['format' => 'raw'])), true, 512, JSON_THROW_ON_ERROR);
        } catch (GoogleServiceException $exception) {
            throw new GmailApiException('Gmail raw message request failed.', $exception->getCode());
        }
    }

    public function attachment(string $accessToken, string $messageId, string $attachmentId): array
    {
        try {
            return json_decode(json_encode($this->service($accessToken)->users_messages_attachments->get('me', $messageId, $attachmentId)), true, 512, JSON_THROW_ON_ERROR);
        } catch (GoogleServiceException $exception) {
            throw new GmailApiException('Gmail attachment request failed.', $exception->getCode());
        }
    }

    private function service(string $accessToken): Gmail
    {
        $client = new Client;
        $client->setAccessToken($accessToken);

        return new Gmail($client);
    }
}
