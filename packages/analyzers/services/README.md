# codeatlas/analyzer-services

Service analyzer for CodeAtlas. Extracts service classes, their constructor dependencies, the container bindings that resolve them, and — new in this package — **the call sites that connect one class to another**, all via AST, never regex, never executing code.

## What it extracts

| Feature | Detail |
|---|---|
| Identity | FQCN, short name, namespace, `abstract` flag, declaration line |
| Inheritance | Parent class, implemented interfaces, used traits (all FQCN-resolved) |
| Methods | Name, visibility, parameters, return type, attributes, line range |
| Dependencies | Class-typed constructor params (promoted or plain), nullable-unwrapped |
| Bound contract | The interface a service provider binds to this class |
| Call sites | Which class each `$this->property->method()` call actually reaches |

## Call-site resolution

This is the first analyzer to answer *"what does this class actually call?"* rather than *"what is it given?"* — the difference between an injected dependency and a used one.

A receiver is resolved by building a property → FQCN map from three sources, without running anything:

1. Typed property declarations (`private OrderRepository $orders;`)
2. Promoted constructor parameters (`private readonly OrderRepository $orders`)
3. Constructor-body assignments (`$this->notifier = $notifier;`, typed from the parameter)

Calls whose receiver cannot be resolved this way — chained returns, `$container->make(...)`, variables from outside the constructor, `self::`/`static::`/`parent::` — are **skipped rather than guessed**. A static map is honest about its limits; inventing an edge is worse than omitting one.

## Container bindings

Service providers are read before services. `bind`, `singleton`, `scoped`, `bindIf`, `singletonIf` and `instance` are recognised, with the concrete class read out of `Foo::class` arguments, qualified string literals, and `fn () => new Foo(...)` / `function () { return new Foo(...); }` factories. A binding whose concrete side is genuinely dynamic is skipped, not guessed.

The resolved contract lands in the service node's `interface` field, so the UI can show *"this is what the rest of the app asks for"* alongside *"this is what it gets"*.

## Output

- One **service node** per class — ID `service::{fqcn}`, exactly what the controller analyzer's `DependsOn` edges already target.
- **interface::** and **trait::** nodes for every contract and trait referenced, emitted as `referenced_only` so they resolve in the merged graph without a dedicated analyzer. `Graph::addNode` is ID-keyed and first-write-wins, so several analyzers may emit the same one safely.
- **Extends / Implements / UsesTrait** edges for the class hierarchy.
- **DependsOn** edges (labeled with the parameter name) for dependencies recognizable by namespace convention.
- **Calls** edges — one per target class, labeled `create()` for a single method or `3 methods` for several, with every method and line in edge metadata.

| Namespace prefix | Edge target type |
|---|---|
| `App\Services\` | `service::` |
| `App\Repositories\` | `repository::` |
| `App\Models\` | `model::` |
| anything else | metadata only, no edge |

One edge per target, not per call: `Edge::make` derives an edge ID from source, target and type, so per-method edges would collapse into each other in the merged graph and lose their labels.

## Fault isolation

A malformed service is logged, recorded as a warning-severity `AnalysisError`, and skipped; sibling files are still analyzed.

## Installation

```bash
composer require codeatlas/analyzer-services
```

Part of the [CodeAtlas](https://github.com/novaprime-code/codeatlas) monorepo. MIT © Snova Labs.
