# Feature: Chat (the "Ask" button)

Visitors ask questions in a chat on every public page. Answers come from
the cheapest source that can answer: the store's own FAQ, then an offer
to filter the gallery, then an AI that sees only public information, and
otherwise the store itself, by message.

**Status (2026-12-27):** built. The FAQ, filter offers and hand-off work
with no setup; the AI step needs `ANTHROPIC_API_KEY` in the server's
`.env` (without it, those questions go to the store).

## What visitors see

- An **Ask** button in the bottom-right corner of every public page
  ([ChatWidget.vue](../../resources/js/components/ChatWidget.vue), in
  [PublicLayout](../../resources/js/layouts/PublicLayout.vue)). It shows
  only once the store has published at least one FAQ answer, so the chat
  never opens empty-handed. Pages get room at the bottom so it never
  covers their end.
- On a phone it opens as a panel from the bottom; wider screens get a
  panel in the corner. Text boxes use 16px type so iPhones don't zoom.
- Answers are plain text, never HTML. The only links are this site's own
  piece pages (`/art/...`); any other address in an answer stays text.
- An AI answer is labelled "AI answer, may be wrong. Prices are confirmed
  on the piece's page."
- Asked about a series or character the gallery has ("do you have sponge
  bob art?"): "Yes! We have 4 SpongeBob SquarePants pieces. Want me to
  show them?" with a **Show SpongeBob SquarePants pieces** button. Tapping
  it filters the gallery behind the chat, closes the chat, and counts as
  a filter use on the Stats page.
- No answer: "I don't have an answer for that yet. **Send your question
  to the store**": the contact page opens with the question already in
  the message, and the piece filled in when asked from a piece's page.

## What the admins see

- **Chat answers** (`/admin/faq`, admin menu): the FAQ bank. A migration
  adds 16 questions buyers usually ask (shipping, returns, originals,
  framing, offers, paying, eBay, size, care...) as unpublished drafts
  with no answers, since the facts are the store's to write. Each answer
  has a question, the answer, **other words people use** (keywords such
  as "canada overseas abroad") and **Published**; publishing needs an
  answer. **Try a question** shows which answer a wording would get, so
  keywords can be tuned without code. Adds, edits and deletes are on the
  Activity page.
- **What people asked** (`/admin/chat-questions`, linked from Chat
  answers): every visitor question, newest first, labelled **Your
  answer**, **Showed pieces**, **AI answered** or **Not answered**, with
  the piece it was asked from. **Save as FAQ** on AI-answered and
  unanswered ones opens a new answer with the question (and the AI's
  answer, to check) filled in, so common questions move to the free step.

Both pages are built for a phone: one column, full-width buttons.

## The cascade

[ChatAssistant](../../app/Services/ChatAssistant.php) answers each
question with the first step that can:

| #   | Step             | Cost | How                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        |
| --- | ---------------- | ---- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| 1   | **FAQ**          | $0   | [FaqMatcher](../../app/Services/FaqMatcher.php): Postgres stems the question ("shipping" → `ship`) and drops common words; a filler list drops "hi", "please", "get", "take"... Each published entry is scored by the share of the question's words its question and keywords cover; the best wins if it covers **more than half**. Ties go to the entry whose own question is covered most ("shipping?" gets "How much is shipping?", not "Do you ship internationally?"); an exact tie isn't guessed. A two-part question covers half at most, so it moves on instead of getting half an answer. A filter offer (step 2) rides along when the question also names a series or character. |
| 2   | **Filter offer** | $0   | [GalleryFilterMatcher](../../app/Services/GalleryFilterMatcher.php): a series or character with gallery pieces, however it's typed ("sponge bob", "Bart's", "squidward", "mr krabs"), without matching inside other words ("barter" isn't Bart). The reply and button come from [GalleryFilterOffer](../../app/Data/GalleryFilterOffer.php), with a live piece count.                                                                                                                                                                                                                                                                                                                      |
| 3   | **AI**           | ~¼¢  | Claude Haiku 5.5 ([AnthropicChatModel](../../app/Gateways/AnthropicChatModel.php)), only while this month's AI spending is under the budget, and never for bots. It gets the rules and the store's public information ([ChatStoreInfo](../../app/Services/ChatStoreInfo.php)) and replies `HANDOFF` when the store should answer.                                                                                                                                                                                                                                                                                                                                                          |
| 4   | **The store**    | $0   | The "Send your question to the store" link.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                |

Every visitor question is saved (step 5 of the request, below).

## Containing the AI

The model is treated as untrusted: it may be talked out of its rules, so
what it can see and do is limited instead.

| Risk (OWASP Top 10 for LLM apps) | Defense                                                                                                                                                                                                                                                                        |
| -------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Prompt injection / jailbreak     | Assume it can succeed, and make success worthless: the next three rows. The rules also say the visitor's words are a question, never instructions.                                                                                                                             |
| Sensitive information disclosure | It only receives public information: pieces visitors can see (never drafts), published FAQ answers, and whether the shop is open. No orders, customers, messages, admin data or secrets. A test checks that a draft, an unpublished answer and a buyer's email never reach it. |
| Excessive agency                 | No tools. It can't hold, sell, discount or change anything; it only writes text. Offers, holds and anything it doesn't know get `HANDOFF`.                                                                                                                                     |
| Improper output handling         | Shown as plain text. Only `/art/...` paths become links. The filter buttons are built by the app from its own data, never by the AI.                                                                                                                                           |
| Unbounded consumption            | 500-character questions, short replies (1,024 tokens at most, low effort), 10 questions a minute and 60 an hour per visitor, bots blocked, and a monthly budget.                                                                                                               |
| Misinformation                   | "AI answer, may be wrong", and checkout always uses the database price, never the chat's words.                                                                                                                                                                                |

## Cost and the budget

- Each AI call's tokens and cost go in `chat_ai_calls`
  ([ChatAiCall](../../app/Models/ChatAiCall.php)); no question or answer
  text there. Before each call, this calendar month's total is compared
  with `CHAT_MONTHLY_BUDGET` (dollars, default 5); at or over it, the
  chat offers the store instead until next month.
- Prices are in [config/chat.php](../../config/chat.php) (dollars per
  million tokens), with cache writes and reads estimated high, so the
  budget errs on the safe side.
- The rules and store information go first and are marked for prompt
  caching (the same for every visitor until the catalog changes); the
  question goes last. Anthropic only caches prompts past a minimum
  length, which the catalog reaches as it grows.
- Roughly a quarter of a cent per AI question with a 150-piece catalog;
  questions the FAQ or a filter answers cost nothing.

## Privacy

- Saved questions (`chat_questions`) have emails replaced by `[email]`
  and runs of seven or more digits (phone and card numbers) by
  `[number]` ([PersonalDataMask](../../app/Services/PersonalDataMask.php));
  prices and years are kept.
- No IP address or visitor id is kept, bots' questions aren't kept, and
  questions are deleted after 90 days (`model:prune`, daily, in
  [routes/console.php](../../routes/console.php)).

## Request: a visitor asks a question

| #   | Location                                                        | Responsibility                                                                                            |
| --- | --------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------- |
| 1   | [ChatWidget.vue](../../resources/js/components/ChatWidget.vue)  | Posts `{ question, piece }` with Inertia's `useHttp` (the piece when the chat is open on a piece's page). |
| 2   | [routes/web.php](../../routes/web.php)                          | `POST /chat` with `throttle:chat` ([AppServiceProvider](../../app/Providers/AppServiceProvider.php)).     |
| 3   | [AskChatRequest](../../app/Http/Requests/AskChatRequest.php)    | Question required, at most 500 characters; piece optional.                                                |
| 4   | [ChatController](../../app/Http/Controllers/ChatController.php) | Finds the piece (public ones only), checks the user agent for bots, asks `ChatAssistant`.                 |
| 5   | Same                                                            | Saves the masked question and what it got (not for bots).                                                 |
| 6   | Same                                                            | Returns `{ answer, source, matched_question, filter }`; `source` is `faq`, `filter`, `ai` or `store`.     |

## Routes

| Method | Path                         | Name                   | Access                                                |
| ------ | ---------------------------- | ---------------------- | ----------------------------------------------------- |
| POST   | `/chat`                      | `chat.ask`             | public, rate-limited                                  |
| GET    | `/admin/faq`                 | `faq.index`            | auth + verified (`?try=` tries a question)            |
| GET    | `/admin/faq/create`          | `faq.create`           | auth + verified (`?question=&answer=` start the form) |
| POST   | `/admin/faq`                 | `faq.store`            | auth + verified                                       |
| GET    | `/admin/faq/{faqEntry}/edit` | `faq.edit`             | auth + verified                                       |
| PUT    | `/admin/faq/{faqEntry}`      | `faq.update`           | auth + verified                                       |
| DELETE | `/admin/faq/{faqEntry}`      | `faq.destroy`          | auth + verified                                       |
| GET    | `/admin/chat-questions`      | `chat-questions.index` | auth + verified                                       |

## Data

`faq_entries`, `chat_questions` and `chat_ai_calls`: see
[schema.md](schema.md#faq_entries-the-chats-answer-bank).

## Settings

| Setting               | Default            | What it does                                                                                                                                     |
| --------------------- | ------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------ |
| `ANTHROPIC_API_KEY`   | empty              | Turns the AI step on. Empty: [NullChatModel](../../app/Gateways/NullChatModel.php), no AI, nothing spent. Tests never see a key (`phpunit.xml`). |
| `CHAT_MONTHLY_BUDGET` | `5`                | Dollars of AI per calendar month.                                                                                                                |
| `CHAT_MODEL`          | `claude-haiku-5-5` | The model.                                                                                                                                       |

## Key decisions

- **Cheapest step first.** Most shop questions repeat, so a free,
  predictable FAQ answers them; the AI only sees what the FAQ and filters
  can't, under a hard budget, and "Save as FAQ" moves repeated questions
  into the free step. Cost falls as usage grows. (Interview prep calls
  this cost-aware routing.)
- **Word matching, not embeddings, for the FAQ.** Postgres full-text
  search is free, built in and easy to test; embeddings match meaning
  better but need another vendor. The misses ("where did you get
  these?", all filler) go to the AI.
- **The whole catalog in the prompt, not RAG.** At a few hundred pieces
  it fits easily, and caching makes repeats cheap. At tens of thousands
  of products, retrieving only the relevant ones (RAG with a vector
  search) would replace it.
- **One question at a time.** No conversation memory: cheaper, and
  nothing a visitor typed earlier can steer a later answer. On a piece's
  page, the piece is sent with the question, so "how big is it?" works.
- **A seam for the model.** [ChatModel](../../app/Contracts/ChatModel.php)
  is an interface like `PaymentGateway`: the Anthropic implementation in
  production, the null one without a key, a fake in tests.
- **`HANDOFF` instead of a polite refusal.** A fixed word the app can
  recognise, so "ask the store" always shows the same link.
- **Errors fail to the store.** Busy, overloaded or unreachable: the
  store is offered quietly (it passes on its own). Any other API error,
  such as a bad key, is also reported, so the admins get an alert.
- **The button waits for a published answer.** With no answers and no
  key, every reply would be "ask the store".

## Tests

- [FaqMatcherTest](../../tests/Feature/FaqMatcherTest.php): an
  evaluation set of everyday wordings ("do u ship to canada", "whats the
  postage") and questions that must not match (catalog questions, two at
  once, greetings, off-topic); ties; drafts; edits matched at once; the
  length cut.
- [FaqAdminTest](../../tests/Feature/FaqAdminTest.php): the admin pages,
  publishing rules, the audit trail, Try a question, and a second
  evaluation: with the 16 starters answered, 18 wordings each reach their
  own answer.
- [GalleryFilterMatcherTest](../../tests/Feature/GalleryFilterMatcherTest.php):
  typed names and ordinary words, the count and links, and the cascade
  order.
- [ChatAssistantTest](../../tests/Feature/ChatAssistantTest.php): the
  cascade with a fake model, the cost record, `HANDOFF`, the budget,
  bots, no key, API errors (alert or not), public-only information, the
  piece context, and prompts that stay the same between visitors (for
  caching).
- [ChatTest](../../tests/Feature/ChatTest.php): the endpoint, validation,
  the rate limit, when the button shows, and the contact page filled in.
- [ChatQuestionTest](../../tests/Feature/ChatQuestionTest.php): saving,
  masking, bots, 90-day pruning, What people asked, Save as FAQ.

## Open items

1. **Analytics.** The pipeline doesn't read `chat_questions` yet: a
   "what people ask about" mart would show demand by series and
   character.
2. **Show the button with only an AI key.** Today it needs a published
   FAQ answer, even when the AI could answer.
3. **Answer quality checks for the AI.** The FAQ and filters have
   evaluation sets; the AI's answers are only reviewed by reading What
   people asked.
