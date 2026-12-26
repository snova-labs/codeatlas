import { describe, expect, it } from 'vitest';

import { dependencyChain } from './dependency-chain';
import { highlightChain, layoutGraph } from './graph-layout';
import { edge, node } from '../test-support/document';

const ROUTE = 'route::get::/orders';
const CONTROLLER = 'controller::App\\Http\\Controllers\\OrderController';
const SERVICE = 'service::App\\Services\\OrderService';
const ORPHAN = 'route::get::/health';

const nodes = [node(ROUTE), node(CONTROLLER), node(SERVICE), node(ORPHAN)];
const edges = [
  edge(ROUTE, CONTROLLER, 'routes_to'),
  edge(CONTROLLER, SERVICE, 'depends_on'),
];

function highlightFrom(
  selected: string | null,
  enabled = true,
): ReturnType<typeof highlightChain> {
  const laidOut = layoutGraph(nodes, edges);

  return highlightChain(
    laidOut.flowNodes,
    laidOut.flowEdges,
    dependencyChain(edges, selected),
    enabled,
  );
}

describe('highlightChain', () => {
  it('dims only the nodes off the chain', () => {
    const { flowNodes } = highlightFrom(CONTROLLER);
    const dimmed = (id: string): boolean =>
      flowNodes.find((n) => n.id === id)?.data.dimmed ?? false;

    expect(dimmed(ROUTE)).toBe(false);
    expect(dimmed(CONTROLLER)).toBe(false);
    expect(dimmed(SERVICE)).toBe(false);
    expect(dimmed(ORPHAN)).toBe(true);
  });

  it('emphasizes chain edges and fades the rest', () => {
    // An edge between nodes the chain never reaches.
    const elsewhere = edge(ORPHAN, 'middleware::auth', 'uses_middleware');
    const all = [...edges, elsewhere];
    const laidOut = layoutGraph(nodes, all);
    const { flowEdges } = highlightChain(
      laidOut.flowNodes,
      laidOut.flowEdges,
      dependencyChain(all, SERVICE),
      true,
    );

    const onChain = flowEdges.find((e) => e.id === edges[1]?.id);
    const offChain = flowEdges.find((e) => e.id === elsewhere.id);

    expect(onChain?.animated).toBe(true);
    expect(offChain?.animated).toBe(false);
    expect(offChain?.style).toHaveProperty('opacity');
  });

  it('treats everything that reaches a node as upstream of it', () => {
    // Two routes hit the same controller, so both reach the service behind
    // it — selecting the service must keep both, not just one path.
    const second = edge(ORPHAN, CONTROLLER, 'routes_to');
    const chain = dependencyChain([...edges, second], SERVICE);

    expect(chain.nodeIds.has(ORPHAN)).toBe(true);
    expect(chain.edgeIds.has(second.id)).toBe(true);
  });

  it('leaves the graph untouched when nothing is selected', () => {
    const { flowNodes, flowEdges } = highlightFrom(null);

    expect(flowNodes.every((n) => n.data.dimmed === undefined)).toBe(true);
    expect(flowEdges.every((e) => e.style === undefined)).toBe(true);
  });

  it('leaves the graph untouched when highlighting is off', () => {
    const { flowNodes } = highlightFrom(CONTROLLER, false);

    expect(flowNodes.every((n) => n.data.dimmed === undefined)).toBe(true);
  });

  it('does not move any node', () => {
    const plain = layoutGraph(nodes, edges);
    const { flowNodes } = highlightFrom(CONTROLLER);

    expect(flowNodes.map((n) => [n.id, n.position])).toEqual(
      plain.flowNodes.map((n) => [n.id, n.position]),
    );
  });
});
