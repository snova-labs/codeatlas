# codeatlas/analyzer-events

Event analyzer for CodeAtlas. Extracts event classes, listeners, **how each listener was paired to its event**, and **where each event is dispatched from** — via AST, never regex, never executing code.

This is the package that empties the UI's placeholder list. `event::` endpoints have been emitted by the model and service analyzers since v0.2.0, and every one was a node the frontend synthesized from an edge alone. With this analyzer installed, **no endpoint in the merged graph is synthesized** — a claim the seven-analyzer join test and the UI fixture contract both assert.

## What it extracts

| Feature | Detail |
|---|---|
| Identity | FQCN, short name, namespace, `abstract` flag, declaration line |
| Payload | Promoted constructor params first, then public declared properties |
| Broadcast | Whether the event implements `ShouldBroadcast` or `ShouldBroadcastNow` |
| Hierarchy | Implemented interfaces and used traits (all FQCN-resolved) |
| Listeners | FQCN, queued flag, queue, connection, and **how the pairing was established** |
| Dispatches | Every site that fires the event, with the form it took and where it sits |

## Listener wiring, and why `source` exists

Nothing in PHP states the event/listener pairing uniformly, so the answer has to be read three different ways — and a reading is only useful if it carries its provenance. A `$listen` entry naming both sides is a fact about the code; a `handle()` type-hint is a reading of it that depends on a framework feature a project can switch off. Both are worth having. Conflating them is not.

Three sources, strongest first; when more than one names the same pairing, the strongest wins:

| `source` | Read from | Strength |
|---|---|---|
| `declared` | a provider's `$listen` array | Stated outright; both sides named. |
| `type_hint` | the `handle()` parameter type | Inferred — relies on auto-discovery. |
| `runtime` | an `Event::listen()` call | Inferred — only the line that runs decides it. |

`null` means nothing in the project pairs the listener at all: either dead code, or wired somewhere static analysis cannot follow. Anything but `declared` carries the `listener-inferred` tag, and the UI labels it "(inferred)".

## Dispatch forms

| `style` | Form |
|---|---|
| `helper` | `event(new OrderPlaced($order))` |
| `static` | `OrderPlaced::dispatch($order)` |
| `facade` | `Event::dispatch(new OrderPlaced($order))` |
| `instance` | `$dispatcher->dispatch(new OrderPlaced($order))` |
| `model_declaration` | `$dispatchesEvents = ['created' => OrderPlaced::class]` on a model |

`dispatchIf` and `dispatchUnless` are read too; the event is found past the leading condition rather than only in the first argument.

**What it will not guess.** `$dispatcher->dispatch($event)` with a variable yields nothing. Naming the class would mean tracking the assignment, and a wrong edge in an architecture map is worse than an absent one.

## `model_declaration`, and who owns that edge

`$dispatchesEvents` is the one dispatch that is not a call site: Laravel fires it, so the model really does dispatch the event. Reading it matters — without it this analyzer would tag such an event `never-dispatched` while the graph beside it showed the model dispatching it.

The **edge** for it belongs to the model analyzer, which emits it from the same declaration. This package reads the declaration for `dispatched_by` and emits no edge of its own, because `Edge::make` derives an edge's ID from source, target and type: two analyzers writing the same triple would collapse into one edge and lose a label. Both packages reading the same property is not a shared import — the node ID convention is all they have in common, as rule 2 requires.

## Nodes and edges

| | |
|---|---|
| Node types | `event`, `listener` |
| Edge types | `listens_to` (**listener → event**), `dispatches` (dispatcher → event) |

`listens_to` runs listener → event because `JSON_SCHEMA.md` fixes that direction. One `dispatches` edge is emitted per dispatching class, not per call site, for the ID reason above; the per-site detail lives in `dispatch_sites`.

Nodes are emitted only for `event::` and `listener::`. The `service::`, `model::` and `job::` endpoints a `dispatches` edge points at belong to their own analyzers.

## Tags

| Tag | Meaning |
|---|---|
| `broadcast` | Implements `ShouldBroadcast`; the event leaves the application |
| `queued` | A listener implementing `ShouldQueue` |
| `no-listeners` | Nothing in the project handles this event |
| `never-dispatched` | No dispatch CodeAtlas can see — dead, or fired where analysis cannot follow |
| `listener-inferred` | The pairing was read rather than declared |
| `referenced` | Named by an edge, but the class itself is not in the scanned source |

## Usage

```php
use CodeAtlas\Analyzers\Events\EventAnalyzer;
use CodeAtlas\Core\Parser\PhpParser;
use CodeAtlas\Scanner\Scanner;

$context = Scanner::default()->scan('/path/to/laravel-app');
$result = (new EventAnalyzer(new PhpParser()))->analyze($context);
```

## Rules this package keeps

- Parses with `nikic/php-parser`; no regex touches PHP (rule 1).
- Imports no other analyzer (rule 2) — shared AST reading lives in `codeatlas/core`.
- Implements `AnalyzerInterface` (rule 3) and conforms to the `Events Result` schema (rule 4).
- No Laravel import in the analyzer; framework names are matched as strings (rule 6).
- Pest tests at every level: extractors, the analyzer, and a seven-analyzer join (rule 7).

## License

MIT
