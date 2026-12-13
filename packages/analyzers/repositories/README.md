# codeatlas/analyzer-repositories

Repository analyzer for CodeAtlas. Extracts repository classes, **the model each one speaks for**, and **which of its methods actually run queries** — via AST, never regex, never executing code.

This is the layer that closes the request path. Routes reach controllers, controllers reach services, services reach repositories; before this package, `repository::` was an endpoint in the merged graph with no analyzer behind it.

## What it extracts

| Feature | Detail |
|---|---|
| Identity | FQCN, short name, namespace, `abstract` flag, declaration line |
| Inheritance | Parent class, implemented interfaces, used traits (all FQCN-resolved) |
| Methods | Name, visibility, parameters, return type, attributes, line range |
| Dependencies | Class-typed constructor params (promoted or plain), nullable-unwrapped |
| Bound contract | The interface a service provider binds to this class |
| Model | Which model the repository operates on, **plus how that was inferred** |
| Queries | The query-builder methods each method chains, and the subset of methods that query at all |

## Model inference, and why `model_source` exists

Nothing in PHP declares "this repository is for that model", so the answer has to be inferred — and an inference is only useful if it carries its provenance. A model read off a constructor signature is a fact about the code; a model guessed from a return type is a reading of it. Both are worth having. Conflating them is not.

Four routes, tried in confidence order, first result wins:

| `model_source` | Inferred from |
|---|---|
| `constructor` | `__construct(private User $model)` |
| `property` | `protected $model = User::class;` |
| `static_call` | `User::query()->where(...)` in a method body |
| `return_type` | `public function find(int $id): ?User` |

When none applies, `model` and `model_source` are both `null`. A repository whose model cannot be determined is reported as such rather than attached to whichever model happened to be mentioned nearby.

`ModelSource::isDeclared()` separates the first two from the last two: declared sources survive a refactor of the method bodies, inferred ones do not. The node carries a `model-inferred` tag and the model edge is labelled `model (inferred)` so an inspector can present it more tentatively than a declared one.

## Queries

`queries` lists the query-builder method names a method chains, in source order; `query_methods` is the subset of methods whose `queries` is non-empty — the repository's real data-access surface, as opposed to its mapping and formatting helpers.

Resolution runs on `CodeAtlas\Core\Ast\CallChainExtractor`. A query builder is invisible to per-call resolution: in `User::query()->where(...)->first()`, only `query()` has a receiver that can be typed, since `where()` is called on whatever `query()` returned. Following return types would mean resolving the whole framework, so the chain is read syntactically from its root outward instead.

A chain counts as data access when its root is the repository's model, any other model class, or a query builder (`DB::table(...)`, an Eloquent or query `Builder`). A repository chaining calls on a logger or a DTO is not querying, and counting it would make `query_methods` meaningless.

Neither field claims to be SQL. A query assembled dynamically, or reached through a receiver that cannot be typed, contributes nothing rather than a guess.

## Output

- One **repository node** per class — ID `repository::{fqcn}`, exactly what the controller and service analyzers' `DependsOn` and `Calls` edges already target.
- **interface::** and **trait::** nodes for every contract and trait referenced, emitted as `referenced_only`. `Graph::addNode` is ID-keyed and first-write-wins, so several analyzers may emit the same one safely.
- A **DependsOn** edge to `model::{fqcn}` for the inferred model, carrying `model_source` and `declared` in its metadata. The model is excluded from the ordinary dependency edges so it gets one edge, not two.
- **DependsOn** edges for other dependencies recognizable by namespace convention, and **Calls** edges (one per target, labelled `query()` or `3 methods`) for resolved call sites.
- **Extends / Implements / UsesTrait** edges for the class hierarchy.

| Namespace prefix | Edge target type |
|---|---|
| `App\Services\` | `service::` |
| `App\Repositories\` | `repository::` |
| `App\Models\` | `model::` |
| anything else | metadata only, no edge |

## Fault isolation

A malformed repository is logged, recorded as a warning-severity `AnalysisError`, and skipped; sibling files are still analyzed.

## Installation

```bash
composer require codeatlas/analyzer-repositories
```

Part of the [CodeAtlas](https://github.com/novaprime-code/codeatlas) monorepo. MIT © Snova Labs.
