<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Tracko\TrackoClient;
use App\Services\Tracko\TrackoException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class TrackoClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.tracko.base_url', 'https://tracko.test/api');
        config()->set('services.tracko.mcp_key', 'test-key');
        config()->set('services.tracko.timeout', 5);
        config()->set('services.tracko.upload_timeout', 30);
    }

    public function test_projects_sends_mom_actor_headers(): void
    {
        Http::fake([
            'tracko.test/api/mcp/v1/projects' => Http::response(['data' => [
                ['id' => 'ws-1', 'name' => 'Divisi IT', 'campaigns' => []],
            ]]),
        ]);

        $user = User::factory()->make(['name' => 'Ayu', 'email' => 'ayu@example.test']);
        $projects = app(TrackoClient::class)->projects($user);

        $this->assertSame('ws-1', $projects[0]['id']);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://tracko.test/api/mcp/v1/projects'
            && $request->hasHeader('Authorization', 'Bearer test-key')
            && $request->hasHeader('X-Traco-Actor-Provider', 'mom')
            && $request->hasHeader('X-Traco-Actor-Id', 'ayu@example.test')
            && $request->hasHeader('X-Traco-Tool', 'mom_list_projects'));
    }

    public function test_create_card_sends_given_idempotency_key(): void
    {
        Http::fake(['*' => Http::response(['data' => ['id' => 'card-1']], 201)]);

        $user = User::factory()->make(['email' => 'ayu@example.test']);
        $key = (string) Str::uuid();
        app(TrackoClient::class)->createCard($user, 'board-1', ['title' => 'Susun laporan'], $key);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://tracko.test/api/mcp/v1/boards/board-1/cards'
            && $request->method() === 'POST'
            && $request->hasHeader('Idempotency-Key', $key)
            && $request->data()['title'] === 'Susun laporan');
    }

    public function test_checklist_task_uses_card_endpoint(): void
    {
        Http::fake(['*' => Http::response(['data' => ['id' => (string) Str::uuid()]], 201)]);

        $user = User::factory()->make(['email' => 'ayu@example.test']);
        $cardId = (string) Str::uuid();
        $key = (string) Str::uuid();

        app(TrackoClient::class)->createChecklistTask($user, $cardId, 'Susun laporan', $key);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://tracko.test/api/mcp/v1/cards/'.$cardId.'/tasks'
            && $request->method() === 'POST'
            && $request->hasHeader('Idempotency-Key', $key)
            && $request->data()['title'] === 'Susun laporan');
    }

    public function test_link_brief_attachment_is_sent_as_json(): void
    {
        Http::fake(['*' => Http::response(['data' => ['id' => (string) Str::uuid()]], 201)]);

        $user = User::factory()->make(['email' => 'ayu@example.test']);
        $cardId = (string) Str::uuid();
        $key = (string) Str::uuid();

        app(TrackoClient::class)->addBriefAttachmentLink($user, $cardId, 'https://example.test/brief', $key);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://tracko.test/api/mcp/v1/cards/'.$cardId.'/brief-attachments'
            && $request->data()['type'] === 'link'
            && $request->data()['link_url'] === 'https://example.test/brief');
    }

    public function test_file_brief_attachment_is_sent_as_multipart(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('attachments/brief.pdf', 'pdf-content');

        Http::fake(['*' => Http::response(['data' => ['id' => (string) Str::uuid()]], 201)]);

        $user = User::factory()->make(['email' => 'ayu@example.test']);
        $cardId = (string) Str::uuid();
        $key = (string) Str::uuid();

        app(TrackoClient::class)->addBriefAttachmentFile(
            $user,
            $cardId,
            'local',
            'attachments/brief.pdf',
            'brief.pdf',
            'application/pdf',
            $key,
        );

        Http::assertSent(fn (Request $request) => $request->url() === 'https://tracko.test/api/mcp/v1/cards/'.$cardId.'/brief-attachments'
            && str_contains($request->body(), 'name="type"')
            && str_contains($request->body(), 'file')
            && $request->hasFile('file', null, 'brief.pdf'));
    }

    public function test_unknown_actor_error_is_rewritten_for_mom_users(): void
    {
        Http::fake(['*' => Http::response([
            'message' => 'Akun channel belum terhubung ke user Traco.',
            'code' => 'MCP_ACTOR_NOT_LINKED',
        ], 401)]);

        $user = User::factory()->make(['email' => 'ayu@example.test']);

        $this->expectException(TrackoException::class);
        $this->expectExceptionMessage('Akun Tracko untuk email ayu@example.test tidak ditemukan.');
        app(TrackoClient::class)->createCard($user, 'board-1', ['title' => 'X'], (string) Str::uuid());
    }

    public function test_unconfigured_client_fails_before_sending_request(): void
    {
        config()->set('services.tracko.base_url', '');
        config()->set('services.tracko.mcp_key', '');
        Http::preventStrayRequests();

        $this->expectException(TrackoException::class);
        $this->expectExceptionMessage('Integrasi Tracko belum dikonfigurasi.');
        app(TrackoClient::class)->projects(User::factory()->make());
    }

    public function test_connection_failure_maps_to_503(): void
    {
        Http::fake(['*' => Http::failedConnection()]);

        $this->expectException(TrackoException::class);
        $this->expectExceptionMessage('Tracko tidak dapat dihubungi. Coba lagi.');
        app(TrackoClient::class)->projects(User::factory()->make());
    }

    public function test_tracko_server_error_maps_to_502(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Internal error'], 500)]);

        try {
            app(TrackoClient::class)->projects(User::factory()->make());
            $this->fail('TrackoException was not thrown.');
        } catch (TrackoException $exception) {
            $this->assertSame(502, $exception->status);
        }
    }
}
