import { beforeEach, describe, expect, it } from 'vitest';
import { render, screen } from '@testing-library/react';

import { Inspector } from './Inspector';
import { useAnalysisStore } from '../../stores/analysisStore';
import { useGraphStore } from '../../stores/graphStore';
import { document, node } from '../../test-support/document';
import type { AnalysisNode } from '../../types/analysis';

const DECLARED = 'repository::App\\Repositories\\OrderRepository';
const INFERRED = 'repository::App\\Repositories\\AuditRepository';
const MODELLESS = 'repository::App\\Repositories\\MapperRepository';

function repositoryNode(id: string, metadata: Record<string, unknown>): AnalysisNode {
  return node(id, {
    metadata: {
      namespace: 'App\\Repositories',
      parent: null,
      interface: null,
      model: null,
      model_source: null,
      interfaces: [],
      traits: [],
      query_methods: [],
      methods: [],
      dependencies: [],
      abstract: false,
      ...metadata,
    },
  });
}

/** Read the value shown beside a property label, so assertions address one row. */
function rowValue(label: string): string {
  const cell = screen.getByText(label);
  const row = cell.parentElement;

  if (row === null || row.lastElementChild === null) {
    throw new Error(`No value rendered beside "${label}".`);
  }

  return row.lastElementChild.textContent ?? '';
}

const doc = document({
  nodes: [
    repositoryNode(DECLARED, {
      fqcn: 'App\\Repositories\\OrderRepository',
      name: 'OrderRepository',
      parent: 'App\\Repositories\\AbstractRepository',
      interface: 'App\\Support\\Contracts\\OrderRepositoryInterface',
      model: 'App\\Models\\Order',
      model_source: 'constructor',
      interfaces: ['App\\Support\\Contracts\\OrderRepositoryInterface'],
      query_methods: ['recent', 'find'],
      dependencies: [
        { fqcn: 'App\\Models\\Order', parameter: 'model', type: 'constructor' },
      ],
      methods: [
        {
          name: 'recent',
          visibility: 'public',
          parameters: [],
          return_type: 'array',
          attributes: [],
          line_start: 29,
          line_end: 32,
          calls: ['App\\Models\\Order::newQuery'],
          queries: ['newQuery', 'where', 'orderBy', 'get'],
        },
      ],
    }),
    repositoryNode(INFERRED, {
      fqcn: 'App\\Repositories\\AuditRepository',
      name: 'AuditRepository',
      model: 'App\\Models\\Audit',
      model_source: 'return_type',
    }),
    repositoryNode(MODELLESS, {
      fqcn: 'App\\Repositories\\MapperRepository',
      name: 'MapperRepository',
    }),
  ],
});

describe('Inspector — typed repository view', () => {
  beforeEach(() => {
    useAnalysisStore.setState({ document: doc, loadError: null });
    useGraphStore.setState({ selectedNodeId: DECLARED });
  });

  it('shows identity, hierarchy, and the bound interface', () => {
    render(<Inspector />);

    expect(screen.getByText('App\\Repositories\\OrderRepository')).toBeInTheDocument();
    expect(screen.getByText('AbstractRepository')).toBeInTheDocument();
    expect(screen.getByText('Bound to')).toBeInTheDocument();
  });

  it('presents a declared model as a fact, without hedging', () => {
    render(<Inspector />);

    expect(rowValue('Model')).toBe('Order');
    expect(rowValue('Model source')).toBe('constructor');
    expect(screen.queryByText(/inferred/)).not.toBeInTheDocument();
  });

  it('marks an inferred model as inferred', () => {
    useGraphStore.setState({ selectedNodeId: INFERRED });
    render(<Inspector />);

    expect(rowValue('Model')).toBe('Audit');
    expect(rowValue('Model source')).toBe('return type (inferred)');
  });

  it('colors declared and inferred provenance differently', () => {
    const { unmount } = render(<Inspector />);
    expect(screen.getByText('constructor').className).toContain('atlas-success');
    unmount();

    useGraphStore.setState({ selectedNodeId: INFERRED });
    render(<Inspector />);
    expect(screen.getByText(/return type \(inferred\)/).className).toContain('atlas-warning');
  });

  it('reports no model rather than guessing one', () => {
    useGraphStore.setState({ selectedNodeId: MODELLESS });
    render(<Inspector />);

    expect(rowValue('Model')).toBe('none detected');
    expect(screen.queryByText('Model source')).not.toBeInTheDocument();
  });

  it('counts and lists the methods that touch the database', () => {
    render(<Inspector />);

    expect(screen.getByText('Query methods (2)')).toBeInTheDocument();
    expect(screen.getByText('recent, find')).toBeInTheDocument();
  });

  it('shows the query-builder chain under the method that runs it', () => {
    render(<Inspector />);

    expect(screen.getByText(/newQuery\(\)→where\(\)→orderBy\(\)→get\(\)/)).toBeInTheDocument();
  });
});
