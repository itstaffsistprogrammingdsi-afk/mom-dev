<?php

namespace App\Services\Tracko;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Mime\MimeTypes;

class TrackoClient
{
    public function configured(): bool
    {
        return filled(config('services.tracko.base_url')) && filled(config('services.tracko.mcp_key'));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function projects(User $actor): array
    {
        return $this->request($actor, 'GET', '/mcp/v1/projects', 'mom_list_projects');
    }

    /**
     * Directory used to link Meet-Go users to their Tracko identity.
     *
     * @return array<int, array<string, mixed>>
     */
    public function assignmentDirectory(User $actor): array
    {
        return $this->request(
            $actor,
            'GET',
            '/mcp/v1/users/assignment-candidates',
            'mom_users_sync',
            query: ['limit' => 1000],
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function assignmentCandidates(User $actor, string $query): array
    {
        return $this->request(
            $actor,
            'GET',
            '/mcp/v1/users/assignment-candidates',
            'mom_find_assignee',
            query: ['query' => $query],
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createCard(
        User $actor,
        string $boardId,
        array $payload,
        string $idempotencyKey,
        string $tool = 'mom_card_push',
    ): array {
        return $this->request(
            $actor,
            'POST',
            '/mcp/v1/boards/'.rawurlencode($boardId).'/cards',
            $tool,
            body: $payload,
            idempotencyKey: $idempotencyKey,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function createChecklistTask(User $actor, string $cardId, string $title, string $idempotencyKey): array
    {
        return $this->request(
            $actor,
            'POST',
            '/mcp/v1/cards/'.rawurlencode($cardId).'/tasks',
            'mom_meeting_checklist_create',
            body: ['title' => $title],
            idempotencyKey: $idempotencyKey,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function addBriefAttachmentFile(
        User $actor,
        string $cardId,
        string $disk,
        string $path,
        string $fileName,
        ?string $mimeType,
        string $idempotencyKey,
    ): array {
        $this->ensureConfigured();

        if (! Storage::disk($disk)->exists($path)) {
            throw new TrackoException('Lampiran tidak dapat dibaca dari penyimpanan Meet-Go.', 422, 'ATTACHMENT_UNREADABLE');
        }

        $contents = Storage::disk($disk)->get($path);

        if (! is_string($contents) || $contents === '') {
            throw new TrackoException('Lampiran tidak dapat dibaca dari penyimpanan Meet-Go.', 422, 'ATTACHMENT_UNREADABLE');
        }

        $fileName = basename(str_replace(["\r", "\n", '"'], '', $fileName)) ?: 'lampiran';
        $mimeType = $mimeType ?: MimeTypes::getDefault()->guessMimeType($fileName);

        $url = rtrim((string) config('services.tracko.base_url'), '/')
            .'/mcp/v1/cards/'.rawurlencode($cardId).'/brief-attachments';

        try {
            $response = $this->pendingRequest($actor, 'mom_meeting_brief_attachment_upload', $idempotencyKey)
                ->timeout((int) config('services.tracko.upload_timeout', 120))
                ->attach('file', $contents, $fileName, [
                    'Content-Type' => $mimeType ?: 'application/octet-stream',
                ])
                ->post($url, ['type' => 'file']);
        } catch (ConnectionException) {
            throw new TrackoException('Tracko tidak dapat dihubungi. Coba lagi.', 503, 'TRACKO_UNAVAILABLE');
        }

        return $this->dataOrFail($response, $actor);
    }

    /**
     * @return array<string, mixed>
     */
    public function addBriefAttachmentLink(
        User $actor,
        string $cardId,
        string $linkUrl,
        string $idempotencyKey,
    ): array {
        return $this->request(
            $actor,
            'POST',
            '/mcp/v1/cards/'.rawurlencode($cardId).'/brief-attachments',
            'mom_meeting_brief_attachment_upload',
            body: [
                'type' => 'link',
                'link_url' => $linkUrl,
            ],
            idempotencyKey: $idempotencyKey,
        );
    }

    /**
     * @param  array<string, mixed>|null  $query
     * @param  array<string, mixed>|null  $body
     * @return array<int|string, mixed>
     */
    private function request(
        User $actor,
        string $method,
        string $path,
        string $tool,
        ?array $query = null,
        ?array $body = null,
        ?string $idempotencyKey = null,
    ): array {
        $this->ensureConfigured();

        $options = array_filter([
            'query' => $query,
            'json' => $body,
        ], fn ($value) => $value !== null);

        try {
            $response = $this->pendingRequest($actor, $tool, $idempotencyKey)
                ->timeout((int) config('services.tracko.timeout', 15))
                ->send($method, $path, $options);
        } catch (ConnectionException) {
            throw new TrackoException('Tracko tidak dapat dihubungi. Coba lagi.', 503, 'TRACKO_UNAVAILABLE');
        }

        return $this->dataOrFail($response, $actor);
    }

    private function pendingRequest(User $actor, string $tool, ?string $idempotencyKey): PendingRequest
    {
        $headers = [
            'X-Traco-Actor-Provider' => 'mom',
            'X-Traco-Actor-Id' => (string) $actor->email,
            'X-Traco-Tool' => $tool,
            'X-Request-ID' => (string) Str::uuid(),
        ];

        if ($idempotencyKey !== null) {
            $headers['Idempotency-Key'] = $idempotencyKey;
        }

        return Http::baseUrl(rtrim((string) config('services.tracko.base_url'), '/'))
            ->withToken((string) config('services.tracko.mcp_key'))
            ->acceptJson()
            ->withHeaders($headers);
    }

    /**
     * @return array<int|string, mixed>
     */
    private function dataOrFail(Response $response, User $actor): array
    {
        if (! $response->successful()) {
            throw $this->exceptionFromResponse($response, $actor);
        }

        return $response->json('data') ?? [];
    }

    private function ensureConfigured(): void
    {
        if (! $this->configured()) {
            throw new TrackoException('Integrasi Tracko belum dikonfigurasi.', 503, 'TRACKO_NOT_CONFIGURED');
        }
    }

    private function exceptionFromResponse(Response $response, User $actor): TrackoException
    {
        $payload = $response->json();
        $payload = is_array($payload) ? $payload : [];
        $code = is_string($payload['code'] ?? null) ? $payload['code'] : null;
        $message = is_string($payload['message'] ?? null) ? $payload['message'] : null;

        [$mappedMessage, $status] = match ($code) {
            'MCP_ACTOR_NOT_LINKED' => ['Akun Tracko untuk email '.$actor->email.' tidak ditemukan.', 422],
            'MCP_CLIENT_UNAUTHORIZED', 'MCP_ABILITY_DENIED' => ['Integrasi Tracko belum dikonfigurasi atau kredensial ditolak.', 422],
            'MCP_IDEMPOTENCY_IN_PROGRESS' => ['Pengiriman sebelumnya masih diproses Tracko. Tunggu sebentar lalu coba lagi.', 409],
            'MCP_IDEMPOTENCY_CONFLICT' => ['Pengiriman dengan kunci yang sama sudah dipakai untuk data berbeda. Muat ulang notulen lalu coba lagi.', 409],
            default => [$message ?: 'Tracko menolak permintaan.', $response->clientError() ? 422 : 502],
        };

        return new TrackoException($mappedMessage, $status, $code);
    }
}
