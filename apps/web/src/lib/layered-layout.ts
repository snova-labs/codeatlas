import type { NodeType } from '../types/analysis';

/**
 * Layered (Sugiyama-style) placement for the architecture graph.
 *
 * The previous layout gave every *node type* its own column. That made the
 * canvas a function of how many analyzers exist rather than of the code
 * being mapped: each analyzer added a column, so the graph grew wider and
 * shorter with every release, and fit-to-view shrank it further. At six
 * analyzers it filled 13% of the canvas height.
 *
 * Here the columns come from the graph itself. A node sits one layer to the
 * right of everything that points at it, so depth reflects the real call
 * path and siblings — five models, two factories — stack vertically in one
 * layer instead of claiming a column each. Adding an analyzer now adds
 * nodes to existing layers unless it genuinely deepens the architecture.
 *
 * Three stages, all deterministic:
 *
 *   1. break cycles, so layering terminates (models reference each other
 *      constantly: an order belongs to a customer who has many orders)
 *   2. assign layers by longest path from the sources
 *   3. order nodes within each layer to reduce edge crossings
 */

export interface LayoutNode {
  id: string;
  type: NodeType;
  label: string;
}

export interface LayoutEdge {
  source: string;
  target: string;
}

export interface Placement {
  /** Column: 0 is the left-most, and every node is right of its sources. */
  layer: number;
  /** Row within the layer, counting from 0 at the top. */
  order: number;
}

/**
 * Fallback ordering for nodes the graph cannot place — an isolated node has
 * no edges to derive depth from. Its type's position in the pipeline is the
 * best remaining guess, and far better than dropping every orphan into
 * column 0 beside the routes, where it would read as an entry point.
 */
const TYPE_ORDER: NodeType[] = [
  'route',
  'middleware_group',
  'middleware',
  'controller',
  'controller_method',
  'service',
  'repository',
  'model',
  'model_relationship',
  'event',
  'listener',
  'job',
  'notification',
  'gate',
  'policy',
  'policy_method',
  'command',
  'schedule_entry',
  'provider',
  'migration',
  'seeder',
  'factory',
  'interface',
  'trait',
  'config',
  'view',
];

/** Barycenter sweeps. Four is well past the point of further improvement. */
const ORDERING_PASSES = 4;

function typeRank(type: NodeType): number {
  const index = TYPE_ORDER.indexOf(type);

  return index === -1 ? TYPE_ORDER.length : index;
}

/**
 * Edges usable for layering: both endpoints present, no duplicates.
 *
 * Self-loops are left in deliberately — a model that relates to itself is
 * a cycle of one, and breakCycles already drops it as a back edge. A
 * second guard here would be a branch no test could reach.
 */
function usableEdges(nodes: LayoutNode[], edges: LayoutEdge[]): LayoutEdge[] {
  const present = new Set(nodes.map((n) => n.id));
  const seen = new Set<string>();
  const usable: LayoutEdge[] = [];

  for (const edge of edges) {
    if (!present.has(edge.source) || !present.has(edge.target)) {
      continue;
    }

    const key = `${edge.source}\u0000${edge.target}`;

    if (seen.has(key)) {
      continue;
    }

    seen.add(key);
    usable.push(edge);
  }

  return usable;
}

/**
 * Drop the edges that close a cycle, leaving a DAG.
 *
 * Depth-first from each node in the given order; an edge reaching a node
 * still on the stack is a back edge and is excluded. Which edge gets
 * dropped depends on visit order, so the node order must be stable — it is,
 * being the document's own order.
 *
 * Iterative rather than recursive: a deep dependency chain in a large
 * codebase would otherwise risk the call stack.
 */
export function breakCycles(nodes: LayoutNode[], edges: LayoutEdge[]): LayoutEdge[] {
  const outgoing = new Map<string, LayoutEdge[]>();

  for (const edge of edges) {
    const list = outgoing.get(edge.source);

    if (list === undefined) {
      outgoing.set(edge.source, [edge]);
    } else {
      list.push(edge);
    }
  }

  const finished = new Set<string>();
  const onStack = new Set<string>();
  const backEdges = new Set<LayoutEdge>();

  for (const root of nodes) {
    if (finished.has(root.id)) {
      continue;
    }

    const stack: { id: string; next: number }[] = [{ id: root.id, next: 0 }];
    onStack.add(root.id);

    while (stack.length > 0) {
      const frame = stack[stack.length - 1];

      if (frame === undefined) {
        break;
      }

      const candidates = outgoing.get(frame.id) ?? [];
      const edge = candidates[frame.next];

      if (edge === undefined) {
        stack.pop();
        onStack.delete(frame.id);
        finished.add(frame.id);

        continue;
      }

      frame.next += 1;

      if (onStack.has(edge.target)) {
        backEdges.add(edge);

        continue;
      }

      if (!finished.has(edge.target)) {
        stack.push({ id: edge.target, next: 0 });
        onStack.add(edge.target);
      }
    }
  }

  return edges.filter((edge) => !backEdges.has(edge));
}

/**
 * Longest-path layering: a node sits one layer right of its deepest source.
 *
 * Longest path rather than shortest, so an edge never points backwards —
 * every arrow reads left to right, which is the whole value of the view.
 */
export function assignLayers(nodes: LayoutNode[], acyclic: LayoutEdge[]): Map<string, number> {
  const indegree = new Map<string, number>();
  const outgoing = new Map<string, string[]>();

  for (const node of nodes) {
    indegree.set(node.id, 0);
    outgoing.set(node.id, []);
  }

  for (const edge of acyclic) {
    indegree.set(edge.target, (indegree.get(edge.target) ?? 0) + 1);
    outgoing.get(edge.source)?.push(edge.target);
  }

  const layer = new Map<string, number>();
  const queue: string[] = [];

  for (const node of nodes) {
    if ((indegree.get(node.id) ?? 0) === 0) {
      layer.set(node.id, 0);
      queue.push(node.id);
    }
  }

  while (queue.length > 0) {
    const id = queue.shift();

    if (id === undefined) {
      break;
    }

    const here = layer.get(id) ?? 0;

    for (const target of outgoing.get(id) ?? []) {
      // max(), though Kahn's queue happens to dequeue in layer order and
      // so would give the same answer by assignment alone. The invariant
      // the layout needs is that no edge points backwards, and that must
      // not rest on the queue's ordering staying what it is today.
      layer.set(target, Math.max(layer.get(target) ?? 0, here + 1));

      const remaining = (indegree.get(target) ?? 0) - 1;
      indegree.set(target, remaining);

      if (remaining === 0) {
        queue.push(target);
      }
    }
  }

  // Unreachable only if cycle-breaking missed something; place such a node
  // rather than lose it.
  for (const node of nodes) {
    if (!layer.has(node.id)) {
      layer.set(node.id, 0);
    }
  }

  return layer;
}

/**
 * Move isolated nodes out of layer 0.
 *
 * A node with no edges has no depth to derive, and layer 0 is where entry
 * points live — an orphaned model sitting beside the routes would read as
 * one. Place it by its type's pipeline position instead, scaled into the
 * layers the graph actually has.
 */
function placeIsolated(nodes: LayoutNode[], edges: LayoutEdge[], layer: Map<string, number>): void {
  const connected = new Set<string>();

  for (const edge of edges) {
    connected.add(edge.source);
    connected.add(edge.target);
  }

  const isolated = nodes.filter((n) => !connected.has(n.id));

  if (isolated.length === 0) {
    return;
  }

  let deepest = 0;

  for (const node of nodes) {
    if (connected.has(node.id)) {
      deepest = Math.max(deepest, layer.get(node.id) ?? 0);
    }
  }

  for (const node of isolated) {
    const share = typeRank(node.type) / TYPE_ORDER.length;
    layer.set(node.id, Math.round(share * deepest));
  }
}

/**
 * Order nodes within each layer so edges cross as little as possible.
 *
 * The barycenter heuristic: a node wants to sit level with the average
 * position of its neighbours in the adjacent layer. Sweeping forwards then
 * backwards and repeating converges quickly, and while it is only a
 * heuristic — crossing minimisation is NP-hard — it is what makes a graph
 * of this size readable rather than a thicket.
 *
 * Every sort breaks ties on type then id, so the result never depends on
 * object identity or iteration order.
 */
export function orderWithinLayers(
  nodes: LayoutNode[],
  edges: LayoutEdge[],
  layer: Map<string, number>,
): Map<string, number> {
  const byLayer = new Map<number, LayoutNode[]>();

  for (const node of nodes) {
    const index = layer.get(node.id) ?? 0;
    const bucket = byLayer.get(index);

    if (bucket === undefined) {
      byLayer.set(index, [node]);
    } else {
      bucket.push(node);
    }
  }

  const layerIndices = [...byLayer.keys()].sort((a, b) => a - b);

  for (const index of layerIndices) {
    byLayer
      .get(index)
      ?.sort(
        (a, b) =>
          typeRank(a.type) - typeRank(b.type) ||
          a.label.localeCompare(b.label) ||
          a.id.localeCompare(b.id),
      );
  }

  const position = new Map<string, number>();

  const reindex = (): void => {
    for (const index of layerIndices) {
      (byLayer.get(index) ?? []).forEach((node, row) => {
        position.set(node.id, row);
      });
    }
  };

  reindex();

  const predecessors = new Map<string, string[]>();
  const successors = new Map<string, string[]>();

  for (const edge of edges) {
    const preds = predecessors.get(edge.target);

    if (preds === undefined) {
      predecessors.set(edge.target, [edge.source]);
    } else {
      preds.push(edge.source);
    }

    const succs = successors.get(edge.source);

    if (succs === undefined) {
      successors.set(edge.source, [edge.target]);
    } else {
      succs.push(edge.target);
    }
  }

  const barycenter = (id: string, neighbours: Map<string, string[]>): number | null => {
    const related = neighbours.get(id) ?? [];
    let total = 0;
    let counted = 0;

    for (const other of related) {
      const at = position.get(other);

      if (at !== undefined) {
        total += at;
        counted += 1;
      }
    }

    return counted === 0 ? null : total / counted;
  };

  const sweep = (indices: number[], neighbours: Map<string, string[]>): void => {
    for (const index of indices) {
      const bucket = byLayer.get(index);

      if (bucket === undefined || bucket.length < 2) {
        continue;
      }

      const keys = new Map<string, number>();

      for (const node of bucket) {
        // A node with no neighbour in the adjacent layer keeps its current
        // row, so it drifts rather than jumping to the top.
        keys.set(node.id, barycenter(node.id, neighbours) ?? position.get(node.id) ?? 0);
      }

      bucket.sort(
        (a, b) =>
          (keys.get(a.id) ?? 0) - (keys.get(b.id) ?? 0) ||
          typeRank(a.type) - typeRank(b.type) ||
          a.id.localeCompare(b.id),
      );

      bucket.forEach((node, row) => {
        position.set(node.id, row);
      });
    }
  };

  for (let pass = 0; pass < ORDERING_PASSES; pass += 1) {
    sweep(layerIndices.slice(1), predecessors);
    sweep([...layerIndices].reverse().slice(1), successors);
  }

  reindex();

  return position;
}

/**
 * Place every node: which column, and which row within it.
 */
export function layeredPlacement(nodes: LayoutNode[], edges: LayoutEdge[]): Map<string, Placement> {
  const usable = usableEdges(nodes, edges);
  const acyclic = breakCycles(nodes, usable);
  const layer = assignLayers(nodes, acyclic);

  placeIsolated(nodes, usable, layer);

  const order = orderWithinLayers(nodes, acyclic, layer);
  const placement = new Map<string, Placement>();

  for (const node of nodes) {
    placement.set(node.id, {
      layer: layer.get(node.id) ?? 0,
      order: order.get(node.id) ?? 0,
    });
  }

  return placement;
}

/**
 * How many nodes sit in each layer, for callers that centre layers
 * vertically against one another.
 */
export function layerSizes(placement: Map<string, Placement>): Map<number, number> {
  const sizes = new Map<number, number>();

  for (const { layer } of placement.values()) {
    sizes.set(layer, (sizes.get(layer) ?? 0) + 1);
  }

  return sizes;
}
