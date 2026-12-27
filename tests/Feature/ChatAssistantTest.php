<?php

declare(strict_types=1);

use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIException;
use App\Contracts\ChatModel;
use App\Enums\ChatAnswerSource;
use App\Gateways\AnthropicChatModel;
use App\Gateways\ChatModelReply;
use App\Gateways\NullChatModel;
use App\Models\ArtPiece;
use App\Models\ChatAiCall;
use App\Models\FaqEntry;
use App\Models\Order;
use App\Services\ChatAssistant;
use GuzzleHttp\Psr7\Request as Psr7Request;
use Illuminate\Support\Facades\Exceptions;

/**
 * A stand-in for the AI: replies with a fixed text (or throws), and keeps
 * what it was sent.
 */
function fakeChatModel(string|Throwable|null $reply = 'Yes, it has Bart.'): object
{
    $model = new class($reply) implements ChatModel
    {
        /** @var list<array{instructions: string, storeInfo: string, question: string}> */
        public array $calls = [];

        public function __construct(private string|Throwable|null $reply) {}

        public function reply(string $instructions, string $storeInfo, string $question): ChatModelReply
        {
            $this->calls[] = ['instructions' => $instructions, 'storeInfo' => $storeInfo, 'question' => $question];

            if ($this->reply instanceof Throwable) {
                throw $this->reply;
            }

            return new ChatModelReply($this->reply, inputTokens: 20_000, outputTokens: 100);
        }
    };

    app()->instance(ChatModel::class, $model);

    return $model;
}

function anthropicRequest(): Psr7Request
{
    return new Psr7Request('POST', 'https://api.anthropic.com/v1/messages');
}

test('the FAQ answers first, and the AI isn\'t asked', function () {
    $model = fakeChatModel();
    FaqEntry::factory()->create(['question' => 'Do you ship internationally?', 'answer' => 'Worldwide.']);

    $answer = app(ChatAssistant::class)->answer('do you ship internationally', null, false);

    expect($answer->source)->toBe(ChatAnswerSource::Faq)
        ->and($answer->text)->toBe('Worldwide.')
        ->and($model->calls)->toBe([])
        ->and(ChatAiCall::count())->toBe(0);
});

test('a question the FAQ doesn\'t answer goes to the AI, and its cost is recorded', function () {
    $model = fakeChatModel('Yes: /art/7/bart-sketch is $200.00 and for sale.');

    $answer = app(ChatAssistant::class)->answer('anything with bart?', null, false);

    expect($answer->source)->toBe(ChatAnswerSource::Ai)
        ->and($answer->text)->toBe('Yes: /art/7/bart-sketch is $200.00 and for sale.')
        ->and($model->calls)->toHaveCount(1)
        ->and($model->calls[0]['question'])->toBe('anything with bart?');

    // 20,000 input tokens at $0.10 per million, 100 output at $0.50.
    $call = ChatAiCall::sole();
    expect($call->cost_microdollars)->toBe(2_050)->and($call->answered)->toBeTrue();
});

test('when the AI says the store should answer, the chat offers the store', function () {
    fakeChatModel('HANDOFF');

    $answer = app(ChatAssistant::class)->answer('can you hold it until friday?', null, false);

    expect($answer->source)->toBe(ChatAnswerSource::Store)
        ->and($answer->text)->toBeNull()
        ->and(ChatAiCall::sole()->answered)->toBeFalse();
});

test('once this month\'s budget is spent, the AI isn\'t asked until next month', function () {
    config(['chat.monthly_budget_dollars' => 0.01]);
    $model = fakeChatModel();
    ChatAiCall::factory()->create(['cost_microdollars' => 6_000, 'created_at' => now()->subMonth()]);
    ChatAiCall::factory()->create(['cost_microdollars' => 9_999]);

    expect(app(ChatAssistant::class)->answer('anything with bart?', null, false)->source)->toBe(ChatAnswerSource::Ai);

    expect(app(ChatAssistant::class)->answer('anything with bart?', null, false)->source)->toBe(ChatAnswerSource::Store)
        ->and($model->calls)->toHaveCount(1);
});

test('bots never reach the AI', function () {
    $model = fakeChatModel();

    expect(app(ChatAssistant::class)->answer('anything with bart?', null, true)->source)->toBe(ChatAnswerSource::Store)
        ->and($model->calls)->toBe([]);
});

test('with no API key there\'s no AI: the store is offered and nothing is spent', function () {
    config(['services.anthropic.key' => '']);
    expect(app(ChatModel::class))->toBeInstanceOf(NullChatModel::class);

    expect(app(ChatAssistant::class)->answer('anything with bart?', null, false)->source)->toBe(ChatAnswerSource::Store)
        ->and(ChatAiCall::count())->toBe(0);

    config(['services.anthropic.key' => 'test-key']);
    expect(app(ChatModel::class))->toBeInstanceOf(AnthropicChatModel::class);
});

test('when the AI is unreachable the store is offered, without an alert', function () {
    Exceptions::fake();
    fakeChatModel(new APIConnectionException(anthropicRequest()));

    expect(app(ChatAssistant::class)->answer('anything with bart?', null, false)->source)->toBe(ChatAnswerSource::Store);
    Exceptions::assertNothingReported();
});

test('any other AI error (a bad key) offers the store and alerts the admins', function () {
    Exceptions::fake();
    fakeChatModel(new APIException(anthropicRequest(), null, 'invalid x-api-key'));

    expect(app(ChatAssistant::class)->answer('anything with bart?', null, false)->source)->toBe(ChatAnswerSource::Store);
    Exceptions::assertReported(APIException::class);
});

test('the AI only ever sees public information', function () {
    config(['shop.enabled' => false]);
    $model = fakeChatModel();
    $public = ArtPiece::factory()->create(['name' => 'Bart Sketch', 'price_cents' => 20_000, 'status' => 'published', 'description' => 'Blue pencil.']);
    ArtPiece::factory()->create(['name' => 'Sold Owl', 'status' => 'sold']);
    ArtPiece::factory()->create(['name' => 'Secret Draft', 'status' => 'draft']);
    FaqEntry::factory()->create(['question' => 'Do you gift wrap?', 'answer' => 'Yes.']);
    FaqEntry::factory()->draft()->create(['question' => 'Unapproved?', 'answer' => 'Not public.']);
    $order = Order::factory()->create();

    app(ChatAssistant::class)->answer('anything with bart?', null, false);
    $info = $model->calls[0]['storeInfo'];

    expect($info)->toContain("Bart Sketch | {$public->publicUrl()}", '$200.00 | for sale', 'Description: Blue pencil.', 'Sold Owl', 'sold', 'Q: Do you gift wrap?', "can't be bought online right now")
        ->not->toContain('Secret Draft')
        ->not->toContain('Unapproved?')
        ->not->toContain($order->buyer_email);
});

test('asked on a piece\'s page, the AI is told which piece', function () {
    $model = fakeChatModel();
    $piece = ArtPiece::factory()->create(['name' => 'Bart Sketch', 'status' => 'published']);

    app(ChatAssistant::class)->answer('how big is it?', $piece, false);

    expect($model->calls[0]['question'])->toBe("(The visitor is on the page for \"Bart Sketch\", {$piece->publicUrl()}.)\n\nhow big is it?");
});

test('the instructions and store information are the same for every visitor, so they can be cached', function () {
    $model = fakeChatModel();
    ArtPiece::factory()->count(3)->create(['status' => 'published']);

    app(ChatAssistant::class)->answer('anything with bart?', null, false);
    app(ChatAssistant::class)->answer('anything with homer?', null, false);

    expect($model->calls[1]['instructions'])->toBe($model->calls[0]['instructions'])
        ->and($model->calls[1]['storeInfo'])->toBe($model->calls[0]['storeInfo']);
});

test('the chat endpoint says where an answer came from', function () {
    fakeChatModel('It has Bart.');
    $piece = ArtPiece::factory()->create(['status' => 'published']);

    $this->postJson(route('chat.ask'), ['question' => 'anything with bart?', 'piece' => $piece->id])
        ->assertOk()
        ->assertExactJson(['answer' => 'It has Bart.', 'source' => 'ai', 'matched_question' => null, 'filter' => null]);

    $this->withHeader('User-Agent', 'Googlebot/2.1')
        ->postJson(route('chat.ask'), ['question' => 'anything with bart?'])
        ->assertExactJson(['answer' => null, 'source' => 'store', 'matched_question' => null, 'filter' => null]);
});
