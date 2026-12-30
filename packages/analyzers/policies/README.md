# codeatlas/analyzer-policies

Extracts Laravel's authorization layer: policy classes, gates, the model each
policy guards, and every place an ability is checked.

Part of [CodeAtlas](https://github.com/snova-labs/codeatlas). Static analysis
only — it never executes the code it reads.

## The question it answers

A policy file always looks like working authorization. What it cannot show is
whether anything actually checks it, and on what. That is what this analyzer
is for.

## What it finds

**Policy classes** under `app/Policies`: their abilities, the `before()` and
`after()` hooks, and the class shape (parent, interfaces, traits, abstract).
`before()` is kept apart from the abilities because it runs ahead of all of
them and can decide every one.

**Gates** from `Gate::define()`, with the policy method behind them where
there is one.

**Checks**, wherever they are written:

| Style            | Written as                         | Stops the request? |
| ---------------- | ---------------------------------- | ------------------ |
| `authorize`      | `$this->authorize('view', $order)` | yes                |
| `gate_authorize` | `Gate::authorize('view', $order)`  | yes                |
| `middleware`     | `->middleware('can:view,order')`   | yes                |
| `gate_allows`    | `Gate::allows('view', $order)`     | no                 |
| `gate_denies`    | `Gate::denies('view', $order)`     | no                 |
| `gate_any`       | `Gate::any([...], $order)`         | no                 |
| `gate_none`      | `Gate::none([...], $order)`        | no                 |
| `can`            | `$user->can('view', $order)`       | no                 |
| `cannot`         | `$user->cannot('view', $order)`    | no                 |

## Three distinctions it keeps

**How the model was paired, in confidence order.** A provider registration, a
`#[UsePolicy]` attribute and an ability's type hint are all written in the
source. The naming convention — `TagPolicy` and a `Tag` model — is CodeAtlas
reading a resemblance. Only that last one is reported as a guess, tagged
`model-inferred` and labelled `model (inferred)` on the edge, because acting
on a wrong guess means believing a model is guarded when nothing guards it.
When no route applies, the model is `null` rather than invented.

**Whether a check enforces.** `$this->authorize()` throws and the lines after
it cannot run unauthorized. `Gate::allows()` returns a boolean the caller may
ignore. A policy reached only the second way decides nothing on its own, and
is tagged `advisory-only`.

**Where the check is written.** A `can:` route middleware check is named by no
class body at all, so an analyzer reading PHP classes alone reports the policy
as dead. These checks start their edge at the route itself —
`route::{verb}::{uri}` → `policy::{fqcn}` — because a route file is not a
class and has no node of its own.

## Findings

| Tag                 | Means                                                         |
| ------------------- | ------------------------------------------------------------- |
| `never-checked`     | Nothing anywhere checks it. Dead rules that read as live ones |
| `advisory-only`     | Every check reads a boolean; none stops a request             |
| `missing-abilities` | An ability is checked that the policy does not declare        |
| `model-inferred`    | The model is a guess from the class name, not a fact          |
| `no-model`          | No route paired it to a model                                 |
| `has-before-hook`   | `before()` can decide every ability below it                  |
| `convention-only`   | Nothing registers it; Laravel finds it by name                |
| `abstract`          | A base class, so not counted as an unchecked rule             |

Two of these are guarded against vacuous truth. With no checks at all, "every
ability is unchecked" would list them all and bury the real finding, and
"every check is advisory" would be true of a policy nothing checks — reporting
a dead rule as a soft one, the opposite of what is wrong with it.

A policy reached as the handler of a gate that something checks is not
reported as unchecked: the gate is how it is reached.

## Output

Nodes: `policy::{fqcn}` and `gate::{ability}`.

Edges:

- `Authorizes`: `policy::{fqcn}` → `model::{fqcn}`
- `Calls`: a checking node → `policy::{fqcn}` or `gate::{ability}`
- `Calls`: `gate::{ability}` → `policy::{fqcn}` for a gate's handler

One edge per source node, not per call site: `Edge::make` derives identity from
source, target and type, so two edges between one pair would collapse and lose
a label.

See `JSON_SCHEMA.md` for the full contract.

## Independence

This package imports no other analyzer, as rule 2 requires. It reconstructs
`route::`, `model::`, `controller::` and `service::` node IDs from the shared
convention, and the graph-join test is what holds it and the other analyzers
to that convention.
