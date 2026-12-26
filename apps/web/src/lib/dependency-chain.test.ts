import { describe, expect, it } from 'vitest';

import { dependencyChain } from './dependency-chain';
import { parseAnalysisDocument } from './analysis-loader';
import { edge } from '../test-support/document';
import fixtureRaw from '../fixtures/analysis.json?raw';

const ROUTE = 'route::get::/orders';
const CONTROLLER = 'controller::App\\Http\\Controllers\\OrderController';
const SERVICE = 'service::App\\Services\\OrderService';
const REPOSITORY = 'repository::App\\Repositories\\OrderRepository';
const MODEL = 'model::App\\Models\\Order';

/** route → controller → service → repository → model */
const chainEdges = [
  edge(ROUTE, CONTROLLER, 'routes_to'),
  edge(CONTROLLER, SERVICE, 'depends_on'),
  edge(SERVICE, REPOSITORY, 'depends_on'),
  edge(REPOSITORY, MODEL, 'depends_on'),
];

describe('dependencyChain', () => {
  it('is empty when nothing is selected', () => {
    const chain = dependencyChain(chainEdges, null);

    expect(chain.nodeIds.size).toBe(0);
    expect(chain.edgeIds.size).toBe(0);
  });

  it('follows the whole chain downstream from the entry point', () => {
    const chain = dependencyChain(chainEdges, ROUTE);

    expect([...chain.nodeIds].sort()).toEqual(
      [ROUTE, CONTROLLER, SERVICE, REPOSITORY, MODEL].sort(),
    );
    expect(chain.edgeIds.size).toBe(4);
  });

  it('reaches both ends when a node in the middle is selected', () => {
    const chain = dependencyChain(chainEdges, SERVICE);

    // upstream to the route, downstream to the model
    expect(chain.nodeIds.has(ROUTE)).toBe(true);
    expect(chain.nodeIds.has(MODEL)).toBe(true);
    expect(chain.nodeIds.size).toBe(5);
  });

  it('includes the selected node even with no edges at all', () => {
    const chain = dependencyChain([], SERVICE);

    expect([...chain.nodeIds]).toEqual([SERVICE]);
  });

  it('leaves unrelated branches out', () => {
    const other = 'repository::App\\Repositories\\StatsRepository';
    const chain = dependencyChain([...chainEdges, edge(other, MODEL, 'depends_on')], ROUTE);

    // the model is shared, but nothing flows from the model back out to
    // StatsRepository, so that branch is not on this chain
    expect(chain.nodeIds.has(MODEL)).toBe(true);
    expect(chain.nodeIds.has(other)).toBe(false);
  });

  it('ignores hierarchy edges by default', () => {
    const base = 'repository::App\\Repositories\\AbstractRepository';
    const sibling = 'repository::App\\Repositories\\InvoiceRepository';
    const edges = [
      ...chainEdges,
      edge(REPOSITORY, base, 'extends'),
      edge(sibling, base, 'extends'),
    ];

    const chain = dependencyChain(edges, ROUTE);

    // Sharing an abstract base is not a dependency path; following it would
    // drag every sibling repository onto the chain.
    expect(chain.nodeIds.has(base)).toBe(false);
    expect(chain.nodeIds.has(sibling)).toBe(false);
  });

  it('follows hierarchy edges when asked', () => {
    const base = 'repository::App\\Repositories\\AbstractRepository';
    const edges = [...chainEdges, edge(REPOSITORY, base, 'extends')];

    const chain = dependencyChain(edges, ROUTE, { includeHierarchy: true });

    expect(chain.nodeIds.has(base)).toBe(true);
  });

  it('terminates on a cycle', () => {
    const a = 'service::App\\Services\\A';
    const b = 'service::App\\Services\\B';
    const edges = [edge(a, b, 'calls'), edge(b, a, 'calls')];

    const chain = dependencyChain(edges, a);

    expect([...chain.nodeIds].sort()).toEqual([a, b].sort());
    expect(chain.edgeIds.size).toBe(2);
  });

  it('terminates when a node depends on itself', () => {
    const self = 'service::App\\Services\\Recursive';
    const chain = dependencyChain([edge(self, self, 'calls')], self);

    expect([...chain.nodeIds]).toEqual([self]);
  });

  it('traces the real chain in the demo fixture', () => {
    const doc = parseAnalysisDocument(fixtureRaw);
    const chain = dependencyChain(doc.graph.edges, SERVICE);

    expect(chain.nodeIds.has(ROUTE)).toBe(true);
    expect(chain.nodeIds.has(CONTROLLER)).toBe(true);
    expect(chain.nodeIds.has(REPOSITORY)).toBe(true);
    expect(chain.nodeIds.has(MODEL)).toBe(true);

    // OrderRepositoryInterface is reached from OrderRepository only by an
    // `implements` edge, so it stays off the chain: following hierarchy
    // would sweep in every sibling that happens to share a contract.
    expect(chain.nodeIds.has('interface::App\\Support\\Contracts\\OrderRepositoryInterface')).toBe(
      false,
    );

    // The trait and factory hang off the model by hierarchy and a
    // depends_on respectively — the trait is excluded, the factory is not.
    expect(chain.nodeIds.has('trait::Illuminate\\Database\\Eloquent\\SoftDeletes')).toBe(false);
  });

  /**
   * Relationship edges are ordinary flow edges, so selecting a service now
   * reaches the models its repository's model relates to. That is the point
   * of the model analyzer: the chain no longer stops at the first model.
   */
  it('follows relationships past the first model', () => {
    const doc = parseAnalysisDocument(fixtureRaw);
    const chain = dependencyChain(doc.graph.edges, SERVICE);

    expect(chain.nodeIds.has('model::App\\Models\\OrderItem')).toBe(true);
    expect(chain.nodeIds.has('model::App\\Models\\Invoice')).toBe(true);
    expect(chain.nodeIds.has('model::App\\Models\\Tag')).toBe(true);
  });
});
