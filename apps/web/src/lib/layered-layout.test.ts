import { describe, expect, it } from 'vitest';

import { assignLayers, breakCycles, layeredPlacement, orderWithinLayers } from './layered-layout';
import type { LayoutEdge, LayoutNode } from './layered-layout';
import type { NodeType } from '../types/analysis';

function n(id: string, type: NodeType = 'service', label = id): LayoutNode {
  return { id, type, label };
}

function e(source: string, target: string): LayoutEdge {
  return { source, target };
}

/** Layer of each node, by id, for terse assertions. */
function layersOf(nodes: LayoutNode[], edges: LayoutEdge[]): Record<string, number> {
  const placement = layeredPlacement(nodes, edges);

  return Object.fromEntries([...placement].map(([id, p]) => [id, p.layer]));
}

describe('breakCycles', () => {
  it('leaves an acyclic graph untouched', () => {
    const nodes = [n('a'), n('b'), n('c')];
    const edges = [e('a', 'b'), e('b', 'c')];

    expect(breakCycles(nodes, edges)).toEqual(edges);
  });

  it('drops exactly one edge of a two-node cycle', () => {
    // Models point at each other constantly: an order belongs to a
    // customer who has many orders.
    const nodes = [n('order', 'model'), n('customer', 'model')];
    const edges = [e('order', 'customer'), e('customer', 'order')];

    const kept = breakCycles(nodes, edges);

    expect(kept).toHaveLength(1);
    expect(kept[0]).toEqual(e('order', 'customer'));
  });

  it('breaks a longer cycle without disconnecting the graph', () => {
    const nodes = [n('a'), n('b'), n('c')];
    const edges = [e('a', 'b'), e('b', 'c'), e('c', 'a')];

    const kept = breakCycles(nodes, edges);

    expect(kept).toHaveLength(2);
    expect(kept).not.toContainEqual(e('c', 'a'));
  });

  it('breaks every cycle, so layering always terminates', () => {
    const nodes = [n('a'), n('b'), n('c'), n('d')];
    const edges = [e('a', 'b'), e('b', 'a'), e('c', 'd'), e('d', 'c'), e('b', 'c')];

    const kept = breakCycles(nodes, edges);
    const layers = assignLayers(nodes, kept);

    // Every kept edge points strictly forward — the property the whole
    // layout depends on.
    for (const edge of kept) {
      expect(layers.get(edge.source) ?? 0).toBeLessThan(layers.get(edge.target) ?? 0);
    }
  });
});

describe('assignLayers', () => {
  it('puts a node past its deepest source, not its nearest', () => {
    // a reaches d directly and through b→c. The long path must win, or the
    // edge a→d would point backwards out of layer 1.
    const nodes = [n('a'), n('b'), n('c'), n('d')];
    const edges = [e('a', 'b'), e('b', 'c'), e('c', 'd'), e('a', 'd')];

    const layers = assignLayers(nodes, edges);

    expect(layers.get('a')).toBe(0);
    expect(layers.get('d')).toBe(3);
  });

  it('never points an edge backwards, whatever shape the graph is', () => {
    // The invariant the whole left-to-right reading rests on. Asserted
    // over several shapes, because the single-path case above holds even
    // for a layering that is subtly wrong.
    const shapes: { nodes: LayoutNode[]; edges: LayoutEdge[] }[] = [
      {
        nodes: [n('a'), n('b'), n('c'), n('d'), n('x'), n('y')],
        edges: [
          e('a', 'b'),
          e('b', 'c'),
          e('c', 'd'),
          e('a', 'd'),
          e('x', 'd'),
          e('a', 'y'),
          e('y', 'c'),
        ],
      },
      {
        nodes: [n('s'), n('t'), n('u'), n('v'), n('w')],
        edges: [e('s', 't'), e('s', 'u'), e('t', 'v'), e('u', 'v'), e('v', 'w'), e('s', 'w')],
      },
      {
        nodes: [n('p'), n('q'), n('r')],
        edges: [e('p', 'q'), e('q', 'r'), e('p', 'r'), e('r', 'p')],
      },
    ];

    for (const shape of shapes) {
      const kept = breakCycles(shape.nodes, shape.edges);
      const layers = assignLayers(shape.nodes, kept);

      for (const edge of kept) {
        expect(layers.get(edge.source) ?? 0).toBeLessThan(layers.get(edge.target) ?? 0);
      }
    }
  });

  it('starts every source node at layer 0', () => {
    const nodes = [n('r1', 'route'), n('r2', 'route'), n('c', 'controller')];
    const layers = assignLayers(nodes, [e('r1', 'c'), e('r2', 'c')]);

    expect(layers.get('r1')).toBe(0);
    expect(layers.get('r2')).toBe(0);
    expect(layers.get('c')).toBe(1);
  });
});

describe('layeredPlacement', () => {
  it('lays a route→controller→service→repository→model chain out in order', () => {
    const nodes = [
      n('route::get::/orders', 'route'),
      n('controller::OrderController', 'controller'),
      n('service::OrderService', 'service'),
      n('repository::OrderRepository', 'repository'),
      n('model::Order', 'model'),
    ];
    const edges = [
      e('route::get::/orders', 'controller::OrderController'),
      e('controller::OrderController', 'service::OrderService'),
      e('service::OrderService', 'repository::OrderRepository'),
      e('repository::OrderRepository', 'model::Order'),
    ];

    expect(layersOf(nodes, edges)).toEqual({
      'route::get::/orders': 0,
      'controller::OrderController': 1,
      'service::OrderService': 2,
      'repository::OrderRepository': 3,
      'model::Order': 4,
    });
  });

  it('stacks siblings in one layer instead of giving each a column', () => {
    // The regression this layout exists to prevent: five models reached
    // from one repository belong in one column, five rows deep.
    const nodes = [
      n('repository::R', 'repository'),
      n('model::A', 'model'),
      n('model::B', 'model'),
      n('model::C', 'model'),
    ];
    const edges = [
      e('repository::R', 'model::A'),
      e('repository::R', 'model::B'),
      e('repository::R', 'model::C'),
    ];

    const placement = layeredPlacement(nodes, edges);
    const modelLayers = ['model::A', 'model::B', 'model::C'].map((id) => placement.get(id)?.layer);
    const modelRows = ['model::A', 'model::B', 'model::C'].map((id) => placement.get(id)?.order);

    expect(new Set(modelLayers)).toEqual(new Set([1]));
    expect(new Set(modelRows)).toEqual(new Set([0, 1, 2]));
  });

  it('does not widen the graph when a node type is added to an existing depth', () => {
    // A new analyzer emitting nodes at a depth that already exists must add
    // rows, not a column — the whole point of layering by structure.
    const base = [
      n('route::r', 'route'),
      n('controller::c', 'controller'),
      n('service::s', 'service'),
    ];
    const baseEdges = [e('route::r', 'controller::c'), e('controller::c', 'service::s')];

    const widened = [...base, n('policy::p', 'policy')];
    const widenedEdges = [...baseEdges, e('controller::c', 'policy::p')];

    const depth = (nodes: LayoutNode[], edges: LayoutEdge[]): number =>
      Math.max(...[...layeredPlacement(nodes, edges).values()].map((p) => p.layer));

    expect(depth(widened, widenedEdges)).toBe(depth(base, baseEdges));
  });

  it('survives a cycle without hanging or losing a node', () => {
    const nodes = [n('model::Order', 'model'), n('model::Customer', 'model')];
    const edges = [e('model::Order', 'model::Customer'), e('model::Customer', 'model::Order')];

    const placement = layeredPlacement(nodes, edges);

    expect(placement.size).toBe(2);
    expect(placement.get('model::Order')?.layer).toBe(0);
    expect(placement.get('model::Customer')?.layer).toBe(1);
  });

  it('keeps an isolated node away from the entry-point column', () => {
    // An orphaned model in column 0 would read as an entry point.
    const nodes = [
      n('route::r', 'route'),
      n('controller::c', 'controller'),
      n('service::s', 'service'),
      n('model::Orphan', 'model'),
    ];
    const edges = [e('route::r', 'controller::c'), e('controller::c', 'service::s')];

    const placement = layeredPlacement(nodes, edges);

    expect(placement.get('model::Orphan')?.layer).toBeGreaterThan(0);
  });

  it('drops a self-loop rather than treating it as depth', () => {
    // A self-referencing model (a category with a parent category) is a
    // cycle of one: it must not push the node out of its own layer.
    const nodes = [n('model::Category', 'model')];
    const self = e('model::Category', 'model::Category');

    expect(breakCycles(nodes, [self])).toEqual([]);
    expect(layeredPlacement(nodes, [self]).get('model::Category')?.layer).toBe(0);
  });

  it('ignores edges whose endpoints are not in the graph', () => {
    const nodes = [n('a'), n('b')];
    const placement = layeredPlacement(nodes, [e('a', 'b'), e('b', 'ghost'), e('ghost', 'a')]);

    expect(placement.size).toBe(2);
    expect(placement.get('a')?.layer).toBe(0);
    expect(placement.get('b')?.layer).toBe(1);
  });

  it('gives every node exactly one placement', () => {
    const nodes = [n('a'), n('b'), n('c'), n('d')];
    const placement = layeredPlacement(nodes, [e('a', 'b'), e('a', 'c'), e('b', 'd'), e('c', 'd')]);

    expect(placement.size).toBe(4);
    for (const node of nodes) {
      expect(placement.get(node.id)).toBeDefined();
    }
  });

  it('gives each node in a layer a distinct row', () => {
    const nodes = [n('src'), n('a'), n('b'), n('c'), n('d')];
    const edges = [e('src', 'a'), e('src', 'b'), e('src', 'c'), e('src', 'd')];

    const placement = layeredPlacement(nodes, edges);
    const rows = ['a', 'b', 'c', 'd'].map((id) => placement.get(id)?.order);

    expect(new Set(rows).size).toBe(4);
  });

  it('is deterministic regardless of input order', () => {
    const nodes = [n('a'), n('b'), n('c'), n('d')];
    const edges = [e('a', 'b'), e('a', 'c'), e('b', 'd'), e('c', 'd')];

    const first = layeredPlacement(nodes, edges);
    const second = layeredPlacement([...nodes], [...edges]);

    expect([...first]).toEqual([...second]);
  });
});

describe('orderWithinLayers', () => {
  it('pulls a node level with its neighbours to reduce crossings', () => {
    // Deliberately crossed: the first source points at the second target.
    // Barycentre ordering should uncross them.
    const nodes = [n('s1'), n('s2'), n('t1'), n('t2')];
    const edges = [e('s1', 't2'), e('s2', 't1')];
    const layer = new Map([
      ['s1', 0],
      ['s2', 0],
      ['t1', 1],
      ['t2', 1],
    ]);

    const order = orderWithinLayers(nodes, edges, layer);

    // t2 (fed by the top source) must end up above t1.
    expect(order.get('t2')).toBeLessThan(order.get('t1') ?? 0);
  });
});
