import type { AnalysisEdge, EdgeType } from '../types/analysis';

/**
 * Edge types that describe class shape rather than a request flowing through
 * the system. They are excluded from chain traversal: following `extends`
 * would pull in every sibling of a shared abstract base, and following
 * `uses_trait` would connect two unrelated classes that happen to share a
 * trait — neither is a dependency path a reader is tracing.
 *
 * Everything else counts as flow, so edge types added by later analyzers
 * (dispatches, queues, notifies…) are included without a change here.
 */
export const HIERARCHY_EDGE_TYPES: ReadonlySet<EdgeType> = new Set<EdgeType>([
  'extends',
  'implements',
  'uses_trait',
]);

export interface DependencyChain {
  /** Every node on the chain, the selected node included. */
  nodeIds: Set<string>;
  /** Every edge connecting them. */
  edgeIds: Set<string>;
}

export const EMPTY_CHAIN: DependencyChain = {
  nodeIds: new Set<string>(),
  edgeIds: new Set<string>(),
};

interface ChainOptions {
  /** Follow extends/implements/uses_trait as well. Off by default. */
  includeHierarchy?: boolean;
}

/**
 * The transitive dependency chain running through a node, in both
 * directions: everything that reaches it, and everything it reaches.
 *
 * Both directions matter because the question an architecture map answers is
 * "what does this touch, and what touches it" — selecting a service in the
 * middle of a chain should reveal the route that reaches it *and* the
 * repository it ends at, not half the path.
 *
 * Traversal is cycle-safe: a node is expanded once per direction, so mutually
 * dependent classes terminate instead of looping.
 */
export function dependencyChain(
  edges: AnalysisEdge[],
  rootId: string | null,
  options: ChainOptions = {},
): DependencyChain {
  if (rootId === null) {
    return { nodeIds: new Set(), edgeIds: new Set() };
  }

  const traversable = edges.filter(
    (e) => options.includeHierarchy === true || !HIERARCHY_EDGE_TYPES.has(e.type),
  );

  const outgoing = new Map<string, AnalysisEdge[]>();
  const incoming = new Map<string, AnalysisEdge[]>();

  for (const edge of traversable) {
    outgoing.set(edge.source, [...(outgoing.get(edge.source) ?? []), edge]);
    incoming.set(edge.target, [...(incoming.get(edge.target) ?? []), edge]);
  }

  const nodeIds = new Set<string>([rootId]);
  const edgeIds = new Set<string>();

  const walk = (
    adjacency: Map<string, AnalysisEdge[]>,
    nextOf: (e: AnalysisEdge) => string,
  ): void => {
    const seen = new Set<string>([rootId]);
    const queue: string[] = [rootId];

    while (queue.length > 0) {
      const current = queue.shift();

      if (current === undefined) {
        break;
      }

      for (const edge of adjacency.get(current) ?? []) {
        edgeIds.add(edge.id);

        const next = nextOf(edge);
        nodeIds.add(next);

        if (!seen.has(next)) {
          seen.add(next);
          queue.push(next);
        }
      }
    }
  };

  walk(outgoing, (e) => e.target);
  walk(incoming, (e) => e.source);

  return { nodeIds, edgeIds };
}
