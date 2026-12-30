---
name: simplicity-review
description: "Review this codebase (or a diff) for over-engineering: code more complex than the store needs, where a simpler approach would do the same job. Use when the user asks to find over-engineering, simplify the app, check whether something is too complex, or review new code for unneeded layers, abstractions, options or dependencies. Reports findings with a simpler alternative; changes nothing without approval."
disable-model-invocation: true
---

# Simplicity review

Find code that is more complex than this store needs, and say what the
simpler version would be. Simpler is better unless the complexity buys
something real: correct money handling, security, data that can't be
lost, or a test that would otherwise be impossible.

## The yardstick: what this app actually is

Judge every finding against the real load, not an imagined one:

- One admin (Gina), mostly on her phone. A second admin is unlikely.
- Hundreds of pieces, not millions. Each piece sells once.
- Low, bursty public traffic (a social media post), one small EC2 server.
- One developer, who must be able to explain any file in an interview.

A pattern that pays off for a team of twenty or a million rows is
over-engineering here unless one of the exceptions below applies.

## Rules

Each rule has a signal to search for and the simpler alternative.

1. **Interfaces with one implementation.** An interface (`app/Contracts`)
   implemented by a single class. Simpler: use the class. *Exception:* it
   wraps an outside service (Stripe, email, AI) and tests swap in a fake.
2. **Pass-through layers.** A class or method that only forwards a call
   to another (a service that just calls the model, a controller method
   that just calls a service method with the same arguments). Simpler:
   call the target directly.
3. **Abstractions used once (rule of three).** A class, trait, component,
   composable or helper with one caller, extracted "for reuse". Copying
   twice is fine; abstract on the third use. *Exception:* it gives a big
   file a clear, named piece, or isolates something tests must fake.
4. **Data objects that mirror a model or an array.** A DTO or Data class
   that copies a model's fields 1:1 for one page. Simpler: an Eloquent
   API Resource, `only()`, or the array. *Exception:* it is the typed
   contract between server and page, used in more than one place.
5. **Options nobody uses.** Parameters, flags, config keys, enum cases or
   settings that are always passed the same value, or never read.
   Simpler: hard-code the one value; add the option when it's needed.
6. **Rebuilding the framework.** Hand-written code for something Laravel,
   Inertia, Vue or Postgres already does (pagination, validation,
   caching, retries, queues, date handling, auth). Simpler: the built-in.
7. **Premature performance.** Caches, locks, queues, denormalised
   columns, indexes or batching for load the app doesn't have. *Exception:*
   correctness under concurrency (two buyers, one piece) is not
   performance: keep it.
8. **Deep indirection.** Following what one request does takes more than
   three hops (controller → service → helper → strategy ...). Simpler:
   fold the steps that only one caller uses back into it.
9. **Events and listeners for one reaction.** An event with a single
   listener, fired from one place. Simpler: call the code directly.
   *Exception:* a framework event the app doesn't fire itself (login,
   failed job) or work that must run after the response.
10. **Dependencies for small jobs.** A package that does something a few
    lines of code, or an existing package, could do. Simpler: the few
    lines. (Changing dependencies still needs the user's approval.)
11. **More machinery than the job.** Extra containers, services, cron
    jobs, pipelines or environments beyond what one small server needs.
12. **Tests of structure, not behaviour.** Tests that repeat a
    declaration (a cast, a fillable list, a route name) instead of
    exercising it. Architecture tests (`arch()`) are fine: they guard a
    convention on purpose.
13. **Front-end state and wrappers.** Global stores for state one page
    uses; a component that only forwards props to another; a computed
    property for a value used once in the template.

Not findings: long comments, strict types, small final classes, a
helper that removes real repetition, or complexity in checkout, payments,
the Stripe webhook, auth and backups that guards correctness.

## How to search

Run these from the project root, then read each hit before judging it.

- Interfaces and their implementations (rule 1):
  `grep -rln "implements" app | xargs grep -l "Contracts"`, then for each
  file in `app/Contracts`, count classes that implement it.
- Callers of a class, trait or component (rules 2, 3):
  `grep -rn "ClassName" app resources/js routes --include=*.php --include=*.vue --include=*.ts | grep -v "^path/of/ClassName"`.
  One caller outside tests means rule 3 applies.
- Data classes (rule 4): list `app/Data`, compare each one's fields with
  its model, and count where each is built.
- Options (rule 5): for each constructor parameter, method flag and
  `config()` key, grep its call sites and check whether any caller passes
  a different value.
- Events (rule 9): `grep -rn "dispatch\|event(" app` and list
  `app/Listeners`; pair each event with its listeners.
- Caches, locks, queues (rule 7): `grep -rn "Cache::\|lock(\|ShouldQueue\|advisory" app`.
- Dependencies (rule 10): `composer show --direct` and `package.json`;
  grep each package's import to see how much of it is used.
- Duplication (to apply rule 3 the other way round): `jscpd` over `app`
  and `resources/js`, ignoring generated Wayfinder folders.

## Reporting

- One line per finding: the file and line, the rule number, what it is,
  the simpler alternative, and what the change would cost (files touched,
  tests to update, risk).
- Rank by **payoff**: how much code or mental load goes away, against the
  risk of the change. Small wins in risky areas (checkout, payments) rank
  low.
- Say plainly where something looks complex but earns its keep, and why.
- Change nothing. The user decides what to simplify; each simplification
  is then its own small change with its tests and a browser check.
