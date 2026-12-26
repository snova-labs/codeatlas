# codeatlas/analyzer-jobs

Extracts Laravel's queue system: job classes, their queue configuration, the
chains and batches they run in, and the places each is dispatched.

Part of [CodeAtlas](https://github.com/snova-labs/codeatlas). Static analysis
only — it never executes the code it reads.

## What it finds

**Job classes** under `app/Jobs`: `$queue`, `$connection`, `$tries`,
`$timeout`, `$backoff`, the `ShouldQueue` contract, `Batchable`, the two
uniqueness contracts, and the classes returned by `middleware()`.

**Dispatch sites** in controllers, services, repositories, models, listeners,
commands, events, providers and other jobs — eight forms, including whether a
`delay()` was chained onto the call.

**Chains and batches**: `Bus::chain([...])`, `Job::withChain([...])` and
`Bus::batch([...])`.

## Two distinctions it keeps

**A dispatch style decides whether the job queues at all.** `dispatchSync` and
`dispatchAfterResponse` run the job in the same process. A `ShouldQueue` job
reached only those ways never reaches a queue — invisible from the class
itself, and tagged `not-actually-queued`.

**A chain is ordered and a batch is not.** A chain's second job runs only if
the first succeeded, so the order is kept as written and becomes job → job
edges. A batch's order carries no meaning and produces none.

## What it refuses to guess

- A dispatch whose job is a variable (`dispatch($job)`) yields nothing rather
  than a guess. Naming it would mean tracking the assignment.
- A dynamically built `middleware()` list reports `[]` rather than a partial
  reading.
- Undeclared configuration is `null`, never Laravel's default. The default
  lives in config, which static analysis of the class cannot see, so `null`
  means "not stated here".

## Output

Nodes of type `job`, IDs `job::{fqcn}` — the same IDs the event analyzer
already targets where a job dispatches an event.

Edges of type `queues`:

- **dispatcher → job**, one per dispatching class rather than per call site.
  Edge identity is source + target + type, so two edges between the same pair
  would collapse and lose a label.
- **job → job** for each link in a chain, labelled `then`.
- **declaring class → head job** for each chain. `Bus::chain([...])` is not a
  dispatch call, so without this edge a chain would float in the graph with
  nothing pointing into it.

A job named by a dispatch or a chain whose class is not in the scanned source
— a package's job, or one outside `app/Jobs` — is emitted as a real node
tagged `referenced`, rather than left for the UI to synthesize.

See [`JSON_SCHEMA.md`](../../../.claude/JSON_SCHEMA.md) for the full contract.

## Usage

```php
use CodeAtlas\Analyzers\Jobs\JobAnalyzer;
use CodeAtlas\Core\Parser\PhpParser;
use CodeAtlas\Scanner\Scanner;

$context = Scanner::default()->scan('/path/to/laravel-app');
$result = (new JobAnalyzer(new PhpParser()))->analyze($context);
```

In a Laravel app the analyzer is registered by `codeatlas/laravel`; nothing
here needs wiring by hand.

## Independence

This package imports no other analyzer, as the project's second rule requires.
The node ID convention is the only thing it shares with them, and a test
asserts that no `CodeAtlas\Analyzers\*` import but its own appears in `src/`.

## License

MIT
