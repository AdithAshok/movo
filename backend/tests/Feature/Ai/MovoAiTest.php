<?php

namespace Tests\Feature\Ai;

use Anthropic\Client as AnthropicClient;
use App\Domain\Ai\Models\AiRequest;
use App\Domain\Ai\MovoAi;
use App\Domain\Ai\Tools;
use App\Domain\Identity\Models\User;
use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\Models\Account;
use App\Domain\Parties\Models\Party;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Tests\TestCase;

class MovoAiTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    /** Canned API responses, served in order, and the requests the SDK sent. */
    private object $transport;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Asia/Kolkata')->setDate(2026, 12, 3)->setTime(10, 0));
        $this->owner = $this->signInWithOrganization();
        $this->organization = $this->owner->organizations()->first();
        $this->inOrganization(function () {
            $cash = Account::create(['code' => '1000', 'name' => 'Cash in hand', 'type' => 'asset', 'money_kind' => 'cash']);
            $ravi = Party::factory()->create(['name' => 'Ravi Menon']);
            Ledger::post('i1', '2026-11-10', 'Invoice', [['account' => 'receivables', 'debit' => 800000, 'party_id' => $ravi->id], ['account' => 'trip_income', 'credit' => 800000]]);
            Ledger::post('f1', '2026-11-12', 'Fuel', [['account' => 'fuel', 'debit' => 320000], ['account' => $cash, 'credit' => 320000]]);
        });

        $this->transport = new class implements ClientInterface
        {
            /** @var list<ResponseInterface> */
            public array $queue = [];

            /** @var list<array<string, mixed>> */
            public array $sent = [];

            /** @var list<string> */
            public array $betas = [];

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->sent[] = json_decode((string) $request->getBody(), true);
                $this->betas[] = $request->getHeaderLine('anthropic-beta');

                return array_shift($this->queue) ?? new Response(500, [], '{"type":"error","error":{"type":"api_error","message":"no fake left"}}');
            }
        };
        config(['services.anthropic.key' => 'test-key']);
        $this->app->bind(AnthropicClient::class, fn () => new AnthropicClient(apiKey: 'test-key', requestOptions: ['transporter' => $this->transport, 'maxRetries' => 0]));
    }

    private function inOrganization(\Closure $callback): mixed
    {
        return app(CurrentOrganization::class)->runAs($this->organization, $callback);
    }

    /** @param  list<array<string, mixed>>  $content */
    private function reply(array $content, string $stop = 'end_turn'): void
    {
        $this->transport->queue[] = new Response(200, ['content-type' => 'application/json'], (string) json_encode([
            'id' => 'msg_'.count($this->transport->queue), 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5',
            'content' => $content, 'stop_reason' => $stop, 'stop_sequence' => null, 'usage' => ['input_tokens' => 1000, 'output_tokens' => 50],
        ]));
    }

    public function test_without_a_key_the_page_explains_and_nothing_is_sent(): void
    {
        config(['services.anthropic.key' => null]);
        $this->get('/ai')->assertOk()->assertSee('Add an AI key')->assertDontSee('Your question');
        $this->post('/ai', ['question' => 'What was my profit?'])->assertNotFound();
        $this->assertSame([], $this->transport->sent);
    }

    public function test_a_question_runs_a_report_tool_and_the_answer_is_verified_against_it(): void
    {
        $this->reply([['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'profit_and_loss', 'input' => ['from' => '2026-11-01', 'to' => '2026-11-30', 'vehicle' => null]]], 'tool_use');
        $this->reply([['type' => 'text', 'text' => 'In November income was ₹8,000 and fuel cost ₹3,200, so profit was ₹4,800.']]);

        $this->post('/ai', ['question' => 'What was my profit last month?'])->assertRedirect('/ai');

        $request = $this->inOrganization(fn () => AiRequest::sole());
        $this->assertSame(['answered', [], 2000, 100], [$request->status, $request->unverified, $request->input_tokens, $request->output_tokens]);
        $this->assertEquals(4800, $request->tool_calls[0]['output']['data']['profit_rupees']);

        // What went to the API: the model, effort, refusal fallback, the user's tools, then the tool result.
        [$first, $second] = $this->transport->sent;
        $this->assertSame(['claude-opus-5-5', 'medium', 'default'], [$first['model'], $first['output_config']['effort'], $first['fallbacks']]);
        $this->assertStringContainsString('server-side-fallback-2026-07-01', $this->transport->betas[0]);
        $this->assertContains('gps_insights', array_column($first['tools'], 'name'));
        $this->assertTrue($first['tools'][0]['strict']);
        $result = $second['messages'][2]['content'][0];
        $this->assertSame(['tool_result', 'toolu_1'], [$result['type'], $result['tool_use_id']]);
        $this->assertStringContainsString('"profit_rupees":4800', $result['content']);
        $this->assertStringContainsString('Today is Thursday, 3 December 2026', $first['system']);

        $this->get('/ai')->assertSee('Every number matches your reports')->assertSee('profit was ₹4,800')->assertSee('/money/profit-and-loss?from=2026-11-01', false);
    }

    public function test_numbers_no_report_returned_are_flagged(): void
    {
        $this->reply([['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'money_position', 'input' => []]], 'tool_use');
        $this->reply([['type' => 'text', 'text' => 'Ravi owes ₹8,000, about ₹9,999 more than last year.']]);

        $this->post('/ai', ['question' => 'Who owes me money?']);

        $this->assertSame(['9,999'], $this->inOrganization(fn () => AiRequest::sole()->unverified));
        $this->get('/ai')->assertSee('Check: 9,999 not found in the reports used');
        $this->assertSame([], MovoAi::unverified('3 customers owe ₹1,25,000 since 2026-11-10', [['name' => 'x', 'input' => [], 'output' => ['data' => [125000.0], 'as_of' => '2026-11-10']]]));
    }

    public function test_tools_follow_the_users_permissions(): void
    {
        $accountant = $this->addMember($this->organization, User::factory()->create(), 'Accountant');
        $names = $this->inOrganization(fn () => array_column(Tools::definitionsFor($accountant), 'name'));
        $this->assertContains('profit_and_loss', $names);
        $this->assertNotContains('gps_insights', $names);
        $this->expectException(InvalidArgumentException::class);
        $this->inOrganization(fn () => Tools::run('gps_insights', [], $accountant));
    }

    public function test_only_people_with_ai_use_can_ask(): void
    {
        $accountant = $this->addMember($this->organization, User::factory()->create(), 'Accountant');
        $this->actingAs($accountant)->get('/ai')->assertForbidden();
        $this->post('/ai', ['question' => 'What was my profit?'])->assertForbidden();
    }

    public function test_a_bad_tool_input_goes_back_to_the_model_as_an_error(): void
    {
        $this->reply([['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'profit_and_loss', 'input' => ['from' => 'last month', 'to' => '2026-11-30', 'vehicle' => null]]], 'tool_use');
        $this->reply([['type' => 'text', 'text' => 'I could not read that period.']]);

        $this->post('/ai', ['question' => 'Profit last month?']);

        $result = $this->transport->sent[1]['messages'][2]['content'][0];
        $this->assertSame([true, 'Dates must be YYYY-MM-DD.'], [$result['is_error'], $result['content']]);
        $this->assertSame([], $this->inOrganization(fn () => AiRequest::sole()->tool_calls));
    }

    public function test_the_monthly_allowance_refusals_and_outages(): void
    {
        $this->reply([], 'refusal');
        $this->post('/ai', ['question' => 'Something it declines']);
        $this->assertSame('refused', $this->inOrganization(fn () => AiRequest::latest('id')->first()->status));

        $this->post('/ai', ['question' => 'When the API is down']);   // no fake left: a 500
        $this->assertSame(['failed', 'MOVO AI could not be reached just now. Try again in a minute.'],
            $this->inOrganization(fn () => [AiRequest::latest('id')->first()->status, AiRequest::latest('id')->first()->answer]));

        config(['services.anthropic.monthly_tokens' => 1000]);   // 1,050 used above
        $this->post('/ai', ['question' => 'One more question'])->assertSessionHasErrors('question');
        $this->assertSame(2, $this->inOrganization(fn () => AiRequest::count()));
    }
}
